<?php
/**
 * Course tag (lms_tag) landing data from Markdown (tags/<slug>.md in the content hub) — no admin editing.
 *
 * Front-matter:
 *   slug: "github"                           — lms_tag slug
 *   title: "GitHub"                          — page H1
 *   kicker: "tools · collaboration"          — small line above the H1
 *   definition: "One sentence: what it is."  — answer-ready definition
 *   hero: "Landing text of the concept."
 *   yoast_seo_title / yoast_seo_description / focus_keyword / keywords
 *   post_tags: ["github", "github-actions"]  — articles / videos (post_tag slugs; the tag slug is always included)
 *   pages: ["/tools/git/", "/tools/github-actions/"] — supporting pages
 *   links: ["https://github.com/4wpdev"]     — external links
 *   color: ["#24292f", "#0d1117"]            — hero accent (start, end)
 * Body: wide and deep explanation (Markdown).
 *
 * Plus everything computed from the site: courses and lessons with the tag, interview questions,
 * practice, recommended courses, related tags, thin-page guard.
 *
 * @package ForWP\LMS\Content
 */

namespace ForWP\LMS\Content;

use ForWP\LMS\Blocks\CourseBlocks;
use ForWP\LMS\Import\FrontMatter;
use ForWP\LMS\Import\MarkdownBlocks;
use ForWP\LMS\PostTypes\Course;

final class TagProfile
{
	const TAXONOMY = 'lms_tag';
	const META = '_lms4wp_tag_profile';
	/** Fewer items and no Markdown profile → noindex. */
	const THIN_ITEMS = 3;

	/**
	 * @return int|\WP_Error Term ID.
	 */
	public static function import(string $file)
	{
		if (!is_readable($file)) {
			return new \WP_Error('lms4wp_tag_file', 'File not readable: ' . $file);
		}
		$doc = FrontMatter::parse((string) file_get_contents($file));
		$meta = $doc['meta'];
		$text = static fn (string $key): string => sanitize_text_field(trim((string) ($meta[$key] ?? ''), "\"' "));
		$list = static fn (string $key): array => array_values(array_filter(array_map('sanitize_text_field', FrontMatter::listValue((string) ($meta[$key] ?? ''))), 'strlen'));

		$slug = sanitize_title($text('slug') !== '' ? $text('slug') : basename($file, '.md'));
		$term = get_term_by('slug', $slug, self::TAXONOMY);
		if (!$term instanceof \WP_Term) {
			$created = wp_insert_term($text('title') !== '' ? $text('title') : $slug, self::TAXONOMY, ['slug' => $slug]);
			if (is_wp_error($created)) {
				return $created;
			}
			$term = get_term((int) $created['term_id'], self::TAXONOMY);
		}

		$profile = [
			'title'           => $text('title'),
			'kicker'          => $text('kicker'),
			'definition'      => $text('definition'),
			'hero'            => $text('hero'),
			'seo_title'       => $text('yoast_seo_title'),
			'seo_description' => $text('yoast_seo_description'),
			'focus_keyword'   => $text('focus_keyword'),
			'keywords'        => $list('keywords'),
			'post_tags'       => array_map('sanitize_title', $list('post_tags')),
			'pages'           => $list('pages'),
			'links'           => array_map('esc_url_raw', $list('links')),
			'color'           => array_values(array_filter(array_map('sanitize_hex_color', $list('color')))),
			'body'            => wp_kses_post(do_blocks(MarkdownBlocks::convert((string) $doc['body']))),
			'words'           => str_word_count(wp_strip_all_tags((string) $doc['body'])),
		];
		update_term_meta($term->term_id, self::META, $profile);
		if ($profile['definition'] !== '') {
			wp_update_term($term->term_id, self::TAXONOMY, ['description' => $profile['definition']]);
		}
		return (int) $term->term_id;
	}

	/**
	 * @return array<string, mixed> Empty when the tag has no Markdown profile.
	 */
	public static function get(int $term_id): array
	{
		$profile = get_term_meta($term_id, self::META, true);
		return is_array($profile) ? $profile : [];
	}

	public static function title(\WP_Term $term): string
	{
		$p = self::get($term->term_id);
		return (string) ($p['title'] ?? '') !== '' ? (string) $p['title'] : $term->name;
	}

	/**
	 * Courses (tagged, or with tagged lessons) and tagged lessons grouped by course.
	 *
	 * @return array<int, array{course: \WP_Post, lessons: \WP_Post[]}>
	 */
	public static function items(\WP_Term $term): array
	{
		static $cache = [];
		if (isset($cache[$term->term_id])) {
			return $cache[$term->term_id];
		}
		$posts = get_posts([
			'post_type'      => [Course::POST_TYPE, 'lms_lesson'],
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'tax_query'      => [['taxonomy' => self::TAXONOMY, 'field' => 'term_id', 'terms' => $term->term_id]],
			'orderby'        => 'menu_order title',
			'order'          => 'ASC',
		]);
		$out = [];
		foreach ($posts as $post) {
			$course_id = $post->post_type === Course::POST_TYPE ? $post->ID : (int) get_post_meta($post->ID, '_lms4wp_course_id', true);
			$course = $course_id > 0 ? get_post($course_id) : null;
			if (!$course instanceof \WP_Post || $course->post_status !== 'publish') {
				continue;
			}
			$out[$course_id] ??= ['course' => $course, 'lessons' => []];
			if ($post->post_type === 'lms_lesson') {
				$out[$course_id]['lessons'][] = $post;
			}
		}
		// Lessons in course order.
		foreach ($out as $course_id => &$group) {
			$order = [];
			foreach (CourseStructure::modules($course_id) as $module) {
				foreach ($module['lessons'] as $lesson) {
					$order[$lesson->ID] = count($order);
				}
			}
			usort($group['lessons'], static fn ($a, $b) => ($order[$a->ID] ?? 999) <=> ($order[$b->ID] ?? 999));
		}
		unset($group);
		return $cache[$term->term_id] = $out;
	}

	/**
	 * @return \WP_Post[]
	 */
	public static function lessons(\WP_Term $term): array
	{
		$out = [];
		foreach (self::items($term) as $group) {
			$out = array_merge($out, $group['lessons']);
		}
		return $out;
	}

	public static function count(\WP_Term $term): int
	{
		return count(self::items($term)) + count(self::lessons($term));
	}

	public static function isThin(\WP_Term $term): bool
	{
		return !self::get($term->term_id) && self::count($term) < self::THIN_ITEMS;
	}

	/**
	 * Interview questions (forwp/faq accordion items) of the tagged lessons.
	 *
	 * @return array<int, array{question: string, answer: string, lesson: \WP_Post}>
	 */
	public static function questions(\WP_Term $term, int $limit = 8): array
	{
		$out = [];
		foreach (self::lessons($term) as $lesson) {
			if (!preg_match_all('#<!-- wp:forwp/faq\b.*?<!-- /wp:forwp/faq -->#s', (string) $lesson->post_content, $faqs)) {
				continue;
			}
			foreach ($faqs[0] as $faq) {
				preg_match_all('#toggle-title">(.*?)</span>.*?wp-block-accordion-panel[^>]*>(.*?)</div>\s*<!-- /wp:accordion-panel#s', $faq, $items, PREG_SET_ORDER);
				foreach ($items as $item) {
					$out[] = [
						'question' => trim(html_entity_decode(wp_strip_all_tags($item[1]), ENT_QUOTES, 'UTF-8')),
						'answer'   => trim(preg_replace('/\s+/', ' ', html_entity_decode(wp_strip_all_tags($item[2]), ENT_QUOTES, 'UTF-8')) ?? ''),
						'lesson'   => $lesson,
					];
					if (count($out) >= $limit) {
						return $out;
					}
				}
			}
		}
		return $out;
	}

	/**
	 * Tagged lessons with practice (terminal / IDE …).
	 *
	 * @return array<int, array{lesson: \WP_Post, tools: string[]}>
	 */
	public static function practice(\WP_Term $term): array
	{
		$out = [];
		foreach (self::lessons($term) as $lesson) {
			$tools = CourseBlocks::lessonTools($lesson->ID);
			if ($tools) {
				$out[] = ['lesson' => $lesson, 'tools' => $tools];
			}
		}
		return $out;
	}

	/**
	 * Courses to take next: related / same path of the courses that have the tag, without those.
	 *
	 * @return \WP_Post[]
	 */
	public static function recommended(\WP_Term $term, int $limit = 3): array
	{
		$have = array_keys(self::items($term));
		$out = [];
		foreach ($have as $course_id) {
			foreach (CourseRelations::suggestions($course_id, 6) as $course) {
				if (!in_array($course->ID, $have, true)) {
					$out[$course->ID] = $course;
				}
			}
		}
		return array_slice(array_values($out), 0, $limit);
	}

	/**
	 * Articles and videos with the same post_tag slugs.
	 *
	 * @return array<string, \WP_Post[]> post type => posts
	 */
	public static function materials(\WP_Term $term, int $per_type = 6): array
	{
		$profile = self::get($term->term_id);
		$slugs = array_values(array_unique(array_merge([$term->slug], (array) ($profile['post_tags'] ?? []))));
		$ids = [];
		foreach ($slugs as $slug) {
			$tag = get_term_by('slug', $slug, 'post_tag');
			if ($tag instanceof \WP_Term) {
				$ids[] = (int) $tag->term_id;
			}
		}
		if (!$ids) {
			return [];
		}
		$out = [];
		foreach (['post', 'video'] as $type) {
			if (!post_type_exists($type)) {
				continue;
			}
			$posts = get_posts(['post_type' => $type, 'post_status' => 'publish', 'posts_per_page' => $per_type, 'tag__in' => $ids]);
			if ($posts) {
				$out[$type] = $posts;
			}
		}
		return $out;
	}

	/**
	 * Supporting pages from "pages" (paths or URLs on this site).
	 *
	 * @return array<int, array{title: string, url: string}>
	 */
	public static function pages(\WP_Term $term): array
	{
		$out = [];
		foreach ((array) (self::get($term->term_id)['pages'] ?? []) as $path) {
			$url = str_starts_with($path, 'http') ? $path : home_url('/' . ltrim($path, '/'));
			$id = url_to_postid($url);
			if ($id > 0 && get_post_status($id) === 'publish') {
				$out[] = ['title' => get_the_title($id), 'url' => (string) get_permalink($id)];
			}
		}
		return $out;
	}

	/**
	 * Other course tags used together with this one (on the same courses and lessons).
	 *
	 * @return \WP_Term[]
	 */
	public static function related(\WP_Term $term, int $limit = 10): array
	{
		$counts = [];
		foreach (self::items($term) as $group) {
			foreach (array_merge([$group['course']], $group['lessons']) as $post) {
				$terms = get_the_terms($post, self::TAXONOMY);
				foreach (is_array($terms) ? $terms : [] as $other) {
					if ($other->term_id !== $term->term_id) {
						$counts[$other->term_id] = ($counts[$other->term_id] ?? 0) + 1;
					}
				}
			}
		}
		arsort($counts);
		$out = [];
		foreach (array_slice(array_keys($counts), 0, $limit) as $id) {
			$other = get_term($id, self::TAXONOMY);
			if ($other instanceof \WP_Term) {
				$out[] = $other;
			}
		}
		return $out;
	}
}
