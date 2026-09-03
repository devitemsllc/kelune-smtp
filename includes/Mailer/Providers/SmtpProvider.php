<?php
/**
 * Classic SMTP provider via PHPMailer.
 *
 * @package KeluneSmtp
 */

declare(strict_types=1);

namespace KeluneSmtp\Mailer\Providers;

use KeluneSmtp\Models\Connection;
use PHPMailer\PHPMailer\Exception as PhpMailerException;
use PHPMailer\PHPMailer\PHPMailer;

if (!defined('ABSPATH')) {
	exit;
}

/**
 * SMTP driver.
 */
final class SmtpProvider extends AbstractProvider {

	/**
	 * {@inheritdoc}
	 */
	public function validate(array $settings): array {
		$errors = array();
		$host = isset($settings['host']) ? trim((string) $settings['host']) : '';
		if ('' === $host) {
			$errors['host'] = __('SMTP host is required.', 'kelune-smtp');
		}
		$port = isset($settings['port']) ? (int) $settings['port'] : 0;
		if ($port < 1 || $port > 65535) {
			$errors['port'] = __('SMTP port must be between 1 and 65535.', 'kelune-smtp');
		}
		$enc = isset($settings['encryption']) ? (string) $settings['encryption'] : 'none';
		if (!in_array($enc, array( 'none', 'ssl', 'tls' ), true)) {
			$errors['encryption'] = __('Invalid encryption option.', 'kelune-smtp');
		}
		$auth = isset($settings['auth']) ? (string) $settings['auth'] : 'yes';
		if ('yes' === $auth) {
			if ('' === trim($this->resolveSecret($settings, 'username'))) {
				$errors['username'] = __('SMTP username is required when authentication is enabled.', 'kelune-smtp');
			}
		}
		return $errors;
	}

	/**
	 * {@inheritdoc}
	 */
	public function send(PHPMailer $mailer, Connection $connection): array {
		return $this->timed(
			function () use ($mailer, $connection) {
				$s = $connection->settings;
				try {
					$mailer->isSMTP();
					$mailer->Host = (string) ($s['host'] ?? '');
					$mailer->Port = (int) ($s['port'] ?? 587);
					$mailer->SMTPAuth = ( !isset($s['auth']) || 'yes' === $s['auth'] );
					$enc = (string) ($s['encryption'] ?? 'tls');
					$mailer->SMTPSecure = 'none' === $enc ? '' : $enc;
					$mailer->SMTPAutoTLS = !isset($s['auto_tls']) || 'yes' === $s['auto_tls'];
					// PHPMailer defaults to 300s, long enough to hold the whole request open.
					$mailer->Timeout = $this->httpTimeout();

					if ($mailer->SMTPAuth) {
						$mailer->Username = (string) ($s['username'] ?? '');
						$mailer->Password = $this->resolveSecret($s, 'password');
					}

					$ok = $mailer->send();
					if (!$ok) {
						return array(
							'success' => false,
							'message' => $mailer->ErrorInfo ? $mailer->ErrorInfo : __('SMTP send failed.', 'kelune-smtp'),
							'response' => array( 'error' => $mailer->ErrorInfo ),
						);
					}

					return array(
						'success' => true,
						'message' => __('Email sent via SMTP.', 'kelune-smtp'),
						'response' => array( 'transport' => 'smtp' ),
					);
				} catch (PhpMailerException $e) {
					return array(
						'success' => false,
						'message' => $e->getMessage(),
						'response' => array( 'error' => $e->getMessage() ),
					);
				} catch (\Throwable $e) {
					return array(
						'success' => false,
						'message' => $e->getMessage(),
						'response' => array( 'error' => $e->getMessage() ),
					);
				}
			}
		);
	}

	/**
	 * {@inheritdoc}
	 */
	public function healthCheck(Connection $connection): array {
		$errors = $this->validate($connection->settings);
		if ($errors) {
			return array(
				'success' => false,
				'message' => implode(' ', array_values($errors)),
			);
		}

		$s = $connection->settings;
		try {
			$mailer = $this->freshMailer();
			$mailer->isSMTP();
			$mailer->Host = (string) ($s['host'] ?? '');
			$mailer->Port = (int) ($s['port'] ?? 587);
			$mailer->SMTPAuth = ( !isset($s['auth']) || 'yes' === $s['auth'] );
			$enc = (string) ($s['encryption'] ?? 'tls');
			$mailer->SMTPSecure = 'none' === $enc ? '' : $enc;
			$mailer->Timeout = 15;
			if ($mailer->SMTPAuth) {
				$mailer->Username = (string) ($s['username'] ?? '');
				$mailer->Password = $this->resolveSecret($s, 'password');
			}

			if (!$mailer->smtpConnect()) {
				return array(
					'success' => false,
					'message' => $mailer->ErrorInfo ? $mailer->ErrorInfo : __('SMTP connection failed.', 'kelune-smtp'),
				);
			}
			$mailer->smtpClose();
			return array(
				'success' => true,
				'message' => __('SMTP connection and authentication succeeded.', 'kelune-smtp'),
			);
		} catch (\Throwable $e) {
			return array(
				'success' => false,
				'message' => $e->getMessage(),
			);
		}
	}

	/**
	 * Create a bare PHPMailer for health probes.
	 */
	private function freshMailer(): PHPMailer {
		if (!class_exists('PHPMailer\\PHPMailer\\PHPMailer', false)) {
			require_once ABSPATH . WPINC . '/PHPMailer/PHPMailer.php';
			require_once ABSPATH . WPINC . '/PHPMailer/SMTP.php';
			require_once ABSPATH . WPINC . '/PHPMailer/Exception.php';
		}
		return new PHPMailer(true);
	}
}
