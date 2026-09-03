<?php
/**
 * Connection repository — all $wpdb access for connections.
 *
 * @package KeluneSmtp
 */

declare(strict_types=1);

namespace KeluneSmtp\Repositories;

use KeluneSmtp\Database\Migrator;
use KeluneSmtp\Models\Connection;
use KeluneSmtp\Services\Encryption;

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Persistence for connections.
 */
final class ConnectionRepository {

	/** @var Encryption */
	private $encryption;

	/** @var string[] */
	private $secretKeys = array( 'password', 'secret_key', 'api_key' );

	/**
	 * @param Encryption $encryption Encryption service.
	 */
	public function __construct(Encryption $encryption) {
		$this->encryption = $encryption;
	}

	/**
	 * Table name.
	 */
	private function table(): string {
		return Migrator::connectionsTable();
	}

	/**
	 * Find by id.
	 *
	 * @param int $id ID.
	 * @param bool $decryptSecrets Whether to decrypt settings secrets.
	 */
	public function find(int $id, bool $decryptSecrets = true): ?Connection {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table, no WP API for it, and admin screens need a fresh read.
		$row = $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id = %d', $this->table(), $id));
		if (!$row) {
			return null;
		}
		$conn = Connection::fromRow($row);
		if ($decryptSecrets) {
			$conn->settings = $this->decryptSettings($conn->settings);
		}
		return $conn;
	}

	/**
	 * Find active connection by sender email (case-insensitive).
	 *
	 * @param string $email Email.
	 */
	public function findBySenderEmail(string $email): ?Connection {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table, no WP API for it, and admin screens need a fresh read.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE LOWER(sender_email) = LOWER(%s) AND is_active = 1 LIMIT 1',
				$this->table(),
				$email
			)
		);
		if (!$row) {
			return null;
		}
		$conn = Connection::fromRow($row);
		$conn->settings = $this->decryptSettings($conn->settings);
		return $conn;
	}

	/**
	 * Find any connection (active or not) with this sender email, excluding an id.
	 *
	 * @param string $email Email.
	 * @param int $exclude_id Exclude id.
	 */
	public function findConflictBySenderEmail(string $email, int $exclude_id = 0): ?Connection {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table, no WP API for it, and admin screens need a fresh read.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE LOWER(sender_email) = LOWER(%s) AND id <> %d LIMIT 1',
				$this->table(),
				$email,
				$exclude_id
			)
		);
		return $row ? Connection::fromRow($row) : null;
	}

	/**
	 * Lowest-id active connection.
	 */
	public function findFirstActive(): ?Connection {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table, no WP API for it, and admin screens need a fresh read.
		$row = $wpdb->get_row(
			$wpdb->prepare('SELECT * FROM %i WHERE is_active = 1 ORDER BY id ASC LIMIT 1', $this->table())
		);
		if (!$row) {
			return null;
		}
		$conn = Connection::fromRow($row);
		$conn->settings = $this->decryptSettings($conn->settings);
		return $conn;
	}

	/**
	 * Count connections.
	 *
	 * @param array<string,mixed> $args Filters.
	 */
	public function count(array $args = array()): int {
		global $wpdb;
		$f = $this->filterValues($args);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table, no WP API for it, and admin screens need a fresh read.
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i'
				. " WHERE (%s = '' OR (title LIKE %s OR sender_email LIKE %s))"
				. " AND (%s = '' OR provider = %s)"
				. " AND (%s = '' OR is_active = %d)",
				array(
					$this->table(),
					$f['search'], $f['like'], $f['like'],
					$f['provider'], $f['provider'],
					$f['status'], $f['is_active'],
				)
			)
		);
	}

	/**
	 * Paginated list.
	 *
	 * @param array<string,mixed> $args Query args.
	 * @return Connection[]
	 */
	public function query(array $args = array()): array {
		global $wpdb;

		$page = max(1, (int) ($args['page'] ?? 1));
		$per_page = min(100, max(1, (int) ($args['per_page'] ?? 20)));
		$offset = ($page - 1) * $per_page;

		$orderby_allow = array( 'id', 'title', 'provider', 'sender_email', 'is_active', 'health_status', 'last_used_at', 'created_at', 'updated_at' );
		$orderby = (string) ($args['orderby'] ?? 'id');
		if (!in_array($orderby, $orderby_allow, true)) {
			$orderby = 'id';
		}
		$order = strtoupper((string) ($args['order'] ?? 'ASC'));
		$order = 'DESC' === $order ? 'DESC' : 'ASC';

		$f = $this->filterValues($args);

		// The sort direction cannot be a placeholder, so each value gets its own literal query.
		if ('ASC' === $order) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table, no WP API for it, and admin screens need a fresh read.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT * FROM %i'
					. " WHERE (%s = '' OR (title LIKE %s OR sender_email LIKE %s))"
					. " AND (%s = '' OR provider = %s)"
					. " AND (%s = '' OR is_active = %d)"
					. ' ORDER BY %i ASC LIMIT %d OFFSET %d',
					array(
						$this->table(),
						$f['search'], $f['like'], $f['like'],
						$f['provider'], $f['provider'],
						$f['status'], $f['is_active'],
						$orderby, $per_page, $offset,
					)
				)
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table, no WP API for it, and admin screens need a fresh read.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT * FROM %i'
					. " WHERE (%s = '' OR (title LIKE %s OR sender_email LIKE %s))"
					. " AND (%s = '' OR provider = %s)"
					. " AND (%s = '' OR is_active = %d)"
					. ' ORDER BY %i DESC LIMIT %d OFFSET %d',
					array(
						$this->table(),
						$f['search'], $f['like'], $f['like'],
						$f['provider'], $f['provider'],
						$f['status'], $f['is_active'],
						$orderby, $per_page, $offset,
					)
				)
			);
		}

		$out = array();
		foreach ($rows ?: array() as $row) {
			$conn = Connection::fromRow($row);
			$conn->settings = $this->decryptSettings($conn->settings);
			$out[] = $conn;
		}
		return $out;
	}

	/**
	 * All active connections.
	 *
	 * @return Connection[]
	 */
	public function allActive(): array {
		return $this->query(
			array(
				'status' => 'active',
				'per_page' => 500,
				'orderby' => 'id',
				'order' => 'ASC',
			)
		);
	}

	/**
	 * Insert a connection.
	 *
	 * @param array<string,mixed> $data Data.
	 * @return int|false Insert id or false.
	 */
	public function insert(array $data) {
		global $wpdb;
		$now = current_time('mysql', true);
		$settings = $this->encryptSettings((array) ($data['settings'] ?? array()));

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Plugin-owned table, no WP API for it.
		$result = $wpdb->insert(
			$this->table(),
			array(
				'title' => sanitize_text_field((string) ($data['title'] ?? '')),
				'provider' => sanitize_key((string) ($data['provider'] ?? '')),
				'sender_email' => sanitize_email((string) ($data['sender_email'] ?? '')),
				'sender_name' => sanitize_text_field((string) ($data['sender_name'] ?? '')),
				'force_from_email' => !empty($data['force_from_email']) ? 1 : 0,
				'force_from_name' => !empty($data['force_from_name']) ? 1 : 0,
				'return_path' => !empty($data['return_path']) ? 1 : 0,
				'settings' => wp_json_encode($settings),
				'is_active' => isset($data['is_active']) ? (int) (bool) $data['is_active'] : 1,
				'health_status' => 'unknown',
				'created_at' => $now,
				'updated_at' => $now,
			),
			array( '%s', '%s', '%s', '%s', '%d', '%d', '%d', '%s', '%d', '%s', '%s', '%s' )
		);

		return false === $result ? false : (int) $wpdb->insert_id;
	}

	/**
	 * Update a connection.
	 *
	 * @param int $id ID.
	 * @param array<string,mixed> $data Data (partial).
	 */
	public function update(int $id, array $data): bool {
		global $wpdb;

		$existing = $this->find($id, true);
		if (!$existing) {
			return false;
		}

		$fields = array( 'updated_at' => current_time('mysql', true) );
		$format = array( '%s' );

		$map = array(
			'title' => '%s',
			'provider' => '%s',
			'sender_email' => '%s',
			'sender_name' => '%s',
			'force_from_email' => '%d',
			'force_from_name' => '%d',
			'return_path' => '%d',
			'is_active' => '%d',
			'health_status' => '%s',
			'health_message' => '%s',
			'health_checked_at' => '%s',
			'last_used_at' => '%s',
		);

		foreach ($map as $key => $fmt) {
			if (!array_key_exists($key, $data)) {
				continue;
			}
			$value = $data[ $key ];
			if (in_array($key, array( 'force_from_email', 'force_from_name', 'return_path', 'is_active' ), true)) {
				$value = (int) (bool) $value;
			} elseif ('sender_email' === $key) {
				$value = sanitize_email((string) $value);
			} elseif (in_array($key, array( 'title', 'sender_name', 'health_status', 'health_message', 'provider' ), true)) {
				$value = 'provider' === $key ? sanitize_key((string) $value) : sanitize_text_field((string) $value);
			}
			$fields[ $key ] = $value;
			$format[] = $fmt;
		}

		if (array_key_exists('settings', $data) && is_array($data['settings'])) {
			$merged = $this->mergeSettingsKeepingSecrets($existing->settings, $data['settings']);
			$fields['settings'] = wp_json_encode($this->encryptSettings($merged));
			$format[] = '%s';
		} else {
			// Settings untouched, but a stored secret may still need a stronger wrapper.
			$stale = $this->rowWithStaleSecrets($id);
			if ($stale) {
				$fields['settings'] = wp_json_encode($this->encryptSettings($stale->settings));
				$format[] = '%s';
			}
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table, no WP API for it, and admin screens need a fresh read.
		$result = $wpdb->update($this->table(), $fields, array( 'id' => $id ), $format, array( '%d' ));
		return false !== $result;
	}

	/**
	 * Delete by id.
	 *
	 * @param int $id ID.
	 */
	public function delete(int $id): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table, no WP API for it, and admin screens need a fresh read.
		return false !== $wpdb->delete($this->table(), array( 'id' => $id ), array( '%d' ));
	}

	/**
	 * Bulk set active flag.
	 *
	 * @param int[] $ids IDs.
	 * @param int $active 1 or 0.
	 */
	public function setActiveBulk(array $ids, int $active): int {
		global $wpdb;
		$ids = array_values(array_filter(array_map('absint', $ids)));
		if (!$ids) {
			return 0;
		}
		$params = array_merge(array( $this->table(), $active, current_time('mysql', true) ), $ids);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table, no WP API for it, and admin screens need a fresh read.
		$wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET is_active = %d, updated_at = %s WHERE id IN (' . implode(',', array_fill(0, count($ids), '%d')) . ')',
				$params
			)
		);
		return (int) $wpdb->rows_affected;
	}

	/**
	 * Delete many.
	 *
	 * @param int[] $ids IDs.
	 */
	public function deleteBulk(array $ids): int {
		global $wpdb;
		$ids = array_values(array_filter(array_map('absint', $ids)));
		if (!$ids) {
			return 0;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table, no WP API for it, and admin screens need a fresh read.
		$wpdb->query(
			$wpdb->prepare(
				'DELETE FROM %i WHERE id IN (' . implode(',', array_fill(0, count($ids), '%d')) . ')',
				array_merge(array( $this->table() ), $ids)
			)
		);
		return (int) $wpdb->rows_affected;
	}

	/**
	 * Stamp last_used_at.
	 *
	 * @param int $id ID.
	 */
	public function touchLastUsed(int $id): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table, no WP API for it, and admin screens need a fresh read.
		$wpdb->update(
			$this->table(),
			array( 'last_used_at' => current_time('mysql', true) ),
			array( 'id' => $id ),
			array( '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Ordered replacements for the shared, literal filter clause.
	 *
	 * An empty term makes its group constantly true, which MySQL folds away.
	 *
	 * @param array<string,mixed> $args Args.
	 * @return array<string,mixed>
	 */
	private function filterValues(array $args): array {
		$search = !empty($args['search']) ? (string) $args['search'] : '';
		$like = '%' . $GLOBALS['wpdb']->esc_like($search) . '%';
		$provider = !empty($args['provider']) ? sanitize_key((string) $args['provider']) : '';

		$status = '';
		$is_active = 0;
		if (isset($args['status']) && 'active' === $args['status']) {
			$status = 'active';
			$is_active = 1;
		} elseif (isset($args['status']) && 'inactive' === $args['status']) {
			$status = 'inactive';
			$is_active = 0;
		}

		return array(
			'search' => $search,
			'like' => $like,
			'provider' => $provider,
			'status' => $status,
			'is_active' => $is_active,
		);
	}

	/**
	 * The raw row when a secret uses a weaker format than this host supports, else null.
	 *
	 * @param int $id Connection ID.
	 */
	private function rowWithStaleSecrets(int $id): ?Connection {
		$raw = $this->find($id, false);
		if (!$raw) {
			return null;
		}

		foreach ($this->secretKeys as $key) {
			$value = $raw->settings[ $key ] ?? '';
			if (is_string($value) && '' !== $value && $this->encryption->needsRewrap($value)) {
				return $raw;
			}
		}

		return null;
	}

	/**
	 * Whether a decrypted value looks like a real secret rather than failed-decrypt noise.
	 *
	 * @param string $value Decrypted value.
	 */
	private function isPlausibleSecret(string $value): bool {
		// Valid UTF-8 (checked without requiring mbstring) and free of control characters.
		if (1 !== preg_match('//u', $value)) {
			return false;
		}
		return 1 !== preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value);
	}

	/**
	 * Encrypt secret fields in settings.
	 *
	 * @param array<string,mixed> $settings Settings.
	 * @return array<string,mixed>
	 */
	private function encryptSettings(array $settings): array {
		foreach ($this->secretKeys as $key) {
			if (empty($settings[ $key ]) || !is_string($settings[ $key ])) {
				continue;
			}

			$value = $settings[ $key ];

			if (!$this->encryption->isEncrypted($value)) {
				$settings[ $key ] = $this->encryption->encrypt($value);
				continue;
			}

			// Legacy CTR has no MAC, so a wrong key decrypts to garbage; implausible
			// plaintext is left as found rather than overwritten.
			if ($this->encryption->needsRewrap($value)) {
				$plain = $this->encryption->decrypt($value);
				if ('' !== $plain && $this->isPlausibleSecret($plain)) {
					$settings[ $key ] = $this->encryption->encrypt($plain);
				}
			}
		}
		return $settings;
	}

	/**
	 * Decrypt secret fields.
	 *
	 * @param array<string,mixed> $settings Settings.
	 * @return array<string,mixed>
	 */
	private function decryptSettings(array $settings): array {
		foreach ($this->secretKeys as $key) {
			if (!empty($settings[ $key ]) && is_string($settings[ $key ])) {
				$settings[ $key ] = $this->encryption->decrypt($settings[ $key ]);
			}
		}
		return $settings;
	}

	/**
	 * Merge incoming settings; empty secrets mean keep stored.
	 *
	 * @param array<string,mixed> $existing Existing decrypted.
	 * @param array<string,mixed> $incoming Incoming.
	 * @return array<string,mixed>
	 */
	private function mergeSettingsKeepingSecrets(array $existing, array $incoming): array {
		$merged = array_merge($existing, $incoming);
		foreach ($this->secretKeys as $key) {
			if (!array_key_exists($key, $incoming)) {
				continue;
			}
			if ('' === (string) $incoming[ $key ] || null === $incoming[ $key ]) {
				$merged[ $key ] = $existing[ $key ] ?? '';
			}
		}
		return $merged;
	}
}
