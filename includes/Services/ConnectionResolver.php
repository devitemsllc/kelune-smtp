<?php
/**
 * Default-connection resolution and From→connection routing.
 *
 * @package KeluneSmtp
 */

declare(strict_types=1);

namespace KeluneSmtp\Services;

use KeluneSmtp\Models\Connection;
use KeluneSmtp\Repositories\ConnectionRepository;

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Resolves the default connection and routes by From address.
 */
final class ConnectionResolver {

	/** @var SettingsService */
	private $settings;

	/** @var ConnectionRepository */
	private $connections;

	/** @var int|null|false Memo: false = unset, null = dormant, int = id. */
	private $defaultMemo = false;

	/**
	 * @param SettingsService $settings Settings.
	 * @param ConnectionRepository $connections Connections.
	 */
	public function __construct(SettingsService $settings, ConnectionRepository $connections) {
		$this->settings = $settings;
		$this->connections = $connections;
	}

	/**
	 * Resolved default connection id, or null when dormant (no active connection).
	 *
	 * Implements the exact §5 algorithm.
	 */
	public function getDefaultId(): ?int {
		if (false !== $this->defaultMemo) {
			return null === $this->defaultMemo ? null : (int) $this->defaultMemo;
		}

		$id = (int) $this->settings->get('default_connection_id', 0);
		if ($id > 0) {
			$row = $this->connections->find($id, false);
			if ($row && 1 === (int) $row->is_active) {
				$this->defaultMemo = $id;
				return $id;
			}
		}

		$first = $this->connections->findFirstActive();
		if ($first) {
			$this->settings->set('default_connection_id', $first->id);
			$this->defaultMemo = $first->id;
			return $first->id;
		}

		$this->defaultMemo = null;
		return null;
	}

	/**
	 * Clear the per-request memo (after mutations).
	 */
	public function flushMemo(): void {
		$this->defaultMemo = false;
	}

	/**
	 * Default connection model, or null.
	 */
	public function getDefault(): ?Connection {
		$id = $this->getDefaultId();
		return $id ? $this->connections->find($id, true) : null;
	}

	/**
	 * Whether the plugin is dormant (kill switch or no active connection).
	 *
	 * @return string|null Reason code: disabled|no_connection|null when active.
	 */
	public function dormantReason(): ?string {
		if (!$this->settings->isEnabled()) {
			return 'disabled';
		}
		if (null === $this->getDefaultId()) {
			return 'no_connection';
		}
		return null;
	}

	/**
	 * Whether dormant.
	 */
	public function isDormant(): bool {
		return null !== $this->dormantReason();
	}

	/**
	 * Resolve connection for an outbound mail.
	 *
	 * @param string $fromEmail From address on PHPMailer after filters.
	 * @param array<string,mixed> $atts Original wp_mail atts.
	 */
	public function resolveForEmail(string $fromEmail, array $atts = array()): ?Connection {
		/**
		 * Force a specific connection id (Email Test uses this).
		 *
		 * @param int|null $id Connection id or null.
		 * @param array<string,mixed> $atts Mail attributes.
		 */
		$forced = apply_filters('kelune_smtp/force_connection_id', null, $atts);
		if (is_int($forced) || (is_string($forced) && ctype_digit($forced))) {
			$conn = $this->connections->find((int) $forced, true);
			if ($conn && 1 === (int) $conn->is_active) {
				return $conn;
			}
		}

		$byFrom = '' !== $fromEmail ? $this->connections->findBySenderEmail($fromEmail) : null;

		/**
		 * Filter the connection chosen for an email.
		 *
		 * @param Connection|null $connection Resolved so far.
		 * @param string $fromEmail From address.
		 * @param array<string,mixed> $atts Mail attributes.
		 */
		$filtered = apply_filters('kelune_smtp/connection_for_email', $byFrom, $fromEmail, $atts);
		if ($filtered instanceof Connection) {
			return $filtered;
		}

		return $this->getDefault();
	}

	/**
	 * After delete: repair default and fallback ids.
	 *
	 * @param int $deletedId Deleted connection id.
	 */
	public function repairAfterDelete(int $deletedId): void {
		$default = (int) $this->settings->get('default_connection_id', 0);
		$fallback = (int) $this->settings->get('fallback_connection_id', 0);
		$patch = array();

		if ($fallback === $deletedId) {
			$patch['fallback_connection_id'] = 0;
		}
		if ($default === $deletedId) {
			$patch['default_connection_id'] = 0;
		}
		if ($patch) {
			$this->settings->update($patch);
		}

		$this->flushMemo();
		$this->getDefaultId(); // persist next active if any.
	}

	/**
	 * Set a connection as default (must be active).
	 *
	 * @param int $id Connection id.
	 */
	public function setDefault(int $id): bool {
		$conn = $this->connections->find($id, false);
		if (!$conn || 1 !== (int) $conn->is_active) {
			return false;
		}
		$this->settings->set('default_connection_id', $id);
		$this->flushMemo();
		return true;
	}
}
