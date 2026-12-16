<?php
/**
 * 4wp-drive integration: course package import (ADR 0007).
 *
 * Package = course folder in the hub with meta.json ("package.type": "lms-course",
 * "original.file": "course-structure.md"). Drive imports the original into the course
 * post; LMS4WP queues the rest (modules, lessons, FAQ, terminals) and writes the result
 * back to meta.json under "lms". Drive knows nothing about LMS — only its public filters are used.
 *
 * A module folder may carry its own meta.json (cross-posting of the module: dev.to, Hashnode, …).
 * After the import the module post is linked to it the way Drive links an imported post, and
 * "forwp_drive_document_imported" fires for it, so 4WP Social reads it like any other package.
 *
 * @package ForWP\LMS\Integrations
 */

namespace ForWP\LMS\Integrations;

use ForWP\LMS\Import\CourseImporter;
use ForWP\LMS\Import\DrivePackageReader;
use ForWP\LMS\Import\PackageReader;
use ForWP\LMS\PostTypes\Course;
use ForWP\LMS\Queue\ImportQueue;

// Prevent direct access
if (!defined('ABSPATH')) {
	exit;
}

final class Drive
{
	const PACKAGE_TYPE = 'lms-course';
	const PLUGIN_SLUG  = 'lms4wp';
	/** Drive's link from a post to its meta.json package (Import_Runner::PACKAGE_POST_META). */
	const DRIVE_PACKAGE_META = '_forwp_drive_package';

	public static function init(): void
	{
		add_filter('forwp_drive_family_plugins', [self::class, 'registerFamily']);
		add_filter('forwp_drive_import_postarr', [self::class, 'reuseCourse'], 10, 2);
		add_action('forwp_drive_document_imported', [self::class, 'onImported'], 20, 2);
		add_filter('forwp_drive_reimport_source', [self::class, 'reimportSource'], 10, 2);
		add_action('lms4wp_import_finished', [self::class, 'writeBack'], 10, 4);
		add_filter('forwp_drive_markdown_code_fence', [self::class, 'mapFence'], 10, 3);
	}

	/**
	 * Lessons and modules come from the course package: the Reimport button of 4wp-drive re-imports the course.
	 *
	 * @param int $source_id Post with the package.
	 * @param int $post_id   Post being edited.
	 */
	public static function reimportSource($source_id, $post_id): int
	{
		if ((int) $source_id > 0) {
			return (int) $source_id;
		}
		switch (get_post_type((int) $post_id)) {
			case 'lms_lesson':
				return (int) get_post_meta((int) $post_id, CourseImporter::META_COURSE_ID, true);
			case 'lms_module':
				return (int) wp_get_post_parent_id((int) $post_id);
		}
		return 0;
	}

	/**
	 * @param array<string, array<string, mixed>> $plugins
	 * @return array<string, array<string, mixed>>
	 */
	public static function registerFamily($plugins)
	{
		$plugins = is_array($plugins) ? $plugins : [];
		$plugins[self::PLUGIN_SLUG] = [
			'slug'        => self::PLUGIN_SLUG,
			'label'       => 'LMS4WP',
			'file'        => 'lms4wp/lms4wp.php',
			'uri'         => 'https://4wp.dev/',
			'wporg'       => '',
			'description' => __('Course packages (meta.json, "lms-course") → course, modules, lessons, FAQ and terminals, imported in the background.', 'lms4wp'),
		];
		return $plugins;
	}

	/**
	 * meta.json of a post imported by Drive, when it is a course package.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function coursePackage(int $post_id): ?array
	{
		$package = apply_filters('forwp_drive_package', null, $post_id, true);
		if (!is_array($package) || ($package['package']['type'] ?? '') !== self::PACKAGE_TYPE) {
			return null;
		}
		return $package;
	}

	/**
	 * Drive creates a new course post: reuse the course already imported from the same package
	 * (CLI or an earlier import), so there is one course per package.
	 *
	 * @param array<string, mixed> $postarr
	 * @param array<string, mixed> $metadata
	 * @return array<string, mixed>
	 */
	public static function reuseCourse($postarr, $metadata)
	{
		if (!is_array($postarr) || ($postarr['post_type'] ?? '') !== Course::POST_TYPE || !empty($postarr['ID'])) {
			return $postarr;
		}
		$slug = sanitize_title((string) (is_array($metadata) ? ($metadata['slug'] ?? '') : ''));
		$existing = $slug !== '' ? CourseImporter::findCourseId($slug) : 0;
		if ($existing > 0) {
			$postarr['ID'] = $existing;
			$postarr['post_name'] = (string) get_post_field('post_name', $existing);
			$postarr['post_status'] = (string) get_post_status($existing);
		}
		return $postarr;
	}

	/**
	 * Drive's own Markdown conversion: ```course-path and ```quiz → LMS4WP blocks (as MarkdownBlocks does),
	 * so the course page is right even before the queued course step rebuilds it.
	 *
	 * @param string $html     Default pre/code markup.
	 * @param string $code     Fence body.
	 * @param string $language Fence language.
	 */
	public static function mapFence($html, $code, $language): string
	{
		$blocks = ['course-path' => 'lms4wp/course-path', 'quiz' => 'lms4wp/quiz'];
		$name = $blocks[strtolower(trim((string) $language))] ?? '';
		if ($name === '') {
			return (string) $html;
		}
		return serialize_block([
			'blockName'    => $name,
			'attrs'        => ['spec' => (string) $code],
			'innerBlocks'  => [],
			'innerHTML'    => '',
			'innerContent' => [],
		]);
	}

	/**
	 * Drive imported the package original into a course post: queue the course.
	 */
	public static function onImported($post_id, $document_id = 0): void
	{
		$post_id = (int) $post_id;
		if (get_post_type($post_id) !== Course::POST_TYPE) {
			return;
		}
		$package = self::coursePackage($post_id);
		if ($package === null) {
			return;
		}

		$slug = sanitize_title((string) ($package['package']['id'] ?? get_post_field('post_name', $post_id)));
		$existing = CourseImporter::findCourseId($slug);
		if ($existing > 0 && $existing !== $post_id) {
			// Second course for one package: keep the first one, report.
			apply_filters('forwp_drive_update_package', null, $post_id, ['lms' => [
				'state' => 'failed',
				'error' => sprintf('Course "%s" already exists as post #%d.', $slug, $existing),
			]]);
			return;
		}
		update_post_meta($post_id, CourseImporter::META_SOURCE, $slug . '/' . CourseImporter::COURSE_FILE);
		// Drive just wrote its own conversion of the original: let the course step rebuild it.
		delete_post_meta($post_id, CourseImporter::META_SOURCE_HASH);

		$reader = new DrivePackageReader($post_id, $slug);
		ImportQueue::enqueue($reader, [
			'status' => (string) get_post_status($post_id),
			'author' => (int) get_post_field('post_author', $post_id),
			'commit' => self::hubCommit(),
		]);

		apply_filters('forwp_drive_update_package', null, $post_id, ['lms' => [
			'state'     => 'queued',
			'queued_at' => gmdate('c'),
		]]);
	}

	/**
	 * Import finished: course, module and lesson IDs, verify and commit → meta.json "lms".
	 *
	 * @param array<string, mixed> $state
	 * @param array<string, mixed> $options
	 */
	public static function writeBack($slug, $state, $reader, $options): void
	{
		if (!$reader instanceof DrivePackageReader) {
			return;
		}
		$course_id = CourseImporter::findCourseId((string) $slug);

		// Module and lesson IDs by their source file (modules: module.md or requirements.md).
		$modules = self::idsBySource('lms_module', (string) $slug);
		$lessons = self::idsBySource('lms_lesson', (string) $slug);

		self::linkModulePackages($reader->postId(), $modules);

		$issues = (array) ($state['issues'] ?? []);
		apply_filters('forwp_drive_update_package', null, $reader->postId(), ['lms' => [
			'state'       => (string) ($state['state'] ?? 'done'),
			'course_id'   => $course_id,
			'modules'     => $modules,
			'lessons'     => $lessons,
			'commit'      => (string) ($options['commit'] ?? ''),
			'verify'      => $issues ? count($issues) . ' differences' : 'ok',
			'errors'      => array_values((array) ($state['errors'] ?? [])),
			'finished_at' => gmdate('c'),
		]]);
	}

	/**
	 * Module folders with their own meta.json: link each module post to it (Drive's package link,
	 * folder = course folder + module folder) and tell the listeners it was imported.
	 *
	 * @param int                $course_post_id Post that holds the course package.
	 * @param array<string, int> $modules        "module-1-x/module.md" => module post ID.
	 */
	private static function linkModulePackages(int $course_post_id, array $modules): void
	{
		$course_link = get_post_meta($course_post_id, self::DRIVE_PACKAGE_META, true);
		$folder = is_array($course_link) ? trim(str_replace('\\', '/', (string) ($course_link['path'] ?? '')), '/') : '';
		if ($folder === '' || !$modules) {
			return;
		}
		$files = apply_filters('forwp_drive_package_files', null, $course_post_id, true);
		if (!is_array($files)) {
			return;
		}
		foreach ($modules as $source => $module_id) {
			$dir = dirname((string) $source);
			if ($dir === '.' || !isset($files[$dir . '/meta.json']) || get_post_type((int) $module_id) !== 'lms_module') {
				continue;
			}
			$link = [
				'source'  => (string) $course_link['source'],
				'path'    => $folder . '/' . $dir,
				'schema'  => 0,
				'file_id' => $folder . '/' . (string) $source,
			];
			update_post_meta((int) $module_id, self::DRIVE_PACKAGE_META, $link);
			$package = apply_filters('forwp_drive_package', null, (int) $module_id, true);
			if (!is_array($package)) {
				// Broken or unreadable meta.json: no half-linked module.
				delete_post_meta((int) $module_id, self::DRIVE_PACKAGE_META);
				continue;
			}
			$link['schema'] = (int) ($package['schema'] ?? 0);
			update_post_meta((int) $module_id, self::DRIVE_PACKAGE_META, $link);

			/** Same hook as a Drive import: 4WP Social builds the module's cross-posting snapshot. */
			do_action('forwp_drive_document_imported', (int) $module_id, 0);
		}
	}

	/**
	 * Imported posts of a package: "module-1-x/file.md" => post ID.
	 *
	 * @return array<string, int>
	 */
	private static function idsBySource(string $post_type, string $slug): array
	{
		$out = [];
		$sources = get_posts([
			'post_type'        => $post_type,
			'post_status'      => 'any',
			'posts_per_page'   => -1,
			'fields'           => 'ids',
			'no_found_rows'    => true,
			'suppress_filters' => true,
			'meta_query'       => [[
				'key'     => CourseImporter::META_SOURCE,
				'value'   => '^' . $slug . '/',
				'compare' => 'REGEXP',
			]],
		]);
		foreach ($sources as $post_id) {
			$source = (string) get_post_meta((int) $post_id, CourseImporter::META_SOURCE, true);
			$out[substr($source, strlen($slug) + 1)] = (int) $post_id;
		}
		ksort($out);
		return $out;
	}

	/**
	 * Hub HEAD (short) from Drive's GitHub client, '' when unavailable.
	 */
	private static function hubCommit(): string
	{
		if (!class_exists('\\ForWP\\Drive\\Api\\GitHub_Client')) {
			return '';
		}
		$sha = (new \ForWP\Drive\Api\GitHub_Client())->head_sha();
		return is_string($sha) ? substr($sha, 0, 7) : '';
	}
}
