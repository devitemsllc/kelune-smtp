<?php
/**
 * Connection data object.
 *
 * @package KeluneSmtp
 */

declare(strict_types=1);

namespace KeluneSmtp\Models;

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Plain connection model.
 */
final class Connection {

	/** @var int */
	public $id = 0;

	/** @var string */
	public $title = '';

	/** @var string */
	public $provider = '';

	/** @var string */
	public $sender_email = '';

	/** @var string */
	public $sender_name = '';

	/** @var int */
	public $force_from_email = 1;

	/** @var int */
	public $force_from_name = 0;

	/** @var int */
	public $return_path = 1;

	/** @var array<string,mixed> */
	public $settings = array();

	/** @var int */
	public $is_active = 1;

	/** @var string */
	public $health_status = 'unknown';

	/** @var string */
	public $health_message = '';

	/** @var string|null */
	public $health_checked_at = null;

	/** @var string|null */
	public $last_used_at = null;

	/** @var string */
	public $created_at = '';

	/** @var string */
	public $updated_at = '';

	/**
	 * Hydrate from a DB row.
	 *
	 * @param object|array<string,mixed> $row Row.
	 */
	public static function fromRow($row): self {
		$data = is_object($row) ? get_object_vars($row) : $row;
		$m = new self();

		$m->id = isset($data['id']) ? (int) $data['id'] : 0;
		$m->title = (string) ($data['title'] ?? '');
		$m->provider = (string) ($data['provider'] ?? '');
		$m->sender_email = (string) ($data['sender_email'] ?? '');
		$m->sender_name = (string) ($data['sender_name'] ?? '');
		$m->force_from_email = isset($data['force_from_email']) ? (int) $data['force_from_email'] : 1;
		$m->force_from_name = isset($data['force_from_name']) ? (int) $data['force_from_name'] : 0;
		$m->return_path = isset($data['return_path']) ? (int) $data['return_path'] : 1;
		$m->is_active = isset($data['is_active']) ? (int) $data['is_active'] : 1;
		$m->health_status = (string) ($data['health_status'] ?? 'unknown');
		$m->health_message = (string) ($data['health_message'] ?? '');
		$m->health_checked_at = isset($data['health_checked_at']) ? $data['health_checked_at'] : null;
		$m->last_used_at = isset($data['last_used_at']) ? $data['last_used_at'] : null;
		$m->created_at = (string) ($data['created_at'] ?? '');
		$m->updated_at = (string) ($data['updated_at'] ?? '');

		$settings = $data['settings'] ?? array();
		if (is_string($settings) && '' !== $settings) {
			$decoded = json_decode($settings, true);
			$m->settings = is_array($decoded) ? $decoded : array();
		} elseif (is_array($settings)) {
			$m->settings = $settings;
		}

		return $m;
	}

	/**
	 * Array representation (secrets still present — mask at API boundary).
	 *
	 * @return array<string,mixed>
	 */
	public function toArray(): array {
		return array(
			'id' => $this->id,
			'title' => $this->title,
			'provider' => $this->provider,
			'sender_email' => $this->sender_email,
			'sender_name' => $this->sender_name,
			'force_from_email' => (bool) $this->force_from_email,
			'force_from_name' => (bool) $this->force_from_name,
			'return_path' => (bool) $this->return_path,
			'settings' => $this->settings,
			'is_active' => (bool) $this->is_active,
			'health_status' => $this->health_status,
			'health_message' => $this->health_message,
			'health_checked_at' => $this->health_checked_at,
			'last_used_at' => $this->last_used_at,
			'created_at' => $this->created_at,
			'updated_at' => $this->updated_at,
		);
	}
}
