<?php
/**
 * Settings option service.
 *
 * @package KeluneSmtp
 */

declare(strict_types=1);

namespace KeluneSmtp\Services;

use KeluneSmtp\Support\Validator;

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Single-option settings with defaults and partial merge.
 */
final class SettingsService {

	public const OPTION_KEY = 'kelune_smtp_settings';

	/**
	 * Request-local cache.
	 *
	 * @var array<string,mixed>|null
	 */
	private $cache = null;

	/**
	 * Default settings — single source of truth for every honoured key.
	 *
	 * @return array<string,mixed>
	 */
	public function defaults(): array {
		return array(
			'enabled' => 'yes',
			'default_connection_id' => 0,
			'fallback_connection_id' => 0,
			'log_emails' => 'yes',
			'log_body' => 'yes',
			'log_retention_days' => 14,
			'health_check' => 'yes',
			'send_as_plain_text_alt' => 'no',
		);
	}

	/**
	 * Merge missing defaults into the stored option.
	 */
	public function ensureDefaults(): void {
		$stored = get_option(self::OPTION_KEY, array());
		if (!is_array($stored)) {
			$stored = array();
		}
		$merged = array_merge($this->defaults(), $stored);
		update_option(self::OPTION_KEY, $merged, true);
		$this->cache = $merged;
	}

	/**
	 * All settings with defaults applied.
	 *
	 * @return array<string,mixed>
	 */
	public function all(): array {
		if (null !== $this->cache) {
			return $this->cache;
		}

		$stored = get_option(self::OPTION_KEY, array());
		if (!is_array($stored)) {
			$stored = array();
		}

		$this->cache = array_merge($this->defaults(), $stored);
		return $this->cache;
	}

	/**
	 * Get one setting.
	 *
	 * @param string $key Key.
	 * @param mixed $default Fallback.
	 * @return mixed
	 */
	public function get(string $key, $default = null) {
		$all = $this->all();
		return array_key_exists($key, $all) ? $all[ $key ] : $default;
	}

	/**
	 * Partial merge update.
	 *
	 * @param array<string,mixed> $partial Incoming keys.
	 * @return array<string,mixed> Updated settings.
	 */
	public function update(array $partial): array {
		$allowed = array_keys($this->defaults());
		$clean = array();

		foreach ($allowed as $key) {
			if (!array_key_exists($key, $partial)) {
				continue;
			}
			$clean[ $key ] = $this->sanitizeKey($key, $partial[ $key ]);
		}

		$merged = array_merge($this->all(), $clean);
		update_option(self::OPTION_KEY, $merged, true);
		$this->cache = $merged;

		return $merged;
	}

	/**
	 * Force-set a single key (used by ConnectionResolver repairs).
	 *
	 * @param string $key Key.
	 * @param mixed $value Value.
	 */
	public function set(string $key, $value): void {
		$this->update(array( $key => $value ));
	}

	/**
	 * Whether the master switch is on.
	 */
	public function isEnabled(): bool {
		return 'yes' === $this->get('enabled', 'yes');
	}

	/**
	 * Sanitize one settings key.
	 *
	 * @param string $key Key.
	 * @param mixed $value Raw value.
	 * @return mixed
	 */
	private function sanitizeKey(string $key, $value) {
		switch ($key) {
			case 'enabled':
			case 'log_emails':
			case 'log_body':
			case 'health_check':
			case 'send_as_plain_text_alt':
				return Validator::yesNo($value);
			case 'default_connection_id':
			case 'fallback_connection_id':
			case 'log_retention_days':
				return Validator::absInt($value);
			default:
				return $value;
		}
	}
}
