<?php
/**
 * JSON-LD check of a whole course (checklist 2): Course, Module and Lesson nodes are built and
 * linked — every module's isPartOf is the course @id, every lesson's isPartOf is its module @id,
 * every lesson the module lists has a node of its own. Used by the course data panel and by
 * "wp lms4wp course schema <slug>". External validation (validator.schema.org, Rich Results
 * Test) has no public API: paste the page source there by hand.
 *
 * @package ForWP\LMS\Frontend
 */

namespace ForWP\LMS\Frontend;

use ForWP\LMS\Content\CourseStructure;
use ForWP\LMS\Content\LessonAccess;

// Prevent direct access
if (!defined('ABSPATH')) {
	exit;
}

final class SchemaCheck
{
	/**
	 * @return array<int, array{0: string, 1: string}> [level (ok · warning · error), text]
	 */
	public static function course(\WP_Post $course): array
	{
		$out = [];
		$add = static function (string $level, string $text) use (&$out): void {
			$out[] = [$level, $text];
		};

		$schema = CourseSchema::build($course);
		if ($schema === null) {
			$add('warning', 'Course JSON-LD is off (schema: false): modules and lessons are not checked.');
			return $out;
		}
		$course_id = (string) $schema['@id'];
		foreach (['name', 'description', 'provider', 'url', 'inLanguage', 'hasPart'] as $key) {
			if (empty($schema[$key])) {
				$add('error', 'Course: no ' . $key . '.');
			}
		}
		foreach (['author', 'teaches', 'audience', 'educationalLevel', 'image'] as $key) {
			if (empty($schema[$key])) {
				$add('warning', 'Course: no ' . $key . '.');
			}
		}
		if (wp_json_encode($schema) === false) {
			$add('error', 'Course JSON-LD does not encode.');
		}

		$modules = 0;
		$lessons = 0;
		$sections = 0;
		$no_png = 0;
		foreach (CourseStructure::modules($course->ID) as $module) {
			$label = $module['id'] > 0 ? 'Module ' . $module['number'] : 'Lessons without a module';
			$module_id = '';
			if ($module['id'] > 0) {
				$post = get_post($module['id']);
				$node = $post instanceof \WP_Post ? CourseSchema::buildModule($post) : null;
				if ($node === null) {
					$add('error', $label . ': no JSON-LD node.');
					continue;
				}
				$modules++;
				$module_id = (string) $node['@id'];
				if (($node['isPartOf']['@id'] ?? '') !== $course_id) {
					$add('error', $label . ': isPartOf is not the course.');
				}
				if (empty($node['description'])) {
					$add('warning', $label . ': no description (module goal / excerpt).');
				}
				$listed = array_column((array) ($node['hasPart'] ?? []), '@id');
			} else {
				$add('warning', count($module['lessons']) . ' lesson(s) without a module.');
				$listed = [];
			}

			foreach ($module['lessons'] as $lesson) {
				$node = LessonSchema::build($lesson);
				$name = $label . ' › ' . get_the_title($lesson);
				if ($node === null) {
					$add('error', $name . ': no JSON-LD node.');
					continue;
				}
				$lessons++;
				if ($module_id !== '' && ($node['isPartOf']['@id'] ?? '') !== $module_id) {
					$add('error', $name . ': isPartOf is not its module.');
				}
				if ($module_id !== '' && !in_array($node['@id'], $listed, true)) {
					$add('error', $name . ': not listed in the module node.');
				}
				if (!LessonAccess::isGuestOpen($lesson->ID)) {
					continue; // Closed lessons have no sections in JSON-LD.
				}
				$parts = (array) ($node['hasPart'] ?? []);
				if (!$parts) {
					$add('warning', $name . ': no H2 sections.');
				}
				$sections += count($parts);
				if (has_block('forwp/diagram', $lesson) && strpos((string) wp_json_encode($parts), '"ImageObject"') === false) {
					$no_png++;
				}
			}
		}

		if ($no_png > 0) {
			$add('warning', sprintf('%d lesson(s) with a diagram without PNG: no ImageObject (4WP Advanced Code).', $no_png));
		}
		$add('ok', sprintf('JSON-LD graph: course, %d modules, %d lessons, %d lesson sections.', $modules, $lessons, $sections));
		return $out;
	}
}
