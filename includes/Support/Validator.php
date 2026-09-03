<?php
/**
 * Shared validation helpers.
 *
 * @package KeluneSmtp
 */

declare(strict_types=1);

namespace KeluneSmtp\Support;

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Input validation helpers used by REST and providers.
 */
final class Validator {

	/**
	 * Sanitize a yes/no flag to the stored string form.
	 *
	 * @param mixed $value Raw value.
	 */
	public static function yesNo($value): string {
		if (is_bool($value)) {
			return $value ? 'yes' : 'no';
		}
		$value = is_string($value) ? strtolower($value) : $value;
		return in_array($value, array('yes', '1', 1, 'true', 'on'), true) ? 'yes' : 'no';
	}

	/**
	 * Coerce to non-negative integer.
	 *
	 * @param mixed $value Raw.
	 */
	public static function absInt($value): int {
		return absint($value);
	}
}
