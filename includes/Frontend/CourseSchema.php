<?php
/**
 * Course JSON-LD (schema.org Course) from LMS4WP data only — works on any site, no theme involved.
 *
 * Course → modules (LearningResource "Module") → lessons (LearningResource "Lesson"), author (Person),
 * With a course path block (```course-path): Course → chapters (LearningResource "Chapter", one per
 * stage) → modules → lessons; a module carries its outcome (teaches) and its video (VideoObject @id of
 * the site video page only).
 * audience, skills (teaches), prerequisites, learning paths (isPartOf), duration, price.
 * Off when the course front-matter says "schema: false".
 *
 * Module pages get their own node (LearningResource "Module", isPartOf → #chapter-N + #course, lessons →
 * #lesson, keywords = the module's focus keyphrases, about = DefinedTerm per item of its "Learn" row).
 * With Yoast SEO the Course / Module node joins Yoast's graph (WebPage mainEntity, provider → the
 * site Organization @id); without Yoast the plugin prints its own JSON-LD.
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
use ForWP\LMS\PostTypes\Module;

final class CourseSchema
{
	public static function init(): void
	{
		add_filter('wpseo_schema_graph', [self::class, 'filterYoastGraph'], 20, 2);
		add_action('wp_head', [self::class, 'print'], 30);
	}

	/**
	 * Course or module node of the current page (standalone form, with @context), or null.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function current(): ?array
	{
		if (!is_singular([Course::POST_TYPE, Module::POST_TYPE])) {
			return null;
		}
		$post = get_queried_object();
		if (!$post instanceof \WP_Post || $post->post_status !== 'publish') {
			return null;
		}
		return $post->post_type === Course::POST_TYPE ? self::build($post) : self::buildModule($post);
	}

	/**
	 * Without Yoast: own JSON-LD.
	 */
	public static function print(): void
	{
		if (defined('WPSEO_VERSION')) {
			return;
		}
		$data = self::current();
		if ($data === null) {
			return;
		}
		$class = $data['@type'] === 'Course' ? 'lms4wp-course-schema' : 'lms4wp-module-schema';
		echo '<script type="application/ld+json" class="' . esc_attr($class) . '">'
			. wp_json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG)
			. "</script>\n";
	}

	/**
	 * Yoast graph: the node joins it, WebPage → mainEntity, provider → the site Organization.
	 *
	 * @param mixed $graph
	 * @param mixed $context
	 * @return mixed
	 */
	public static function filterYoastGraph($graph, $context)
	{
		if (!is_array($graph)) {
			return $graph;
		}
		$node = self::current();
		if ($node === null) {
			return $graph;
		}
		unset($node['@context']);

		$organization = '';
		foreach ($graph as $piece) {
			$types = is_array($piece) ? (array) ($piece['@type'] ?? []) : [];
			if (in_array('Organization', $types, true) && !empty($piece['@id'])) {
				$organization = (string) $piece['@id'];
				break;
			}
		}
		if ($organization !== '' && isset($node['provider'])) {
			$node['provider'] = ['@id' => $organization];
		}

		foreach ($graph as $index => $piece) {
			if (is_array($piece) && in_array('WebPage', (array) ($piece['@type'] ?? []), true)) {
				$piece['mainEntity'] = ['@id' => $node['@id']];
				$graph[$index] = $piece;
				break;
			}
		}
		$graph[] = $node;
		return $graph;
	}

	/**
	 * Module page node: LearningResource "Module" with its lessons, part of the course.
	 *
	 * @return array<string, mixed>|null Null when the module has no course or the course says "schema: false".
	 */
	public static function buildModule(\WP_Post $post): ?array
	{
		$course_id = (int) $post->post_parent;
		$course_post = $course_id > 0 ? get_post($course_id) : null;
		if (!$course_post instanceof \WP_Post || $course_post->post_type !== Course::POST_TYPE) {
			return null;
		}
		$course = CourseData::get($course_id);
		if (!$course['schema']) {
			return null;
		}

		$module = null;
		foreach (CourseStructure::modules($course_id) as $item) {
			if ($item['id'] === $post->ID) {
				$module = $item;
				break;
			}
		}
		if ($module === null) {
			return null;
		}

		// Same chapter numbering as build(): only stages with at least one published module count.
		$published = [];
		foreach (CourseStructure::modules($course_id) as $item) {
			if ($item['id'] > 0) {
				$published[$item['key']] = true;
			}
		}
		$outcome = '';
		$tags = [];
		$chapter = 0;
		$chapters = 0;
		$placed = [];
		foreach (CoursePath::parse(CoursePath::specOf($course_post))['stages'] as $stage) {
			$counted = false;
			foreach ($stage['modules'] as $item) {
				if (!isset($published[$item['key']]) || isset($placed[$item['key']])) {
					continue;
				}
				$placed[$item['key']] = true;
				if (!$counted) {
					$counted = true;
					++$chapters;
				}
				if ($item['key'] === $module['key']) {
					$outcome = $item['outcome'];
					$tags = $item['tags'];
					$chapter = $chapters;
				}
			}
		}

		$course_url = (string) get_permalink($course_id);
		$node = ['@context' => 'https://schema.org'] + self::module($module, $outcome, $tags);
		$node['inLanguage'] = $course['language'];
		$node['isPartOf'] = $chapter > 0
			? [['@id' => $course_url . '#chapter-' . $chapter], ['@id' => $course_url . '#course']]
			: ['@id' => $course_url . '#course'];
		if ($course['free']) {
			$node['isAccessibleForFree'] = true;
		}
		$node['datePublished'] = get_the_date('c', $post);
		$node['dateModified'] = get_the_modified_date('c', $post);
		$image = get_the_post_thumbnail_url($post, 'full');
		if ($image) {
			$node['image'] = $image;
		}
		if ($course['author'] instanceof \WP_User) {
			$node['author'] = \ForWP\LMS\Content\AuthorProfile::person($course['author']->ID, $course['author_same_as']);
		}

		/**
		 * Module JSON-LD before output.
		 *
		 * @param array<string, mixed> $node Schema.
		 * @param \WP_Post             $post Module.
		 */
		return (array) apply_filters('lms4wp_module_schema', $node, $post);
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
		// The module's own focus keyword + keywords (module.md); the path tags only when it has none.
		$phrases = array_values(array_filter(array_map('trim', explode("\n", (string) get_post_meta($module['id'], '_forwp_seo_focus_keyphrases', true))), 'strlen'));
		if ($phrases) {
			$node['keywords'] = implode(', ', $phrases);
		} elseif ($tags) {
			$node['keywords'] = implode(', ', $tags);
		}
		$about = self::learnTerms((int) $module['id']);
		if ($about) {
			$node['about'] = $about;
		}
		$video = self::video($module['id'], $module['title']);
		if ($video) {
			$node['video'] = $video;
		}
		$lessons = [];
		foreach ($module['lessons'] as $lesson) {
			$lesson_url = (string) get_permalink($lesson);
			$lessons[] = [
				'@type'                => 'LearningResource',
				'learningResourceType' => 'Lesson',
				'@id'                  => $lesson_url . '#lesson',
				'name'                 => get_the_title($lesson),
				'url'                  => $lesson_url,
			];
		}
		$node['hasPart'] = $lessons;
		return $node;
	}

	/**
	 * Topics of a module page: the "Learn" row of its intro table (module.md: | **Learn** | `wp_posts`, … |).
	 *
	 * @return array<int, array<string, string>> DefinedTerm nodes, empty when the row is missing.
	 */
	private static function learnTerms(int $module_id): array
	{
		$content = (string) get_post_field('post_content', $module_id);
		if (!preg_match('#<t[dh][^>]*>\s*(?:<strong>)?\s*Learn\s*(?:</strong>)?\s*</t[dh]>\s*<td[^>]*>(.*?)</td>#is', $content, $match)) {
			return [];
		}
		$terms = [];
		foreach (explode(',', wp_strip_all_tags(html_entity_decode($match[1], ENT_QUOTES, 'UTF-8'))) as $name) {
			$name = trim($name);
			if ($name !== '' && !isset($terms[$name])) {
				$terms[$name] = ['@type' => 'DefinedTerm', 'name' => $name];
			}
		}
		return array_values($terms);
	}

	/**
	 * Module video: @id of the published site video page (its VideoObject lives there), else nothing.
	 *
	 * @return array<string, mixed>
	 */
	private static function video(int $module_id, string $title): array
	{
		// Only a reference: a full VideoObject here makes Google treat the course page as the
		// video's page ("Video isn't on a watch page").
		unset($title);
		$page = PromoVideo::watchPageUrl($module_id);
		return $page !== '' ? ['@id' => $page . '#video'] : [];
	}
}
