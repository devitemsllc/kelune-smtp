<?php
/**
 * Hand-rolled PSR-4 autoloader for KeluneSmtp\ → includes/.
 *
 * @package KeluneSmtp
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
	exit;
}

spl_autoload_register(
	static function (string $class): void {
		$prefix = 'KeluneSmtp\\';
		$len = strlen($prefix);

		if (strncmp($prefix, $class, $len) !== 0) {
			return;
		}

		$relative = substr($class, $len);
		$file = KELUNE_SMTP_PATH . 'includes/' . str_replace('\\', '/', $relative) . '.php';

		if (is_readable($file)) {
			require_once $file;
		}
	}
);
