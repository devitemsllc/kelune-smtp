<?php
/**
 * Test email REST controller.
 *
 * @package KeluneSmtp
 */

declare(strict_types=1);

namespace KeluneSmtp\Api\Controllers;

use KeluneSmtp\Services\TestMailService;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

if (!defined('ABSPATH')) {
	exit;
}

/**
 * POST /test-email
 */
final class TestMailController extends BaseController {

	/** @var TestMailService */
	private $tests;

	/**
	 * @param TestMailService $tests Service.
	 */
	public function __construct(TestMailService $tests) {
		$this->tests = $tests;
	}

	/**
	 * Send test.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function send(WP_REST_Request $request) {
		$result = $this->tests->send(
			(int) $request->get_param('connection_id'),
			(string) $request->get_param('to'),
			(string) $request->get_param('subject'),
			(string) $request->get_param('body'),
			(bool) $request->get_param('is_html')
		);

		if (empty($result['success'])) {
			return $this->error('kelune_smtp_test_failed', $result['message'], 400, array( 'response' => $result['response'] ?? null ));
		}

		return $this->success($result, $result['message']);
	}
}
