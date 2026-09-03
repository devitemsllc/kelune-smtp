<?php
/**
 * SendGrid HTTP API provider.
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
 * SendGrid driver.
 */
final class SendGridProvider extends AbstractProvider {

	/**
	 * {@inheritdoc}
	 */
	public function validate(array $settings): array {
		$errors = array();
		if ('' === $this->resolveSecret($settings, 'api_key')) {
			$errors['api_key'] = __('SendGrid API key is required.', 'kelune-smtp');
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
				$apiKey = $this->resolveSecret($s, 'api_key');

				$personalization = array(
					'to' => $this->mapAddresses($mailer->getToAddresses()),
				);
				$cc = $this->mapAddresses($mailer->getCcAddresses());
				if ($cc) {
					$personalization['cc'] = $cc;
				}
				$bcc = $this->mapAddresses($mailer->getBccAddresses());
				if ($bcc) {
					$personalization['bcc'] = $bcc;
				}

				$content = array();
				if ($this->isHtml($mailer)) {
					if ($mailer->AltBody) {
						$content[] = array(
							'type' => 'text/plain',
							'value' => (string) $mailer->AltBody,
						);
					}
					$content[] = array(
						'type' => 'text/html',
						'value' => (string) $mailer->Body,
					);
				} else {
					$content[] = array(
						'type' => 'text/plain',
						'value' => (string) $mailer->Body,
					);
				}

				$payload = array(
					'personalizations' => array( $personalization ),
					'from' => array(
						'email' => $mailer->From,
						'name' => $mailer->FromName,
					),
					'subject' => (string) $mailer->Subject,
					'content' => $content,
				);

				$rt = $this->mapAddresses($mailer->getReplyToAddresses());
				if ($rt) {
					$payload['reply_to'] = $rt[0];
				}

				$headers = $this->forwardableHeaders($mailer);
				if ($headers) {
					$payload['headers'] = $headers;
				}

				$attachments = array();
				foreach ($mailer->getAttachments() as $att) {
					$path = is_array($att) ? ( $att[0] ?? '' ) : '';
					$name = is_array($att) ? ( $att[2] ?? basename((string) $path) ) : basename((string) $path);
					$type = is_array($att) ? ( $att[4] ?? 'application/octet-stream' ) : 'application/octet-stream';
					if (!$path) {
						continue;
					}
					$contents = $this->readAttachment((string) $path);
					if (null === $contents) {
						continue;
					}
					$attachments[] = array(
						'content' => base64_encode($contents), // SendGrid takes attachment bytes base64-encoded.
						'type' => $type ? $type : 'application/octet-stream',
						'filename' => $name,
						'disposition' => 'attachment',
					);
				}
				if ($attachments) {
					$payload['attachments'] = $attachments;
				}

				$body = wp_json_encode($payload);
				$response = wp_safe_remote_post(
					'https://api.sendgrid.com/v3/mail/send',
					array(
						'timeout' => $this->httpTimeout(),
						'headers' => array(
							'Authorization' => 'Bearer ' . $apiKey,
							'Content-Type' => 'application/json',
						),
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
						'message' => __('Email sent via SendGrid.', 'kelune-smtp'),
						'response' => array( 'status' => $code ),
					);
				}

				$message = '';
				if (is_array($json) && !empty($json['errors'][0]['message'])) {
					$message = (string) $json['errors'][0]['message'];
				} elseif ($rawB) {
					$message = $rawB;
				}

				return array(
					'success' => false,
					'message' => $message ? $message : __('SendGrid rejected the request.', 'kelune-smtp'),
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
		$apiKey = $this->resolveSecret($connection->settings, 'api_key');

		$response = wp_safe_remote_get(
			'https://api.sendgrid.com/v3/scopes',
			array(
				'timeout' => $this->httpTimeout(),
				'headers' => array(
					'Authorization' => 'Bearer ' . $apiKey,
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
				'message' => __('SendGrid API key is valid.', 'kelune-smtp'),
			);
		}
		return array(
			'success' => false,
			'message' => sprintf(
				/* translators: %d: HTTP status */
				__('SendGrid health check failed (HTTP %d).', 'kelune-smtp'),
				$code
			),
		);
	}

	/**
	 * Map PHPMailer addresses to SendGrid objects.
	 *
	 * @param array<int,array{0?:string,1?:string}>|array<string,array{0?:string,1?:string}> $addresses Addresses.
	 * @return array<int,array{email:string,name?:string}>
	 */
	private function mapAddresses(array $addresses): array {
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
			$item = array( 'email' => $email );
			if ('' !== $name) {
				$item['name'] = $name;
			}
			$out[] = $item;
		}
		return $out;
	}
}
