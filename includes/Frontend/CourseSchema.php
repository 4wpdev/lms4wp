<?php
/**
 * Course JSON-LD (schema.org Course) from LMS4WP data only — works on any site, no theme involved.
 *
 * Course → modules (LearningResource "Module") → lessons (LearningResource "Lesson"), author (Person),
 * audience, skills (teaches), prerequisites, learning paths (isPartOf), duration, price.
 * Off when the course front-matter says "schema: false".
 *
 * @package ForWP\LMS\Frontend
 */

namespace ForWP\LMS\Frontend;

use ForWP\LMS\Content\CourseData;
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
			$user = $course['author'];
			$person = [
				'@type' => 'Person',
				'name'  => $user->display_name,
				'url'   => get_author_posts_url($user->ID),
			];
			$bio = trim((string) get_user_meta($user->ID, 'description', true));
			if ($bio !== '') {
				$person['description'] = $bio;
			}
			$same_as = array_values(array_filter(array_merge($course['author_same_as'], [(string) $user->user_url])));
			if ($same_as) {
				$person['sameAs'] = array_values(array_unique($same_as));
			}
			$data['author'] = $person;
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

		$parts = [];
		foreach (CourseStructure::modules($post->ID) as $module) {
			if ($module['id'] <= 0) {
				continue;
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
			$parts[] = [
				'@type'                => 'LearningResource',
				'learningResourceType' => 'Module',
				'name'                 => $module['title'],
				'url'                  => (string) get_permalink($module['id']),
				'position'             => (int) $module['number'],
				'hasPart'              => $lessons,
			];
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
}
