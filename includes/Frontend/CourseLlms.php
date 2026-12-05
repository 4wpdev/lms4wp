<?php
/**
 * llms.txt from LMS4WP data only (Markdown, llmstxt.org format), independent of other plugins:
 *
 * - /courses/llms.txt          — catalog: every published course with "llms" on
 * - /courses/<slug>/llms.txt   — one course: facts, modules, lessons
 *
 * Off for a course when its front-matter says "llms: false".
 *
 * @package ForWP\LMS\Frontend
 */

namespace ForWP\LMS\Frontend;

use ForWP\LMS\Content\CourseData;
use ForWP\LMS\Content\CourseRelations;
use ForWP\LMS\Content\CourseStructure;
use ForWP\LMS\PostTypes\Course;

final class CourseLlms
{
	const QUERY_VAR = 'lms4wp_llms';

	public static function init(): void
	{
		add_action('init', [self::class, 'rewrite']);
		add_filter('query_vars', static function (array $vars): array {
			$vars[] = self::QUERY_VAR;
			return $vars;
		});
		add_action('template_redirect', [self::class, 'serve'], 0);
		add_filter('redirect_canonical', static function ($redirect) {
			return get_query_var(self::QUERY_VAR) !== '' ? false : $redirect;
		});
	}

	public static function rewrite(): void
	{
		add_rewrite_rule('^courses/llms\.txt$', 'index.php?' . self::QUERY_VAR . '=__catalog__', 'top');
		add_rewrite_rule('^courses/([^/]+)/llms\.txt$', 'index.php?' . self::QUERY_VAR . '=$matches[1]', 'top');
		add_rewrite_rule('^course-tag/([^/]+)/llms\.txt$', 'index.php?' . self::QUERY_VAR . '=tag:$matches[1]', 'top');
	}

	public static function serve(): void
	{
		$slug = (string) get_query_var(self::QUERY_VAR);
		if ($slug === '') {
			return;
		}
		if ($slug === '__catalog__') {
			$text = self::catalog();
		} elseif (str_starts_with($slug, 'tag:')) {
			$term = get_term_by('slug', sanitize_title(substr($slug, 4)), \ForWP\LMS\Content\TagProfile::TAXONOMY);
			$text = $term instanceof \WP_Term ? self::tag($term) : '';
		} else {
			$post = get_page_by_path(sanitize_title($slug), OBJECT, Course::POST_TYPE);
			$text = $post instanceof \WP_Post ? self::course($post) : '';
		}
		if ($text === '') {
			status_header(404);
			nocache_headers();
			exit;
		}
		status_header(200);
		header('Content-Type: text/plain; charset=utf-8');
		header('X-Robots-Tag: noindex');
		echo $text; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- plain text.
		exit;
	}

	public static function url(int $course_id): string
	{
		return home_url('/courses/' . get_post_field('post_name', $course_id) . '/llms.txt');
	}

	public static function catalog(): string
	{
		$courses = get_posts([
			'post_type'      => Course::POST_TYPE,
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'orderby'        => 'title',
			'order'          => 'ASC',
		]);
		$lines = [];
		foreach ($courses as $course) {
			if (!CourseStructure::modules($course->ID) || !CourseData::get($course->ID)['llms']) {
				continue;
			}
			$lines[] = '- [' . self::text(get_the_title($course)) . '](' . self::url($course->ID) . '): ' . self::text((string) $course->post_excerpt);
		}
		if (!$lines) {
			return '';
		}
		return '# ' . self::text(get_bloginfo('name')) . " — courses\n\n"
			. '> ' . self::text(sprintf('%d courses. Each link is the llms.txt of one course: modules, lessons and facts.', count($lines))) . "\n\n"
			. "## Courses\n\n" . implode("\n", $lines) . "\n";
	}

	public static function course(\WP_Post $post): string
	{
		if ($post->post_status !== 'publish') {
			return '';
		}
		$data = CourseData::get($post->ID);
		if (!$data['llms']) {
			return '';
		}

		$out = '# ' . self::text(get_the_title($post)) . "\n\n";
		$excerpt = self::text((string) $post->post_excerpt);
		if ($excerpt !== '') {
			$out .= '> ' . $excerpt . "\n\n";
		}

		$facts = ['- URL: ' . get_permalink($post)];
		$levels = wp_get_post_terms($post->ID, 'lms_level', ['fields' => 'names']);
		if (is_array($levels) && $levels) {
			$facts[] = '- Level: ' . $levels[0];
		}
		$facts[] = '- Language: ' . $data['language'];
		if ($data['author'] instanceof \WP_User) {
			$facts[] = '- Author: ' . $data['author']->display_name . ' (' . get_author_posts_url($data['author']->ID) . ')';
		}
		if ($data['audience']) {
			$facts[] = '- Audience: ' . implode(', ', $data['audience']);
		}
		if ($data['duration'] !== '') {
			$facts[] = '- Duration: ' . $data['duration'];
		}
		$facts[] = '- Price: ' . ($data['free'] ? 'free' : 'paid');
		$paths = CourseRelations::paths($post->ID);
		if ($paths) {
			$facts[] = '- Learning paths: ' . implode(', ', $paths);
		}
		$out .= implode("\n", $facts) . "\n\n";

		if ($data['skills']) {
			$out .= "## Skills\n\n- " . implode("\n- ", array_map([self::class, 'text'], $data['skills'])) . "\n\n";
		}
		$required = $data['requirements'];
		foreach (CourseRelations::prerequisites($post->ID) as $course) {
			$required[] = '[' . get_the_title($course) . '](' . get_permalink($course) . ')';
		}
		if ($required) {
			$out .= "## Prerequisites\n\n- " . implode("\n- ", $required) . "\n\n";
		}

		foreach (CourseStructure::modules($post->ID) as $module) {
			if ($module['id'] <= 0) {
				continue;
			}
			$out .= '## Module ' . (int) $module['number'] . '. ' . self::text($module['title']) . "\n\n"
				. get_permalink($module['id']) . "\n\n";
			foreach ($module['lessons'] as $lesson) {
				$desc = self::text((string) get_post_meta($lesson->ID, '_yoast_wpseo_metadesc', true));
				$out .= '- [' . self::text(get_the_title($lesson)) . '](' . get_permalink($lesson) . ')' . ($desc !== '' ? ': ' . $desc : '') . "\n";
			}
			$out .= "\n";
		}

		$related = CourseRelations::suggestions($post->ID, 5);
		if ($related) {
			$out .= "## Optional\n\n";
			foreach ($related as $course) {
				$out .= '- [' . self::text(get_the_title($course)) . '](' . self::url($course->ID) . ')' . "\n";
			}
		}

		return rtrim($out) . "\n";
	}

	/**
	 * llms.txt of a course tag: definition, courses and lessons, materials.
	 */
	public static function tag(\WP_Term $term): string
	{
		$tp = \ForWP\LMS\Content\TagProfile::class;
		$p = $tp::get($term->term_id);
		$items = $tp::items($term);
		if (!$items && !$p) {
			return '';
		}
		$out = '# ' . $tp::title($term) . "\n\n";
		$lead = (string) ($p['definition'] ?? '') !== '' ? (string) $p['definition'] : wp_strip_all_tags((string) $term->description);
		if ($lead !== '') {
			$out .= '> ' . self::text($lead) . "\n\n";
		}
		if ((string) ($p['hero'] ?? '') !== '') {
			$out .= self::text((string) $p['hero']) . "\n\n";
		}
		$out .= "## Courses and lessons\n\n";
		foreach ($items as $group) {
			$out .= '- [' . self::text(get_the_title($group['course'])) . '](' . get_permalink($group['course']) . ')';
			$out .= $group['course']->post_excerpt !== '' ? ': ' . self::text((string) $group['course']->post_excerpt) : '';
			$out .= "\n";
			foreach ($group['lessons'] as $lesson) {
				$out .= '  - [' . self::text(get_the_title($lesson)) . '](' . get_permalink($lesson) . ")\n";
			}
		}
		$materials = $tp::materials($term);
		if ($materials) {
			$out .= "\n## Optional\n\n";
			foreach ($materials as $posts) {
				foreach ($posts as $post) {
					$out .= '- [' . self::text(get_the_title($post)) . '](' . get_permalink($post) . ")\n";
				}
			}
		}
		return $out;
	}

	private static function text(string $value): string
	{
		return trim((string) preg_replace('/\s+/', ' ', html_entity_decode(wp_strip_all_tags($value), ENT_QUOTES, 'UTF-8')));
	}
}
