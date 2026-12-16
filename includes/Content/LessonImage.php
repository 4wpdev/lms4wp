<?php
/**
 * Lesson image fallback: a lesson with no featured image uses the PNG of its first diagram
 * (forwp/diagram "pngId", rendered by 4WP Advanced Code). The lesson cover, sharing previews
 * (og:image) and JSON-LD then show the image the lesson already has.
 *
 * A front-matter "image" (real featured image) always wins.
 *
 * @package ForWP\LMS\Content
 */

namespace ForWP\LMS\Content;

use ForWP\LMS\PostTypes\Lesson;

// Prevent direct access
if (!defined('ABSPATH')) {
	exit;
}

final class LessonImage
{
	/** @var array<int, int> */
	private static array $cache = [];

	public static function init(): void
	{
		add_filter('post_thumbnail_id', [self::class, 'fallback'], 10, 2);
		// Yoast keeps og:image in its indexable (built before the diagram PNG exists): add it on output.
		add_action('wpseo_add_opengraph_images', [self::class, 'addOpenGraphImage']);
		add_filter('wpseo_twitter_image', [self::class, 'twitterImage']);
	}

	/**
	 * @param object $images Yoast Open Graph image container.
	 */
	public static function addOpenGraphImage($images): void
	{
		$png_id = self::currentPng();
		if ($png_id > 0 && method_exists($images, 'has_images') && !$images->has_images() && method_exists($images, 'add_image_by_id')) {
			$images->add_image_by_id($png_id);
		}
	}

	/**
	 * @param string|false $image
	 * @return string|false
	 */
	public static function twitterImage($image)
	{
		if ($image) {
			return $image;
		}
		$png_id = self::currentPng();
		return $png_id > 0 ? (string) wp_get_attachment_image_url($png_id, 'full') : $image;
	}

	/**
	 * Diagram PNG of the lesson being viewed, only when it has no featured image of its own.
	 */
	private static function currentPng(): int
	{
		$post = is_singular(Lesson::POST_TYPE) ? get_queried_object() : null;
		if (!$post instanceof \WP_Post || (int) get_post_meta($post->ID, '_thumbnail_id', true) > 0) {
			return 0;
		}
		return self::diagramPng($post);
	}

	/**
	 * @param int|false $thumbnail_id
	 * @param \WP_Post|int|null $post
	 * @return int|false
	 */
	public static function fallback($thumbnail_id, $post)
	{
		if ($thumbnail_id) {
			return $thumbnail_id;
		}
		$post = get_post($post);
		if (!$post instanceof \WP_Post || $post->post_type !== Lesson::POST_TYPE) {
			return $thumbnail_id;
		}
		$png_id = self::diagramPng($post);
		return $png_id > 0 ? $png_id : $thumbnail_id;
	}

	/**
	 * Attachment ID of the first diagram PNG in the lesson (0 — none).
	 */
	public static function diagramPng(\WP_Post $post): int
	{
		if (isset(self::$cache[$post->ID])) {
			return self::$cache[$post->ID];
		}
		$found = 0;
		if (has_block('forwp/diagram', $post)) {
			$found = self::find(parse_blocks($post->post_content));
		}
		return self::$cache[$post->ID] = $found;
	}

	/**
	 * @param array<int, array<string, mixed>> $blocks
	 */
	private static function find(array $blocks): int
	{
		foreach ($blocks as $block) {
			if (($block['blockName'] ?? '') === 'forwp/diagram') {
				$png_id = absint($block['attrs']['pngId'] ?? 0);
				if ($png_id > 0 && wp_attachment_is_image($png_id)) {
					return $png_id;
				}
			}
			if (!empty($block['innerBlocks'])) {
				$png_id = self::find($block['innerBlocks']);
				if ($png_id > 0) {
					return $png_id;
				}
			}
		}
		return 0;
	}
}
