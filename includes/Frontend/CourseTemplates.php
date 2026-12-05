<?php
/**
 * Plugin block templates for course and lesson (WP 6.7+ register_block_template).
 * A theme template with the same slug overrides these.
 *
 * @package ForWP\LMS\Frontend
 */

namespace ForWP\LMS\Frontend;

use ForWP\LMS\PostTypes\Course;
use ForWP\LMS\PostTypes\Lesson;
use ForWP\LMS\PostTypes\Module;

// Prevent direct access
if (!defined('ABSPATH')) {
	exit;
}

final class CourseTemplates
{
	public static function init(): void
	{
		add_action('init', [self::class, 'register'], 20);
	}

	public static function register(): void
	{
		if (!function_exists('register_block_template')) {
			return;
		}

		$templates = [
			'single-' . Course::POST_TYPE => [
				__('Single Course', 'lms4wp'),
				__('Course landing page: hero, description, program, join button.', 'lms4wp'),
				Course::POST_TYPE,
			],
			'single-' . Course::POST_TYPE . '-completed' => [
				__('Course Completed', 'lms4wp'),
				__('Course completion page: thank you, retake, what to learn next.', 'lms4wp'),
				Course::POST_TYPE,
			],
			'single-' . Lesson::POST_TYPE => [
				__('Single Lesson', 'lms4wp'),
				__('Lesson page: course context, content, previous / next, course outline.', 'lms4wp'),
				Lesson::POST_TYPE,
			],
			'taxonomy-lms_tag' => [
				__('Course Tag', 'lms4wp'),
				__('Course tag landing: hero, explanation from tags/<slug>.md, courses and lessons, interview, practice, materials.', 'lms4wp'),
				'',
			],
			'author' => [
				__('Author', 'lms4wp'),
				__('Author page: profile and bio from authors/<login>.md, courses, articles.', 'lms4wp'),
				'',
			],
			'single-' . Module::POST_TYPE => [
				__('Single Module', 'lms4wp'),
				__('Module page: key message and lessons; aside — short video, continue, other modules.', 'lms4wp'),
				Module::POST_TYPE,
			],
		];

		foreach ($templates as $slug => [$title, $description, $post_type]) {
			$file = LMS4WP_PATH . 'templates/' . $slug . '.html';
			if (!is_readable($file)) {
				continue;
			}
			register_block_template('lms4wp//' . $slug, [
				'title'       => $title,
				'description' => $description,
				'content'     => (string) file_get_contents($file),
				'post_types'  => $post_type !== '' ? [$post_type] : [],
			]);
		}
	}
}
