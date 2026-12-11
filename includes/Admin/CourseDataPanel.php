<?php
/**
 * "LMS4WP · Course Data" panel on the course edit screen: read-only.
 *
 * Everything here comes from the course Markdown (front-matter) — edit it in Git and re-import.
 * Shows the data, JSON-LD and llms.txt state with a preview, and a pre-screening check:
 * static checks always, HTTP status of every page on demand (?lms4wp_prescreen=1).
 *
 * @package ForWP\LMS\Admin
 */

namespace ForWP\LMS\Admin;

use ForWP\LMS\Content\CourseData;
use ForWP\LMS\Content\CourseRelations;
use ForWP\LMS\Content\CourseStructure;
use ForWP\LMS\Frontend\CourseLlms;
use ForWP\LMS\Frontend\CourseSchema;
use ForWP\LMS\PostTypes\Course;

final class CourseDataPanel
{
	public static function init(): void
	{
		add_action('add_meta_boxes_' . Course::POST_TYPE, static function (): void {
			add_meta_box('lms4wp_course_data', __('LMS4WP · Course Data', 'lms4wp'), [self::class, 'render'], Course::POST_TYPE, 'normal', 'high');
			add_meta_box('lms4wp_course_author', __('Course author', 'lms4wp'), [self::class, 'renderAuthor'], Course::POST_TYPE, 'side', 'high');
		});
	}

	/**
	 * Sidebar: who the course page and its JSON-LD name as author (front-matter "author").
	 */
	public static function renderAuthor(\WP_Post $post): void
	{
		$author = CourseData::get($post->ID)['author'];
		if (!$author instanceof \WP_User) {
			echo '<p>' . esc_html__('No author. Set front-matter "author" (user login) in course-structure.md and re-import.', 'lms4wp') . '</p>';
			return;
		}
		$profile = \ForWP\LMS\Content\AuthorProfile::get($author->ID);
		$photo = $profile['image'] !== '' ? $profile['image'] : (string) get_avatar_url($author->ID, ['size' => 96]);
		printf(
			'<div style="display:flex;gap:10px;align-items:center"><img src="%1$s" alt="" width="48" height="48" style="border-radius:50%%;object-fit:cover"><div><strong><a href="%2$s" target="_blank" rel="noopener">%3$s</a></strong><br><span class="description">%4$s</span></div></div>',
			esc_url($photo),
			esc_url(get_author_posts_url($author->ID)),
			esc_html($profile['name'] !== '' ? $profile['name'] : $author->display_name),
			esc_html($profile['job_title'] !== '' ? $profile['job_title'] : $author->user_login)
		);
		echo '<p class="description" style="margin-top:10px">' . esc_html__('Shown on the course page (byline) and in the Course JSON-LD as author. Source: front-matter "author" — change in Git and re-import; the profile comes from LMS4WP/authors/<login>.md.', 'lms4wp') . '</p>';
		printf(
			'<p><a href="%s">%s</a></p>',
			esc_url(get_edit_user_link($author->ID)),
			esc_html__('Edit user', 'lms4wp')
		);
	}

	public static function render(\WP_Post $post): void
	{
		$data = CourseData::get($post->ID);
		$schema = $post->post_status === 'publish' ? CourseSchema::build($post) : null;
		$llms = CourseLlms::course($post);

		$row = static function (string $label, string $value): string {
			return '<tr><th scope="row" style="width:180px">' . esc_html($label) . '</th><td>' . ($value !== '' ? $value : '&mdash;') . '</td></tr>';
		};
		$list = static fn (array $items): string => esc_html(implode(', ', $items));

		echo '<p class="description">' . esc_html__('Read-only. Source: course-structure.md front-matter — change it in Git and re-import.', 'lms4wp') . '</p>';
		echo '<table class="form-table" role="presentation"><tbody>';
		echo $row(__('Author', 'lms4wp'), $data['author'] ? esc_html($data['author']->display_name . ' (' . $data['author']->user_login . ')') : ''); // phpcs:ignore WordPress.Security.EscapeOutput
		echo $row(__('Audience', 'lms4wp'), $list($data['audience'])); // phpcs:ignore WordPress.Security.EscapeOutput
		echo $row(__('Skills', 'lms4wp'), $list($data['skills'])); // phpcs:ignore WordPress.Security.EscapeOutput
		echo $row(__('Requirements', 'lms4wp'), $list($data['requirements'])); // phpcs:ignore WordPress.Security.EscapeOutput
		echo $row(__('Language · duration', 'lms4wp'), esc_html($data['language'] . ' · ' . ($data['duration'] !== '' ? $data['duration'] : sprintf('— (reading time %d min; set "duration")', $data['minutes'])) . ' · ' . ($data['free'] ? 'free' : 'paid'))); // phpcs:ignore WordPress.Security.EscapeOutput
		echo $row(__('Learning paths', 'lms4wp'), $list(CourseRelations::paths($post->ID))); // phpcs:ignore WordPress.Security.EscapeOutput
		echo $row(__('Related courses', 'lms4wp'), $list(wp_list_pluck(CourseRelations::suggestions($post->ID, 5), 'post_title'))); // phpcs:ignore WordPress.Security.EscapeOutput
		echo $row('JSON-LD', $data['schema'] ? esc_html__('on', 'lms4wp') : esc_html__('off (schema: false)', 'lms4wp')); // phpcs:ignore WordPress.Security.EscapeOutput
		echo $row('llms.txt', $data['llms']
			? '<a href="' . esc_url(CourseLlms::url($post->ID)) . '" target="_blank" rel="noopener">' . esc_html(CourseLlms::url($post->ID)) . '</a>'
			: esc_html__('off (llms: false)', 'lms4wp')); // phpcs:ignore WordPress.Security.EscapeOutput
		echo '</tbody></table>';

		echo '<h3>' . esc_html__('Pre-screening', 'lms4wp') . '</h3>';
		$http = isset($_GET['lms4wp_prescreen']); // phpcs:ignore WordPress.Security.NonceVerification -- read-only check.
		echo '<table class="widefat striped"><tbody>';
		foreach (self::checks($post, $data, $schema, $llms, $http) as [$level, $text]) {
			$color = ['ok' => '#1e8e5a', 'warning' => '#b26200', 'error' => '#d63638'][$level];
			echo '<tr><td style="width:90px;color:' . esc_attr($color) . ';font-weight:600">' . esc_html($level) . '</td><td>' . esc_html($text) . '</td></tr>';
		}
		echo '</tbody></table>';
		if (!$http) {
			echo '<p><a class="button" href="' . esc_url(add_query_arg('lms4wp_prescreen', '1', get_edit_post_link($post->ID, 'raw'))) . '">'
				. esc_html__('Check pages over HTTP', 'lms4wp') . '</a></p>';
		}

		if ($schema !== null) {
			echo '<details><summary><strong>' . esc_html__('JSON-LD preview', 'lms4wp') . '</strong></summary><pre style="max-height:360px;overflow:auto;background:#f6f7f7;padding:10px">'
				. esc_html((string) wp_json_encode($schema, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) . '</pre></details>';
		}
		if ($llms !== '') {
			echo '<details><summary><strong>' . esc_html__('llms.txt preview', 'lms4wp') . '</strong></summary><pre style="max-height:360px;overflow:auto;background:#f6f7f7;padding:10px;white-space:pre-wrap">'
				. esc_html($llms) . '</pre></details>';
		}
	}

	/**
	 * @param array<string, mixed>|null $schema
	 * @return array<int, array{0: string, 1: string}>
	 */
	private static function checks(\WP_Post $post, array $data, ?array $schema, string $llms, bool $http): array
	{
		$out = [];
		$add = static function (string $level, string $text) use (&$out): void {
			$out[] = [$level, $text];
		};

		// Course data.
		if ($post->post_status !== 'publish') {
			$add('warning', 'Course is not published: JSON-LD and llms.txt are not served.');
		}
		$data['author'] ? $add('ok', 'Author: ' . $data['author']->display_name) : $add('error', 'No author (front-matter "author").');
		$data['audience'] ? $add('ok', 'Audience: ' . implode(', ', $data['audience'])) : $add('warning', 'No audience (Developers · Clients · Site Owners · Vibe Coders).');
		$data['skills'] ? $add('ok', count($data['skills']) . ' skills') : $add('warning', 'No skills (front-matter "skills").');
		trim((string) $post->post_excerpt) !== '' ? $add('ok', 'Excerpt set') : $add('error', 'No excerpt: JSON-LD description falls back to content.');
		has_post_thumbnail($post) ? $add('ok', 'Cover image set') : $add('warning', 'No cover image.');
		$data['duration'] !== '' ? $add('ok', 'Duration: ' . $data['duration']) : $add('warning', 'No duration (front-matter "duration", e.g. "8h").');

		// JSON-LD.
		if (!$data['schema']) {
			$add('warning', 'JSON-LD is off (schema: false).');
		} elseif ($schema !== null) {
			$json = wp_json_encode($schema);
			$missing = array_diff(['name', 'description', 'provider'], array_keys(array_filter($schema)));
			if ($json === false) {
				$add('error', 'JSON-LD does not encode.');
			} elseif ($missing) {
				$add('error', 'JSON-LD misses: ' . implode(', ', $missing));
			} else {
				$add('ok', sprintf('JSON-LD valid: %d modules, %s', count($schema['hasPart'] ?? []), isset($schema['author']) ? 'author' : 'no author'));
			}
			// Module and lesson nodes and their links (same check as "wp lms4wp course schema").
			foreach (\ForWP\LMS\Frontend\SchemaCheck::course($post) as [$level, $text]) {
				if (strpos($text, 'Course: no ') === 0) {
					continue; // Course fields are checked above.
				}
				$add($level, $text);
			}
		}

		// llms.txt.
		if (!$data['llms']) {
			$add('warning', 'llms.txt is off (llms: false).');
		} elseif ($llms !== '') {
			$add('ok', 'llms.txt: ' . count(explode("\n", $llms)) . ' lines');
		}

		// SEO: focus keywords, duplicates, noindex, module status.
		$focus = [];
		$fk = static fn (int $id): string => strtolower(trim((string) get_post_meta($id, '_yoast_wpseo_focuskw', true)));
		$noindex = static fn (int $id): bool => (string) get_post_meta($id, '_yoast_wpseo_meta-robots-noindex', true) === '1';
		$pages = [$post->ID => 'Course'];
		foreach (CourseStructure::modules($post->ID) as $module) {
			if ($module['id'] > 0) {
				$pages[$module['id']] = 'Module ' . $module['number'];
				if (get_post_status($module['id']) !== 'publish') {
					$add('warning', 'Module ' . $module['number'] . ' is not published.');
				}
			}
			foreach ($module['lessons'] as $lesson) {
				$pages[$lesson->ID] = 'Lesson ' . get_the_title($lesson);
			}
		}
		$no_fk = [];
		foreach ($pages as $id => $label) {
			$keyword = $fk($id);
			if ($keyword === '') {
				$no_fk[] = $label;
			} else {
				$focus[$keyword][] = $label;
			}
			if ($noindex($id)) {
				$add('error', $label . ': noindex');
			}
		}
		$no_fk ? $add('warning', 'No focus keyword: ' . implode(', ', $no_fk)) : $add('ok', 'Focus keyword on every page (' . count($pages) . ')');
		foreach ($focus as $keyword => $labels) {
			if (count($labels) > 1) {
				$add('error', 'Same focus keyword "' . $keyword . '": ' . implode(', ', $labels));
			}
		}
		$no_kw = array_filter(array_keys($pages), static fn (int $id): bool => trim((string) get_post_meta($id, '_forwp_seo_focus_keyphrases', true)) === '');
		$no_kw ? $add('warning', count($no_kw) . ' pages without keywords') : $add('ok', 'Keywords on every page');

		// HTTP: every page answers 200 (on demand).
		if ($http) {
			$urls = array_map(static fn (int $id): string => (string) get_permalink($id), array_keys($pages));
			if ($data['llms'] && $post->post_status === 'publish') {
				$urls[] = CourseLlms::url($post->ID);
			}
			$bad = 0;
			foreach ($urls as $url) {
				$response = wp_remote_head($url, ['timeout' => 8, 'redirection' => 0, 'sslverify' => apply_filters('https_local_ssl_verify', false)]);
				$code = is_wp_error($response) ? 0 : (int) wp_remote_retrieve_response_code($response);
				if ($code !== 200) {
					$bad++;
					$add('error', 'HTTP ' . ($code ?: 'error') . ': ' . $url);
				}
			}
			if ($bad === 0) {
				$add('ok', 'HTTP 200 on all ' . count($urls) . ' URLs');
			}
		}

		return $out;
	}
}
