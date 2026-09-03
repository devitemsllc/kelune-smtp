<?php
/**
 * Amazon SES provider (API v2 SendEmail / SendRawEmail).
 *
 * @package KeluneSmtp
 */

declare(strict_types=1);

namespace KeluneSmtp\Mailer\Providers;

use KeluneSmtp\Mailer\Providers\Ses\SignatureV4;
use KeluneSmtp\Models\Connection;
use PHPMailer\PHPMailer\PHPMailer;

if (!defined('ABSPATH')) {
	exit;
}

/**
 * SES driver using wp_safe_remote_post + SigV4.
 */
final class SesProvider extends AbstractProvider {

	/**
	 * {@inheritdoc}
	 */
	public function validate(array $settings): array {
		$errors = array();
		if ('' === $this->resolveSecret($settings, 'access_key')) {
			$errors['access_key'] = __('AWS access key is required.', 'kelune-smtp');
		}
		if ('' === $this->resolveSecret($settings, 'secret_key')) {
			$errors['secret_key'] = __('AWS secret key is required.', 'kelune-smtp');
		}
		$region = isset($settings['region']) ? (string) $settings['region'] : '';
		if ('' === $region) {
			$errors['region'] = __('AWS region is required.', 'kelune-smtp');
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
				$region = (string) ($s['region'] ?? 'us-east-1');
				// phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- AWS SES endpoint for the region the user configured.
				$host = 'email.' . $region . '.amazonaws.com';
				$uri = '/v2/email/outbound-emails';

				// The SMTP header set, not the mail() one: recipients travel in Destination,
				// so the message must carry no Bcc header, and only this transport forces
				// CRLF. preSend() builds the headers and body getSentMIMEMessage() returns.
				try {
					$mailer->isSMTP();
					$mailer->preSend();
					$raw = $mailer->getSentMIMEMessage();
				} catch (\Throwable $e) {
					return array(
						'success' => false,
						'message' => $e->getMessage(),
						'response' => array( 'error' => $e->getMessage() ),
					);
				}

				$payload = array(
					'Content' => array(
						'Raw' => array(
							'Data' => base64_encode($raw), // SES takes the raw MIME message base64-encoded.
						),
					),
				);

				$destination = array_filter(
					array(
						'ToAddresses' => $this->emails($mailer->getToAddresses()),
						'CcAddresses' => $this->emails($mailer->getCcAddresses()),
						'BccAddresses' => $this->emails($mailer->getBccAddresses()),
					)
				);
				if ($destination) {
					$payload['Destination'] = $destination;
				}

				$body = wp_json_encode($payload);

				$access = $this->resolveSecret($s, 'access_key');
				$secret = $this->resolveSecret($s, 'secret_key');

				$signer = new SignatureV4();
				$headers = $signer->sign(
					'POST',
					$host,
					$uri,
					'',
					(string) $body,
					$region,
					'ses',
					$access,
					$secret,
					array( 'Content-Type' => 'application/json' )
				);

				$response = wp_safe_remote_post(
					'https://' . $host . $uri,
					array(
						'timeout' => $this->httpTimeout(),
						'headers' => $headers,
						'body' => (string) $body,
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
						'message' => __('Email sent via Amazon SES.', 'kelune-smtp'),
						'response' => is_array($json) ? $json : array( 'body' => $rawB ),
					);
				}

				$message = is_array($json) && isset($json['message']) ? (string) $json['message'] : $rawB;
				return array(
					'success' => false,
					'message' => $message ? $message : __('Amazon SES rejected the request.', 'kelune-smtp'),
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
		$region = (string) ($s['region'] ?? 'us-east-1');
		// phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- AWS SES endpoint for the region the user configured.
		$host = 'email.' . $region . '.amazonaws.com';
		$uri = '/v2/email/account';
		$access = $this->resolveSecret($s, 'access_key');
		$secret = $this->resolveSecret($s, 'secret_key');

		$signer = new SignatureV4();
		$headers = $signer->sign('GET', $host, $uri, '', '', $region, 'ses', $access, $secret);
		$response = wp_safe_remote_get(
			'https://' . $host . $uri,
			array(
				'timeout' => $this->httpTimeout(),
				'headers' => $headers,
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
				'message' => __('Amazon SES account credentials are valid.', 'kelune-smtp'),
			);
		}
		$body = (string) wp_remote_retrieve_body($response);
		return array(
			'success' => false,
			'message' => $body ? $body : sprintf(
				/* translators: %d: HTTP status code */
				__('Amazon SES health check failed (HTTP %d).', 'kelune-smtp'),
				$code
			),
		);
	}

	/**
	 * Plain address list from a PHPMailer address array.
	 *
	 * @param array<int|string,mixed> $addresses Addresses.
	 * @return string[]
	 */
	private function emails(array $addresses): array {
		$out = array();
		foreach ($addresses as $addr) {
			$email = is_array($addr) ? (string) ( $addr[0] ?? '' ) : '';
			if ('' !== $email) {
				$out[] = $email;
			}
		}
		return $out;
	}
}
