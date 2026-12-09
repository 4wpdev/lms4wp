<?php
/**
 * Course path spec: the text of a ```course-path fence in course-structure.md.
 *
 *     from: wp_posts · classic checkout hooks · jQuery
 *     to: HPOS · block checkout · Store API
 *
 *     stage: Inside WooCommerce | Code that survives HPOS
 *     - module-1-wc-system | tables, CRUD, HPOS | Code that survives HPOS
 *     - module-2-hooks-extensions | priorities, templates
 *
 * Module line: key | keywords (comma-separated) | outcome (one short line, optional).
 *
 * Optional "from_label" / "to_label" override "Today" / "After the course".
 * The author decides stages, order and keywords; titles, links, posters and colours come from the site.
 *
 * @package ForWP\LMS\Content
 */

namespace ForWP\LMS\Content;

// Prevent direct access
if (!defined('ABSPATH')) {
	exit;
}

final class CoursePath
{
	/**
	 * @return array{from: string, to: string, from_label: string, to_label: string, stages: array<int, array{title: string, note: string, modules: array<int, array{key: string, tags: string[], outcome: string}>}>}
	 */
	public static function parse(string $spec): array
	{
		$out = ['from' => '', 'to' => '', 'from_label' => '', 'to_label' => '', 'stages' => []];
		$stage = -1;
		foreach (preg_split('/\R/', $spec) ?: [] as $line) {
			$line = trim($line);
			if ($line === '' || str_starts_with($line, '#')) {
				continue;
			}
			if (preg_match('/^[-*]\s+(.+)$/', $line, $m)) {
				if ($stage < 0) {
					$out['stages'][] = ['title' => '', 'note' => '', 'modules' => []];
					$stage = 0;
				}
				[$key, $tags, $outcome] = array_pad(array_map('trim', explode('|', $m[1], 3)), 3, '');
				$out['stages'][$stage]['modules'][] = [
					'key'     => sanitize_title($key),
					'tags'    => array_values(array_filter(array_map('trim', explode(',', $tags)), 'strlen')),
					'outcome' => $outcome,
				];
				continue;
			}
			if (!preg_match('/^(from|to|from_label|to_label|stage)\s*:\s*(.*)$/i', $line, $m)) {
				continue;
			}
			$name = strtolower($m[1]);
			if ($name === 'stage') {
				[$title, $note] = array_pad(array_map('trim', explode('|', $m[2], 2)), 2, '');
				$out['stages'][] = ['title' => $title, 'note' => $note, 'modules' => []];
				$stage = count($out['stages']) - 1;
				continue;
			}
			$out[$name] = trim($m[2]);
		}
		return $out;
	}

	/**
	 * Spec of the first lms4wp/course-path block in a post ('' when there is none).
	 */
	public static function specOf(\WP_Post $post): string
	{
		if (!has_block('lms4wp/course-path', $post)) {
			return '';
		}
		$find = static function (array $blocks) use (&$find): string {
			foreach ($blocks as $block) {
				if (($block['blockName'] ?? '') === 'lms4wp/course-path') {
					return (string) ($block['attrs']['spec'] ?? '');
				}
				$inner = $find($block['innerBlocks'] ?? []);
				if ($inner !== '') {
					return $inner;
				}
			}
			return '';
		};
		return $find(parse_blocks((string) $post->post_content));
	}

	/**
	 * Module keys of all ```course-path fences in a Markdown body.
	 *
	 * @return string[]
	 */
	public static function keysIn(string $markdown): array
	{
		$keys = [];
		if (preg_match_all('/^\s*```\s*course-path\s*$(.*?)^\s*```\s*$/msi', $markdown, $fences)) {
			foreach ($fences[1] as $spec) {
				foreach (self::parse($spec)['stages'] as $stage) {
					foreach ($stage['modules'] as $module) {
						$keys[] = $module['key'];
					}
				}
			}
		}
		return array_values(array_unique($keys));
	}
}
