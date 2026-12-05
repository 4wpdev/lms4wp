<?php
/**
 * Course relations from course front-matter: learning paths, prerequisites, related courses.
 *
 * Front-matter (course-structure.md):
 *   paths: ["Middle WordPress developer", "E-commerce developer"]  — path titles
 *   prerequisites: ["git-for-wordpress-developers"]               — course slugs
 *   related: ["php-for-wordpress-developers"]                     — course slugs
 *
 *   color: ["#d9381e", "#8f2410"]                                 — course accent (start, end)
 *   token: "$ git"                                                — short code token of the course tile
 *   stack: ["git", "github-actions"]                              — language / stack / methodology slugs
 *   repo: "https://github.com/4wpdev"                             — code of the course
 *
 * Stored as post meta (one value per line) so the importer keeps them in the MD source of truth.
 *
 * @package ForWP\LMS\Content
 */

namespace ForWP\LMS\Content;

use ForWP\LMS\Import\FrontMatter;
use ForWP\LMS\PostTypes\Course;

class CourseRelations
{
	const META_PATHS         = '_lms4wp_paths';
	const META_PREREQUISITES = '_lms4wp_prerequisites';
	const META_RELATED       = '_lms4wp_related';
	const META_COLOR         = '_lms4wp_color';
	const META_TOKEN         = '_lms4wp_token';
	const META_STACK         = '_lms4wp_stack';
	const META_REPO          = '_lms4wp_repo';

	private const KEYS = [
		'paths'         => self::META_PATHS,
		'prerequisites' => self::META_PREREQUISITES,
		'related'       => self::META_RELATED,
		'color'         => self::META_COLOR,
		'token'         => self::META_TOKEN,
		'stack'         => self::META_STACK,
		'repo'          => self::META_REPO,
	];

	/**
	 * Post meta from front-matter. Only keys present in the file are written.
	 *
	 * @param array<string, string> $meta Front-matter.
	 * @return array<string, string>
	 */
	public static function metaFrom(array $meta): array
	{
		$out = [];
		foreach (self::KEYS as $key => $meta_key) {
			if (!array_key_exists($key, $meta)) {
				continue;
			}
			$items = array_map('sanitize_text_field', FrontMatter::listValue((string) $meta[$key]));
			$out[$meta_key] = implode("\n", array_filter($items, 'strlen'));
		}
		return $out;
	}

	/**
	 * Course accent: [start, end] hex colours, [] when not set.
	 *
	 * @return string[]
	 */
	public static function colors(int $course_id): array
	{
		$colors = array_values(array_filter(array_map('sanitize_hex_color', self::lines($course_id, self::META_COLOR))));
		if (!$colors) {
			return [];
		}
		return [$colors[0], $colors[1] ?? $colors[0]];
	}

	public static function token(int $course_id): string
	{
		return trim((string) get_post_meta($course_id, self::META_TOKEN, true));
	}

	/**
	 * @return string[] Stack slugs (post_tag slugs; a page with the same slug is its landing).
	 */
	public static function stack(int $course_id): array
	{
		return array_map('sanitize_title', self::lines($course_id, self::META_STACK));
	}

	public static function repo(int $course_id): string
	{
		return esc_url_raw(trim((string) get_post_meta($course_id, self::META_REPO, true)));
	}

	/**
	 * Course of the current LMS page (course, module or lesson), 0 elsewhere.
	 */
	public static function currentCourseId(): int
	{
		if (!is_singular()) {
			return 0;
		}
		$post = get_queried_object();
		if (!$post instanceof \WP_Post) {
			return 0;
		}
		switch ($post->post_type) {
			case Course::POST_TYPE:
				return $post->ID;
			case 'lms_module':
				return (int) $post->post_parent;
			case 'lms_lesson':
				return (int) get_post_meta($post->ID, '_lms4wp_course_id', true);
		}
		return 0;
	}

	/**
	 * Course accent as CSS variables on LMS pages: buttons and accents follow the course tile.
	 */
	public static function printAccent(): void
	{
		$course_id = self::currentCourseId();
		$colors = $course_id > 0 ? self::colors($course_id) : [];
		if (!$colors) {
			return;
		}
		$primary = ':is(.lms4wp-course,.lms4wp-lesson) .wp-block-button:not(.is-style-outline)>.wp-block-button__link';
		$outline = ':is(.lms4wp-course,.lms4wp-lesson) .wp-block-button.is-style-outline>.wp-block-button__link:hover';
		printf(
			"<style id=\"lms4wp-course-accent\">body{--lms4wp-accent:%1\$s;--lms4wp-accent-2:%2\$s}"
			. "%3\$s{background:linear-gradient(135deg,%1\$s,%2\$s);border-color:transparent;color:#fff}"
			. "%3\$s:hover{background:%2\$s;color:#fff}"
			. "%4\$s{border-color:%1\$s;color:%1\$s}"
			. ".lms4wp-course-cta{border-left-color:%1\$s}"
			. ".lms4wp-lesson-card__number{color:%1\$s}</style>\n",
			esc_html($colors[0]),
			esc_html($colors[1]),
			$primary,
			$outline
		);
	}

	/**
	 * @return string[] Path titles.
	 */
	public static function paths(int $course_id): array
	{
		return self::lines($course_id, self::META_PATHS);
	}

	/**
	 * @return \WP_Post[] Published prerequisite courses.
	 */
	public static function prerequisites(int $course_id): array
	{
		return self::coursesBySlug(self::lines($course_id, self::META_PREREQUISITES), $course_id);
	}

	/**
	 * Nearest courses for "keep learning": related first, then courses sharing a path.
	 *
	 * @return \WP_Post[]
	 */
	public static function suggestions(int $course_id, int $limit = 3): array
	{
		$out = [];
		foreach (self::coursesBySlug(self::lines($course_id, self::META_RELATED), $course_id) as $post) {
			$out[$post->ID] = $post;
		}

		$paths = array_map('sanitize_title', self::paths($course_id));
		if ($paths && count($out) < $limit) {
			$others = get_posts([
				'post_type'      => Course::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => 50,
				'post__not_in'   => array_merge([$course_id], array_keys($out)),
				'meta_key'       => self::META_PATHS,
				'orderby'        => 'menu_order title',
				'order'          => 'ASC',
			]);
			foreach ($others as $post) {
				if (array_intersect($paths, array_map('sanitize_title', self::paths($post->ID)))) {
					$out[$post->ID] = $post;
				}
			}
		}

		return array_slice(array_values($out), 0, $limit);
	}

	/**
	 * @return string[]
	 */
	private static function lines(int $post_id, string $meta_key): array
	{
		$raw = (string) get_post_meta($post_id, $meta_key, true);
		return array_values(array_filter(array_map('trim', explode("\n", $raw)), 'strlen'));
	}

	/**
	 * @param string[] $slugs
	 * @return \WP_Post[] In the given order, published only, without the course itself.
	 */
	private static function coursesBySlug(array $slugs, int $exclude_id): array
	{
		$out = [];
		foreach ($slugs as $slug) {
			$post = get_page_by_path(sanitize_title($slug), OBJECT, Course::POST_TYPE);
			if ($post instanceof \WP_Post && $post->post_status === 'publish' && $post->ID !== $exclude_id) {
				$out[] = $post;
			}
		}
		return $out;
	}
}
