<?php
/**
 * WP-CLI: wp lms4wp tag import <file|dir>
 *
 * @package ForWP\LMS\CLI
 */

namespace ForWP\LMS\CLI;

use ForWP\LMS\Content\TagProfile;

class TagCommand
{
	/**
	 * Import course tag landings from the content hub (tags/<slug>.md, or a whole tags/ folder).
	 *
	 * ## OPTIONS
	 *
	 * <path>
	 * : A tags/<slug>.md file or the tags/ folder.
	 *
	 * ## EXAMPLES
	 *
	 *     wp lms4wp tag import ~/4wp-publish-hub/LMS4WP/tags/github.md
	 *     wp lms4wp tag import ~/4wp-publish-hub/LMS4WP/tags
	 *
	 * @param array<int, string> $args Positional arguments.
	 */
	public function import(array $args): void
	{
		$path = rtrim($args[0], '/');
		$files = is_dir($path) ? (glob($path . '/*.md') ?: []) : [$path];
		foreach ($files as $file) {
			$result = TagProfile::import($file);
			if (is_wp_error($result)) {
				\WP_CLI::warning(basename($file) . ': ' . $result->get_error_message());
				continue;
			}
			\WP_CLI::log(sprintf('%s → term #%d %s', basename($file), $result, get_term_link($result, TagProfile::TAXONOMY)));
		}
		\WP_CLI::success(count($files) . ' file(s).');
	}
}
