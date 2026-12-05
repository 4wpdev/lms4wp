<?php
/**
 * Course tag landing (template "taxonomy-lms_tag", data from tags/<slug>.md + the site):
 *
 * - lms4wp/tag-hero        — kicker, H1, definition, landing text, supporting pages and links
 * - lms4wp/tag-body        — wide and deep explanation (Markdown body)
 * - lms4wp/tag-courses     — courses and their lessons with the tag
 * - lms4wp/tag-interview   — interview questions from those lessons
 * - lms4wp/tag-practice    — lessons with practice (terminal / IDE)
 * - lms4wp/tag-recommended — courses to take next
 * - lms4wp/tag-materials   — articles and videos with the same post_tag
 * - lms4wp/tag-related     — tags used together with this one
 *
 * SEO: title / description from Markdown, noindex for thin tags; JSON-LD CollectionPage + DefinedTerm
 * + ItemList, FAQPage from the interview questions.
 *
 * @package ForWP\LMS\Blocks
 */

namespace ForWP\LMS\Blocks;

use ForWP\LMS\Content\CourseStructure;
use ForWP\LMS\Content\TagProfile;
use ForWP\LMS\Frontend\Icons;

final class TagBlocks
{
	public static function init(): void
	{
		add_action('init', [self::class, 'register'], 21);
		add_action('wp_head', [self::class, 'printHead'], 30);
		add_filter('wpseo_title', [self::class, 'filterTitle'], 20);
		add_filter('wpseo_opengraph_title', [self::class, 'filterTitle'], 20);
		add_filter('wpseo_metadesc', [self::class, 'filterDescription'], 20);
		add_filter('wpseo_opengraph_desc', [self::class, 'filterDescription'], 20);
		add_filter('wpseo_robots', [self::class, 'filterRobots'], 20);
		add_filter('pre_get_document_title', [self::class, 'documentTitle'], 20);
		add_filter('wp_robots', [self::class, 'coreRobots']);
		add_action('lms_tag_edit_form', [self::class, 'adminPanel']);
	}

	public static function register(): void
	{
		$blocks = ['tag-hero', 'tag-body', 'tag-courses', 'tag-interview', 'tag-practice', 'tag-recommended', 'tag-materials', 'tag-related'];
		foreach ($blocks as $name) {
			$method = 'render' . str_replace(' ', '', ucwords(str_replace('-', ' ', substr($name, 4))));
			register_block_type('lms4wp/' . $name, [
				'api_version'     => 3,
				'title'           => 'Course Tag: ' . ucfirst(substr($name, 4)),
				'category'        => 'widgets',
				'icon'            => 'tag',
				'attributes'      => [],
				'supports'        => ['html' => false, 'align' => ['wide', 'full']],
				'style_handles'   => [CourseBlocks::STYLE],
				'render_callback' => [self::class, $method],
			]);
		}
	}

	private static function term(): ?\WP_Term
	{
		$term = get_queried_object();
		return $term instanceof \WP_Term && $term->taxonomy === TagProfile::TAXONOMY ? $term : null;
	}

	private static function section(string $class, string $heading, string $html, string $count = ''): string
	{
		if ($html === '') {
			return '';
		}
		return sprintf(
			'<section %s><h2 class="lms4wp-tag-section__heading">%s%s</h2>%s</section>',
			get_block_wrapper_attributes(['class' => 'lms4wp-tag-section ' . $class]),
			esc_html($heading),
			$count !== '' ? ' <span class="lms4wp-tag-section__count">' . esc_html($count) . '</span>' : '',
			$html
		);
	}

	// ----------------------------------------------------------------------- blocks

	public static function renderHero(): string
	{
		$term = self::term();
		if ($term === null) {
			return '';
		}
		$p = TagProfile::get($term->term_id);
		$courses = count(TagProfile::items($term));
		$lessons = count(TagProfile::lessons($term));

		$chips = '';
		foreach (TagProfile::pages($term) as $page) {
			$chips .= '<a class="lms4wp-tag-hero__chip" href="' . esc_url($page['url']) . '">' . Icons::svg('layers', 14) . '<span>' . esc_html($page['title']) . '</span></a>';
		}
		foreach ((array) ($p['links'] ?? []) as $url) {
			$host = preg_replace('/^www\./', '', (string) wp_parse_url($url, PHP_URL_HOST));
			$chips .= '<a class="lms4wp-tag-hero__chip" href="' . esc_url($url) . '" target="_blank" rel="noopener">' . Icons::svg('arrow-right', 14) . '<span>' . esc_html($host . (string) wp_parse_url($url, PHP_URL_PATH)) . '</span></a>';
		}

		$style = '';
		if (!empty($p['color'])) {
			$style = '--lms4wp-tag-1:' . $p['color'][0] . ';--lms4wp-tag-2:' . ($p['color'][1] ?? $p['color'][0]);
		}
		$stats = sprintf(
			/* translators: 1: courses, 2: lessons */
			__('%1$d courses · %2$d lessons', 'lms4wp'),
			$courses,
			$lessons
		);

		$html = '<div class="lms4wp-tag-hero__inner">'
			. '<p class="lms4wp-tag-hero__kicker">// ' . esc_html((string) ($p['kicker'] ?? '') !== '' ? (string) $p['kicker'] : __('course tag', 'lms4wp')) . '</p>'
			. '<h1 class="lms4wp-tag-hero__title">' . esc_html(TagProfile::title($term)) . '</h1>'
			. ((string) ($p['definition'] ?? '') !== '' ? '<p class="lms4wp-tag-hero__definition">' . esc_html((string) $p['definition']) . '</p>' : '')
			. ((string) ($p['hero'] ?? '') !== '' ? '<p class="lms4wp-tag-hero__lead">' . esc_html((string) $p['hero']) . '</p>' : '')
			. '<p class="lms4wp-tag-hero__stats">' . Icons::svg('book-open', 16) . '<span>' . esc_html($stats) . '</span></p>'
			. ($chips !== '' ? '<div class="lms4wp-tag-hero__chips">' . $chips . '</div>' : '')
			. '</div>';

		return sprintf('<section %s%s>%s</section>', get_block_wrapper_attributes(['class' => 'lms4wp-tag-hero']), $style !== '' ? ' style="' . esc_attr($style) . '"' : '', $html);
	}

	public static function renderBody(): string
	{
		$term = self::term();
		$body = $term ? (string) (TagProfile::get($term->term_id)['body'] ?? '') : '';
		if ($body === '') {
			return '';
		}
		return sprintf('<article %s>%s</article>', get_block_wrapper_attributes(['class' => 'lms4wp-tag-body']), wp_kses_post($body));
	}

	public static function renderCourses(): string
	{
		$term = self::term();
		if ($term === null) {
			return '';
		}
		$html = '';
		foreach (TagProfile::items($term) as $course_id => $group) {
			$course = $group['course'];
			$image = get_the_post_thumbnail($course, 'medium', ['class' => 'lms4wp-tag-course__image', 'loading' => 'lazy', 'alt' => '']);
			$lessons = '';
			foreach ($group['lessons'] as $lesson) {
				$lessons .= '<li><a href="' . esc_url((string) get_permalink($lesson)) . '">' . esc_html(get_the_title($lesson)) . '</a>'
					. self::toolIcons(CourseBlocks::lessonTools($lesson->ID)) . '</li>';
			}
			$html .= '<div class="lms4wp-tag-course">'
				. '<a class="lms4wp-tag-course__head" href="' . esc_url((string) get_permalink($course)) . '">'
				. ($image !== '' ? $image : '')
				. '<span class="lms4wp-tag-course__text"><span class="lms4wp-tag-course__title">' . esc_html(get_the_title($course)) . '</span>'
				. '<span class="lms4wp-tag-course__desc">' . esc_html(wp_trim_words(wp_strip_all_tags((string) $course->post_excerpt), 24)) . '</span>'
				. '<span class="lms4wp-tag-course__facts">' . Icons::svg('layers', 14) . esc_html(sprintf(
					/* translators: %d: number of modules */
					_n('%d module', '%d modules', count(CourseStructure::modules($course_id)), 'lms4wp'),
					count(CourseStructure::modules($course_id))
				)) . '</span></span></a>'
				. ($lessons !== '' ? '<ol class="lms4wp-tag-course__lessons">' . $lessons . '</ol>' : '')
				. '</div>';
		}
		return self::section('lms4wp-tag-courses', __('Courses and lessons', 'lms4wp'), $html);
	}

	private static function toolIcons(array $tools): string
	{
		$icons = ['terminal' => 'terminal', 'ide' => 'code'];
		$html = '';
		foreach ($tools as $tool) {
			if (isset($icons[$tool])) {
				$html .= '<span class="lms4wp-tool is-' . esc_attr($tool) . '" title="' . esc_attr(ucfirst($tool) . ' practice') . '">' . Icons::svg($icons[$tool], 14) . '</span>';
			}
		}
		return $html !== '' ? ' <span class="lms4wp-tools">' . $html . '</span>' : '';
	}

	public static function renderInterview(): string
	{
		$term = self::term();
		$questions = $term ? TagProfile::questions($term) : [];
		$html = '';
		foreach ($questions as $q) {
			$html .= '<details class="lms4wp-tag-question"><summary>' . esc_html($q['question']) . '</summary>'
				. '<p>' . esc_html($q['answer']) . '</p>'
				. '<p class="lms4wp-tag-question__source"><a href="' . esc_url((string) get_permalink($q['lesson'])) . '">' . esc_html(get_the_title($q['lesson'])) . '</a></p></details>';
		}
		return self::section('lms4wp-tag-interview', __('Interview questions', 'lms4wp'), $html, $questions ? (string) count($questions) : '');
	}

	public static function renderPractice(): string
	{
		$term = self::term();
		$html = '';
		foreach ($term ? TagProfile::practice($term) : [] as $item) {
			$html .= '<li><a href="' . esc_url((string) get_permalink($item['lesson'])) . '">' . self::toolIcons($item['tools']) . '<span>' . esc_html(get_the_title($item['lesson'])) . '</span></a></li>';
		}
		return self::section('lms4wp-tag-practice', __('Practice', 'lms4wp'), $html !== '' ? '<ul class="lms4wp-tag-list">' . $html . '</ul>' : '');
	}

	public static function renderRecommended(): string
	{
		$term = self::term();
		$html = '';
		foreach ($term ? TagProfile::recommended($term) : [] as $course) {
			$image = get_the_post_thumbnail($course, 'medium_large', ['class' => 'lms4wp-related-card__image', 'loading' => 'lazy', 'alt' => '']);
			$html .= sprintf(
				'<li class="lms4wp-related-card"><a href="%s">%s<span class="lms4wp-related-card__body"><span class="lms4wp-related-card__title">%s</span><span class="lms4wp-related-card__desc">%s</span></span></a></li>',
				esc_url((string) get_permalink($course)),
				$image !== '' ? $image : '<span class="lms4wp-related-card__image is-placeholder">' . Icons::svg('book-open', 32) . '</span>',
				esc_html(get_the_title($course)),
				esc_html(wp_trim_words(wp_strip_all_tags((string) $course->post_excerpt), 22))
			);
		}
		return self::section('lms4wp-tag-recommended', __('Recommended courses', 'lms4wp'), $html !== '' ? '<ul class="lms4wp-module-related__list">' . $html . '</ul>' : '');
	}

	public static function renderMaterials(): string
	{
		$term = self::term();
		$labels = ['post' => __('Articles', 'lms4wp'), 'video' => __('Videos', 'lms4wp')];
		$cols = '';
		foreach ($term ? TagProfile::materials($term) : [] as $type => $posts) {
			$items = '';
			foreach ($posts as $post) {
				$items .= '<li><a href="' . esc_url((string) get_permalink($post)) . '">' . esc_html(get_the_title($post)) . '</a></li>';
			}
			$cols .= '<div class="lms4wp-course-stack__group"><p class="lms4wp-course-stack__title">' . esc_html($labels[$type] ?? $type) . '</p><ul>' . $items . '</ul></div>';
		}
		return self::section('lms4wp-tag-materials', __('More on 4WP.dev', 'lms4wp'), $cols !== '' ? '<div class="lms4wp-course-stack__groups">' . $cols . '</div>' : '');
	}

	public static function renderRelated(): string
	{
		$term = self::term();
		$html = '';
		foreach ($term ? TagProfile::related($term) : [] as $other) {
			$html .= '<a class="lms4wp-course-stack__chip" href="' . esc_url((string) get_term_link($other)) . '"><span>' . esc_html(TagProfile::title($other)) . '</span></a>';
		}
		return self::section('lms4wp-tag-related', __('Related topics', 'lms4wp'), $html !== '' ? '<div class="lms4wp-course-stack__chips">' . $html . '</div>' : '');
	}

	// ----------------------------------------------------------------------- SEO

	public static function filterTitle($title)
	{
		$term = self::term();
		$seo = $term ? (string) (TagProfile::get($term->term_id)['seo_title'] ?? '') : '';
		return $seo !== '' ? $seo : $title;
	}

	public static function filterDescription($description)
	{
		$term = self::term();
		if ($term === null) {
			return $description;
		}
		$p = TagProfile::get($term->term_id);
		$seo = (string) ($p['seo_description'] ?? '');
		return $seo !== '' ? $seo : ((string) ($p['definition'] ?? '') !== '' ? (string) $p['definition'] : $description);
	}

	public static function filterRobots($robots)
	{
		$term = self::term();
		return $term && TagProfile::isThin($term) ? 'noindex, follow' : $robots;
	}

	public static function documentTitle($title)
	{
		if (defined('WPSEO_VERSION')) {
			return $title;
		}
		$term = self::term();
		$seo = $term ? (string) (TagProfile::get($term->term_id)['seo_title'] ?? '') : '';
		return $seo !== '' ? $seo : $title;
	}

	public static function coreRobots(array $robots): array
	{
		$term = self::term();
		if (!defined('WPSEO_VERSION') && $term && TagProfile::isThin($term)) {
			$robots['noindex'] = true;
			$robots['follow'] = true;
		}
		return $robots;
	}

	public static function printHead(): void
	{
		$term = self::term();
		if ($term === null) {
			return;
		}
		$p = TagProfile::get($term->term_id);
		$url = (string) get_term_link($term);
		if (!defined('WPSEO_VERSION')) {
			$desc = (string) self::filterDescription('');
			if ($desc !== '') {
				echo '<meta name="description" content="' . esc_attr($desc) . '">' . "\n";
			}
		}

		$list = [];
		foreach (TagProfile::items($term) as $group) {
			$list[] = ['@type' => 'Course', 'name' => get_the_title($group['course']), 'url' => (string) get_permalink($group['course'])];
			foreach ($group['lessons'] as $lesson) {
				$list[] = ['@type' => 'LearningResource', 'learningResourceType' => 'Lesson', 'name' => get_the_title($lesson), 'url' => (string) get_permalink($lesson)];
			}
		}
		$items = [];
		foreach ($list as $i => $item) {
			$items[] = ['@type' => 'ListItem', 'position' => $i + 1, 'item' => $item];
		}
		$graph = [
			'@context'    => 'https://schema.org',
			'@type'       => 'CollectionPage',
			'@id'         => $url . '#page',
			'url'         => $url,
			'name'        => (string) self::filterTitle(TagProfile::title($term)),
			'description' => (string) self::filterDescription(''),
			'about'       => [
				'@type'       => 'DefinedTerm',
				'name'        => TagProfile::title($term),
				'description' => (string) ($p['definition'] ?? ''),
				'url'         => $url,
			],
			'mainEntity'  => ['@type' => 'ItemList', 'numberOfItems' => count($items), 'itemListElement' => $items],
		];
		if (!empty($p['keywords']) || !empty($p['focus_keyword'])) {
			$graph['keywords'] = implode(', ', array_filter(array_merge([(string) ($p['focus_keyword'] ?? '')], (array) ($p['keywords'] ?? []))));
		}
		echo '<script type="application/ld+json" class="lms4wp-tag-schema">' . wp_json_encode($graph, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "</script>\n";

		$faq = [];
		foreach (TagProfile::questions($term) as $q) {
			if ($q['answer'] !== '') {
				$faq[] = ['@type' => 'Question', 'name' => $q['question'], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $q['answer']]];
			}
		}
		if ($faq) {
			echo '<script type="application/ld+json" class="lms4wp-tag-faq">' . wp_json_encode(['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => $faq], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "</script>\n";
		}
	}

	// ----------------------------------------------------------------------- admin

	/**
	 * Read-only panel on the tag edit screen: source, state, pre-screening.
	 */
	public static function adminPanel(\WP_Term $term): void
	{
		$p = TagProfile::get($term->term_id);
		$checks = [];
		$add = static function (string $level, string $text) use (&$checks): void {
			$checks[] = [$level, $text];
		};
		$p ? $add('ok', 'Markdown profile imported (tags/' . $term->slug . '.md)') : $add('error', 'No Markdown profile: wp lms4wp tag import tags/' . $term->slug . '.md');
		(string) ($p['seo_title'] ?? '') !== '' ? $add('ok', 'SEO title') : $add('warning', 'No yoast_seo_title');
		(string) ($p['seo_description'] ?? '') !== '' ? $add('ok', 'SEO description') : $add('warning', 'No yoast_seo_description');
		(string) ($p['focus_keyword'] ?? '') !== '' ? $add('ok', 'Focus keyword: ' . $p['focus_keyword']) : $add('warning', 'No focus_keyword');
		(string) ($p['definition'] ?? '') !== '' ? $add('ok', 'Definition') : $add('warning', 'No definition');
		$words = (int) ($p['words'] ?? 0);
		$words >= 400 ? $add('ok', $words . ' words of explanation') : $add('warning', $words . ' words of explanation (aim for 400+)');
		$add(TagProfile::count($term) >= TagProfile::THIN_ITEMS ? 'ok' : 'warning', TagProfile::count($term) . ' courses and lessons');
		TagProfile::isThin($term) ? $add('error', 'Thin page: noindex') : $add('ok', 'Indexable');
		$add('ok', count(TagProfile::questions($term)) . ' interview questions, ' . count(TagProfile::practice($term)) . ' practice lessons');

		echo '<h2>' . esc_html__('LMS4WP · Course Tag', 'lms4wp') . '</h2><p class="description">'
			. esc_html__('Read-only. Source: tags/<slug>.md in the content hub — change it in Git and re-import.', 'lms4wp') . ' '
			. '<a href="' . esc_url((string) get_term_link($term)) . '" target="_blank">' . esc_html__('View page', 'lms4wp') . '</a> · '
			. '<a href="' . esc_url(home_url('/course-tag/' . $term->slug . '/llms.txt')) . '" target="_blank">llms.txt</a></p>'
			. '<table class="widefat striped" style="max-width:900px"><tbody>';
		foreach ($checks as [$level, $text]) {
			$color = ['ok' => '#1e8e5a', 'warning' => '#b26200', 'error' => '#d63638'][$level];
			echo '<tr><td style="width:90px;color:' . esc_attr($color) . ';font-weight:600">' . esc_html($level) . '</td><td>' . esc_html($text) . '</td></tr>';
		}
		echo '</tbody></table>';
	}
}
