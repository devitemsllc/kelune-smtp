<?php
/**
 * Mail engine — pre_wp_mail entry point.
 *
 * @package KeluneSmtp
 */

declare(strict_types=1);

namespace KeluneSmtp\Mailer;

use KeluneSmtp\Mailer\Providers\ProviderFactory;
use KeluneSmtp\Models\Connection;
use KeluneSmtp\Repositories\ConnectionRepository;
use KeluneSmtp\Services\ConnectionResolver;
use KeluneSmtp\Services\LoggerService;
use KeluneSmtp\Services\SettingsService;
use PHPMailer\PHPMailer\PHPMailer;
use WP_Error;

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Intercepts wp_mail via pre_wp_mail.
 */
final class Mailer {

	/** @var ConnectionResolver */
	private $resolver;

	/** @var SettingsService */
	private $settings;

	/** @var ProviderFactory */
	private $providers;

	/** @var PhpMailerBuilder */
	private $builder;

	/** @var LoggerService */
	private $logger;

	/** @var ConnectionRepository */
	private $connections;

	/**
	 * @param ConnectionResolver $resolver Resolver.
	 * @param SettingsService $settings Settings.
	 * @param ProviderFactory $providers Factory.
	 * @param PhpMailerBuilder $builder Builder.
	 * @param LoggerService $logger Logger.
	 * @param ConnectionRepository $connections Connections.
	 */
	public function __construct(
		ConnectionResolver $resolver,
		SettingsService $settings,
		ProviderFactory $providers,
		PhpMailerBuilder $builder,
		LoggerService $logger,
		ConnectionRepository $connections
	) {
		$this->resolver = $resolver;
		$this->settings = $settings;
		$this->providers = $providers;
		$this->builder = $builder;
		$this->logger = $logger;
		$this->connections = $connections;
	}

	/**
	 * Hook callback for pre_wp_mail.
	 *
	 * @param null|bool $return Short-circuit value.
	 * @param array<string,mixed> $atts Mail attributes.
	 * @return null|bool
	 */
	public function preWpMail($return, $atts) {
		if (null !== $return) {
			return $return;
		}

		if (!is_array($atts)) {
			$atts = array();
		}

		if ($this->resolver->isDormant()) {
			return null;
		}

		/**
		 * Whether Kelune SMTP should route this email.
		 *
		 * @param bool $should Whether to route.
		 * @param array<string,mixed> $atts Attributes.
		 */
		if (!apply_filters('kelune_smtp/should_route', true, $atts)) {
			return null;
		}

		try {
			$phpmailer = $this->builder->build($atts);
		} catch (\Throwable $e) {
			$wp_error = new WP_Error('wp_mail_failed', $e->getMessage());
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core WordPress hook, fired deliberately for compatibility.
			do_action('wp_mail_failed', $wp_error);
			return false;
		}

		if ('yes' === $this->settings->get('send_as_plain_text_alt', 'no') && false !== stripos((string) $phpmailer->ContentType, 'html') && '' === (string) $phpmailer->AltBody) {
			$phpmailer->AltBody = wp_strip_all_tags((string) $phpmailer->Body);
		}

		$connection = $this->resolver->resolveForEmail((string) $phpmailer->From, $atts);
		if (!$connection) {
			return null;
		}

		$this->applyConnectionIdentity($phpmailer, $connection);

		/**
		 * Fires before a provider send. A fallback retry is its own attempt, with its
		 * own mailer and connection, so this fires again before that one.
		 *
		 * @param PHPMailer $phpmailer Mailer.
		 * @param Connection $connection Connection.
		 */
		do_action('kelune_smtp/before_send', $phpmailer, $connection);

		$provider = $this->providers->make($connection->provider);
		if (!$provider) {
			$result = array(
				'success' => false,
				'message' => __('Unknown mail provider.', 'kelune-smtp'),
				'response' => array(),
			);
			$this->finish($atts, $phpmailer, $connection, $result, false);
			return false;
		}

		$result = $provider->send($phpmailer, $connection);
		$fallback_used = null;
		$usedConnection = $connection;

		if (empty($result['success']) && $this->fallbackAllowed($atts)) {
			$fallbackId = (int) $this->settings->get('fallback_connection_id', 0);
			/**
			 * Filter fallback connection id after a failure.
			 *
			 * @param int $fallbackId Fallback id.
			 * @param Connection $connection Failed connection.
			 * @param array<string,mixed> $atts Attributes.
			 */
			$fallbackId = (int) apply_filters('kelune_smtp/fallback_connection_id', $fallbackId, $connection, $atts);

			if ($fallbackId > 0 && $fallbackId !== (int) $connection->id) {
				$fallback = $this->connections->find($fallbackId, true);
				if ($fallback && 1 === (int) $fallback->is_active) {
					$fbProvider = $this->providers->make($fallback->provider);
					if ($fbProvider) {
						// Fresh mailer: the first may be half-used, and the fallback has its own identity.
						$fallback_used = array(
							'from' => (int) $connection->id,
							'to' => (int) $fallback->id,
							'outcome' => 'failed',
						);
						try {
							$phpmailer2 = $this->builder->build($atts);
							if ('yes' === $this->settings->get('send_as_plain_text_alt', 'no') && false !== stripos((string) $phpmailer2->ContentType, 'html') && '' === (string) $phpmailer2->AltBody) {
								$phpmailer2->AltBody = wp_strip_all_tags((string) $phpmailer2->Body);
							}
							$this->applyConnectionIdentity($phpmailer2, $fallback);

							/** This action is documented in includes/Mailer/Mailer.php */
							do_action('kelune_smtp/before_send', $phpmailer2, $fallback);

							$fbResult = $fbProvider->send($phpmailer2, $fallback);
							if (!empty($fbResult['success'])) {
								$fallback_used['outcome'] = 'sent';
								$fallback_used['primary_error'] = isset($result['message']) ? (string) $result['message'] : '';
								$result = $fbResult;
								$usedConnection = $fallback;
								$phpmailer = $phpmailer2;
							} else {
								$fallback_used['error'] = isset($fbResult['message']) ? (string) $fbResult['message'] : '';
							}
						} catch (\Throwable $e) {
							$fallback_used['error'] = $e->getMessage();
						}
					}
				}
			}
		}

		if ($fallback_used) {
			// Only 'extra' and 'response' reach the log row.
			if (!isset($result['extra']) || !is_array($result['extra'])) {
				$result['extra'] = array();
			}
			$result['extra']['fallback_used'] = $fallback_used;
		}

		$ok = !empty($result['success']);
		$this->finish($atts, $phpmailer, $usedConnection, $result, $ok, $fallback_used);
		return $ok;
	}

	/**
	 * Whether a failed send may be retried on the fallback connection. The Email Test
	 * turns this off: a silent retry would report success for a broken connection.
	 *
	 * @param array<string,mixed> $atts Mail attributes.
	 */
	private function fallbackAllowed(array $atts): bool {
		/**
		 * Filter whether the fallback connection may be used for this email.
		 *
		 * @param bool $allowed Whether the fallback may run.
		 * @param array<string,mixed> $atts Mail attributes.
		 */
		return (bool) apply_filters('kelune_smtp/use_fallback', true, $atts);
	}

	/**
	 * Apply force-from / return-path from the connection.
	 *
	 * @param PHPMailer $phpmailer Mailer.
	 * @param Connection $connection Connection.
	 */
	private function applyConnectionIdentity(PHPMailer $phpmailer, Connection $connection): void {
		// Force only decides whether to overwrite a sender the caller named; a From still
		// on core's placeholder means nobody named one, so the connection's own takes it.
		$named_email = '' !== $phpmailer->From && PhpMailerBuilder::defaultFromEmail() !== $phpmailer->From;
		if (( $connection->force_from_email || !$named_email ) && '' !== $connection->sender_email) {
			$phpmailer->From = $connection->sender_email;
			try {
				$phpmailer->setFrom($connection->sender_email, $phpmailer->FromName, false);
			} catch (\Throwable $e) {
				// From is already set directly above; the setter is a best effort.
			}
		}
		$named_name = '' !== $phpmailer->FromName && PhpMailerBuilder::DEFAULT_FROM_NAME !== $phpmailer->FromName;
		if (( $connection->force_from_name || !$named_name ) && '' !== $connection->sender_name) {
			$phpmailer->FromName = $connection->sender_name;
		}
		if ($connection->return_path) {
			$phpmailer->Sender = $phpmailer->From;
		}
	}

	/**
	 * Log, touch, fire hooks.
	 *
	 * @param array<string,mixed> $atts Attributes.
	 * @param PHPMailer $phpmailer Mailer.
	 * @param Connection $connection Connection used.
	 * @param array<string,mixed> $result Provider result.
	 * @param bool $ok Success.
	 * @param array<string,mixed>|null $fallback_used Fallback attempt, if any.
	 */
	private function finish(array $atts, PHPMailer $phpmailer, Connection $connection, array $result, bool $ok, ?array $fallback_used = null): void {
		$logId = 0;
		try {
			$logId = (int) $this->logger->logSend($atts, $phpmailer, $connection, $result, $ok);
		} catch (\Throwable $e) {
			// Logging must never change send outcome.
		}

		try {
			$this->connections->touchLastUsed((int) $connection->id);
		} catch (\Throwable $e) {
			// A failed timestamp write must never change the send outcome.
		}

		if ($ok) {
			/**
			 * Fires after a successful send.
			 *
			 * @param int $logId Log id.
			 * @param Connection $connection Connection.
			 * @param mixed $response Provider response.
			 */
			do_action('kelune_smtp/email_sent', $logId, $connection, $result['response'] ?? null);
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core WordPress hook, fired deliberately for compatibility.
			do_action('wp_mail_succeeded', $atts);
		} else {
			$error = new WP_Error(
				'wp_mail_failed',
				isset($result['message']) ? (string) $result['message'] : __('Email failed to send.', 'kelune-smtp'),
				$result['response'] ?? array()
			);
			/**
			 * Fires after a failed send.
			 *
			 * @param int $logId Log id.
			 * @param Connection $connection Connection.
			 * @param WP_Error $error Error.
			 */
			do_action('kelune_smtp/email_failed', $logId, $connection, $error);

			/**
			 * Fires when a send failed and no fallback delivered it.
			 *
			 * @param int $logId Log id.
			 * @param Connection $connection Connection used.
			 * @param WP_Error $error Error.
			 * @param array<string,mixed>|null $fallback_used Fallback attempt, or null when none ran.
			 */
			do_action('kelune_smtp/email_failed_no_fallback', $logId, $connection, $error, $fallback_used);

			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core WordPress hook, fired deliberately for compatibility.
			do_action('wp_mail_failed', $error);
		}
	}
}
