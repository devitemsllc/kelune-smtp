<?php
/**
 * Connection health probes and daily cron tasks.
 *
 * @package KeluneSmtp
 */

declare(strict_types=1);

namespace KeluneSmtp\Services;

use KeluneSmtp\Mailer\Providers\ProviderFactory;
use KeluneSmtp\Repositories\ConnectionRepository;

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Health checks + daily tasks runner.
 */
final class HealthService {

	/** @var ConnectionRepository */
	private $connections;

	/** @var ProviderFactory */
	private $providers;

	/** @var SettingsService */
	private $settings;

	/** @var LoggerService */
	private $logger;

	/**
	 * @param ConnectionRepository $connections Connections.
	 * @param ProviderFactory $providers Providers.
	 * @param SettingsService $settings Settings.
	 * @param LoggerService $logger Logger.
	 */
	public function __construct(
		ConnectionRepository $connections,
		ProviderFactory $providers,
		SettingsService $settings,
		LoggerService $logger
	) {
		$this->connections = $connections;
		$this->providers = $providers;
		$this->settings = $settings;
		$this->logger = $logger;
	}

	/**
	 * Daily cron callback.
	 */
	public function runDailyTasks(): void {
		try {
			$this->logger->prune();
		} catch (\Throwable $e) {
			// Pruning must never stop the health checks below from running.
		}

		if ('yes' === $this->settings->get('health_check', 'yes')) {
			$this->checkAllActive();
		}
	}

	/**
	 * Probe every active connection.
	 */
	public function checkAllActive(): void {
		foreach ($this->connections->allActive() as $connection) {
			$this->checkConnection((int) $connection->id);
		}
	}

	/**
	 * Probe one connection and persist health fields.
	 *
	 * @param int $id Connection id.
	 * @return array{success:bool,message:string,health_status:string}
	 */
	public function checkConnection(int $id): array {
		$connection = $this->connections->find($id, true);
		if (!$connection) {
			return array(
				'success' => false,
				'message' => __('Connection not found.', 'kelune-smtp'),
				'health_status' => 'unknown',
			);
		}

		$provider = $this->providers->make($connection->provider);
		if (!$provider) {
			$result = array(
				'success' => false,
				'message' => __('Unknown provider.', 'kelune-smtp'),
			);
		} else {
			$result = $provider->healthCheck($connection);
		}

		$status = !empty($result['success']) ? 'healthy' : 'unhealthy';
		$message = isset($result['message']) ? (string) $result['message'] : '';

		$this->connections->update(
			$id,
			array(
				'health_status' => $status,
				'health_message' => $message,
				'health_checked_at' => current_time('mysql', true),
			)
		);

		return array(
			'success' => !empty($result['success']),
			'message' => $message,
			'health_status' => $status,
		);
	}
}
