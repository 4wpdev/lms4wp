<?php
/**
 * Lesson JSON-LD (checklist 2.1, docs/single-lesson-jSOneLD-example.md): the lesson page's WebPage
 * names the lesson as its mainEntity — LearningResource + TechArticle, part of its module — and the
 * lesson lists its H2 sections (anchors from LessonToc) in hasPart:
 *
 * - a section with a diagram  → WebPageElement + ImageObject (the diagram's PNG, when it has one)
 * - a section with code       → WebPageElement + SoftwareSourceCode
 * - a section with a terminal / IDE / GraphQL / SQL block → LearningResource "Exercise"
 * - a section with an FAQ block → WebPageElement + Question / Answer (no FAQPage on lessons)
 * - any other section         → WebPageElement
 *
 * With Yoast SEO the nodes go into Yoast's graph (one graph per page; 4WP FAQ's Question nodes are
 * moved into the lesson); without Yoast the plugin prints its own @graph and 4WP FAQ's FAQPage is off.
 * A lesson closed to guests gets the lesson node only, without its sections.
 *
 * @package ForWP\LMS\Frontend
 */

namespace ForWP\LMS\Frontend;

use ForWP\LMS\Content\CourseData;
use ForWP\LMS\Content\CourseStructure;
use ForWP\LMS\Content\LessonAccess;
use ForWP\LMS\PostTypes\Course;
use ForWP\LMS\PostTypes\Lesson;

// Prevent direct access
if (!defined('ABSPATH')) {
	exit;
}

final class LessonSchema
{
	private const EXERCISE_BLOCKS = [
		'forwp-advanced-code/terminal',
		'forwp-advanced-code/ide',
		'forwp-advanced-code/graphql',
		'forwp-advanced-code/sql',
		'lms4wp/lesson-terminal',
		'lms4wp/lesson-ide',
	];

	private const CODE_BLOCKS = ['core/code', 'forwp/advanced-code'];

	private const FAQ_BLOCK = 'forwp/faq';

	/** @var array<string, true> Diagram images in the lesson graph, by URL: 4WP Advanced Code does not repeat them. */
	private static array $images = [];

	public static function init(): void
	{
		add_filter('wpseo_schema_graph', [self::class, 'filterYoastGraph'], 20, 2);
		add_action('wp_head', [self::class, 'printJsonLd'], 30);
		add_action('wp', [self::class, 'detachFaqSchema']);
		add_filter('forwp_ac_diagram_standalone_images', static fn($items): array => array_values(array_filter(
			(array) $items,
			static fn($item): bool => !isset(self::$images[(string) ($item['contentUrl'] ?? '')])
		)));
	}

	/**
	 * Lesson of the current request, published, or null.
	 */
	private static function currentLesson(): ?\WP_Post
	{
		if (!is_singular(Lesson::POST_TYPE)) {
			return null;
		}
		$post = get_queried_object();
		return $post instanceof \WP_Post && $post->post_status === 'publish' ? $post : null;
	}

	/**
	 * Without Yoast, 4WP FAQ prints its own FAQPage; on a lesson the questions live in the lesson graph.
	 */
	public static function detachFaqSchema(): void
	{
		if (defined('WPSEO_VERSION') || self::currentLesson() === null || !class_exists('\ForWP\FAQ\Plugin')) {
			return;
		}
		remove_action('wp_head', ['\ForWP\FAQ\Plugin', 'render_schema'], 99);
	}

	/**
	 * Yoast graph: WebPage → mainEntity #lesson (no FAQPage), 4WP FAQ questions moved into the lesson.
	 *
	 * @param mixed $graph
	 * @param mixed $context
	 * @return mixed
	 */
	public static function filterYoastGraph($graph, $context)
	{
		$post = self::currentLesson();
		if ($post === null || !is_array($graph)) {
			return $graph;
		}

		// Question nodes 4WP FAQ added to the graph, by @id.
		$questions = [];
		foreach ($graph as $index => $piece) {
			if (is_array($piece) && in_array('Question', (array) ($piece['@type'] ?? []), true) && !empty($piece['@id'])) {
				$questions[(string) $piece['@id']] = $piece;
				unset($graph[$index]);
			}
		}

		// @id from the permalink, as in CourseSchema, so course → module → lesson links match.
		$lesson = self::build($post, $questions);
		if ($lesson === null) {
			return array_values($graph);
		}

		foreach ($graph as $index => $piece) {
			if (!is_array($piece) || !in_array('WebPage', (array) ($piece['@type'] ?? []), true)) {
				continue;
			}
			$types = array_values(array_diff((array) $piece['@type'], ['FAQPage']));
			$piece['@type'] = count($types) === 1 ? $types[0] : $types;
			$piece['mainEntity'] = ['@id' => $lesson['@id']];
			$graph[$index] = $piece;
			break;
		}

		$graph[] = $lesson;
		return array_values($graph);
	}

	/**
	 * Own @graph when Yoast SEO does not print one.
	 */
	public static function printJsonLd(): void
	{
		if (defined('WPSEO_VERSION')) {
			return;
		}
		$post = self::currentLesson();
		if ($post === null) {
			return;
		}
		$lesson = self::build($post, self::faqQuestions($post));
		if ($lesson === null) {
			return;
		}
		$url = (string) get_permalink($post);
		$data = [
			'@context' => 'https://schema.org',
			'@graph'   => [
				[
					'@type'      => 'WebPage',
					'@id'        => $url,
					'url'        => $url,
					'name'       => wp_strip_all_tags((string) wp_get_document_title()),
					'inLanguage' => $lesson['inLanguage'],
					'breadcrumb' => ['@id' => $url . '#breadcrumb'],
					'mainEntity' => ['@id' => $lesson['@id']],
				],
				$lesson,
			],
		];
		echo '<script type="application/ld+json" class="lms4wp-lesson-schema">'
			. wp_json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG)
			. "</script>\n";
	}

	/**
	 * Lesson node.
	 *
	 * @param array<string, array<string, mixed>> $questions Question nodes by @id (Yoast graph or 4WP FAQ).
	 * @param string                              $url       Page URL for the @id (default: permalink).
	 * @return array<string, mixed>|null
	 */
	public static function build(\WP_Post $post, array $questions = [], string $url = ''): ?array
	{
		$url = $url !== '' ? $url : (string) get_permalink($post);
		$context = CourseStructure::lessonContext($post->ID);
		$course_id = $context['course_id'];
		$course = $course_id > 0 ? CourseData::get($course_id) : null;
		if ($course && !$course['schema']) {
			return null; // Course front-matter "schema: false".
		}
		$open = LessonAccess::isGuestOpen($post->ID);

		$node = [
			'@type'                => ['LearningResource', 'TechArticle'],
			'@id'                  => $url . '#lesson',
			'name'                 => get_the_title($post),
			'url'                  => $url,
			'learningResourceType' => 'Lesson',
			'inLanguage'           => $course ? $course['language'] : 'en',
			'isAccessibleForFree'  => $open || ($course && $course['free']),
			'datePublished'        => get_the_date('c', $post),
			'dateModified'         => get_the_modified_date('c', $post),
		];

		$excerpt = trim(wp_strip_all_tags((string) $post->post_excerpt));
		if ($excerpt !== '') {
			$node['description'] = $excerpt;
		}

		$module = $context['module'];
		if (is_array($module) && $module['id'] > 0) {
			foreach ($module['lessons'] as $i => $lesson) {
				if ($lesson->ID === $post->ID) {
					$node['position'] = $i + 1;
					break;
				}
			}
			$node['isPartOf'] = ['@id' => (string) get_permalink($module['id']) . '#module'];
		} elseif ($course_id > 0) {
			$node['position'] = $context['index'];
			$node['isPartOf'] = ['@id' => (string) get_permalink($course_id) . '#course'];
		}

		$minutes = LessonToc::minutes($post->ID);
		if ($minutes > 0) {
			$node['timeRequired'] = 'PT' . $minutes . 'M';
		}

		if ($course && $course['author'] instanceof \WP_User) {
			$node['author'] = \ForWP\LMS\Content\AuthorProfile::person($course['author']->ID, $course['author_same_as']);
		}

		if ($open) {
			$parts = self::sections($post, $url, $questions);
			if ($parts) {
				$node['hasPart'] = $parts;
			}
		}

		/**
		 * Lesson JSON-LD node before output.
		 *
		 * @param array<string, mixed> $node Lesson node.
		 * @param \WP_Post             $post Lesson.
		 */
		$node = apply_filters('lms4wp_lesson_schema', $node, $post);
		return is_array($node) && $node ? $node : null;
	}

	/**
	 * H2 sections of the lesson body, typed by the blocks inside them.
	 *
	 * @param array<string, array<string, mixed>> $questions
	 * @return array<int, array<string, mixed>>
	 */
	private static function sections(\WP_Post $post, string $url, array $questions): array
	{
		$headings = LessonToc::headings($post->ID);
		$sections = [];
		$current = -1;
		$h2 = 0;

		$walk = static function (array $blocks) use (&$walk, &$sections, &$current, &$h2, $headings): void {
			foreach ($blocks as $block) {
				$name = (string) ($block['blockName'] ?? '');
				if ($name === 'core/heading' && (int) ($block['attrs']['level'] ?? 2) === 2) {
					if (trim(wp_strip_all_tags((string) $block['innerHTML'])) !== '' && isset($headings[$h2])) {
						$current = $h2;
						$sections[$current] = ['heading' => $headings[$h2], 'blocks' => []];
						$h2++;
					}
					continue;
				}
				if ($current >= 0 && $name !== '') {
					$sections[$current]['blocks'][] = $block;
				}
				if ($name !== self::FAQ_BLOCK && !empty($block['innerBlocks'])) {
					$walk($block['innerBlocks']);
				}
			}
		};
		$walk(parse_blocks((string) $post->post_content));

		$parts = [];
		$code_n = 0;
		$faq_used = false;
		foreach ($sections as $section) {
			$id = $url . '#' . $section['heading']['id'];
			$part = [
				'@type' => 'WebPageElement',
				'@id'   => $id,
				'name'  => $section['heading']['text'],
			];
			$children = [];
			$exercise = false;
			$first_text = '';

			foreach ($section['blocks'] as $block) {
				$name = (string) $block['blockName'];
				$attrs = (array) ($block['attrs'] ?? []);

				if ($first_text === '' && $name === 'core/paragraph') {
					$first_text = trim(wp_strip_all_tags((string) $block['innerHTML']));
				}

				if ($name === 'forwp/diagram') {
					$image = self::diagramImage($attrs, $post->ID);
					$text = trim((string) ($image['description'] ?? $attrs['description'] ?? ''));
					if ($text !== '' && !isset($part['description'])) {
						$part['description'] = $text;
					}
					if ($image) {
						$children[] = $image;
					}
				} elseif (in_array($name, self::CODE_BLOCKS, true)) {
					$code = self::code($block, $url . '#code-' . (++$code_n));
					if ($code) {
						$children[] = $code;
					}
				} elseif (in_array($name, self::EXERCISE_BLOCKS, true)) {
					$exercise = true;
				} elseif ($name === self::FAQ_BLOCK && !$faq_used && $questions) {
					// All lesson questions go to the first FAQ section (4WP FAQ collects them per post).
					$faq_used = true;
					foreach ($questions as $question) {
						$children[] = self::plainText($question);
					}
				}
			}

			if ($exercise) {
				$part['@type'] = 'LearningResource';
				$part['learningResourceType'] = 'Exercise';
				if (!isset($part['description']) && $first_text !== '') {
					$part['description'] = wp_trim_words($first_text, 40, '…');
				}
			}
			if ($children) {
				$part['hasPart'] = count($children) === 1 ? $children[0] : $children;
			}
			$parts[] = $part;
		}
		return $parts;
	}

	/**
	 * ImageObject of a diagram block with a PNG attachment (pngId), else nothing.
	 *
	 * @param array<string, mixed> $attrs
	 * @return array<string, mixed>
	 */
	private static function diagramImage(array $attrs, int $post_id): array
	{
		// Imported lessons have no title / description in the block: the diagram plugin takes them from the text around.
		if (method_exists('\ForWP\AdvancedCode\Diagram_Seo', 'image_object')) {
			$image = \ForWP\AdvancedCode\Diagram_Seo::image_object($post_id, (string) ($attrs['code'] ?? ''));
			if ($image) {
				self::$images[(string) $image['contentUrl']] = true;
				return $image;
			}
		}
		$png = (int) ($attrs['pngId'] ?? 0);
		$src = $png > 0 ? (string) wp_get_attachment_image_url($png, 'full') : '';
		if ($src === '') {
			return [];
		}
		$image = ['@type' => 'ImageObject', 'contentUrl' => $src, 'url' => $src];
		$title = trim((string) ($attrs['title'] ?? ''));
		if ($title !== '') {
			$image['name'] = $title;
		}
		$caption = trim((string) ($attrs['caption'] ?? ''));
		if ($caption !== '') {
			$image['caption'] = $caption;
		}
		$description = trim((string) ($attrs['description'] ?? ''));
		if ($description !== '') {
			$image['description'] = $description;
		}
		return $image;
	}

	/**
	 * SoftwareSourceCode of a code block (same fields as 4WP Advanced Code), else nothing.
	 *
	 * @param array<string, mixed> $block
	 * @return array<string, mixed>
	 */
	private static function code(array $block, string $id): array
	{
		$attrs = (array) ($block['attrs'] ?? []);
		if (($attrs['seoEnabled'] ?? true) === false) {
			return [];
		}
		$text = $block['blockName'] === 'forwp/advanced-code'
			? (string) ($attrs['content'] ?? '')
			: html_entity_decode(wp_strip_all_tags((string) ($block['innerHTML'] ?? '')), ENT_QUOTES | ENT_HTML5);
		$text = trim($text);
		if ($text === '') {
			return [];
		}
		$code = [
			'@type'          => 'SoftwareSourceCode',
			'@id'            => $id,
			'codeSampleType' => (string) ($attrs['seoType'] ?? 'snippet'),
			'text'           => $text,
		];
		$language = (string) ($attrs['language'] ?? 'auto');
		if ($language === 'auto' && class_exists('\ForWP\AdvancedCode\Seo_Handler')) {
			$language = \ForWP\AdvancedCode\Seo_Handler::detect_language($text);
		}
		if ($language !== '' && $language !== 'auto' && $language !== 'plaintext') {
			$code['programmingLanguage'] = self::languageName($language);
		}
		if (!empty($attrs['seoTitle'])) {
			$code['name'] = sanitize_text_field((string) $attrs['seoTitle']);
		}
		if (!empty($attrs['seoDescription'])) {
			$code['description'] = sanitize_text_field((string) $attrs['seoDescription']);
		}
		return $code;
	}

	/**
	 * Question name / answer text as plain text (4WP FAQ gives HTML entities such as &#039;).
	 *
	 * @param array<string, mixed> $question
	 * @return array<string, mixed>
	 */
	private static function plainText(array $question): array
	{
		$decode = static fn ($text): string => html_entity_decode((string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
		if (isset($question['name'])) {
			$question['name'] = $decode($question['name']);
		}
		if (isset($question['acceptedAnswer']['text'])) {
			$question['acceptedAnswer']['text'] = $decode($question['acceptedAnswer']['text']);
		}
		return $question;
	}

	private static function languageName(string $slug): string
	{
		$names = [
			'sql' => 'SQL', 'php' => 'PHP', 'js' => 'JavaScript', 'javascript' => 'JavaScript',
			'ts' => 'TypeScript', 'typescript' => 'TypeScript', 'css' => 'CSS', 'html' => 'HTML',
			'json' => 'JSON', 'bash' => 'Bash', 'shell' => 'Shell', 'sh' => 'Shell', 'yaml' => 'YAML',
			'yml' => 'YAML', 'xml' => 'XML', 'python' => 'Python', 'graphql' => 'GraphQL',
		];
		return $names[strtolower($slug)] ?? $slug;
	}

	/**
	 * Without Yoast: Question nodes from 4WP FAQ blocks of the lesson (same @id as 4WP FAQ gives in Yoast).
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function faqQuestions(\WP_Post $post): array
	{
		if (!class_exists('\ForWP\FAQ\Plugin') || !method_exists('\ForWP\FAQ\Plugin', 'collect_schema_entities_for_post')) {
			return [];
		}
		$url = (string) get_permalink($post);
		$out = [];
		$position = 0;
		foreach ((array) \ForWP\FAQ\Plugin::collect_schema_entities_for_post($post) as $entity) {
			if (!is_array($entity) || empty($entity['name']) || empty($entity['acceptedAnswer'])) {
				continue;
			}
			++$position;
			$anchor = !empty($entity['anchor']) ? sanitize_title((string) $entity['anchor']) : 'faq-' . $position;
			$id = $url . '#' . rawurlencode($anchor);
			$out[$id] = [
				'@type'          => 'Question',
				'@id'            => $id,
				'position'       => $position,
				'name'           => $entity['name'],
				'answerCount'    => 1,
				'acceptedAnswer' => $entity['acceptedAnswer'],
			];
		}
		return $out;
	}
}
