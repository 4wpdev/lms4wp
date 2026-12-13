<?php
/**
 * Course Post Type
 *
 * Handles course post type registration and functionality
 *
 * @package ForWP\LMS\PostTypes
 */

namespace ForWP\LMS\PostTypes;

// Prevent direct access
if (!defined('ABSPATH')) {
	exit;
}

/**
 * Course post type class
 */
class Course
{
	/**
	 * Post type slug
	 */
	const POST_TYPE = 'lms_course';

	/**
	 * Initialize course post type
	 */
	public static function init(): void
	{
		$self = new self();
		add_action('init', [$self, 'registerPostType'], 10);
		add_action('init', [$self, 'registerTaxonomies'], 10);
		add_action('add_meta_boxes', [$self, 'addMetaBoxes']);
		add_action('save_post_' . self::POST_TYPE, [$self, 'saveMetaBoxes'], 10, 2);
	}

	/**
	 * Register course post type
	 */
	public function registerPostType(): void
	{
		$labels = [
			'name'                  => _x('Courses', 'Post type general name', 'lms4wp'),
			'singular_name'         => _x('Course', 'Post type singular name', 'lms4wp'),
			'menu_name'             => _x('Courses', 'Admin Menu text', 'lms4wp'),
			'name_admin_bar'        => _x('Course', 'Add New on Toolbar', 'lms4wp'),
			'add_new'               => __('Add New', 'lms4wp'),
			'add_new_item'          => __('Add New Course', 'lms4wp'),
			'new_item'              => __('New Course', 'lms4wp'),
			'edit_item'             => __('Edit Course', 'lms4wp'),
			'view_item'             => __('View Course', 'lms4wp'),
			'all_items'             => __('All Courses', 'lms4wp'),
			'search_items'          => __('Search Courses', 'lms4wp'),
			'parent_item_colon'     => __('Parent Courses:', 'lms4wp'),
			'not_found'             => __('No courses found.', 'lms4wp'),
			'not_found_in_trash'    => __('No courses found in Trash.', 'lms4wp'),
			'featured_image'        => _x('Course Cover Image', 'Overrides the "Featured Image" phrase', 'lms4wp'),
			'set_featured_image'    => _x('Set cover image', 'Overrides the "Set featured image" phrase', 'lms4wp'),
			'remove_featured_image' => _x('Remove cover image', 'Overrides the "Remove featured image" phrase', 'lms4wp'),
			'use_featured_image'    => _x('Use as cover image', 'Overrides the "Use as featured image" phrase', 'lms4wp'),
			'archives'              => _x('Course archives', 'The post type archive label used in nav menus', 'lms4wp'),
			'insert_into_item'      => _x('Insert into course', 'Overrides the "Insert into post"/"Insert into page" phrase', 'lms4wp'),
			'uploaded_to_this_item' => _x('Uploaded to this course', 'Overrides the "Uploaded to this post"/"Uploaded to this page" phrase', 'lms4wp'),
			'filter_items_list'     => _x('Filter courses list', 'Screen reader text for the filter links', 'lms4wp'),
			'items_list_navigation' => _x('Courses list navigation', 'Screen reader text for the pagination', 'lms4wp'),
			'items_list'            => _x('Courses list', 'Screen reader text for the items list', 'lms4wp'),
		];

		$args = [
			'labels'             => $labels,
			'public'             => true,
			'publicly_queryable' => true,
			'show_ui'            => true,
			'show_in_menu'       => true, // Show as separate menu
			'show_in_rest'       => true,
			'query_var'          => true,
			'rewrite'            => ['slug' => 'courses'],
			'capability_type'    => 'lms_course',
			'map_meta_cap'       => true,
			'has_archive'        => true,
			'hierarchical'       => true, // Allow parent courses (sub-courses)
			'menu_position'      => 27, // After LMS4WP (26)
			'menu_icon'          => 'dashicons-book',
			'supports'           => [
				'title',
				'editor',
				'excerpt',
				'thumbnail',
				'page-attributes', // For parent/child relationship
				'comments',
				'revisions',
			],
			'taxonomies'         => [
				'lms_direction', // Course direction/category
				'lms_level',     // Course level (junior/middle/senior)
			],
		];

		register_post_type(self::POST_TYPE, $args);
	}

	/**
	 * Register taxonomies for courses
	 */
	public function registerTaxonomies(): void
	{
		// Course Direction (напрямки)
		$direction_labels = [
			'name'              => _x('Directions', 'Taxonomy general name', 'lms4wp'),
			'singular_name'     => _x('Direction', 'Taxonomy singular name', 'lms4wp'),
			'search_items'      => __('Search Directions', 'lms4wp'),
			'all_items'         => __('All Directions', 'lms4wp'),
			'parent_item'       => __('Parent Direction', 'lms4wp'),
			'parent_item_colon' => __('Parent Direction:', 'lms4wp'),
			'edit_item'         => __('Edit Direction', 'lms4wp'),
			'update_item'       => __('Update Direction', 'lms4wp'),
			'add_new_item'      => __('Add New Direction', 'lms4wp'),
			'new_item_name'     => __('New Direction Name', 'lms4wp'),
			'menu_name'         => __('Directions', 'lms4wp'),
		];

		register_taxonomy(
			'lms_direction',
			[self::POST_TYPE],
			[
				'hierarchical'      => true,
				'labels'            => $direction_labels,
				'show_ui'           => true,
				'show_admin_column' => true,
				'show_in_rest'      => true,
				'query_var'         => true,
				'rewrite'           => ['slug' => 'course-direction'],
			]
		);

		// Course Level (рівні: junior/middle/senior)
		$level_labels = [
			'name'              => _x('Levels', 'Taxonomy general name', 'lms4wp'),
			'singular_name'     => _x('Level', 'Taxonomy singular name', 'lms4wp'),
			'search_items'      => __('Search Levels', 'lms4wp'),
			'all_items'         => __('All Levels', 'lms4wp'),
			'parent_item'       => __('Parent Level', 'lms4wp'),
			'parent_item_colon' => __('Parent Level:', 'lms4wp'),
			'edit_item'         => __('Edit Level', 'lms4wp'),
			'update_item'       => __('Update Level', 'lms4wp'),
			'add_new_item'      => __('Add New Level', 'lms4wp'),
			'new_item_name'     => __('New Level Name', 'lms4wp'),
			'menu_name'         => __('Levels', 'lms4wp'),
		];

		register_taxonomy(
			'lms_level',
			[self::POST_TYPE, Lesson::POST_TYPE],
			[
				'hierarchical'      => true,
				'labels'            => $level_labels,
				'show_ui'           => true,
				'show_admin_column' => true,
				'show_in_rest'      => true,
				'query_var'         => true,
				'rewrite'           => ['slug' => 'course-level'],
			]
		);

		// Tags for courses and lessons (hub front-matter "tags").
		register_taxonomy(
			'lms_tag',
			[self::POST_TYPE, Lesson::POST_TYPE],
			[
				'hierarchical'      => false,
				'labels'            => [
					'name'          => _x('Course Tags', 'Taxonomy general name', 'lms4wp'),
					'singular_name' => _x('Course Tag', 'Taxonomy singular name', 'lms4wp'),
					'menu_name'     => __('Tags', 'lms4wp'),
					'add_new_item'  => __('Add New Tag', 'lms4wp'),
					'search_items'  => __('Search Tags', 'lms4wp'),
				],
				'show_ui'           => true,
				'show_admin_column' => true,
				'show_in_rest'      => true,
				'query_var'         => true,
				'rewrite'           => ['slug' => 'course-tag'],
			]
		);
	}

	/**
	 * Add meta boxes for course
	 */
	public function addMetaBoxes(): void
	{
		add_meta_box(
			'lms4wp_course_settings',
			__('Course Settings', 'lms4wp'),
			[$this, 'renderMetaBox'],
			self::POST_TYPE,
			'normal',
			'high'
		);
	}

	/**
	 * Render course meta box
	 *
	 * @param \WP_Post $post Current post object
	 */
	public function renderMetaBox(\WP_Post $post): void
	{
		wp_nonce_field('lms4wp_course_meta', 'lms4wp_course_meta_nonce');

		$woocommerce_product_id = get_post_meta($post->ID, '_lms4wp_woocommerce_product_id', true);
		$guest_lessons = \ForWP\LMS\Content\LessonAccess::guestLessons($post->ID);
		// Prerequisites come from the course Markdown (front-matter) only: read-only here.
		$prerequisites = \ForWP\LMS\Content\CourseRelations::prerequisites($post->ID);
		?>
		<table class="form-table">
			<tr>
				<th scope="row">
					<label for="lms4wp_guest_lessons">
						<?php esc_html_e('Guest access', 'lms4wp'); ?>
					</label>
				</th>
				<td>
					<input type="number" min="0" step="1" class="small-text" name="lms4wp_guest_lessons" id="lms4wp_guest_lessons" value="<?php echo esc_attr((string) $guest_lessons); ?>">
					<p class="description">
						<?php esc_html_e('First lessons open without sign-in. The first import takes "guest_lessons" from the course Markdown; reimport keeps the value set here.', 'lms4wp'); ?>
					</p>
				</td>
			</tr>
			<tr>
				<th scope="row">
					<label for="lms4wp_planned_lessons">
						<?php esc_html_e('Planned lessons', 'lms4wp'); ?>
					</label>
				</th>
				<td>
					<input type="number" min="0" step="1" class="small-text" name="lms4wp_planned_lessons" id="lms4wp_planned_lessons" value="<?php echo esc_attr((string) get_post_meta($post->ID, \ForWP\LMS\Content\CourseData::META_PLANNED_LESSONS, true)); ?>">
					<p class="description">
						<?php esc_html_e('Full number of lessons in the finished course: the page shows "3 of 40 lessons" until all are published. Empty: only published lessons. "planned_lessons" in the course Markdown overwrites this on reimport.', 'lms4wp'); ?>
					</p>
				</td>
			</tr>
			<tr>
				<th scope="row">
					<label for="lms4wp_woocommerce_product_id">
						<?php esc_html_e('WooCommerce Product', 'lms4wp'); ?>
					</label>
				</th>
				<td>
					<?php if (class_exists('WooCommerce')) : ?>
						<select name="lms4wp_woocommerce_product_id" id="lms4wp_woocommerce_product_id" style="width: 100%;">
							<option value=""><?php esc_html_e('— Select Product —', 'lms4wp'); ?></option>
							<?php
							$products = wc_get_products(['limit' => -1]);
							foreach ($products as $product) {
								$selected = selected($woocommerce_product_id, $product->get_id(), false);
								printf(
									'<option value="%d"%s>%s</option>',
									esc_attr($product->get_id()),
									$selected,
									esc_html($product->get_name())
								);
							}
							?>
						</select>
						<p class="description">
							<?php esc_html_e('Associate this course with a WooCommerce product for selling.', 'lms4wp'); ?>
						</p>
					<?php else : ?>
						<p class="description">
							<?php esc_html_e('WooCommerce is not installed. Install WooCommerce to sell courses.', 'lms4wp'); ?>
						</p>
					<?php endif; ?>
				</td>
			</tr>
			<tr>
				<th scope="row">
					<label for="lms4wp_prerequisites">
						<?php esc_html_e('Prerequisites', 'lms4wp'); ?>
					</label>
				</th>
				<td>
					<?php if ($prerequisites) : ?>
						<?php echo esc_html(implode(', ', wp_list_pluck($prerequisites, 'post_title'))); ?>
					<?php else : ?>
						&mdash;
					<?php endif; ?>
					<p class="description">
						<?php esc_html_e('Set by front-matter "prerequisites" (course slugs) in the course Markdown.', 'lms4wp'); ?>
					</p>
				</td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Save course meta boxes
	 *
	 * @param int      $post_id Post ID
	 * @param \WP_Post $post    Post object
	 */
	public function saveMetaBoxes(int $post_id, \WP_Post $post): void
	{
		// Verify nonce
		if (!isset($_POST['lms4wp_course_meta_nonce']) || !wp_verify_nonce($_POST['lms4wp_course_meta_nonce'], 'lms4wp_course_meta')) {
			return;
		}

		// Check autosave
		if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
			return;
		}

		// Check permissions
		if (!current_user_can('edit_post', $post_id)) {
			return;
		}

		// Guest access: editable here; reimport keeps it (CourseImporter::hasGuestLessons).
		if (isset($_POST['lms4wp_guest_lessons']) && $_POST['lms4wp_guest_lessons'] !== '') {
			update_post_meta($post_id, \ForWP\LMS\Content\LessonAccess::META_GUEST_LESSONS, absint($_POST['lms4wp_guest_lessons']));
		}

		if (isset($_POST['lms4wp_planned_lessons'])) {
			$planned = absint($_POST['lms4wp_planned_lessons']);
			if ($planned > 0) {
				update_post_meta($post_id, \ForWP\LMS\Content\CourseData::META_PLANNED_LESSONS, $planned);
			} else {
				delete_post_meta($post_id, \ForWP\LMS\Content\CourseData::META_PLANNED_LESSONS);
			}
		}

		// Prerequisites come from Markdown only; here — the sales link.
		if (isset($_POST['lms4wp_woocommerce_product_id'])) {
			$product_id = absint($_POST['lms4wp_woocommerce_product_id']);
			if ($product_id > 0) {
				update_post_meta($post_id, '_lms4wp_woocommerce_product_id', $product_id);
			} else {
				delete_post_meta($post_id, '_lms4wp_woocommerce_product_id');
			}
		}
	}
}

