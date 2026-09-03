<?php
/**
 * Plugin activation.
 *
 * @package KeluneSmtp
 */

declare(strict_types=1);

namespace KeluneSmtp\Core;

use KeluneSmtp\Database\Migrator;
use KeluneSmtp\Services\SettingsService;

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Runs on plugin activation.
 */
final class Activator {

	/**
	 * Activate the plugin.
	 */
	public static function activate(): void {
		Migrator::migrate();

		$settings = new SettingsService();
		$current = get_option(SettingsService::OPTION_KEY, null);
		if (!is_array($current)) {
			add_option(SettingsService::OPTION_KEY, $settings->defaults(), '', true);
		} else {
			$settings->ensureDefaults();
		}

		if (!wp_next_scheduled('kelune_smtp_daily_tasks')) {
			wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'kelune_smtp_daily_tasks');
		}
	}
}
