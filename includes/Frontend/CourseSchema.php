<?php
/**
 * Course JSON-LD (schema.org Course) from LMS4WP data only — works on any site, no theme involved.
 *
 * Course → modules (LearningResource "Module") → lessons (LearningResource "Lesson"), author (Person),
 * With a course path block (```course-path): Course → chapters (LearningResource "Chapter", one per
 * stage) → modules → lessons; a module carries its outcome (teaches) and its video (VideoObject @id of
 * the site video page, or a full VideoObject for a YouTube-only Short).
 * audience, skills (teaches), prerequisites, learning paths (isPartOf), duration, price.
 * Off when the course front-matter says "schema: false".
 *
 * @package ForWP\LMS\Frontend
 */

namespace ForWP\LMS\Frontend;

use ForWP\LMS\Content\CourseData;
use ForWP\LMS\Content\CoursePath;
use ForWP\LMS\Content\PromoVideo;
use ForWP\LMS\Content\CourseRelations;
use ForWP\LMS\Content\CourseStructure;
use ForWP\LMS\PostTypes\Course;

final class CourseSchema
{
	public static function init(): void
	{
		add_action('wp_head', [self::class, 'print'], 30);
	}

	public static function print(): void
	{
		if (!is_singular(Course::POST_TYPE)) {
			return;
		}
		$post = get_queried_object();
		if (!$post instanceof \WP_Post || $post->post_status !== 'publish') {
			return;
		}
		$data = self::build($post);
		if ($data === null) {
			return;
		}
		echo '<script type="application/ld+json" class="lms4wp-course-schema">'
			. wp_json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
			. "</script>\n";
	}

	/**
	 * @return array<string, mixed>|null Null when "schema: false".
	 */
	public static function build(\WP_Post $post): ?array
	{
		$course = CourseData::get($post->ID);
		if (!$course['schema']) {
			return null;
		}
		$url = (string) get_permalink($post);

		$desc = trim(wp_strip_all_tags((string) $post->post_excerpt));
		if ($desc === '') {
			$desc = wp_trim_words(wp_strip_all_tags(strip_shortcodes((string) $post->post_content)), 40, '');
		}

		$data = [
			'@context'    => 'https://schema.org',
			'@type'       => 'Course',
			'@id'         => $url . '#course',
			'name'        => get_the_title($post),
			'description' => $desc,
			'url'         => $url,
			'inLanguage'  => $course['language'],
			'provider'    => [
				'@type' => 'Organization',
				'name'  => get_bloginfo('name'),
				'url'   => home_url('/'),
			],
			'datePublished' => get_the_date('c', $post),
			'dateModified'  => get_the_modified_date('c', $post),
		];

		$image = get_the_post_thumbnail_url($post, 'full');
		if ($image) {
			$data['image'] = $image;
		}

		if ($course['author'] instanceof \WP_User) {
			$data['author'] = \ForWP\LMS\Content\AuthorProfile::person($course['author']->ID, $course['author_same_as']);
		}

		$levels = wp_get_post_terms($post->ID, 'lms_level', ['fields' => 'names']);
		if (is_array($levels) && $levels) {
			$data['educationalLevel'] = (string) $levels[0];
		}

		if ($course['audience']) {
			$data['audience'] = array_map(static fn (string $role): array => [
				'@type'           => 'EducationalAudience',
				'educationalRole' => $role,
			], $course['audience']);
		}

		if ($course['skills']) {
			$data['teaches'] = $course['skills'];
		}

		$prerequisites = $course['requirements'];
		foreach (CourseRelations::prerequisites($post->ID) as $required) {
			$prerequisites[] = [
				'@type' => 'Course',
				'name'  => get_the_title($required),
				'url'   => (string) get_permalink($required),
			];
		}
		if ($prerequisites) {
			$data['coursePrerequisites'] = $prerequisites;
		}

		$paths = CourseRelations::paths($post->ID);
		if ($paths) {
			$data['isPartOf'] = array_map(static fn (string $path): array => [
				'@type' => 'Collection',
				'name'  => $path,
			], $paths);
		}

		$instance = ['@type' => 'CourseInstance', 'courseMode' => 'Online'];
		if ($course['duration'] !== '') {
			$instance['courseWorkload'] = $course['duration'];
			$data['timeRequired'] = $course['duration'];
		}
		$data['hasCourseInstance'] = $instance;

		if ($course['free']) {
			$data['isAccessibleForFree'] = true;
			$data['offers'] = [
				'@type'         => 'Offer',
				'price'         => 0,
				'priceCurrency' => 'USD',
				'category'      => 'Free',
			];
		}

		$modules = [];
		foreach (CourseStructure::modules($post->ID) as $module) {
			if ($module['id'] > 0) {
				$modules[$module['key']] = $module;
			}
		}

		$parts = [];
		$path = CoursePath::parse(CoursePath::specOf($post));
		$placed = [];
		foreach ($path['stages'] as $stage) {
			$children = [];
			foreach ($stage['modules'] as $item) {
				if (!isset($modules[$item['key']]) || isset($placed[$item['key']])) {
					continue;
				}
				$placed[$item['key']] = true;
				$children[] = self::module($modules[$item['key']], $item['outcome'], $item['tags']);
			}
			if (!$children) {
				continue;
			}
			$chapter = [
				'@type'                => 'LearningResource',
				'learningResourceType' => 'Chapter',
				'@id'                  => $url . '#chapter-' . (count($parts) + 1),
				'name'                 => $stage['title'] !== '' ? $stage['title'] : sprintf('Stage %d', count($parts) + 1),
				'position'             => count($parts) + 1,
				'hasPart'              => $children,
			];
			if ($stage['note'] !== '') {
				$chapter['description'] = $stage['note'];
			}
			$parts[] = $chapter;
		}
		// Modules outside the path (or no path at all) stay direct parts of the course.
		foreach ($modules as $key => $module) {
			if (!isset($placed[$key])) {
				$parts[] = self::module($module, '', []);
			}
		}

		// No "skills" in front-matter: the path's "After the course" line is what the course teaches.
		if (empty($data['teaches']) && $path['to'] !== '') {
			$data['teaches'] = $path['to'];
		}

		if ($parts) {
			$data['hasPart'] = $parts;
		}

		/**
		 * Course JSON-LD before output.
		 *
		 * @param array<string, mixed> $data Schema.
		 * @param \WP_Post             $post Course.
		 */
		return (array) apply_filters('lms4wp_course_schema', $data, $post);
	}

	/**
	 * Module node: lessons, outcome (teaches), keywords and video.
	 *
	 * @param array{id: int, key: string, number: int, title: string, goal: string, lessons: \WP_Post[]} $module
	 * @param string[] $tags
	 * @return array<string, mixed>
	 */
	private static function module(array $module, string $outcome, array $tags): array
	{
		$url = (string) get_permalink($module['id']);
		$node = [
			'@type'                => 'LearningResource',
			'learningResourceType' => 'Module',
			'@id'                  => $url . '#module',
			'name'                 => $module['title'],
			'url'                  => $url,
			'position'             => (int) $module['number'],
		];
		if ($module['goal'] !== '') {
			$node['description'] = $module['goal'];
		}
		if ($outcome !== '') {
			$node['teaches'] = $outcome;
		}
		if ($tags) {
			$node['keywords'] = implode(', ', $tags);
		}
		$video = self::video($module['id'], $module['title']);
		if ($video) {
			$node['video'] = $video;
		}
		$lessons = [];
		foreach ($module['lessons'] as $lesson) {
			$lessons[] = [
				'@type'                => 'LearningResource',
				'learningResourceType' => 'Lesson',
				'name'                 => get_the_title($lesson),
				'url'                  => (string) get_permalink($lesson),
			];
		}
		$node['hasPart'] = $lessons;
		return $node;
	}

	/**
	 * Module video: @id of the published site video page (its VideoObject lives there), else a full
	 * VideoObject for a YouTube Short (name, thumbnailUrl, uploadDate, embedUrl), else nothing.
	 *
	 * @return array<string, mixed>
	 */
	private static function video(int $module_id, string $title): array
	{
		$card = PromoVideo::card($module_id);
		if ($card['page'] !== '') {
			$page = get_page_by_path($card['page'], OBJECT, 'video');
			if ($page instanceof \WP_Post && $page->post_status === 'publish') {
				return ['@id' => (string) get_permalink($page) . '#video'];
			}
		}

		$youtube_id = PromoVideo::youtubeId(PromoVideo::get($module_id)['youtube']);
		$thumb = $card['poster'] > 0 ? (string) wp_get_attachment_image_url($card['poster'], 'full') : '';
		if ($youtube_id === '' || $thumb === '') {
			return [];
		}
		$video = [
			'@type'        => 'VideoObject',
			'name'         => $title,
			'description'  => trim((string) get_post_field('post_excerpt', $module_id)) ?: $title,
			'thumbnailUrl' => $thumb,
			'uploadDate'   => (string) get_post_time('c', true, $card['poster']),
			'embedUrl'     => 'https://www.youtube.com/embed/' . $youtube_id,
			'url'          => 'https://www.youtube.com/shorts/' . $youtube_id,
		];
		if (preg_match('/^(?:(\d+):)?(\d{1,2}):(\d{2})$/', $card['duration'], $m)) {
			$video['duration'] = sprintf('PT%s%dM%dS', $m[1] !== '' ? (int) $m[1] . 'H' : '', (int) $m[2], (int) $m[3]);
		}
		return $video;
	}
}
