<?php
/**
 * Mailgun HTTP API provider.
 *
 * @package KeluneSmtp
 */

declare(strict_types=1);

namespace KeluneSmtp\Mailer\Providers;

use KeluneSmtp\Models\Connection;
use PHPMailer\PHPMailer\PHPMailer;

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Mailgun driver.
 */
final class MailgunProvider extends AbstractProvider {

	/**
	 * {@inheritdoc}
	 */
	public function validate(array $settings): array {
		$errors = array();
		if ('' === $this->resolveSecret($settings, 'api_key')) {
			$errors['api_key'] = __('Mailgun API key is required.', 'kelune-smtp');
		}
		$domain = isset($settings['domain']) ? trim((string) $settings['domain']) : '';
		if ('' === $domain) {
			$errors['domain'] = __('Mailgun domain is required.', 'kelune-smtp');
		}
		$region = isset($settings['region']) ? (string) $settings['region'] : 'us';
		if (!in_array($region, array( 'us', 'eu' ), true)) {
			$errors['region'] = __('Mailgun region must be us or eu.', 'kelune-smtp');
		}
		return $errors;
	}

	/**
	 * API base host.
	 *
	 * @param string $region us|eu.
	 */
	private function apiHost(string $region): string {
		return 'eu' === $region ? 'https://api.eu.mailgun.net' : 'https://api.mailgun.net';
	}

	/**
	 * {@inheritdoc}
	 */
	public function send(PHPMailer $mailer, Connection $connection): array {
		return $this->timed(
			function () use ($mailer, $connection) {
				$s = $connection->settings;
				$region = (string) ($s['region'] ?? 'us');
				$domain = (string) ($s['domain'] ?? '');
				$apiKey = $this->resolveSecret($s, 'api_key');

				$from = $mailer->FromName
					? sprintf('%s <%s>', $mailer->FromName, $mailer->From)
					: $mailer->From;

				$body = array(
					'from' => $from,
					'subject' => (string) $mailer->Subject,
					'to' => $this->addressList($mailer->getToAddresses()),
				);

				$cc = $this->addressList($mailer->getCcAddresses());
				if ($cc) {
					$body['cc'] = $cc;
				}
				$bcc = $this->addressList($mailer->getBccAddresses());
				if ($bcc) {
					$body['bcc'] = $bcc;
				}
				$rt = $this->addressList($mailer->getReplyToAddresses());
				if ($rt) {
					$body['h:Reply-To'] = $rt;
				}

				if ($this->isHtml($mailer)) {
					$body['html'] = (string) $mailer->Body;
					if ($mailer->AltBody) {
						$body['text'] = (string) $mailer->AltBody;
					}
				} else {
					$body['text'] = (string) $mailer->Body;
				}

				foreach ($this->forwardableHeaders($mailer) as $name => $value) {
					$body[ 'h:' . $name ] = $value;
				}

				$url = $this->apiHost($region) . '/v3/' . rawurlencode($domain) . '/messages';

				// Attachments via multipart — Mailgun accepts attachment[] as files.
				$files = array();
				foreach ($mailer->getAttachments() as $att) {
					$path = is_array($att) ? ( $att[0] ?? '' ) : '';
					$name = is_array($att) ? ( $att[2] ?? basename((string) $path) ) : basename((string) $path);
					if (!$path) {
						continue;
					}
					$contents = $this->readAttachment((string) $path);
					if (null === $contents) {
						continue;
					}
					$files[] = array(
						'name' => 'attachment',
						'filename' => $name,
						'contents' => $contents,
					);
				}

				$headers = array(
					'Authorization' => 'Basic ' . base64_encode('api:' . $apiKey), // HTTP Basic credentials.
				);

				if ($files) {
					$boundary = 'kelune_' . wp_generate_password(16, false, false);
					$payload = $this->buildMultipart($body, $files, $boundary);
					$headers['Content-Type'] = 'multipart/form-data; boundary=' . $boundary;
					$request_body = $payload;
				} else {
					$headers['Content-Type'] = 'application/x-www-form-urlencoded';
					$request_body = http_build_query($body);
				}

				$response = wp_safe_remote_post(
					$url,
					array(
						'timeout' => $this->httpTimeout(),
						'headers' => $headers,
						'body' => $request_body,
						'blocking' => true,
					)
				);

				if (is_wp_error($response)) {
					return array(
						'success' => false,
						'message' => $response->get_error_message(),
						'response' => array( 'error' => $response->get_error_message() ),
					);
				}

				$code = (int) wp_remote_retrieve_response_code($response);
				$rawB = (string) wp_remote_retrieve_body($response);
				$json = json_decode($rawB, true);

				if ($code >= 200 && $code < 300) {
					return array(
						'success' => true,
						'message' => __('Email sent via Mailgun.', 'kelune-smtp'),
						'response' => is_array($json) ? $json : array( 'body' => $rawB ),
					);
				}

				$message = is_array($json) && isset($json['message']) ? (string) $json['message'] : $rawB;
				return array(
					'success' => false,
					'message' => $message ? $message : __('Mailgun rejected the request.', 'kelune-smtp'),
					'response' => is_array($json) ? $json : array( 'body' => $rawB, 'status' => $code ),
				);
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
		$region = (string) ($s['region'] ?? 'us');
		$domain = (string) ($s['domain'] ?? '');
		$apiKey = $this->resolveSecret($s, 'api_key');

		$url = $this->apiHost($region) . '/v3/domains/' . rawurlencode($domain);
		$response = wp_safe_remote_get(
			$url,
			array(
				'timeout' => $this->httpTimeout(),
				'headers' => array(
					'Authorization' => 'Basic ' . base64_encode('api:' . $apiKey), // HTTP Basic credentials.
				),
				'blocking' => true,
			)
		);

		if (is_wp_error($response)) {
			return array(
				'success' => false,
				'message' => $response->get_error_message(),
			);
		}
		$code = (int) wp_remote_retrieve_response_code($response);
		if ($code >= 200 && $code < 300) {
			return array(
				'success' => true,
				'message' => __('Mailgun domain credentials are valid.', 'kelune-smtp'),
			);
		}
		return array(
			'success' => false,
			'message' => sprintf(
				/* translators: %d: HTTP status */
				__('Mailgun health check failed (HTTP %d).', 'kelune-smtp'),
				$code
			),
		);
	}

	/**
	 * Flatten PHPMailer address arrays to a comma list.
	 *
	 * @param array<int,array{0?:string,1?:string}>|array<string,array{0?:string,1?:string}> $addresses Addresses.
	 */
	private function addressList(array $addresses): string {
		$out = array();
		foreach ($addresses as $addr) {
			if (!is_array($addr)) {
				continue;
			}
			$email = (string) ( $addr[0] ?? '' );
			$name = (string) ( $addr[1] ?? '' );
			if ('' === $email) {
				continue;
			}
			$out[] = '' !== $name ? sprintf('%s <%s>', $name, $email) : $email;
		}
		return implode(', ', $out);
	}

	/**
	 * Build multipart body.
	 *
	 * @param array<string,string> $fields Fields.
	 * @param array<int,array{name:string,filename:string,contents:string}> $files Files.
	 * @param string $boundary Boundary.
	 */
	private function buildMultipart(array $fields, array $files, string $boundary): string {
		$out = '';
		foreach ($fields as $name => $value) {
			$out .= "--{$boundary}\r\n";
			$out .= 'Content-Disposition: form-data; name="' . $this->quotable($name) . "\"\r\n\r\n";
			$out .= $value . "\r\n";
		}
		foreach ($files as $file) {
			$out .= "--{$boundary}\r\n";
			$out .= 'Content-Disposition: form-data; name="' . $this->quotable($file['name'])
				. '"; filename="' . $this->quotable($file['filename']) . "\"\r\n";
			$out .= "Content-Type: application/octet-stream\r\n\r\n";
			$out .= $file['contents'] . "\r\n";
		}
		$out .= "--{$boundary}--\r\n";
		return $out;
	}

	/**
	 * Strip what a quoted Content-Disposition parameter cannot hold unescaped: a control
	 * byte ends the line, a quote closes it early, a trailing backslash escapes the close.
	 *
	 * @param string $value Raw name or filename.
	 */
	private function quotable(string $value): string {
		return (string) preg_replace('/[\x00-\x1F\x7F"\\\\]/', '', $value);
	}
}
