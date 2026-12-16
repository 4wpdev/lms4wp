<?php
/**
 * LMS4WP settings (LMS4WP → Settings).
 *
 * - FAQ sections: H2 titles the course import treats as a FAQ section ("### question" + answer →
 *   4WP FAQ accordion). One title per line, case-insensitive. Read on every import and re-import.
 *
 * @package ForWP\LMS\Admin
 */

namespace ForWP\LMS\Admin;

// Prevent direct access
if (!defined('ABSPATH')) {
	exit;
}

final class Settings
{
	const GROUP = 'lms4wp_settings';
	const OPTION_FAQ_SECTIONS = 'lms4wp_faq_sections';
	const DEFAULT_FAQ_SECTIONS = ['Interview Questions', "Питання з інтерв'ю", 'FAQ'];

	public static function init(): void
	{
		add_action('admin_init', [self::class, 'register']);
	}

	public static function register(): void
	{
		register_setting(self::GROUP, self::OPTION_FAQ_SECTIONS, [
			'type'              => 'string',
			'sanitize_callback' => [self::class, 'sanitizeLines'],
			'default'           => implode("\n", self::DEFAULT_FAQ_SECTIONS),
		]);
	}

	public static function sanitizeLines($value): string
	{
		$lines = array_filter(array_map('sanitize_text_field', preg_split('/\R/', (string) $value) ?: []), 'strlen');
		return implode("\n", array_values(array_unique($lines)));
	}

	/**
	 * H2 titles that mark a FAQ section in imported lessons.
	 *
	 * @return string[]
	 */
	public static function faqSections(): array
	{
		$value = (string) get_option(self::OPTION_FAQ_SECTIONS, '');
		$lines = array_filter(array_map('trim', preg_split('/\R/', $value) ?: []), 'strlen');
		return $lines ? array_values($lines) : self::DEFAULT_FAQ_SECTIONS;
	}

	public static function render(): void
	{
		?>
		<div class="wrap">
			<h1><?php esc_html_e('LMS4WP Settings', 'lms4wp'); ?></h1>
			<form method="post" action="options.php">
				<?php settings_fields(self::GROUP); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="lms4wp-faq-sections"><?php esc_html_e('FAQ sections', 'lms4wp'); ?></label></th>
						<td>
							<textarea id="lms4wp-faq-sections" name="<?php echo esc_attr(self::OPTION_FAQ_SECTIONS); ?>" rows="5" class="large-text code"><?php echo esc_textarea(implode("\n", self::faqSections())); ?></textarea>
							<p class="description"><?php esc_html_e('Lesson H2 titles imported as a FAQ section, one per line. Each "### question" below such a title becomes a FAQ item. A first H3 with no text of its own (followed straight by another H3) stays a subheading. Applies on the next import or re-import.', 'lms4wp'); ?></p>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}
}
