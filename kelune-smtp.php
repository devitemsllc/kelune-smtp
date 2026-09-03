<?php
/**
 * Plugin Name: Kelune SMTP
 * Plugin URI: https://wordpress.org/plugins/kelune-smtp/
 * Description: Reliable WordPress email delivery through SMTP, Amazon SES, Mailgun, and SendGrid, with multiple connections, email logs, and health checks.
 * Version: 1.0.0
 * Author: Devitems
 * Author URI: https://devitems.com
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: kelune-smtp
 * Domain Path: /languages
 * Requires at least: 6.6
 * Requires PHP: 7.4
 *
 * @package KeluneSmtp
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
	exit;
}

define('KELUNE_SMTP_VERSION', '1.0.0');
define('KELUNE_SMTP_FILE', __FILE__);
define('KELUNE_SMTP_PATH', plugin_dir_path(__FILE__));
define('KELUNE_SMTP_URL', plugin_dir_url(__FILE__));
define('KELUNE_SMTP_BASENAME', plugin_basename(__FILE__));
define('KELUNE_SMTP_DB_VERSION', '1.0.0');

/**
 * Abort early when the host fails the declared PHP / WordPress floors.
 *
 * @return bool True when requirements are met.
 */
function kelune_smtp_requirements_met(): bool {
	global $wp_version;

	$php_ok = version_compare(PHP_VERSION, '7.4', '>=');
	$wp_ok = isset($wp_version) && version_compare($wp_version, '6.6', '>=');

	if ($php_ok && $wp_ok) {
		return true;
	}

	add_action(
		'admin_notices',
		static function () use ($php_ok, $wp_ok): void {
			if (!current_user_can('activate_plugins')) {
				return;
			}

			$messages = array();
			if (!$php_ok) {
				$messages[] = sprintf(
					/* translators: 1: required PHP version, 2: current PHP version */
					__('Kelune SMTP requires PHP %1$s or higher. You are running PHP %2$s.', 'kelune-smtp'),
					'7.4',
					PHP_VERSION
				);
			}
			if (!$wp_ok) {
				global $wp_version;
				$messages[] = sprintf(
					/* translators: 1: required WordPress version, 2: current WordPress version */
					__('Kelune SMTP requires WordPress %1$s or higher. You are running WordPress %2$s.', 'kelune-smtp'),
					'6.6',
					(string) $wp_version
				);
			}

			echo '<div class="notice notice-error">';
			foreach ($messages as $message) {
				echo '<p>' . esc_html($message) . '</p>';
			}
			echo '</div>';
		}
	);

	return false;
}

require_once KELUNE_SMTP_PATH . 'autoload.php';

register_activation_hook(__FILE__, array('KeluneSmtp\\Core\\Activator', 'activate'));
register_deactivation_hook(__FILE__, array('KeluneSmtp\\Core\\Deactivator', 'deactivate'));

/**
 * Boot the plugin once WordPress is ready and requirements are met.
 */
function kelune_smtp_boot(): void {
	if (!kelune_smtp_requirements_met()) {
		return;
	}

	KeluneSmtp\Core\Plugin::instance()->boot();
}

add_action('plugins_loaded', 'kelune_smtp_boot');
