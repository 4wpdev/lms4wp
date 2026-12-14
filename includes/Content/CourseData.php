<?php
/**
 * Course data (checklist item 1) from course front-matter only — no admin editing,
 * so the Git history of the Markdown stays the single source of truth.
 *
 * Front-matter (course-structure.md):
 *   author: "adovgun"                                  — WP user login / nicename
 *   author_same_as: ["https://github.com/4wpdev"]      — author profiles
 *   audience: ["Developers", "Vibe Coders"]            — Developers · Clients · Site Owners · Vibe Coders
 *   skills: ["Git basics", "..."]                       — competencies (= course focus keywords)
 *   requirements: ["..."]                               — what to know before the course (text)
 *   language: "en"
 *   duration: "6h" | "90m" | "PT6H"                     — empty: not published (panel shows reading time)
 *   free: true
 *   schema: true                                        — print Course JSON-LD
 *   llms: true                                          — include in llms.txt
 *   planned_lessons: 40                                 — full size of a course published part by part
 *
 * @package ForWP\LMS\Content
 */

namespace ForWP\LMS\Content;

use ForWP\LMS\Frontend\LessonToc;
use ForWP\LMS\Import\FrontMatter;

class CourseData
{
	const AUDIENCES = ['Developers', 'Clients', 'Site Owners', 'Vibe Coders'];

	const META_PLANNED_LESSONS = '_lms4wp_planned_lessons';

	private const LISTS = [
		'author_same_as' => '_lms4wp_author_same_as',
		'audience'       => '_lms4wp_audience',
		'skills'         => '_lms4wp_skills',
		'requirements'   => '_lms4wp_requirements',
	];

	private const SCALARS = [
		'author'   => '_lms4wp_author',
		'language' => '_lms4wp_language',
		'duration' => '_lms4wp_duration',
		'free'     => '_lms4wp_free',
		'schema'   => '_lms4wp_schema',
		'llms'     => '_lms4wp_llms',
	];

	/**
	 * Post meta from front-matter. Keys missing in the file are deleted on import (Markdown = truth).
	 *
	 * @param array<string, string> $meta Front-matter.
	 * @return array<string, string>
	 */
	public static function metaFrom(array $meta): array
	{
		$out = [];
		foreach (self::LISTS as $key => $meta_key) {
			$items = array_map('sanitize_text_field', FrontMatter::listValue((string) ($meta[$key] ?? '')));
			if ($key === 'audience') {
				$items = array_values(array_intersect(self::AUDIENCES, $items));
			}
			$out[$meta_key] = implode("\n", array_filter($items, 'strlen'));
		}
		foreach (self::SCALARS as $key => $meta_key) {
			$out[$meta_key] = sanitize_text_field(trim((string) ($meta[$key] ?? ''), "\"' "));
		}
		return $out;
	}

	/**
	 * @return array{author: ?\WP_User, author_same_as: string[], audience: string[], skills: string[], requirements: string[], language: string, duration: string, minutes: int, free: bool, schema: bool, llms: bool}
	 */
	public static function get(int $course_id): array
	{
		$lists = [];
		foreach (self::LISTS as $key => $meta_key) {
			$raw = (string) get_post_meta($course_id, $meta_key, true);
			$lists[$key] = array_values(array_filter(array_map('trim', explode("\n", $raw)), 'strlen'));
		}
		$scalar = static fn (string $key): string => trim((string) get_post_meta($course_id, self::SCALARS[$key], true));

		$login = $scalar('author');
		$author = null;
		if ($login !== '') {
			$author = get_user_by('login', $login) ?: get_user_by('slug', $login) ?: null;
		}

		// Duration only from Markdown; reading time is a hint for the panel, not published.
		$duration = self::isoDuration($scalar('duration'));
		$minutes = 0;
		foreach (CourseStructure::modules($course_id) as $module) {
			foreach ($module['lessons'] as $lesson) {
				$minutes += LessonToc::minutes($lesson->ID);
			}
		}

		return [
			'author'         => $author instanceof \WP_User ? $author : null,
			'author_same_as' => array_map('esc_url_raw', $lists['author_same_as']),
			'audience'       => $lists['audience'],
			'skills'         => $lists['skills'],
			'requirements'   => $lists['requirements'],
			'language'       => $scalar('language') !== '' ? $scalar('language') : 'en',
			'duration'       => $duration,
			'minutes'        => $minutes,
			'free'           => self::flag($scalar('free'), false),
			'schema'         => self::flag($scalar('schema'), true),
			'llms'           => self::flag($scalar('llms'), true),
		];
	}

	/**
	 * Planned lessons from front-matter. Without the key the value from Course Settings stays.
	 *
	 * @param array<string, mixed> $meta Front-matter.
	 * @return array<string, int>
	 */
	public static function plannedMetaFrom(array $meta): array
	{
		return isset($meta['planned_lessons']) ? [self::META_PLANNED_LESSONS => absint($meta['planned_lessons'])] : [];
	}

	/**
	 * "40 lessons: 3 ready, 37 in progress" while the course is being published, "40 lessons" once
	 * all of them are out or the planned number is not set.
	 */
	public static function lessonsLabel(int $course_id, int $published): string
	{
		$planned = absint(get_post_meta($course_id, self::META_PLANNED_LESSONS, true));
		if ($planned > $published) {
			/* translators: 1: planned lessons, 2: published lessons, 3: lessons still being written */
			return sprintf(__('%1$d lessons: %2$d ready, %3$d in progress', 'lms4wp'), $planned, $published, $planned - $published);
		}
		/* translators: %d: number of lessons */
		return sprintf(_n('%d lesson', '%d lessons', $published, 'lms4wp'), $published);
	}

	private static function flag(string $value, bool $default): bool
	{
		if ($value === '') {
			return $default;
		}
		return in_array(strtolower($value), ['1', 'true', 'yes', 'on'], true);
	}

	/**
	 * "6h", "90m", "1h30m" or ISO 8601 → ISO 8601 duration ('' when unknown).
	 */
	public static function isoDuration(string $value): string
	{
		$value = strtolower(trim($value));
		if ($value === '') {
			return '';
		}
		if (str_starts_with($value, 'p')) {
			return strtoupper($value);
		}
		if (!preg_match('/^(?:(\d+)\s*h)?\s*(?:(\d+)\s*m)?$/', $value, $m) || ($m[0] ?? '') === '') {
			return '';
		}
		$minutes = (int) ($m[1] ?? 0) * 60 + (int) ($m[2] ?? 0);
		$h = intdiv($minutes, 60);
		$rest = $minutes % 60;
		return 'PT' . ($h > 0 ? $h . 'H' : '') . ($rest > 0 ? $rest . 'M' : '');
	}
}
