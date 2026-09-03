<?php
/**
 * Email Test modal sender.
 *
 * @package KeluneSmtp
 */

declare(strict_types=1);

namespace KeluneSmtp\Services;

use KeluneSmtp\Repositories\ConnectionRepository;

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Sends a test email through a chosen connection.
 */
final class TestMailService {

	/** @var ConnectionRepository */
	private $connections;

	/**
	 * @param ConnectionRepository $connections Connections.
	 */
	public function __construct(ConnectionRepository $connections) {
		$this->connections = $connections;
	}

	/**
	 * Send a test message.
	 *
	 * @param int $connectionId Connection id.
	 * @param string $to Recipient.
	 * @param string $subject Subject.
	 * @param string $body Body.
	 * @param bool $isHtml HTML flag.
	 * @return array{success:bool,message:string,response?:mixed}
	 */
	public function send(int $connectionId, string $to, string $subject, string $body, bool $isHtml = true): array {
		$conn = $this->connections->find($connectionId, false);
		if (!$conn || 1 !== (int) $conn->is_active) {
			return array(
				'success' => false,
				'message' => __('Active connection not found.', 'kelune-smtp'),
			);
		}

		$to = sanitize_email($to);
		if (!is_email($to)) {
			return array(
				'success' => false,
				'message' => __('Invalid recipient email.', 'kelune-smtp'),
			);
		}

		$captured = null;
		$listener = static function ( $logId, $connection, $response ) use ( &$captured ) {
			$captured = array(
				'log_id' => $logId,
				'response' => $response,
			);
		};
		$failListener = static function ( $logId, $connection, $error ) use ( &$captured ) {
			$captured = array(
				'log_id' => $logId,
				'response' => is_wp_error($error) ? $error->get_error_message() : $error,
			);
		};

		add_action('kelune_smtp/email_sent', $listener, 10, 3);
		add_action('kelune_smtp/email_failed', $failListener, 10, 3);

		$force = static function () use ($connectionId) {
			return $connectionId;
		};
		add_filter('kelune_smtp/force_connection_id', $force);

		// A test proves one connection works; a fallback retry would mask a broken one.
		add_filter('kelune_smtp/use_fallback', '__return_false');

		$headers = array();
		if ($isHtml) {
			$headers[] = 'Content-Type: text/html; charset=UTF-8';
		}

		$ok = wp_mail($to, $subject, $body, $headers);

		remove_filter('kelune_smtp/force_connection_id', $force);
		remove_filter('kelune_smtp/use_fallback', '__return_false');
		remove_action('kelune_smtp/email_sent', $listener, 10);
		remove_action('kelune_smtp/email_failed', $failListener, 10);

		// Both hooks fire on every routed send, so nothing captured means the mailer never ran.
		if (null === $captured) {
			return array(
				'success' => false,
				'message' => __('Kelune SMTP did not route this email. Check that the plugin is enabled in Settings and that the connection is active.', 'kelune-smtp'),
			);
		}

		return array(
			'success' => (bool) $ok,
			'message' => $ok
				? __('Test email sent successfully.', 'kelune-smtp')
				: __('Test email failed to send.', 'kelune-smtp'),
			'response' => $captured['response'] ?? null,
		);
	}
}
