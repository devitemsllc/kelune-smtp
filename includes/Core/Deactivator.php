<?php
/**
 * Plugin deactivation.
 *
 * @package KeluneSmtp
 */

declare(strict_types=1);

namespace KeluneSmtp\Core;

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Runs on plugin deactivation. Does not delete stored data.
 */
final class Deactivator {

	/**
	 * Deactivate the plugin.
	 */
	public static function deactivate(): void {
		wp_clear_scheduled_hook('kelune_smtp_daily_tasks');
	}
}
