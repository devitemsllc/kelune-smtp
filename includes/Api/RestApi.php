<?php
/**
 * REST API route registration.
 *
 * @package KeluneSmtp
 */

declare(strict_types=1);

namespace KeluneSmtp\Api;

use KeluneSmtp\Api\Controllers\ConnectionsController;
use KeluneSmtp\Api\Controllers\DashboardController;
use KeluneSmtp\Api\Controllers\LogsController;
use KeluneSmtp\Api\Controllers\SettingsController;
use KeluneSmtp\Api\Controllers\TestMailController;
use KeluneSmtp\Core\Container;
use KeluneSmtp\Mailer\Providers\ProviderCatalogue;
use WP_REST_Request;

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Registers kelune-smtp/v1 routes.
 */
final class RestApi {

	public const NAMESPACE = 'kelune-smtp/v1';

	/** @var Container */
	private $container;

	/**
	 * @param Container $container DI.
	 */
	public function __construct(Container $container) {
		$this->container = $container;
	}

	/**
	 * Register all routes.
	 */
	public function register(): void {
		/** @var DashboardController $dashboard */
		$dashboard = $this->container->get(DashboardController::class);
		/** @var ConnectionsController $connections */
		$connections = $this->container->get(ConnectionsController::class);
		/** @var LogsController $logs */
		$logs = $this->container->get(LogsController::class);
		/** @var SettingsController $settings */
		$settings = $this->container->get(SettingsController::class);
		/** @var TestMailController $test */
		$test = $this->container->get(TestMailController::class);

		register_rest_route(
			self::NAMESPACE,
			'/dashboard',
			array(
				array(
					'methods' => 'GET',
					'callback' => array( $dashboard, 'get' ),
					'permission_callback' => static function ( WP_REST_Request $request ): bool {
						$nonce = $request->get_header('X-WP-Nonce');
						if (!$nonce || !wp_verify_nonce($nonce, 'wp_rest')) {
							return false;
						}

						return current_user_can('manage_options');
					},
					'args' => array(
						'range' => array(
							'type' => 'integer',
							'default' => 7,
							'sanitize_callback' => 'absint',
							'validate_callback' => static function ( $v ) {
								return in_array( (int) $v, array( 7, 30, 90 ), true );
							},
						),
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/connections',
			array(
				array(
					'methods' => 'GET',
					'callback' => array( $connections, 'index' ),
					'permission_callback' => static function ( WP_REST_Request $request ): bool {
						$nonce = $request->get_header('X-WP-Nonce');
						if (!$nonce || !wp_verify_nonce($nonce, 'wp_rest')) {
							return false;
						}

						return current_user_can('manage_options');
					},
					'args' => $this->listArgs(array( 'provider', 'status' )),
				),
				array(
					'methods' => 'POST',
					'callback' => array( $connections, 'create' ),
					'permission_callback' => static function ( WP_REST_Request $request ): bool {
						$nonce = $request->get_header('X-WP-Nonce');
						if (!$nonce || !wp_verify_nonce($nonce, 'wp_rest')) {
							return false;
						}

						return current_user_can('manage_options');
					},
					'args' => $this->connectionWriteArgs(false),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/connections/(?P<id>\d+)',
			array(
				array(
					'methods' => 'GET',
					'callback' => array( $connections, 'show' ),
					'permission_callback' => static function ( WP_REST_Request $request ): bool {
						$nonce = $request->get_header('X-WP-Nonce');
						if (!$nonce || !wp_verify_nonce($nonce, 'wp_rest')) {
							return false;
						}

						return current_user_can('manage_options');
					},
					'args' => array( 'id' => $this->idArg() ),
				),
				array(
					'methods' => 'PUT',
					'callback' => array( $connections, 'update' ),
					'permission_callback' => static function ( WP_REST_Request $request ): bool {
						$nonce = $request->get_header('X-WP-Nonce');
						if (!$nonce || !wp_verify_nonce($nonce, 'wp_rest')) {
							return false;
						}

						return current_user_can('manage_options');
					},
					'args' => array_merge(array( 'id' => $this->idArg() ), $this->connectionWriteArgs(true)),
				),
				array(
					'methods' => 'DELETE',
					'callback' => array( $connections, 'destroy' ),
					'permission_callback' => static function ( WP_REST_Request $request ): bool {
						$nonce = $request->get_header('X-WP-Nonce');
						if (!$nonce || !wp_verify_nonce($nonce, 'wp_rest')) {
							return false;
						}

						return current_user_can('manage_options');
					},
					'args' => array( 'id' => $this->idArg() ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/connections/bulk',
			array(
				array(
					'methods' => 'POST',
					'callback' => array( $connections, 'bulk' ),
					'permission_callback' => static function ( WP_REST_Request $request ): bool {
						$nonce = $request->get_header('X-WP-Nonce');
						if (!$nonce || !wp_verify_nonce($nonce, 'wp_rest')) {
							return false;
						}

						return current_user_can('manage_options');
					},
					'args' => array(
						'action' => array(
							'required' => true,
							'type' => 'string',
							'sanitize_callback' => 'sanitize_key',
							'validate_callback' => static function ( $v ) {
								return in_array($v, array( 'activate', 'deactivate', 'delete' ), true);
							},
						),
						'ids' => array(
							'required' => true,
							'type' => 'array',
							'items' => array( 'type' => 'integer' ),
						),
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/connections/(?P<id>\d+)/default',
			array(
				array(
					'methods' => 'POST',
					'callback' => array( $connections, 'setDefault' ),
					'permission_callback' => static function ( WP_REST_Request $request ): bool {
						$nonce = $request->get_header('X-WP-Nonce');
						if (!$nonce || !wp_verify_nonce($nonce, 'wp_rest')) {
							return false;
						}

						return current_user_can('manage_options');
					},
					'args' => array( 'id' => $this->idArg() ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/connections/(?P<id>\d+)/health',
			array(
				array(
					'methods' => 'POST',
					'callback' => array( $connections, 'health' ),
					'permission_callback' => static function ( WP_REST_Request $request ): bool {
						$nonce = $request->get_header('X-WP-Nonce');
						if (!$nonce || !wp_verify_nonce($nonce, 'wp_rest')) {
							return false;
						}

						return current_user_can('manage_options');
					},
					'args' => array( 'id' => $this->idArg() ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/connections/validate',
			array(
				array(
					'methods' => 'POST',
					'callback' => array( $connections, 'validate' ),
					'permission_callback' => static function ( WP_REST_Request $request ): bool {
						$nonce = $request->get_header('X-WP-Nonce');
						if (!$nonce || !wp_verify_nonce($nonce, 'wp_rest')) {
							return false;
						}

						return current_user_can('manage_options');
					},
					'args' => array(
						'provider' => array(
							'required' => true,
							'sanitize_callback' => 'sanitize_key',
							'validate_callback' => static function ( $v ) {
								return in_array($v, ProviderCatalogue::keys(), true);
							},
						),
						'settings' => array(
							'required' => true,
							'type' => 'object',
						),
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/providers',
			array(
				array(
					'methods' => 'GET',
					'callback' => array( $connections, 'providers' ),
					'permission_callback' => static function ( WP_REST_Request $request ): bool {
						$nonce = $request->get_header('X-WP-Nonce');
						if (!$nonce || !wp_verify_nonce($nonce, 'wp_rest')) {
							return false;
						}

						return current_user_can('manage_options');
					},
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/logs',
			array(
				array(
					'methods' => 'GET',
					'callback' => array( $logs, 'index' ),
					'permission_callback' => static function ( WP_REST_Request $request ): bool {
						$nonce = $request->get_header('X-WP-Nonce');
						if (!$nonce || !wp_verify_nonce($nonce, 'wp_rest')) {
							return false;
						}

						return current_user_can('manage_options');
					},
					'args' => $this->logListArgs(),
				),
				array(
					'methods' => 'DELETE',
					'callback' => array( $logs, 'clear' ),
					'permission_callback' => static function ( WP_REST_Request $request ): bool {
						$nonce = $request->get_header('X-WP-Nonce');
						if (!$nonce || !wp_verify_nonce($nonce, 'wp_rest')) {
							return false;
						}

						return current_user_can('manage_options');
					},
					'args' => $this->logListArgs(),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/logs/(?P<id>\d+)',
			array(
				array(
					'methods' => 'GET',
					'callback' => array( $logs, 'show' ),
					'permission_callback' => static function ( WP_REST_Request $request ): bool {
						$nonce = $request->get_header('X-WP-Nonce');
						if (!$nonce || !wp_verify_nonce($nonce, 'wp_rest')) {
							return false;
						}

						return current_user_can('manage_options');
					},
					'args' => array( 'id' => $this->idArg() ),
				),
				array(
					'methods' => 'DELETE',
					'callback' => array( $logs, 'destroy' ),
					'permission_callback' => static function ( WP_REST_Request $request ): bool {
						$nonce = $request->get_header('X-WP-Nonce');
						if (!$nonce || !wp_verify_nonce($nonce, 'wp_rest')) {
							return false;
						}

						return current_user_can('manage_options');
					},
					'args' => array( 'id' => $this->idArg() ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/logs/(?P<id>\d+)/resend',
			array(
				array(
					'methods' => 'POST',
					'callback' => array( $logs, 'resend' ),
					'permission_callback' => static function ( WP_REST_Request $request ): bool {
						$nonce = $request->get_header('X-WP-Nonce');
						if (!$nonce || !wp_verify_nonce($nonce, 'wp_rest')) {
							return false;
						}

						return current_user_can('manage_options');
					},
					'args' => array(
						'id' => $this->idArg(),
						'recipients' => array(
							'type' => 'array',
							'items' => array( 'type' => 'string' ),
						),
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/logs/bulk',
			array(
				array(
					'methods' => 'POST',
					'callback' => array( $logs, 'bulk' ),
					'permission_callback' => static function ( WP_REST_Request $request ): bool {
						$nonce = $request->get_header('X-WP-Nonce');
						if (!$nonce || !wp_verify_nonce($nonce, 'wp_rest')) {
							return false;
						}

						return current_user_can('manage_options');
					},
					'args' => array(
						'action' => array(
							'required' => true,
							'sanitize_callback' => 'sanitize_key',
							'validate_callback' => static function ( $v ) {
								return in_array($v, array( 'resend', 'delete' ), true);
							},
						),
						'ids' => array(
							'required' => true,
							'type' => 'array',
							'items' => array( 'type' => 'integer' ),
						),
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/settings',
			array(
				array(
					'methods' => 'GET',
					'callback' => array( $settings, 'get' ),
					'permission_callback' => static function ( WP_REST_Request $request ): bool {
						$nonce = $request->get_header('X-WP-Nonce');
						if (!$nonce || !wp_verify_nonce($nonce, 'wp_rest')) {
							return false;
						}

						return current_user_can('manage_options');
					},
				),
				array(
					'methods' => 'POST',
					'callback' => array( $settings, 'update' ),
					'permission_callback' => static function ( WP_REST_Request $request ): bool {
						$nonce = $request->get_header('X-WP-Nonce');
						if (!$nonce || !wp_verify_nonce($nonce, 'wp_rest')) {
							return false;
						}

						return current_user_can('manage_options');
					},
					'args' => $this->settingsWriteArgs(),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/test-email',
			array(
				array(
					'methods' => 'POST',
					'callback' => array( $test, 'send' ),
					'permission_callback' => static function ( WP_REST_Request $request ): bool {
						$nonce = $request->get_header('X-WP-Nonce');
						if (!$nonce || !wp_verify_nonce($nonce, 'wp_rest')) {
							return false;
						}

						return current_user_can('manage_options');
					},
					'args' => array(
						'connection_id' => array(
							'required' => true,
							'sanitize_callback' => 'absint',
						),
						'to' => array(
							'required' => true,
							'sanitize_callback' => 'sanitize_email',
							'validate_callback' => static function ( $v ) {
								return (bool) is_email($v);
							},
						),
						'subject' => array(
							'required' => true,
							'sanitize_callback' => 'sanitize_text_field',
						),
						'body' => array(
							'required' => true,
							'sanitize_callback' => 'wp_kses_post',
						),
						'is_html' => array(
							'type' => 'boolean',
							'default' => true,
						),
					),
				),
			)
		);
	}

	/**
	 * ID arg schema.
	 *
	 * @return array<string,mixed>
	 */
	private function idArg(): array {
		return array(
			'required' => true,
			'type' => 'integer',
			'sanitize_callback' => 'absint',
			'validate_callback' => static function ( $v ) {
				return (int) $v > 0;
			},
		);
	}

	/**
	 * Shared list args.
	 *
	 * @param string[] $extra Extra string keys.
	 * @return array<string,mixed>
	 */
	private function listArgs(array $extra = array()): array {
		$args = array(
			'page' => array(
				'default' => 1,
				'sanitize_callback' => 'absint',
			),
			'per_page' => array(
				'default' => 20,
				'sanitize_callback' => 'absint',
			),
			'search' => array(
				'default' => '',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'orderby' => array(
				'default' => 'id',
				'sanitize_callback' => 'sanitize_key',
			),
			'order' => array(
				'default' => 'ASC',
				'sanitize_callback' => static function ( $v ) {
					$v = strtoupper((string) $v);
					return 'DESC' === $v ? 'DESC' : 'ASC';
				},
			),
		);
		foreach ($extra as $key) {
			$args[ $key ] = array(
				'default' => '',
				'sanitize_callback' => 'sanitize_key',
			);
		}
		return $args;
	}

	/**
	 * Connection write args.
	 *
	 * @param bool $partial Partial.
	 * @return array<string,mixed>
	 */
	private function connectionWriteArgs(bool $partial): array {
		return array(
			'title' => array(
				'required' => !$partial,
				'sanitize_callback' => 'sanitize_text_field',
			),
			'provider' => array(
				'required' => !$partial,
				'sanitize_callback' => 'sanitize_key',
				'validate_callback' => static function ( $v ) use ( $partial ) {
					if ($partial && ( null === $v || '' === $v )) {
						return true;
					}
					return in_array($v, ProviderCatalogue::keys(), true);
				},
			),
			'sender_email' => array(
				'required' => !$partial,
				'sanitize_callback' => 'sanitize_email',
			),
			'sender_name' => array(
				'sanitize_callback' => 'sanitize_text_field',
			),
			'force_from_email' => array( 'type' => 'boolean' ),
			'force_from_name' => array( 'type' => 'boolean' ),
			'return_path' => array( 'type' => 'boolean' ),
			'settings' => array( 'type' => 'object' ),
			'is_active' => array( 'type' => 'boolean' ),
		);
	}

	/**
	 * Settings write args. No `default` on any key: the controller treats a non-null
	 * param as "the client sent this", and a default would make every request a full write.
	 *
	 * @return array<string,mixed>
	 */
	private function settingsWriteArgs(): array {
		$yes_no = array(
			'type' => 'string',
			'sanitize_callback' => 'sanitize_key',
			'validate_callback' => static function ( $v ) {
				return in_array($v, array( 'yes', 'no' ), true);
			},
		);

		$connection_id = array(
			'type' => 'integer',
			'sanitize_callback' => 'absint',
			'validate_callback' => static function ( $v ) {
				return (int) $v >= 0;
			},
		);

		return array(
			'enabled' => $yes_no,
			'log_emails' => $yes_no,
			'log_body' => $yes_no,
			'health_check' => $yes_no,
			'send_as_plain_text_alt' => $yes_no,
			'default_connection_id' => $connection_id,
			'fallback_connection_id' => $connection_id,
			'log_retention_days' => array(
				'type' => 'integer',
				'sanitize_callback' => 'absint',
				'validate_callback' => static function ( $v ) {
					return (int) $v >= 0 && (int) $v <= 3650;
				},
			),
			'run_health_now' => array(
				'type' => 'boolean',
				'default' => false,
			),
		);
	}

	/**
	 * Log list args.
	 *
	 * @return array<string,mixed>
	 */
	private function logListArgs(): array {
		return array(
			'page' => array(
				'default' => 1,
				'sanitize_callback' => 'absint',
			),
			'per_page' => array(
				'default' => 20,
				'sanitize_callback' => 'absint',
			),
			'search' => array(
				'default' => '',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'status' => array(
				'default' => '',
				'sanitize_callback' => 'sanitize_key',
			),
			'provider' => array(
				'default' => '',
				'sanitize_callback' => 'sanitize_key',
			),
			'connection_id' => array(
				'default' => 0,
				'sanitize_callback' => 'absint',
			),
			'date_from' => array(
				'default' => '',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'date_to' => array(
				'default' => '',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'orderby' => array(
				'default' => 'created_at',
				'sanitize_callback' => 'sanitize_key',
			),
			'order' => array(
				'default' => 'DESC',
				'sanitize_callback' => static function ( $v ) {
					$v = strtoupper((string) $v);
					return 'ASC' === $v ? 'ASC' : 'DESC';
				},
			),
		);
	}
}
