<?php
/**
 * Capability helper used by menu, REST, and notices.
 *
 * @package KeluneSmtp
 */

declare(strict_types=1);

namespace KeluneSmtp\Core;

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Shared capability resolution.
 */
final class Capabilities {

	/**
	 * Capability required to manage the plugin.
	 */
	public static function manage(): string {
		return 'manage_options';
	}

	/**
	 * Whether the current user can manage the plugin.
	 */
	public static function currentUserCanManage(): bool {
		return current_user_can(self::manage());
	}
}
