<?php
/**
 * LMS4WP abilities (WordPress Abilities API): read the course catalog, a course and a lesson.
 *
 * - lms4wp/search-courses — published courses, filter by text, level, language;
 * - lms4wp/get-course     — course facts, modules and lessons (which are open to the caller);
 * - lms4wp/get-lesson     — lesson text, only when LessonAccess::canView() allows the caller.
 *
 * Read-only: no ability writes anything. Access to lesson text follows the same rules as the
 * site (guest lessons, enrollment, editors). An AI app gets them through an MCP server
 * (4WP MCP Connector: the administrator turns each ability on).
 *
 * @package ForWP\LMS\Abilities
 */

namespace ForWP\LMS\Abilities;

use ForWP\LMS\Content\CourseData;
use ForWP\LMS\Content\CourseStructure;
use ForWP\LMS\Content\LessonAccess;
use ForWP\LMS\Frontend\CourseLlms;
use ForWP\LMS\PostTypes\Course;
use ForWP\LMS\PostTypes\Lesson;

// Prevent direct access
if (!defined('ABSPATH')) {
	exit;
}

final class CourseAbilities
{
	const CATEGORY = 'lms4wp';

	public static function init(): void
	{
		add_action('wp_abilities_api_categories_init', [self::class, 'registerCategory']);
		add_action('wp_abilities_api_init', [self::class, 'registerAbilities']);
	}

	public static function registerCategory(): void
	{
		if (!function_exists('wp_register_ability_category') || wp_has_ability_category(self::CATEGORY)) {
			return;
		}
		wp_register_ability_category(self::CATEGORY, [
			'label'       => __('Courses (LMS4WP)', 'lms4wp'),
			'description' => __('Read the course catalog, courses and lessons.', 'lms4wp'),
		]);
	}

	public static function registerAbilities(): void
	{
		if (!function_exists('wp_register_ability')) {
			return;
		}

		$meta = [
			'show_in_rest' => true,
			'annotations'  => ['readonly' => true, 'destructive' => false, 'idempotent' => true],
		];
		// Anyone may call: what is returned is decided per course / lesson (published, LessonAccess).
		$anyone = static fn(): bool => true;

		wp_register_ability(self::CATEGORY . '/search-courses', [
			'label'               => __('Search courses', 'lms4wp'),
			'description'         => __('Published courses: title, link, short description, level, language, number of lessons and how many are open without sign-in. Optional filters: text, level, language.', 'lms4wp'),
			'category'            => self::CATEGORY,
			'input_schema'        => [
				'type'                 => 'object',
				'properties'           => [
					'query'    => ['type' => 'string', 'description' => 'Words to look for in title and description.'],
					'level'    => ['type' => 'string', 'description' => 'Level slug, e.g. junior, middle, senior.'],
					'language' => ['type' => 'string', 'description' => 'Course language code, e.g. en.'],
				],
				'additionalProperties' => false,
			],
			'output_schema'       => [
				'type'  => 'array',
				'items' => ['type' => 'object'],
			],
			'execute_callback'    => [self::class, 'searchCourses'],
			'permission_callback' => $anyone,
			'meta'                => $meta,
		]);

		wp_register_ability(self::CATEGORY . '/get-course', [
			'label'               => __('Get course', 'lms4wp'),
			'description'         => __('One course by ID or slug: facts (audience, skills, requirements, language), modules and lessons in order, and for each lesson whether the caller can open it.', 'lms4wp'),
			'category'            => self::CATEGORY,
			'input_schema'        => [
				'type'                 => 'object',
				'properties'           => [
					'course' => ['type' => ['integer', 'string'], 'description' => 'Course ID or slug.'],
				],
				'required'             => ['course'],
				'additionalProperties' => false,
			],
			'output_schema'       => ['type' => 'object'],
			'execute_callback'    => [self::class, 'getCourse'],
			'permission_callback' => $anyone,
			'meta'                => $meta,
		]);

		wp_register_ability(self::CATEGORY . '/get-lesson', [
			'label'               => __('Get lesson', 'lms4wp'),
			'description'         => __('One lesson by ID or slug: course, module, position and the lesson text. A closed lesson returns locked: true and the link to join the course, without the text.', 'lms4wp'),
			'category'            => self::CATEGORY,
			'input_schema'        => [
				'type'                 => 'object',
				'properties'           => [
					'lesson' => ['type' => ['integer', 'string'], 'description' => 'Lesson ID or slug.'],
				],
				'required'             => ['lesson'],
				'additionalProperties' => false,
			],
			'output_schema'       => ['type' => 'object'],
			'execute_callback'    => [self::class, 'getLesson'],
			'permission_callback' => $anyone,
			'meta'                => $meta,
		]);
	}

	/**
	 * @param array<string, mixed>|null $input
	 * @return array<int, array<string, mixed>>
	 */
	public static function searchCourses($input = null): array
	{
		$input = is_array($input) ? $input : [];
		$args = [
			'post_type'      => Course::POST_TYPE,
			'post_status'    => 'publish',
			'posts_per_page' => 50,
			'orderby'        => 'title',
			'order'          => 'ASC',
		];
		$query = trim(sanitize_text_field((string) ($input['query'] ?? '')));
		if ($query !== '') {
			$args['s'] = $query;
		}
		$level = sanitize_title((string) ($input['level'] ?? ''));
		if ($level !== '') {
			$args['tax_query'] = [['taxonomy' => 'lms_level', 'field' => 'slug', 'terms' => $level]];
		}
		$language = strtolower(sanitize_text_field((string) ($input['language'] ?? '')));

		$out = [];
		foreach (get_posts($args) as $course) {
			$data = CourseData::get($course->ID);
			if ($language !== '' && strtolower($data['language']) !== $language) {
				continue;
			}
			$lessons = CourseStructure::lessons($course->ID);
			$out[] = [
				'id'           => $course->ID,
				'slug'         => $course->post_name,
				'title'        => html_entity_decode(get_the_title($course), ENT_QUOTES, 'UTF-8'),
				'url'          => get_permalink($course),
				'description'  => wp_strip_all_tags((string) $course->post_excerpt),
				'level'        => self::termNames($course->ID, 'lms_level'),
				'language'     => $data['language'],
				'free'         => $data['free'],
				'lessons'      => count($lessons),
				'open_lessons' => count(array_filter($lessons, static fn(\WP_Post $lesson): bool => LessonAccess::isGuestOpen($lesson->ID))),
				'llms_txt'     => $data['llms'] ? CourseLlms::url($course->ID) : '',
			];
		}
		return $out;
	}

	/**
	 * @param array<string, mixed>|null $input
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function getCourse($input = null)
	{
		$course = self::findPost(Course::POST_TYPE, is_array($input) ? ($input['course'] ?? '') : '');
		if (!$course) {
			return new \WP_Error('lms4wp_course_not_found', __('Course not found.', 'lms4wp'));
		}
		$data = CourseData::get($course->ID);
		$user_id = get_current_user_id();

		$modules = [];
		foreach (CourseStructure::modules($course->ID) as $module) {
			$lessons = [];
			foreach ($module['lessons'] as $lesson) {
				$lessons[] = [
					'id'    => $lesson->ID,
					'slug'  => $lesson->post_name,
					'title' => html_entity_decode(get_the_title($lesson), ENT_QUOTES, 'UTF-8'),
					'url'   => get_permalink($lesson),
					'open'  => LessonAccess::canView($lesson->ID, $user_id),
				];
			}
			$modules[] = [
				'number'  => $module['number'],
				'title'   => $module['title'],
				'goal'    => $module['goal'],
				'lessons' => $lessons,
			];
		}

		return [
			'id'           => $course->ID,
			'slug'         => $course->post_name,
			'title'        => html_entity_decode(get_the_title($course), ENT_QUOTES, 'UTF-8'),
			'url'          => get_permalink($course),
			'description'  => wp_strip_all_tags((string) $course->post_excerpt),
			'level'        => self::termNames($course->ID, 'lms_level'),
			'language'     => $data['language'],
			'free'         => $data['free'],
			'audience'     => $data['audience'],
			'skills'       => $data['skills'],
			'requirements' => $data['requirements'],
			'author'       => $data['author'] ? $data['author']->display_name : '',
			'modules'      => $modules,
		];
	}

	/**
	 * @param array<string, mixed>|null $input
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function getLesson($input = null)
	{
		$lesson = self::findPost(Lesson::POST_TYPE, is_array($input) ? ($input['lesson'] ?? '') : '');
		if (!$lesson) {
			return new \WP_Error('lms4wp_lesson_not_found', __('Lesson not found.', 'lms4wp'));
		}
		$context = CourseStructure::lessonContext($lesson->ID);
		$course_id = $context['course_id'];
		$open = LessonAccess::canView($lesson->ID, get_current_user_id());

		$out = [
			'id'       => $lesson->ID,
			'slug'     => $lesson->post_name,
			'title'    => html_entity_decode(get_the_title($lesson), ENT_QUOTES, 'UTF-8'),
			'url'      => get_permalink($lesson),
			'course'   => $course_id ? ['id' => $course_id, 'title' => html_entity_decode(get_the_title($course_id), ENT_QUOTES, 'UTF-8'), 'url' => get_permalink($course_id)] : null,
			'module'   => $context['module'] ? ['number' => $context['module']['number'], 'title' => $context['module']['title']] : null,
			'position' => $context['index'],
			'total'    => $context['total'],
			'next'     => $context['next'] ? ['id' => $context['next']->ID, 'title' => html_entity_decode(get_the_title($context['next']), ENT_QUOTES, 'UTF-8')] : null,
			'locked'   => !$open,
		];

		if (!$open) {
			$out['join_url'] = $course_id ? get_permalink($course_id) : get_permalink($lesson);
			$out['message'] = __('This lesson is open to students enrolled in the course. Join the course on the site to read it.', 'lms4wp');
			return $out;
		}

		$out['excerpt'] = wp_strip_all_tags((string) $lesson->post_excerpt);
		$out['text'] = self::plainText($lesson);
		return $out;
	}

	/**
	 * Lesson text without markup: headings, paragraphs, lists, code.
	 */
	private static function plainText(\WP_Post $lesson): string
	{
		$html = do_blocks($lesson->post_content);
		$html = preg_replace('#<(script|style|noscript)\b[^>]*>.*?</\1>#is', '', $html) ?? $html;
		$html = preg_replace('#<span\b[^>]*aria-hidden="true"[^>]*>.*?</span>#is', '', $html) ?? $html;
		$html = preg_replace('#<h([1-6])\b[^>]*>(.*?)</h\1>#is', "\n\n## $2\n\n", $html) ?? $html;
		$html = preg_replace('#</(p|li|pre|tr|figcaption|summary)>#i', "\n", $html) ?? $html;
		$text = html_entity_decode(wp_strip_all_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
		$text = preg_replace("/[ \t]+\n/", "\n", $text) ?? $text;
		return trim(preg_replace("/\n{3,}/", "\n\n", $text) ?? $text);
	}

	/**
	 * Published post of a type by ID or slug.
	 *
	 * @param mixed $ref
	 */
	private static function findPost(string $type, $ref): ?\WP_Post
	{
		if (is_numeric($ref) && (int) $ref > 0) {
			$post = get_post((int) $ref);
		} else {
			$slug = sanitize_title((string) $ref);
			$found = $slug !== '' ? get_posts(['post_type' => $type, 'name' => $slug, 'post_status' => 'publish', 'posts_per_page' => 1]) : [];
			$post = $found[0] ?? null;
		}
		return $post instanceof \WP_Post && $post->post_type === $type && $post->post_status === 'publish' ? $post : null;
	}

	/**
	 * @return string[]
	 */
	private static function termNames(int $post_id, string $taxonomy): array
	{
		$terms = get_the_terms($post_id, $taxonomy);
		return is_array($terms) ? array_map(static fn(\WP_Term $term): string => $term->name, $terms) : [];
	}
}
