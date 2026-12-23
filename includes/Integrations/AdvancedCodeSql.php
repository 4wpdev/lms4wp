<?php
/**
 * 4wp-advanced-code SQL Terminal fed by lesson data.
 *
 * Hub: <module>/sql/<lesson file>.json → lesson post meta _lms4wp_sql (import)
 * → fence ```sql-terminal``` becomes forwp-advanced-code/sql with profile "lms4wp-lesson-sql",
 * served for the current lesson through the forwp_ac_sql_profile_data filter.
 *
 * @package ForWP\LMS\Integrations
 */

namespace ForWP\LMS\Integrations;

use ForWP\LMS\Import\CourseImporter;

// Prevent direct access
if (!defined('ABSPATH')) {
	exit;
}

final class AdvancedCodeSql
{
	const PROFILE = 'lms4wp-lesson-sql';

	public static function init(): void
	{
		add_filter('forwp_ac_sql_profile_data', [self::class, 'provideProfile'], 10, 2);
	}

	/**
	 * SQL profile of a lesson, or null.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function forLesson(int $lesson_id): ?array
	{
		if ($lesson_id <= 0) {
			return null;
		}
		$data = get_post_meta($lesson_id, CourseImporter::META_SQL, true);
		return is_array($data) && !empty($data['steps']) ? $data : null;
	}

	/**
	 * forwp_ac_sql_profile_data: "lms4wp-lesson-sql" → profile of the lesson being rendered.
	 *
	 * @param array<string, mixed>|null $data
	 * @return array<string, mixed>|null
	 */
	public static function provideProfile($data, string $slug)
	{
		if ($slug !== self::PROFILE || is_array($data)) {
			return $data;
		}
		return self::forLesson((int) get_the_ID()) ?? $data;
	}
}
