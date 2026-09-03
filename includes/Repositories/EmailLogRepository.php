<?php
/**
 * Email log repository.
 *
 * @package KeluneSmtp
 */

declare(strict_types=1);

namespace KeluneSmtp\Repositories;

use KeluneSmtp\Database\Migrator;
use KeluneSmtp\Models\EmailLog;

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Persistence for email logs.
 */
final class EmailLogRepository {

	/**
	 * Table name.
	 */
	private function table(): string {
		return Migrator::logsTable();
	}

	/**
	 * Find by id.
	 *
	 * @param int $id ID.
	 */
	public function find(int $id): ?EmailLog {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table, no WP API for it, and admin screens need a fresh read.
		$row = $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id = %d', $this->table(), $id));
		return $row ? EmailLog::fromRow($row) : null;
	}

	/**
	 * Insert a log row.
	 *
	 * @param array<string,mixed> $data Data.
	 * @return int|false
	 */
	public function insert(array $data) {
		global $wpdb;
		$now = current_time('mysql', true);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Plugin-owned table, no WP API for it.
		$result = $wpdb->insert(
			$this->table(),
			array(
				'connection_id' => isset($data['connection_id']) ? (int) $data['connection_id'] : null,
				'provider' => isset($data['provider']) ? sanitize_key((string) $data['provider']) : null,
				'from_email' => isset($data['from_email']) ? sanitize_email((string) $data['from_email']) : null,
				'from_name' => isset($data['from_name']) ? sanitize_text_field((string) $data['from_name']) : null,
				'to_primary' => isset($data['to_primary']) ? sanitize_email((string) $data['to_primary']) : null,
				'recipients' => wp_json_encode($data['recipients'] ?? array()),
				'subject' => isset($data['subject']) ? substr(sanitize_text_field((string) $data['subject']), 0, 500) : null,
				'body' => isset($data['body']) ? (string) $data['body'] : null,
				'headers' => wp_json_encode($data['headers'] ?? array()),
				'attachments' => wp_json_encode($data['attachments'] ?? array()),
				'status' => sanitize_key((string) ($data['status'] ?? 'sent')),
				'response' => is_string($data['response'] ?? null) ? $data['response'] : wp_json_encode($data['response'] ?? null),
				'extra' => wp_json_encode($data['extra'] ?? array()),
				'resent_count' => (int) ($data['resent_count'] ?? 0),
				'source' => isset($data['source']) ? sanitize_text_field((string) $data['source']) : null,
				'created_at' => $now,
				'updated_at' => $now,
			)
		);

		return false === $result ? false : (int) $wpdb->insert_id;
	}

	/**
	 * Update fields.
	 *
	 * @param int $id ID.
	 * @param array<string,mixed> $data Data.
	 */
	public function update(int $id, array $data): bool {
		global $wpdb;
		$fields = array( 'updated_at' => current_time('mysql', true) );
		$format = array( '%s' );

		foreach (array( 'status', 'response', 'extra', 'resent_count', 'body' ) as $key) {
			if (!array_key_exists($key, $data)) {
				continue;
			}
			$value = $data[ $key ];
			if (in_array($key, array( 'extra', 'response' ), true) && !is_string($value)) {
				$value = wp_json_encode($value);
			}
			if ('status' === $key) {
				$value = sanitize_key((string) $value);
			}
			$fields[ $key ] = $value;
			$format[] = 'resent_count' === $key ? '%d' : '%s';
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table, no WP API for it, and admin screens need a fresh read.
		return false !== $wpdb->update($this->table(), $fields, array( 'id' => $id ), $format, array( '%d' ));
	}

	/**
	 * Count with filters.
	 *
	 * @param array<string,mixed> $args Args.
	 */
	public function count(array $args = array()): int {
		global $wpdb;
		$f = $this->filterValues($args);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table, no WP API for it, and admin screens need a fresh read.
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i'
				. " WHERE (%s = '' OR (to_primary LIKE %s OR subject LIKE %s))"
				. " AND (%s = '' OR status = %s)"
				. " AND (%s = '' OR provider = %s)"
				. ' AND (%d = 0 OR connection_id = %d)'
				. ' AND created_at >= %s AND created_at <= %s',
				array(
					$this->table(),
					$f['search'], $f['like'], $f['like'],
					$f['status'], $f['status'],
					$f['provider'], $f['provider'],
					$f['connection_id'], $f['connection_id'],
					$f['date_from'], $f['date_to'],
				)
			)
		);
	}

	/**
	 * Query logs.
	 *
	 * @param array<string,mixed> $args Args.
	 * @return EmailLog[]
	 */
	public function query(array $args = array()): array {
		global $wpdb;

		$page = max(1, (int) ($args['page'] ?? 1));
		$per_page = min(100, max(1, (int) ($args['per_page'] ?? 20)));
		$offset = ($page - 1) * $per_page;

		$orderby_allow = array( 'id', 'created_at', 'status', 'subject', 'to_primary', 'provider' );
		$orderby = (string) ($args['orderby'] ?? 'created_at');
		if (!in_array($orderby, $orderby_allow, true)) {
			$orderby = 'created_at';
		}
		$order = strtoupper((string) ($args['order'] ?? 'DESC'));
		$order = 'ASC' === $order ? 'ASC' : 'DESC';

		$f = $this->filterValues($args);

		// The sort direction cannot be a placeholder, so each value gets its own literal query.
		if ('ASC' === $order) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table, no WP API for it, and admin screens need a fresh read.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT * FROM %i'
					. " WHERE (%s = '' OR (to_primary LIKE %s OR subject LIKE %s))"
					. " AND (%s = '' OR status = %s)"
					. " AND (%s = '' OR provider = %s)"
					. ' AND (%d = 0 OR connection_id = %d)'
					. ' AND created_at >= %s AND created_at <= %s'
					. ' ORDER BY %i ASC LIMIT %d OFFSET %d',
					array(
						$this->table(),
						$f['search'], $f['like'], $f['like'],
						$f['status'], $f['status'],
						$f['provider'], $f['provider'],
						$f['connection_id'], $f['connection_id'],
						$f['date_from'], $f['date_to'],
						$orderby, $per_page, $offset,
					)
				)
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table, no WP API for it, and admin screens need a fresh read.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT * FROM %i'
					. " WHERE (%s = '' OR (to_primary LIKE %s OR subject LIKE %s))"
					. " AND (%s = '' OR status = %s)"
					. " AND (%s = '' OR provider = %s)"
					. ' AND (%d = 0 OR connection_id = %d)'
					. ' AND created_at >= %s AND created_at <= %s'
					. ' ORDER BY %i DESC LIMIT %d OFFSET %d',
					array(
						$this->table(),
						$f['search'], $f['like'], $f['like'],
						$f['status'], $f['status'],
						$f['provider'], $f['provider'],
						$f['connection_id'], $f['connection_id'],
						$f['date_from'], $f['date_to'],
						$orderby, $per_page, $offset,
					)
				)
			);
		}

		$out = array();
		foreach ($rows ?: array() as $row) {
			$out[] = EmailLog::fromRow($row);
		}
		return $out;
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
	 * Delete matching filters (or all when empty).
	 *
	 * @param array<string,mixed> $args Filters.
	 */
	public function deleteMatching(array $args = array()): int {
		global $wpdb;
		if (!$args) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table, no WP API for it, and admin screens need a fresh read.
			$wpdb->query($wpdb->prepare('DELETE FROM %i', $this->table()));
			return (int) $wpdb->rows_affected;
		}
		$f = $this->filterValues($args);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table, no WP API for it, and admin screens need a fresh read.
		$wpdb->query(
			$wpdb->prepare(
				'DELETE FROM %i'
				. " WHERE (%s = '' OR (to_primary LIKE %s OR subject LIKE %s))"
				. " AND (%s = '' OR status = %s)"
				. " AND (%s = '' OR provider = %s)"
				. ' AND (%d = 0 OR connection_id = %d)'
				. ' AND created_at >= %s AND created_at <= %s',
				array(
					$this->table(),
					$f['search'], $f['like'], $f['like'],
					$f['status'], $f['status'],
					$f['provider'], $f['provider'],
					$f['connection_id'], $f['connection_id'],
					$f['date_from'], $f['date_to'],
				)
			)
		);
		return (int) $wpdb->rows_affected;
	}

	/**
	 * Prune older than N days in batches.
	 *
	 * @param int $days Retention days.
	 * @param int $batch Batch size.
	 * @return int Deleted count.
	 */
	public function pruneOlderThan(int $days, int $batch = 500): int {
		global $wpdb;
		if ($days <= 0) {
			return 0;
		}
		$cutoff = gmdate('Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ));
		$deleted = 0;
		do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table, no WP API for it, and admin screens need a fresh read.
			$wpdb->query(
				$wpdb->prepare(
					'DELETE FROM %i WHERE created_at < %s ORDER BY created_at ASC LIMIT %d',
					$this->table(),
					$cutoff,
					$batch
				)
			);
			$n = (int) $wpdb->rows_affected;
			$deleted += $n;
		} while ($n >= $batch);

		return $deleted;
	}

	/**
	 * Aggregate counts for a date range.
	 *
	 * @param string $from UTC datetime.
	 * @param string $to UTC datetime.
	 * @return array{sent:int,failed:int,total:int}
	 */
	public function statusCounts(string $from, string $to): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table, no WP API for it, and admin screens need a fresh read.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT status, COUNT(*) AS c FROM %i WHERE created_at >= %s AND created_at <= %s GROUP BY status',
				$this->table(),
				$from,
				$to
			)
		);
		$out = array(
			'sent' => 0,
			'failed' => 0,
			'total' => 0,
		);
		foreach ($rows ?: array() as $row) {
			$count = (int) $row->c;
			$out['total'] += $count;
			if ('sent' === $row->status) {
				$out['sent'] = $count;
			} elseif ('failed' === $row->status) {
				$out['failed'] = $count;
			}
		}
		return $out;
	}

	/**
	 * Daily series for charts.
	 *
	 * @param string $from From.
	 * @param string $to To.
	 * @return array<int,array{date:string,sent:int,failed:int}>
	 */
	public function dailySeries(string $from, string $to): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table, no WP API for it, and admin screens need a fresh read.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT DATE(created_at) AS d, status, COUNT(*) AS c FROM %i' .
				' WHERE created_at >= %s AND created_at <= %s GROUP BY DATE(created_at), status ORDER BY d ASC',
				$this->table(),
				$from,
				$to
			)
		);
		$map = array();
		foreach ($rows ?: array() as $row) {
			$date = (string) $row->d;
			if (!isset($map[ $date ])) {
				$map[ $date ] = array(
					'date' => $date,
					'sent' => 0,
					'failed' => 0,
				);
			}
			if ('sent' === $row->status) {
				$map[ $date ]['sent'] = (int) $row->c;
			} elseif ('failed' === $row->status) {
				$map[ $date ]['failed'] = (int) $row->c;
			}
		}
		return array_values($map);
	}

	/**
	 * Breakdown by provider or connection.
	 *
	 * @param string $from From.
	 * @param string $to To.
	 * @param string $group provider|connection_id.
	 * @return array<int,array{key:string,count:int}>
	 */
	public function breakdown(string $from, string $to, string $group = 'provider'): array {
		global $wpdb;
		$col = 'provider' === $group ? 'provider' : 'connection_id';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table, no WP API for it, and admin screens need a fresh read.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT %i AS k, COUNT(*) AS c FROM %i' .
				' WHERE created_at >= %s AND created_at <= %s GROUP BY %i ORDER BY c DESC',
				$col,
				$this->table(),
				$from,
				$to,
				$col
			)
		);
		$out = array();
		foreach ($rows ?: array() as $row) {
			$out[] = array(
				'key' => null === $row->k ? '' : (string) $row->k,
				'count' => (int) $row->c,
			);
		}
		return $out;
	}

	/**
	 * Ordered replacements for the shared, literal filter clause.
	 *
	 * An empty term (or zero id) makes its group constantly true, which MySQL folds
	 * away. Dates fall back to the ends of the DATETIME range.
	 *
	 * @param array<string,mixed> $args Args.
	 * @return array<string,mixed>
	 */
	private function filterValues(array $args): array {
		$search = !empty($args['search']) ? (string) $args['search'] : '';
		$like = '%' . $GLOBALS['wpdb']->esc_like($search) . '%';
		$status = !empty($args['status']) ? sanitize_key((string) $args['status']) : '';
		$provider = !empty($args['provider']) ? sanitize_key((string) $args['provider']) : '';
		$connection_id = !empty($args['connection_id']) ? (int) $args['connection_id'] : 0;
		$date_from = !empty($args['date_from']) ? (string) $args['date_from'] : '1000-01-01 00:00:00';
		$date_to = !empty($args['date_to']) ? (string) $args['date_to'] : '9999-12-31 23:59:59';

		return array(
			'search' => $search,
			'like' => $like,
			'status' => $status,
			'provider' => $provider,
			'connection_id' => $connection_id,
			'date_from' => $date_from,
			'date_to' => $date_to,
		);
	}
}
