<?php
/**
 * Author profile from Markdown (authors/<login>.md in the content hub) — no admin editing.
 *
 * Front-matter:
 *   login: "adovgun"                         — WP user
 *   name: "Anatoliy Dovgun"
 *   job_title: "Full-stack WordPress developer"
 *   summary: "One line for the author header and Person.description"
 *   same_as: ["https://github.com/4wpdev"]   — profiles
 *   knows_about: ["WordPress", "Gutenberg"]
 *   image: "https://…/photo.jpg"              — optional, else Gravatar
 * Body: bio (Markdown).
 *
 * @package ForWP\LMS\Content
 */

namespace ForWP\LMS\Content;

use ForWP\LMS\Import\FrontMatter;
use ForWP\LMS\Import\MarkdownBlocks;
use ForWP\LMS\PostTypes\Course;

final class AuthorProfile
{
	const META = '_lms4wp_author_profile';

	/**
	 * @return int|\WP_Error User ID.
	 */
	public static function import(string $file)
	{
		if (!is_readable($file)) {
			return new \WP_Error('lms4wp_author_file', 'File not readable: ' . $file);
		}
		$doc = FrontMatter::parse((string) file_get_contents($file));
		$meta = $doc['meta'];
		$login = trim((string) ($meta['login'] ?? ''), "\"' ");
		$user = $login !== '' ? (get_user_by('login', $login) ?: get_user_by('slug', $login)) : false;
		if (!$user instanceof \WP_User) {
			return new \WP_Error('lms4wp_author_user', 'No WordPress user for login "' . $login . '".');
		}

		$text = static fn (string $key): string => sanitize_text_field(trim((string) ($meta[$key] ?? ''), "\"' "));
		$list = static fn (string $key): array => array_values(array_filter(array_map('sanitize_text_field', FrontMatter::listValue((string) ($meta[$key] ?? ''))), 'strlen'));

		$profile = [
			'name'        => $text('name'),
			'job_title'   => $text('job_title'),
			'summary'     => $text('summary'),
			'same_as'     => array_map('esc_url_raw', $list('same_as')),
			'knows_about' => $list('knows_about'),
			'image'       => esc_url_raw($text('image')),
			'bio'         => wp_kses_post(do_blocks(MarkdownBlocks::convert((string) $doc['body']))),
		];
		update_user_meta($user->ID, self::META, $profile);
		if ($profile['summary'] !== '') {
			update_user_meta($user->ID, 'description', $profile['summary']);
		}
		return $user->ID;
	}

	/**
	 * @return array{name: string, job_title: string, summary: string, same_as: string[], knows_about: string[], image: string, bio: string}
	 */
	public static function get(int $user_id): array
	{
		$user = get_userdata($user_id);
		$profile = (array) get_user_meta($user_id, self::META, true);
		return [
			'name'        => (string) ($profile['name'] ?? '') !== '' ? (string) $profile['name'] : ($user ? $user->display_name : ''),
			'job_title'   => (string) ($profile['job_title'] ?? ''),
			'summary'     => (string) ($profile['summary'] ?? ''),
			'same_as'     => (array) ($profile['same_as'] ?? []),
			'knows_about' => (array) ($profile['knows_about'] ?? []),
			'image'       => (string) ($profile['image'] ?? '') !== '' ? (string) $profile['image'] : (string) get_avatar_url($user_id, ['size' => 256]),
			'bio'         => (string) ($profile['bio'] ?? ''),
		];
	}

	/**
	 * schema.org Person of a user (also used inside Course JSON-LD).
	 *
	 * @return array<string, mixed>
	 */
	public static function person(int $user_id, array $extra_same_as = []): array
	{
		$user = get_userdata($user_id);
		$profile = self::get($user_id);
		$person = [
			'@type' => 'Person',
			'@id'   => get_author_posts_url($user_id) . '#person',
			'name'  => $profile['name'],
			'url'   => get_author_posts_url($user_id),
			'image' => $profile['image'],
		];
		if ($profile['job_title'] !== '') {
			$person['jobTitle'] = $profile['job_title'];
		}
		if ($profile['summary'] !== '') {
			$person['description'] = $profile['summary'];
		}
		$same_as = array_values(array_unique(array_filter(array_merge($profile['same_as'], $extra_same_as, [$user ? (string) $user->user_url : '']))));
		if ($same_as) {
			$person['sameAs'] = $same_as;
		}
		if ($profile['knows_about']) {
			$person['knowsAbout'] = $profile['knows_about'];
		}
		return $person;
	}

	/**
	 * Published courses whose front-matter "author" is this user.
	 *
	 * @return \WP_Post[]
	 */
	public static function courses(int $user_id): array
	{
		$user = get_userdata($user_id);
		if (!$user) {
			return [];
		}
		return get_posts([
			'post_type'      => Course::POST_TYPE,
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'orderby'        => 'title',
			'order'          => 'ASC',
			'meta_query'     => [[
				'key'     => '_lms4wp_author',
				'value'   => [$user->user_login, $user->user_nicename],
				'compare' => 'IN',
			]],
		]);
	}
}
