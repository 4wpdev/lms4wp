<?php
/**
 * Author page blocks (template "author", data from authors/<login>.md):
 *
 * - lms4wp/author-profile — photo, name, job title, summary, profiles, bio, topics
 * - lms4wp/author-courses — published courses of the author (front-matter "author")
 *
 * Plus ProfilePage JSON-LD (mainEntity Person) on author archives.
 *
 * @package ForWP\LMS\Blocks
 */

namespace ForWP\LMS\Blocks;

use ForWP\LMS\Content\AuthorProfile;
use ForWP\LMS\Content\CourseStructure;
use ForWP\LMS\Frontend\Icons;

final class AuthorBlocks
{
	public static function init(): void
	{
		add_action('init', [self::class, 'register'], 21);
		add_action('wp_head', [self::class, 'printSchema'], 30);
	}

	public static function register(): void
	{
		$blocks = [
			'author-profile' => [__('Author Profile', 'lms4wp'), 'renderProfile'],
			'author-courses' => [__('Author Courses', 'lms4wp'), 'renderCourses'],
		];
		foreach ($blocks as $name => [$title, $callback]) {
			register_block_type('lms4wp/' . $name, [
				'api_version'     => 3,
				'title'           => $title,
				'category'        => 'widgets',
				'icon'            => 'admin-users',
				'attributes'      => [],
				'supports'        => ['html' => false, 'align' => ['wide', 'full']],
				'style_handles'   => [CourseBlocks::STYLE],
				'render_callback' => [self::class, $callback],
			]);
		}
	}

	private static function userId(): int
	{
		$user = get_queried_object();
		return $user instanceof \WP_User ? $user->ID : 0;
	}

	public static function renderProfile(): string
	{
		$user_id = self::userId();
		if ($user_id === 0) {
			return '';
		}
		$p = AuthorProfile::get($user_id);

		$links = '';
		foreach ($p['same_as'] as $url) {
			$host = (string) wp_parse_url($url, PHP_URL_HOST);
			$label = ucfirst(preg_replace('/^www\.|\.(com|org|dev|io|net)$/', '', $host) ?? $host);
			$links .= '<a class="lms4wp-author__link" href="' . esc_url($url) . '" target="_blank" rel="noopener me">' . Icons::svg('arrow-right', 14) . '<span>' . esc_html($label) . '</span></a>';
		}
		$topics = '';
		foreach ($p['knows_about'] as $topic) {
			$topics .= '<li>' . esc_html($topic) . '</li>';
		}

		$html = '<div class="lms4wp-author__head">'
			. '<img class="lms4wp-author__photo" src="' . esc_url($p['image']) . '" width="128" height="128" alt="' . esc_attr($p['name']) . '">'
			. '<div class="lms4wp-author__intro">'
			. '<h1 class="lms4wp-author__name">' . esc_html($p['name']) . '</h1>'
			. ($p['job_title'] !== '' ? '<p class="lms4wp-author__job">' . esc_html($p['job_title']) . '</p>' : '')
			. ($p['summary'] !== '' ? '<p class="lms4wp-author__summary">' . esc_html($p['summary']) . '</p>' : '')
			. ($links !== '' ? '<div class="lms4wp-author__links">' . $links . '</div>' : '')
			. '</div></div>'
			. ($p['bio'] !== '' ? '<div class="lms4wp-author__bio">' . wp_kses_post($p['bio']) . '</div>' : '')
			. ($topics !== '' ? '<ul class="lms4wp-author__topics">' . $topics . '</ul>' : '');

		return sprintf('<section %s>%s</section>', get_block_wrapper_attributes(['class' => 'lms4wp-author']), $html);
	}

	public static function renderCourses(): string
	{
		$user_id = self::userId();
		$courses = $user_id > 0 ? AuthorProfile::courses($user_id) : [];
		if (!$courses) {
			return '';
		}
		$html = '<h2 class="lms4wp-module-related__heading">' . esc_html__('Courses', 'lms4wp') . '</h2><ul class="lms4wp-module-related__list">';
		foreach ($courses as $course) {
			$image = get_the_post_thumbnail($course, 'medium_large', ['class' => 'lms4wp-related-card__image', 'loading' => 'lazy', 'alt' => '']);
			$modules = count(CourseStructure::modules($course->ID));
			$html .= sprintf(
				'<li class="lms4wp-related-card"><a href="%s">%s<span class="lms4wp-related-card__body"><span class="lms4wp-related-card__title">%s</span><span class="lms4wp-related-card__desc">%s</span><span class="lms4wp-related-card__facts"><span>%s%s</span></span></span></a></li>',
				esc_url((string) get_permalink($course)),
				$image !== '' ? $image : '<span class="lms4wp-related-card__image is-placeholder">' . Icons::svg('book-open', 32) . '</span>',
				esc_html(get_the_title($course)),
				esc_html(wp_trim_words(wp_strip_all_tags((string) $course->post_excerpt), 22)),
				Icons::svg('layers', 14),
				/* translators: %d: number of modules */
				esc_html(sprintf(_n('%d module', '%d modules', $modules, 'lms4wp'), $modules))
			);
		}
		$html .= '</ul>';
		return sprintf('<section %s>%s</section>', get_block_wrapper_attributes(['class' => 'lms4wp-module-related lms4wp-author-courses']), $html);
	}

	public static function printSchema(): void
	{
		if (!is_author()) {
			return;
		}
		$user_id = self::userId();
		if ($user_id === 0) {
			return;
		}
		$person = AuthorProfile::person($user_id);
		$data = [
			'@context'   => 'https://schema.org',
			'@type'      => 'ProfilePage',
			'url'        => get_author_posts_url($user_id),
			'mainEntity' => $person,
		];
		echo '<script type="application/ld+json" class="lms4wp-author-schema">'
			. wp_json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
			. "</script>\n";
	}
}
