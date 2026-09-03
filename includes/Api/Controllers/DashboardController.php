<?php
/**
 * Dashboard REST controller.
 *
 * @package KeluneSmtp
 */

declare(strict_types=1);

namespace KeluneSmtp\Api\Controllers;

use KeluneSmtp\Services\StatsService;
use WP_REST_Request;
use WP_REST_Response;

if (!defined('ABSPATH')) {
	exit;
}

/**
 * GET /dashboard
 */
final class DashboardController extends BaseController {

	/** @var StatsService */
	private $stats;

	/**
	 * @param StatsService $stats Stats.
	 */
	public function __construct(StatsService $stats) {
		$this->stats = $stats;
	}

	/**
	 * Handle GET.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function get(WP_REST_Request $request) {
		$range = (int) $request->get_param('range');
		return $this->success($this->stats->dashboard($range));
	}
}
