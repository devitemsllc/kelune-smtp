<?php
/**
 * REST base controller helpers.
 *
 * @package KeluneSmtp
 */

declare(strict_types=1);

namespace KeluneSmtp\Api\Controllers;

use WP_Error;
use WP_REST_Response;

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Shared REST helpers.
 */
abstract class BaseController {

	/**
	 * Success envelope.
	 *
	 * @param mixed $data Data.
	 * @param string $message Optional message.
	 * @param int $status HTTP status.
	 */
	protected function success($data = null, string $message = '', int $status = 200): WP_REST_Response {
		$body = array(
			'success' => true,
			'data' => $data,
		);
		if ('' !== $message) {
			$body['message'] = $message;
		}
		return new WP_REST_Response($body, $status);
	}

	/**
	 * Error as WP_Error.
	 *
	 * @param string $code Code.
	 * @param string $message Message.
	 * @param int $status Status.
	 * @param array<string,mixed> $data Extra.
	 */
	protected function error(string $code, string $message, int $status = 400, array $data = array()): WP_Error {
		$data['status'] = $status;
		return new WP_Error($code, $message, $data);
	}

	/**
	 * List envelope.
	 *
	 * @param array<int,mixed> $items Items.
	 * @param int $total Total.
	 * @param int $page Page.
	 * @param int $per_page Per page.
	 */
	protected function paginated(array $items, int $total, int $page, int $per_page): WP_REST_Response {
		return new WP_REST_Response(
			array(
				'items' => $items,
				'total' => $total,
				'page' => $page,
				'per_page' => $per_page,
			),
			200
		);
	}

	/**
	 * Mask secrets in connection settings for API output.
	 *
	 * @param array<string,mixed> $settings Settings.
	 * @return array<string,mixed>
	 */
	protected function maskSecrets(array $settings): array {
		$secrets = array( 'password', 'secret_key', 'api_key' );
		foreach ($secrets as $key) {
			$has = !empty($settings[ $key ]);
			$settings[ $key ] = '';
			$settings[ $key . '_set' ] = $has;
		}
		return $settings;
	}

	/**
	 * Connection to API array.
	 *
	 * @param \KeluneSmtp\Models\Connection $conn Connection.
	 * @param int|null $defaultId Resolved default id.
	 * @return array<string,mixed>
	 */
	protected function connectionToApi($conn, ?int $defaultId = null): array {
		$data = $conn->toArray();
		$data['settings'] = $this->maskSecrets((array) $data['settings']);
		$data['is_default'] = null !== $defaultId && (int) $conn->id === (int) $defaultId;
		return $data;
	}
}
