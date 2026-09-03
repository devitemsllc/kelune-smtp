<?php
/**
 * Logging, pruning, and resend orchestration.
 *
 * @package KeluneSmtp
 */

declare(strict_types=1);

namespace KeluneSmtp\Services;

use KeluneSmtp\Models\Connection;
use KeluneSmtp\Repositories\EmailLogRepository;
use PHPMailer\PHPMailer\PHPMailer;

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Email logging service.
 */
final class LoggerService {

	public const RESEND_FLAG = 'KELUNE_SMTP_RESENDING';

	/** @var EmailLogRepository */
	private $logs;

	/** @var SettingsService */
	private $settings;

	/**
	 * @param EmailLogRepository $logs Logs.
	 * @param SettingsService $settings Settings.
	 */
	public function __construct(EmailLogRepository $logs, SettingsService $settings) {
		$this->logs = $logs;
		$this->settings = $settings;
	}

	/**
	 * Persist a send result. Returns log id or 0.
	 *
	 * @param array<string,mixed> $atts Attributes.
	 * @param PHPMailer $phpmailer Mailer.
	 * @param Connection $connection Connection.
	 * @param array<string,mixed> $result Provider result.
	 * @param bool $ok Success.
	 */
	public function logSend(array $atts, PHPMailer $phpmailer, Connection $connection, array $result, bool $ok): int {
		if (defined(self::RESEND_FLAG) && constant(self::RESEND_FLAG)) {
			return 0;
		}

		/**
		 * Whether this send should be logged.
		 *
		 * @param bool $should Whether to log.
		 * @param string $status Status.
		 * @param array<string,mixed> $atts Attributes.
		 */
		$status = $ok ? 'sent' : 'failed';
		if ('yes' !== $this->settings->get('log_emails', 'yes')) {
			return 0;
		}
		if (!apply_filters('kelune_smtp/should_log', true, $status, $atts)) {
			return 0;
		}

		$recipients = array(
			'to' => $this->mapAddresses($phpmailer->getToAddresses()),
			'cc' => $this->mapAddresses($phpmailer->getCcAddresses()),
			'bcc' => $this->mapAddresses($phpmailer->getBccAddresses()),
			'reply_to' => $this->mapAddresses($phpmailer->getReplyToAddresses()),
		);

		$to_primary = '';
		if (!empty($recipients['to'][0]['email'])) {
			$to_primary = $recipients['to'][0]['email'];
		}

		$body = '';
		if ('yes' === $this->settings->get('log_body', 'yes')) {
			$body = (string) $phpmailer->Body;
		}

		$attachments = array();
		foreach ($phpmailer->getAttachments() as $att) {
			$path = is_array($att) ? ( $att[0] ?? '' ) : '';
			if ($path) {
				$attachments[] = $path;
			}
		}

		$extra = array();
		if (isset($result['duration_ms'])) {
			$extra['send_time_ms'] = (int) $result['duration_ms'];
		}
		if (!empty($result['extra']) && is_array($result['extra'])) {
			$extra = array_merge($extra, $result['extra']);
		}

		$id = $this->logs->insert(
			array(
				'connection_id' => (int) $connection->id,
				'provider' => $connection->provider,
				'from_email' => (string) $phpmailer->From,
				'from_name' => (string) $phpmailer->FromName,
				'to_primary' => $to_primary,
				'recipients' => $recipients,
				'subject' => (string) $phpmailer->Subject,
				'body' => $body,
				'headers' => $this->customHeaders($phpmailer),
				'attachments' => $attachments,
				'status' => $status,
				'response' => $result['response'] ?? array( 'message' => $result['message'] ?? '' ),
				'extra' => $extra,
			)
		);

		return $id ? (int) $id : 0;
	}

	/**
	 * Resend a logged email.
	 *
	 * @param int $id Log id.
	 * @param string[] $recipients Optional override recipients (to only; cc/bcc dropped).
	 * @return array{success:bool,message:string}
	 */
	public function resend(int $id, array $recipients = array()): array {
		$log = $this->logs->find($id);
		if (!$log) {
			return array(
				'success' => false,
				'message' => __('Log entry not found.', 'kelune-smtp'),
			);
		}

		if (null === $log->body || '' === (string) $log->body) {
			return array(
				'success' => false,
				'message' => __('This log has no stored body, so it cannot be resent. Enable “Store message body” in Settings for future emails.', 'kelune-smtp'),
			);
		}

		$to = array();
		if ($recipients) {
			foreach ($recipients as $r) {
				$r = sanitize_email((string) $r);
				if ($r) {
					$to[] = $r;
				}
			}
		} else {
			foreach ((array) ( $log->recipients['to'] ?? array() ) as $addr) {
				$email = is_array($addr) ? ( $addr['email'] ?? '' ) : (string) $addr;
				if ($email) {
					$to[] = $email;
				}
			}
		}

		if (!$to) {
			return array(
				'success' => false,
				'message' => __('No recipients available for resend.', 'kelune-smtp'),
			);
		}

		$headers = array();
		if ($log->from_email) {
			$from = $log->from_name
				? sprintf('%s <%s>', $log->from_name, $log->from_email)
				: $log->from_email;
			$headers[] = 'From: ' . $from;
		}

		$body = (string) $log->body;
		if ($body !== wp_strip_all_tags($body)) {
			$headers[] = 'Content-Type: text/html; charset=UTF-8';
		}

		if (!$recipients) {
			foreach ((array) ( $log->recipients['cc'] ?? array() ) as $addr) {
				$email = is_array($addr) ? ( $addr['email'] ?? '' ) : (string) $addr;
				if ($email) {
					$headers[] = 'Cc: ' . $email;
				}
			}
			foreach ((array) ( $log->recipients['bcc'] ?? array() ) as $addr) {
				$email = is_array($addr) ? ( $addr['email'] ?? '' ) : (string) $addr;
				if ($email) {
					$headers[] = 'Bcc: ' . $email;
				}
			}
			foreach ((array) ( $log->recipients['reply_to'] ?? array() ) as $addr) {
				$email = is_array($addr) ? ( $addr['email'] ?? '' ) : (string) $addr;
				if ($email) {
					$headers[] = 'Reply-To: ' . $email;
				}
			}
		}

		$attachments = array();
		foreach ((array) $log->attachments as $path) {
			$path = (string) $path;
			$real = realpath($path);
			if ($real && is_readable($real)) {
				$attachments[] = $real;
			}
		}

		if (!defined(self::RESEND_FLAG)) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.VariableConstantNameFound -- Class constant, not a global constant.
			define(self::RESEND_FLAG, true);
		}

		$start = microtime(true);
		$ok = wp_mail($to, (string) $log->subject, $body, $headers, $attachments);
		$ms = (int) round(( microtime(true) - $start ) * 1000);

		$extra = is_array($log->extra) ? $log->extra : array();
		$resends = isset($extra['resends']) && is_array($extra['resends']) ? $extra['resends'] : array();
		$resends[] = array(
			'at' => current_time('mysql', true),
			'target' => $to,
			'success' => (bool) $ok,
			'duration_ms' => $ms,
		);
		if (count($resends) > 20) {
			$resends = array_slice($resends, -20);
		}
		$extra['resends'] = $resends;

		$this->logs->update(
			$id,
			array(
				'resent_count' => (int) $log->resent_count + 1,
				'extra' => $extra,
			)
		);

		return array(
			'success' => (bool) $ok,
			'message' => $ok
				? __('Email resent successfully.', 'kelune-smtp')
				: __('Resend failed.', 'kelune-smtp'),
		);
	}

	/**
	 * Prune by retention setting.
	 */
	public function prune(): int {
		$days = (int) $this->settings->get('log_retention_days', 14);
		/**
		 * Filter log retention days (0 = keep forever).
		 *
		 * @param int $days Days.
		 */
		$days = (int) apply_filters('kelune_smtp/log_retention_days', $days);
		return $this->logs->pruneOlderThan($days);
	}

	/**
	 * Map address tuples.
	 *
	 * @param array<int|string,mixed> $addresses Addresses.
	 * @return array<int,array{email:string,name:string}>
	 */
	private function mapAddresses(array $addresses): array {
		$out = array();
		foreach ($addresses as $addr) {
			$email = is_array($addr) ? (string) ( $addr[0] ?? '' ) : '';
			$name = is_array($addr) ? (string) ( $addr[1] ?? '' ) : '';
			if ($email) {
				$out[] = array(
					'email' => $email,
					'name' => $name,
				);
			}
		}
		return $out;
	}

	/**
	 * Custom headers snapshot.
	 *
	 * @param PHPMailer $phpmailer Mailer.
	 * @return array<int,string>
	 */
	private function customHeaders(PHPMailer $phpmailer): array {
		$out = array();
		foreach ($phpmailer->getCustomHeaders() as $header) {
			if (is_array($header) && isset($header[0], $header[1])) {
				$out[] = $header[0] . ': ' . $header[1];
			}
		}
		return $out;
	}
}
