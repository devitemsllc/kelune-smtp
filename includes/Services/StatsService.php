<?php
/**
 * Dashboard aggregate statistics.
 *
 * @package KeluneSmtp
 */

declare(strict_types=1);

namespace KeluneSmtp\Services;

use KeluneSmtp\Repositories\ConnectionRepository;
use KeluneSmtp\Repositories\EmailLogRepository;

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Builds dashboard payload.
 */
final class StatsService {

	/** @var EmailLogRepository */
	private $logs;

	/** @var ConnectionRepository */
	private $connections;

	/**
	 * @param EmailLogRepository $logs Logs.
	 * @param ConnectionRepository $connections Connections.
	 */
	public function __construct(EmailLogRepository $logs, ConnectionRepository $connections) {
		$this->logs = $logs;
		$this->connections = $connections;
	}

	/**
	 * Dashboard data for a range in days.
	 *
	 * @param int $days 7|30|90.
	 * @return array<string,mixed>
	 */
	public function dashboard(int $days = 7): array {
		$days = in_array($days, array( 7, 30, 90 ), true) ? $days : 7;

		$now = time();

		// Whole UTC days: dailySeries() buckets on DATE(created_at), so a mid-day start
		// would draw a part-day bar as a full one.
		$today = (int) strtotime(gmdate('Y-m-d', $now) . ' 00:00:00 UTC');
		$from = gmdate('Y-m-d H:i:s', $today - ( ( $days - 1 ) * DAY_IN_SECONDS ));
		$to = gmdate('Y-m-d H:i:s', $now);
		// The previous window is this one shifted back a period; anchoring it to midnight
		// would make it longer and report a drop on steady volume.
		$prevFrom = gmdate('Y-m-d H:i:s', $today - ( ( ( 2 * $days ) - 1 ) * DAY_IN_SECONDS ));
		$prevTo = gmdate('Y-m-d H:i:s', $now - ( $days * DAY_IN_SECONDS ));

		$current = $this->logs->statusCounts($from, $to);
		$prev = $this->logs->statusCounts($prevFrom, $prevTo);

		$successRate = $current['total'] > 0
			? round( ( $current['sent'] / $current['total'] ) * 100, 1 )
			: 0.0;
		$prevRate = $prev['total'] > 0
			? round( ( $prev['sent'] / $prev['total'] ) * 100, 1 )
			: 0.0;

		// Scoped to the same window as every other panel; a failure from outside the
		// selected period is not what the card claims to show.
		$recentFailures = array();
		foreach (
			$this->logs->query(
				array(
					'status' => 'failed',
					'date_from' => $from,
					'date_to' => $to,
					'per_page' => 5,
					'orderby' => 'created_at',
					'order' => 'DESC',
				)
			) as $log
		) {
			$recentFailures[] = array(
				'id' => $log->id,
				'to_primary' => $log->to_primary,
				'subject' => $log->subject,
				'provider' => $log->provider,
				'created_at' => $log->created_at,
				'status' => $log->status,
			);
		}

		return array(
			'range' => $days,
			'stats' => array(
				'sent' => $current['sent'],
				'failed' => $current['failed'],
				'total' => $current['total'],
				'success_rate' => $successRate,
				'deltas' => array(
					'sent' => $current['sent'] - $prev['sent'],
					'failed' => $current['failed'] - $prev['failed'],
					'total' => $current['total'] - $prev['total'],
					'success_rate' => round($successRate - $prevRate, 1),
				),
			),
			'series' => $this->fillSeriesGaps($this->logs->dailySeries($from, $to), $from, $to),
			'by_provider' => $this->logs->breakdown($from, $to, 'provider'),
			'by_connection' => $this->labelConnections($this->logs->breakdown($from, $to, 'connection_id')),
			'recent_failures' => $recentFailures,
		);
	}

	/**
	 * Fill days with no sends: dailySeries() returns only dates that have rows, so a
	 * quiet day would vanish instead of plotting as zero.
	 *
	 * @param array<int,array{date:string,sent:int,failed:int}> $series Rows from the query.
	 * @param string $from UTC datetime.
	 * @param string $to UTC datetime.
	 * @return array<int,array{date:string,sent:int,failed:int}>
	 */
	private function fillSeriesGaps(array $series, string $from, string $to): array {
		$day = strtotime(substr($from, 0, 10) . ' UTC');
		$last = strtotime(substr($to, 0, 10) . ' UTC');
		if (false === $day || false === $last || $day > $last) {
			return $series;
		}

		$have = array();
		foreach ($series as $row) {
			$have[ $row['date'] ] = $row;
		}

		$out = array();
		while ($day <= $last) {
			$date = gmdate('Y-m-d', $day);
			$out[] = isset($have[ $date ]) ? $have[ $date ] : array(
				'date' => $date,
				'sent' => 0,
				'failed' => 0,
			);
			$day += DAY_IN_SECONDS;
		}

		return $out;
	}

	/**
	 * Attach a display label to each connection breakdown row; the id stays in 'key'.
	 * Logs outlive connections, so a missing row is normal.
	 *
	 * @param array<int,array{key:string,count:int}> $rows Breakdown rows.
	 * @return array<int,array{key:string,count:int,label:string}>
	 */
	private function labelConnections(array $rows): array {
		$out = array();
		foreach ($rows as $row) {
			$id = (int) $row['key'];
			if ($id > 0) {
				$conn = $this->connections->find($id, false);
				if ($conn && '' !== (string) $conn->title) {
					$label = (string) $conn->title;
				} else {
					/* translators: %d: numeric id of a connection that no longer exists. */
					$label = sprintf(__('Deleted connection #%d', 'kelune-smtp'), $id);
				}
			} else {
				$label = __('Unknown connection', 'kelune-smtp');
			}
			$row['label'] = $label;
			$out[] = $row;
		}
		return $out;
	}
}
