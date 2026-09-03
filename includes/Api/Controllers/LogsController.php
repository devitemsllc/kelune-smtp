<?php
/**
 * Email logs REST controller.
 *
 * @package KeluneSmtp
 */

declare(strict_types=1);

namespace KeluneSmtp\Api\Controllers;

use KeluneSmtp\Repositories\EmailLogRepository;
use KeluneSmtp\Services\LoggerService;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Logs endpoints.
 */
final class LogsController extends BaseController {

	/** @var EmailLogRepository */
	private $logs;

	/** @var LoggerService */
	private $logger;

	/**
	 * @param EmailLogRepository $logs Logs.
	 * @param LoggerService $logger Logger.
	 */
	public function __construct(EmailLogRepository $logs, LoggerService $logger) {
		$this->logs = $logs;
		$this->logger = $logger;
	}

	/**
	 * List.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function index(WP_REST_Request $request) {
		$args = $this->filterArgs($request);
		$items = array();
		foreach ($this->logs->query($args) as $log) {
			$row = $log->toArray();
			// List view: omit heavy body.
			unset($row['body'], $row['headers'], $row['response']);
			$row['has_body'] = '' !== (string) $log->body;
			$items[] = $row;
		}
		return $this->paginated(
			$items,
			$this->logs->count($args),
			max(1, (int) $args['page']),
			max(1, (int) $args['per_page'])
		);
	}

	/**
	 * Single.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function show(WP_REST_Request $request) {
		$log = $this->logs->find((int) $request->get_param('id'));
		if (!$log) {
			return $this->error('kelune_smtp_not_found', __('Log not found.', 'kelune-smtp'), 404);
		}
		$data = $log->toArray();
		$data['has_body'] = '' !== (string) $log->body;
		return $this->success($data);
	}

	/**
	 * Resend one.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function resend(WP_REST_Request $request) {
		$recipients = (array) $request->get_param('recipients');
		$result = $this->logger->resend((int) $request->get_param('id'), $recipients);
		if (empty($result['success'])) {
			return $this->error('kelune_smtp_resend_failed', $result['message'], 400);
		}
		return $this->success($result, $result['message']);
	}

	/**
	 * Bulk.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function bulk(WP_REST_Request $request) {
		$action = (string) $request->get_param('action');
		$ids = array_values(array_filter(array_map('absint', (array) $request->get_param('ids'))));
		if (!$ids) {
			return $this->error('kelune_smtp_invalid', __('No logs selected.', 'kelune-smtp'));
		}

		if ('delete' === $action) {
			$count = $this->logs->deleteBulk($ids);
			return $this->success(
				array( 'affected' => $count ),
				sprintf(
					/* translators: %d: count */
					_n('%d log deleted.', '%d logs deleted.', $count, 'kelune-smtp'),
					$count
				)
			);
		}

		if ('resend' === $action) {
			$summary = array();
			foreach ($ids as $id) {
				$summary[] = array_merge(array( 'id' => $id ), $this->logger->resend($id));
			}
			$ok = count(
				array_filter(
					$summary,
					static function ( $row ) {
						return !empty($row['success']);
					}
				)
			);
			return $this->success(
				array(
					'results' => $summary,
					'sent' => $ok,
					'failed' => count($summary) - $ok,
				),
				sprintf(
					/* translators: 1: success count, 2: fail count */
					__('Resend finished: %1$d succeeded, %2$d failed.', 'kelune-smtp'),
					$ok,
					count($summary) - $ok
				)
			);
		}

		return $this->error('kelune_smtp_invalid', __('Invalid bulk action.', 'kelune-smtp'));
	}

	/**
	 * Clear logs (all or filtered).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function clear(WP_REST_Request $request) {
		$args = $this->filterArgs($request);
		unset($args['page'], $args['per_page'], $args['orderby'], $args['order']);
		$count = $this->logs->deleteMatching($args);
		return $this->success(
			array( 'affected' => $count ),
			sprintf(
				/* translators: %d: count */
				_n('%d log deleted.', '%d logs deleted.', $count, 'kelune-smtp'),
				$count
			)
		);
	}

	/**
	 * Delete one.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function destroy(WP_REST_Request $request) {
		$id = (int) $request->get_param('id');
		if (!$this->logs->find($id)) {
			return $this->error('kelune_smtp_not_found', __('Log not found.', 'kelune-smtp'), 404);
		}
		$this->logs->delete($id);
		return $this->success(null, __('Log deleted.', 'kelune-smtp'));
	}

	/**
	 * Filter args from request.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array<string,mixed>
	 */
	private function filterArgs(WP_REST_Request $request): array {
		return array(
			'page' => (int) ( $request->get_param('page') ?: 1 ),
			'per_page' => (int) ( $request->get_param('per_page') ?: 20 ),
			'search' => (string) $request->get_param('search'),
			'status' => (string) $request->get_param('status'),
			'provider' => (string) $request->get_param('provider'),
			'connection_id' => (int) $request->get_param('connection_id'),
			'date_from' => (string) $request->get_param('date_from'),
			'date_to' => (string) $request->get_param('date_to'),
			'orderby' => (string) ( $request->get_param('orderby') ?: 'created_at' ),
			'order' => (string) ( $request->get_param('order') ?: 'DESC' ),
		);
	}
}
