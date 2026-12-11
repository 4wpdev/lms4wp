<?php
/**
 * WP-CLI commands for courses.
 *
 * @package ForWP\LMS\CLI
 */

namespace ForWP\LMS\CLI;

use ForWP\LMS\Import\CourseImporter;

// Prevent direct access
if (!defined('ABSPATH')) {
	exit;
}

/**
 * WP-CLI: wp lms4wp course <command>
 */
class CourseCommand
{
	/**
	 * Import a course package from the content hub (docs/COURSE-FORMAT.md).
	 *
	 * ## OPTIONS
	 *
	 * <path>
	 * : Course directory, e.g. ~/4wp-publish-hub/LMS4WP/courses/git-basics
	 *
	 * [--status=<status>]
	 * : Override front-matter status.
	 * ---
	 * options:
	 *   - draft
	 *   - pending
	 *   - private
	 *   - publish
	 * ---
	 *
	 * [--author=<user>]
	 * : Author (ID, login or email). Default: first administrator.
	 *
	 * [--replace]
	 * : Delete the course and its lessons on the site, then import from scratch.
	 *
	 * [--force]
	 * : Update unchanged files too.
	 *
	 * [--dry-run]
	 * : Show what would happen, write nothing.
	 *
	 * [--queue]
	 * : Import in the background (Action Scheduler): course → one job per module → verify. See `wp lms4wp course status`.
	 *
	 * ## EXAMPLES
	 *
	 *     wp lms4wp course import ~/4wp-publish-hub/LMS4WP/courses/git-basics --replace --status=publish
	 *     wp lms4wp course import ~/4wp-publish-hub/LMS4WP/courses/git-basics --queue
	 *
	 * @param array<int, string>    $args       Positional arguments.
	 * @param array<string, mixed> $assoc_args Associative arguments.
	 */
	public function import(array $args, array $assoc_args): void
	{
		$dry_run = isset($assoc_args['dry-run']);
		$commit = $this->hubCommit($args[0]);
		$author = $this->author((string) ($assoc_args['author'] ?? ''));

		if (isset($assoc_args['queue'])) {
			if ($dry_run || isset($assoc_args['force'])) {
				\WP_CLI::error('--queue cannot be combined with --dry-run or --force.');
			}
			$reader = new \ForWP\LMS\Import\FilesystemPackageReader($args[0]);
			\ForWP\LMS\Queue\ImportQueue::enqueue($reader, [
				'status'  => (string) ($assoc_args['status'] ?? ''),
				'author'  => $author,
				'commit'  => $commit,
				'replace' => isset($assoc_args['replace']),
			]);
			\WP_CLI::success(sprintf(
				'Queued "%s"%s. Progress: wp lms4wp course status %s',
				$reader->slug(),
				\ForWP\LMS\Queue\ImportQueue::available() ? '' : ' (no Action Scheduler — ran inline)',
				$reader->slug()
			));
			return;
		}

		$importer = new CourseImporter(
			[
				'status'  => (string) ($assoc_args['status'] ?? ''),
				'force'   => isset($assoc_args['force']),
				'dry_run' => $dry_run,
				'replace' => isset($assoc_args['replace']),
				'commit'  => $commit,
				'author'  => $author,
			],
			static function (string $line): void {
				\WP_CLI::log($line);
			}
		);

		$result = $importer->import($args[0]);
		if (is_wp_error($result)) {
			\WP_CLI::error($result->get_error_message());
		}

		\WP_CLI::success(sprintf(
			'%sCourse #%d from %s: %d modules, %d lessons. Deleted %d, created %d, updated %d, skipped %d.',
			$dry_run ? '[dry-run] ' : '',
			$result['course_id'],
			$commit !== '' ? $commit : 'no commit',
			$result['modules'],
			$result['lessons'],
			$result['deleted'],
			$result['created'],
			$result['updated'],
			$result['skipped']
		));
	}

	/**
	 * Compare the site with a course package. Writes nothing.
	 *
	 * ## OPTIONS
	 *
	 * <path>
	 * : Course directory, e.g. ~/4wp-publish-hub/LMS4WP/courses/git-basics
	 *
	 * ## EXAMPLES
	 *
	 *     wp lms4wp course verify ~/4wp-publish-hub/LMS4WP/courses/git-basics
	 *
	 * @param array<int, string>    $args       Positional arguments.
	 * @param array<string, mixed> $assoc_args Associative arguments.
	 */
	public function verify(array $args, array $assoc_args): void
	{
		$commit = $this->hubCommit($args[0]);
		$result = (new CourseImporter(['commit' => $commit]))->verify($args[0]);
		if (is_wp_error($result)) {
			\WP_CLI::error($result->get_error_message());
		}

		\WP_CLI::log(sprintf(
			'Package: %d modules, %d lessons, commit %s. Site: course #%d, commit %s.',
			$result['modules'],
			$result['lessons'],
			$commit !== '' ? $commit : '—',
			$result['course_id'],
			$result['commit'] !== '' ? $result['commit'] : '—'
		));

		foreach ($result['issues'] as $issue) {
			\WP_CLI::log($issue);
		}

		if ($result['issues']) {
			\WP_CLI::error(sprintf('%d differences.', count($result['issues'])));
		}
		\WP_CLI::success('Site matches the package.');
	}

	/**
	 * Background import state of a course.
	 *
	 * ## OPTIONS
	 *
	 * <slug>
	 * : Course slug (package folder), e.g. git-basics
	 *
	 * @param array<int, string>    $args       Positional arguments.
	 * @param array<string, mixed> $assoc_args Associative arguments.
	 */
	public function status(array $args, array $assoc_args): void
	{
		$state = \ForWP\LMS\Queue\ImportQueue::state(sanitize_title($args[0]));
		if (!$state) {
			\WP_CLI::error('No background import for this course.');
		}
		\WP_CLI::log(sprintf(
			'%s: %s, modules %d/%d, failed %d, course #%d, started %s, finished %s',
			$state['slug'] ?? $args[0],
			$state['state'] ?? '?',
			(int) ($state['done'] ?? 0),
			(int) ($state['total'] ?? 0),
			(int) ($state['failed'] ?? 0),
			(int) ($state['course_id'] ?? 0),
			$state['started_at'] ?? '—',
			$state['finished_at'] ?? '—'
		));
		foreach ((array) ($state['errors'] ?? []) as $error) {
			\WP_CLI::warning($error);
		}
		foreach ((array) ($state['issues'] ?? []) as $issue) {
			\WP_CLI::log('verify: ' . $issue);
		}
	}

	/**
	 * Check the course JSON-LD graph: Course, Module and Lesson nodes and their links.
	 *
	 * ## OPTIONS
	 *
	 * <slug>
	 * : Course slug, e.g. woocommerce-development
	 *
	 * [--node=<what>]
	 * : Print a node instead of the check: course, or a module / lesson slug.
	 *
	 * @param array<int, string>    $args       Positional arguments.
	 * @param array<string, mixed> $assoc_args Associative arguments.
	 */
	public function schema(array $args, array $assoc_args): void
	{
		$course = get_page_by_path(sanitize_title($args[0]), OBJECT, \ForWP\LMS\PostTypes\Course::POST_TYPE);
		if (!$course instanceof \WP_Post) {
			\WP_CLI::error(sprintf('No course "%s".', $args[0]));
		}

		$what = (string) ($assoc_args['node'] ?? '');
		if ($what !== '') {
			if ($what === 'course') {
				$node = \ForWP\LMS\Frontend\CourseSchema::build($course);
			} else {
				$post = get_page_by_path(sanitize_title($what), OBJECT, [\ForWP\LMS\PostTypes\Module::POST_TYPE, \ForWP\LMS\PostTypes\Lesson::POST_TYPE]);
				if (!$post instanceof \WP_Post) {
					\WP_CLI::error(sprintf('No module or lesson "%s".', $what));
				}
				$node = $post->post_type === \ForWP\LMS\PostTypes\Module::POST_TYPE
					? \ForWP\LMS\Frontend\CourseSchema::buildModule($post)
					: \ForWP\LMS\Frontend\LessonSchema::build($post);
			}
			\WP_CLI::line((string) wp_json_encode($node, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
			return;
		}

		$errors = 0;
		foreach (\ForWP\LMS\Frontend\SchemaCheck::course($course) as [$level, $text]) {
			if ($level === 'error') {
				$errors++;
				\WP_CLI::warning('ERROR ' . $text);
			} elseif ($level === 'warning') {
				\WP_CLI::warning($text);
			} else {
				\WP_CLI::log($text);
			}
		}
		if ($errors > 0) {
			\WP_CLI::error(sprintf('%d error(s).', $errors));
		}
		\WP_CLI::success('JSON-LD graph is consistent.');
	}

	/**
	 * Resolve author: ID, login or email; default — first administrator.
	 */
	private function author(string $value): int
	{
		if ($value !== '') {
			$user = is_numeric($value)
				? get_user_by('id', (int) $value)
				: (get_user_by('login', $value) ?: get_user_by('email', $value));
			if (!$user) {
				\WP_CLI::error(sprintf('Unknown author "%s".', $value));
			}
			return (int) $user->ID;
		}

		$admins = get_users(['role' => 'administrator', 'orderby' => 'ID', 'order' => 'ASC', 'number' => 1, 'fields' => 'ID']);
		return (int) ($admins[0] ?? 0);
	}

	/**
	 * Last hub commit touching the course directory; "-dirty" when it has uncommitted changes.
	 * Empty when the directory is not under git. Warns when it is not committed.
	 */
	private function hubCommit(string $dir): string
	{
		if (!function_exists('exec') || !is_dir($dir)) {
			return '';
		}

		$git = 'git -C ' . escapeshellarg($dir);
		$hash = [];
		$code = 0;
		// meta.json is written by 4wp-drive (import state) — not part of the course content.
		$pathspec = ' -- . ' . escapeshellarg(':(exclude)meta.json');
		exec($git . ' log -1 --format=%h' . $pathspec . ' 2>/dev/null', $hash, $code);
		$hash = $code === 0 ? trim($hash[0] ?? '') : '';

		$dirty = [];
		exec($git . ' status --porcelain' . $pathspec . ' 2>/dev/null', $dirty);

		if ($hash === '' || $dirty) {
			\WP_CLI::warning('Course package has uncommitted changes in the hub — git is the source of truth.');
		}

		if ($hash === '') {
			return $dirty ? 'uncommitted' : '';
		}

		return $dirty ? $hash . '-dirty' : $hash;
	}
}
