<?php
/**
 * Shared provider behaviour.
 *
 * @package KeluneSmtp
 */

declare(strict_types=1);

namespace KeluneSmtp\Mailer\Providers;

use PHPMailer\PHPMailer\PHPMailer;

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Base provider with shared helpers.
 */
abstract class AbstractProvider implements ProviderInterface {

	/**
	 * HTTP timeout capped from max_execution_time.
	 */
	protected function httpTimeout(): int {
		$max = (int) ini_get('max_execution_time');
		if ($max <= 0) {
			return 30;
		}
		return max(10, min(60, $max - 5));
	}

	/**
	 * Resolve a credential from connection settings.
	 *
	 * @param array<string,mixed> $settings Settings.
	 * @param string $key Field key.
	 */
	protected function resolveSecret(array $settings, string $key): string {
		return isset($settings[ $key ]) ? (string) $settings[ $key ] : '';
	}

	/**
	 * Read attachment bytes with path-traversal guard.
	 *
	 * @param string $path Path.
	 * @return string|null Contents or null when rejected.
	 */
	protected function readAttachment(string $path): ?string {
		$real = realpath($path);
		if (false === $real || !is_readable($real)) {
			return null;
		}
		$real = wp_normalize_path($real);

		$uploads = wp_upload_dir();
		$roots = array(
			isset($uploads['basedir']) ? (string) $uploads['basedir'] : '',
			dirname(untrailingslashit(plugin_dir_path(KELUNE_SMTP_FILE))),
			(string) get_stylesheet_directory(),
			(string) get_template_directory(),
		);

		$ok = false;
		foreach ($roots as $root) {
			if ('' === $root) {
				continue;
			}
			$base = realpath($root);
			if (false === $base) {
				continue;
			}
			if (0 === strpos($real, trailingslashit(wp_normalize_path($base)))) {
				$ok = true;
				break;
			}
		}
		if (!$ok) {
			return null;
		}

		$contents = file_get_contents($real);
		return false === $contents ? null : $contents;
	}

	/**
	 * Scrub Authorization / key material from response payloads before logging.
	 *
	 * @param mixed $payload Response.
	 * @return mixed
	 */
	protected function scrubResponse($payload) {
		if (is_string($payload)) {
			$payload = preg_replace('/Bearer\s+[A-Za-z0-9\-\._~\+\/]+=*/i', 'Bearer [redacted]', $payload);
			$payload = preg_replace('/(api[_-]?key|Authorization|X-Amz-Security-Token)["\']?\s*[:=]\s*["\']?[^"\',\s]+/i', '$1:[redacted]', (string) $payload);
			return $payload;
		}
		if (is_array($payload)) {
			$out = array();
			foreach ($payload as $k => $v) {
				$key = is_string($k) ? strtolower($k) : $k;
				if (is_string($key) && (false !== strpos($key, 'authorization') || false !== strpos($key, 'api_key') || false !== strpos($key, 'secret'))) {
					$out[ $k ] = '[redacted]';
				} else {
					$out[ $k ] = $this->scrubResponse($v);
				}
			}
			return $out;
		}
		return $payload;
	}

	/**
	 * Timing wrapper.
	 *
	 * @param callable $callback Callback returning result array.
	 * @return array{success:bool,message:string,response?:mixed,duration_ms?:int}
	 */
	protected function timed(callable $callback): array {
		$start = microtime(true);
		$raw = $callback();

		if (!is_array($raw)) {
			$raw = array(
				'success' => false,
				'message' => __('Unexpected provider response.', 'kelune-smtp'),
			);
		}

		$result = array(
			'success' => !empty($raw['success']),
			'message' => isset($raw['message']) ? (string) $raw['message'] : '',
			'duration_ms' => (int) round(( microtime(true) - $start ) * 1000),
		);

		if (array_key_exists('response', $raw)) {
			$result['response'] = $this->scrubResponse($raw['response']);
		}

		return $result;
	}

	/**
	 * Content type from PHPMailer.
	 *
	 * @param PHPMailer $mailer Mailer.
	 */
	protected function isHtml(PHPMailer $mailer): bool {
		$type = strtolower((string) $mailer->ContentType);
		return false !== strpos($type, 'html');
	}

	/**
	 * Custom headers safe to hand an API provider.
	 *
	 * SMTP and SES carry these inside the MIME; the API drivers send a structured
	 * payload, so headers are passed across by hand — minus the ones the provider
	 * derives from that payload, which SendGrid rejects the whole request over.
	 * Control bytes are stripped so a wp_mail() caller cannot forge a header.
	 *
	 * @param PHPMailer $mailer Mailer.
	 * @return array<string,string>
	 */
	protected function forwardableHeaders(PHPMailer $mailer): array {
		$reserved = array(
			'to',
			'from',
			'cc',
			'bcc',
			'reply-to',
			'subject',
			'sender',
			'return-path',
			'date',
			'message-id',
			'mime-version',
			'content-type',
			'content-transfer-encoding',
			'received',
			'dkim-signature',
		);

		$out = array();
		foreach ($mailer->getCustomHeaders() as $header) {
			if (!is_array($header) || !isset($header[0], $header[1])) {
				continue;
			}

			$name = trim((string) $header[0]);
			// x-sg-* is SendGrid's own reserved namespace.
			if ('' === $name || in_array(strtolower($name), $reserved, true) || 0 === stripos($name, 'x-sg-')) {
				continue;
			}

			$out[ $name ] = (string) preg_replace('/[\x00-\x1F\x7F]/', '', (string) $header[1]);
		}

		return $out;
	}
}
