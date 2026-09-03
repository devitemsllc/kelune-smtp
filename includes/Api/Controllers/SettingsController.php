<?php
/**
 * Settings REST controller.
 *
 * @package KeluneSmtp
 */

declare(strict_types=1);

namespace KeluneSmtp\Api\Controllers;

use KeluneSmtp\Repositories\ConnectionRepository;
use KeluneSmtp\Services\ConnectionResolver;
use KeluneSmtp\Services\Encryption;
use KeluneSmtp\Services\HealthService;
use KeluneSmtp\Services\SettingsService;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Settings endpoints.
 */
final class SettingsController extends BaseController {

	/** @var SettingsService */
	private $settings;

	/** @var ConnectionResolver */
	private $resolver;

	/** @var ConnectionRepository */
	private $connections;

	/** @var HealthService */
	private $health;

	/**
	 * @param SettingsService $settings Settings.
	 * @param ConnectionResolver $resolver Resolver.
	 * @param ConnectionRepository $connections Connections.
	 * @param HealthService $health Health.
	 */
	public function __construct(
		SettingsService $settings,
		ConnectionResolver $resolver,
		ConnectionRepository $connections,
		HealthService $health
	) {
		$this->settings = $settings;
		$this->resolver = $resolver;
		$this->connections = $connections;
		$this->health = $health;
	}

	/**
	 * GET settings + derived state.
	 * @return WP_REST_Response
	 */
	public function get() {
		return $this->success($this->payload());
	}

	/**
	 * POST partial merge.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update(WP_REST_Request $request) {
		$partial = array();
		foreach (array_keys($this->settings->defaults()) as $key) {
			if (null !== $request->get_param($key)) {
				$partial[ $key ] = $request->get_param($key);
			}
		}

		$invalid = $this->validateFallback($partial);
		if ($invalid) {
			return $invalid;
		}

		if ($partial) {
			$this->settings->update($partial);
			$this->resolver->flushMemo();
		}

		$extra = array();
		if ($request->get_param('run_health_now')) {
			$this->health->checkAllActive();
			$extra['health_ran'] = true;
		}

		$data = $this->payload();
		$data['extra'] = $extra;
		return $this->success($data, __('Settings saved.', 'kelune-smtp'));
	}

	/**
	 * Reject a fallback that cannot do its job, before anything is saved: one equal to
	 * the default is a no-op at send time, and an inactive or deleted one is skipped.
	 *
	 * @param array<string,mixed> $partial Incoming settings patch.
	 * @return \WP_Error|null Error when the patch must be rejected.
	 */
	private function validateFallback(array $partial) {
		$fallbackId = array_key_exists('fallback_connection_id', $partial)
			? (int) $partial['fallback_connection_id']
			: (int) $this->settings->get('fallback_connection_id', 0);

		if ($fallbackId < 1) {
			return null;
		}

		$fallback = $this->connections->find($fallbackId, false);
		if (!$fallback) {
			return $this->error(
				'kelune_smtp_invalid_fallback',
				__('The selected fallback connection no longer exists.', 'kelune-smtp'),
				400,
				array( 'errors' => array( 'fallback_connection_id' => __('Connection not found.', 'kelune-smtp') ) )
			);
		}

		if (1 !== (int) $fallback->is_active) {
			return $this->error(
				'kelune_smtp_inactive_fallback',
				__('The fallback connection must be active.', 'kelune-smtp'),
				400,
				array( 'errors' => array( 'fallback_connection_id' => __('This connection is inactive.', 'kelune-smtp') ) )
			);
		}

		// Compare against the id in force once this patch lands.
		$defaultId = array_key_exists('default_connection_id', $partial)
			? (int) $partial['default_connection_id']
			: 0;
		if ($defaultId < 1) {
			$defaultId = (int) $this->resolver->getDefaultId();
		}

		if ($defaultId > 0 && $defaultId === $fallbackId) {
			return $this->error(
				'kelune_smtp_fallback_conflict',
				__('The fallback connection must differ from the default connection.', 'kelune-smtp'),
				400,
				array( 'errors' => array( 'fallback_connection_id' => __('Choose a different connection than the default.', 'kelune-smtp') ) )
			);
		}

		return null;
	}

	/**
	 * Settings payload.
	 *
	 * @return array<string,mixed>
	 */
	private function payload(): array {
		$settings = $this->settings->all();
		$defaultId = $this->resolver->getDefaultId();
		$settings['default_connection_id'] = $defaultId ? $defaultId : 0;

		return array(
			'settings' => $settings,
			'dormant_reason' => $this->resolver->dormantReason(),
			'diagnostics' => array(
				'php_version' => PHP_VERSION,
				'wp_version' => get_bloginfo('version'),
				'openssl_available' => Encryption::isAvailable(),
				'openssl_aead' => Encryption::hasAead(),
				'cron_next_run' => wp_next_scheduled('kelune_smtp_daily_tasks'),
				'plugin_version' => KELUNE_SMTP_VERSION,
			),
		);
	}
}
