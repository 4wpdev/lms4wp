<?php
/**
 * WP-CLI: wp lms4wp author import <file>
 *
 * @package ForWP\LMS\CLI
 */

namespace ForWP\LMS\CLI;

use ForWP\LMS\Content\AuthorProfile;

class AuthorCommand
{
	/**
	 * Import an author profile from the content hub (authors/<login>.md) into the WP user.
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : Markdown file, e.g. ~/4wp-publish-hub/LMS4WP/authors/adovgun.md
	 *
	 * ## EXAMPLES
	 *
	 *     wp lms4wp author import ~/4wp-publish-hub/LMS4WP/authors/adovgun.md
	 *
	 * @param array<int, string> $args Positional arguments.
	 */
	public function import(array $args): void
	{
		$result = AuthorProfile::import($args[0]);
		if (is_wp_error($result)) {
			\WP_CLI::error($result->get_error_message());
		}
		\WP_CLI::success(sprintf('Author profile imported for user #%d: %s', $result, get_author_posts_url($result)));
	}
}
