<?php
/**
 * Core-compatible PHPMailer assembly (mirrors wp_mail internals).
 *
 * @package KeluneSmtp
 */

declare(strict_types=1);

namespace KeluneSmtp\Mailer;

use PHPMailer\PHPMailer\PHPMailer;

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Builds and configures global $phpmailer like core wp_mail().
 */
final class PhpMailerBuilder {

	/**
	 * Display name core falls back to when nothing supplies a From.
	 */
	public const DEFAULT_FROM_NAME = 'WordPress';

	/**
	 * Address core falls back to when nothing supplies a From.
	 *
	 * @return string
	 */
	public static function defaultFromEmail(): string {
		$sitename = wp_parse_url(network_home_url(), PHP_URL_HOST);
		$sitename = is_string($sitename) ? $sitename : '';
		if (0 === strpos($sitename, 'www.')) {
			$sitename = substr($sitename, 4);
		}
		return 'wordpress@' . ( $sitename ? $sitename : 'localhost' );
	}

	/**
	 * Ensure PHPMailer classes are loaded and return an instance.
	 */
	public function create(): PHPMailer {
		global $phpmailer;

		if (!class_exists('PHPMailer\\PHPMailer\\PHPMailer', false)) {
			require_once ABSPATH . WPINC . '/PHPMailer/PHPMailer.php';
			require_once ABSPATH . WPINC . '/PHPMailer/SMTP.php';
			require_once ABSPATH . WPINC . '/PHPMailer/Exception.php';
		}

		$wp_phpmailer = ABSPATH . WPINC . '/class-wp-phpmailer.php';
		if (is_readable($wp_phpmailer)) {
			require_once $wp_phpmailer;
		}

		// Fresh every time: a reused instance can hold a half-finished SMTP conversation.
		if (class_exists('WP_PHPMailer', false)) {
			$phpmailer = new \WP_PHPMailer(true);
		} else {
			$phpmailer = new PHPMailer(true);
		}

		$phpmailer::$validator = static function ( $email ) {
			return (bool) is_email($email);
		};

		return $phpmailer;
	}

	/**
	 * Populate PHPMailer from wp_mail attributes, apply core-compat filters, fire phpmailer_init.
	 *
	 * @param array<string,mixed> $atts Attributes (to, subject, message, headers, attachments, embeds?).
	 * @return PHPMailer
	 */
	public function build(array $atts): PHPMailer {
		$phpmailer = $this->create();

		$to = $atts['to'] ?? '';
		if (!is_array($to)) {
			$to = explode(',', (string) $to);
		}
		$subject = isset($atts['subject']) ? (string) $atts['subject'] : '';
		$message = isset($atts['message']) ? (string) $atts['message'] : '';
		$headers = $atts['headers'] ?? '';
		$attachments = $atts['attachments'] ?? array();
		$embeds = $atts['embeds'] ?? array();

		if (!is_array($attachments)) {
			$attachments = explode("\n", str_replace("\r\n", "\n", (string) $attachments));
		}
		if (!is_array($embeds)) {
			$embeds = array();
		}

		$cc = array();
		$bcc = array();
		$reply_to = array();

		if (empty($headers)) {
			$headers = array();
		} else {
			if (!is_array($headers)) {
				$headers = explode("\n", str_replace("\r\n", "\n", (string) $headers));
			}
		}

		$content_type = 'text/plain';
		$charset = get_bloginfo('charset');
		$from_email = '';
		$from_name = '';

		if (!empty($headers)) {
			foreach ($headers as $header) {
				if (!is_string($header) && !is_numeric($header)) {
					continue;
				}
				$header = (string) $header;
				if (false === strpos($header, ':')) {
					if (false !== stripos($header, 'boundary=')) {
						$parts = preg_split('/boundary=/i', trim($header));
						$boundary = trim(str_replace(array( "'", '"' ), '', $parts[1] ?? ''));
						$phpmailer->ContentType = 'multipart/alternative; boundary="' . $boundary . '"';
						$phpmailer->Body = $message;
					}
					continue;
				}

				list( $name, $content ) = explode(':', trim($header), 2);
				$name = trim($name);
				$content = trim($content);

				switch (strtolower($name)) {
					case 'from':
						$bracket_pos = strpos($content, '<');
						if (false !== $bracket_pos) {
							if ($bracket_pos > 0) {
								$from_name = substr($content, 0, $bracket_pos);
								$from_name = str_replace('"', '', $from_name);
								$from_name = trim($from_name);
							}
							$from_email = substr($content, $bracket_pos + 1);
							$from_email = str_replace('>', '', $from_email);
							$from_email = trim($from_email);
						} elseif ('' !== trim($content)) {
							$from_email = trim($content);
						}
						break;
					case 'content-type':
						if (false !== strpos($content, ';')) {
							list( $type, $charset_content ) = explode(';', $content);
							$content_type = trim($type);
							if (false !== stripos($charset_content, 'charset=')) {
								$charset = trim(str_replace(array( 'charset=', '"' ), '', strtolower($charset_content)));
							} elseif (false !== stripos($charset_content, 'boundary=')) {
								$boundary = trim(str_replace(array( 'BOUNDARY=', 'boundary=', '"' ), '', $charset_content));
								$phpmailer->ContentType = trim($type) . '; boundary="' . $boundary . '"';
								$phpmailer->Body = $message;
							}
						} elseif ('' !== trim($content)) {
							$content_type = trim($content);
						}
						break;
					case 'cc':
						$cc = array_merge($cc, explode(',', $content));
						break;
					case 'bcc':
						$bcc = array_merge($bcc, explode(',', $content));
						break;
					case 'reply-to':
						$reply_to = array_merge($reply_to, explode(',', $content));
						break;
					default:
						$phpmailer->addCustomHeader(sprintf('%1$s: %2$s', $name, $content));
						break;
				}
			}
		}

		if (!$from_email) {
			$from_email = self::defaultFromEmail();
		}
		if (!$from_name) {
			$from_name = self::DEFAULT_FROM_NAME;
		}

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core WordPress hook, fired deliberately for compatibility.
		$from_email = apply_filters('wp_mail_from', $from_email);
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core WordPress hook, fired deliberately for compatibility.
		$from_name = apply_filters('wp_mail_from_name', $from_name);

		try {
			$phpmailer->setFrom($from_email, $from_name, false);
		} catch (\Throwable $e) {
			$phpmailer->From = $from_email;
			$phpmailer->FromName = $from_name;
		}

		$phpmailer->Subject = $subject;
		$phpmailer->Body = $message;

		$address_headers = compact('to', 'cc', 'bcc', 'reply_to');
		foreach ($address_headers as $type => $addresses) {
			if (empty($addresses)) {
				continue;
			}
			foreach ( (array) $addresses as $address ) {
				$address = trim((string) $address);
				if ('' === $address) {
					continue;
				}
				$recipient_name = '';
				if (preg_match('/(.*)<(.+)>/', $address, $matches) && 3 === count($matches)) {
					$recipient_name = trim(str_replace('"', '', $matches[1]));
					$address = trim($matches[2]);
				}
				try {
					switch ($type) {
						case 'to':
							$phpmailer->addAddress($address, $recipient_name);
							break;
						case 'cc':
							$phpmailer->addCc($address, $recipient_name);
							break;
						case 'bcc':
							$phpmailer->addBcc($address, $recipient_name);
							break;
						case 'reply_to':
							$phpmailer->addReplyTo($address, $recipient_name);
							break;
					}
				} catch (\Throwable $e) {
					// Skip invalid recipient.
				}
			}
		}

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core WordPress hook, fired deliberately for compatibility.
		$content_type = apply_filters('wp_mail_content_type', $content_type);
		$phpmailer->ContentType = $content_type;
		if (false !== stripos($content_type, 'html')) {
			$phpmailer->isHTML(true);
		}

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core WordPress hook, fired deliberately for compatibility.
		$phpmailer->CharSet = apply_filters('wp_mail_charset', $charset);

		// A string key is the display filename, as core wp_mail() treats it.
		foreach ($attachments as $filename => $attachment) {
			$attachment = (string) $attachment;
			if ('' === $attachment) {
				continue;
			}
			try {
				$phpmailer->addAttachment($attachment, is_string($filename) ? $filename : '');
			} catch (\Throwable $e) {
				continue;
			}
		}

		foreach ($embeds as $cid => $path) {
			try {
				$phpmailer->addEmbeddedImage((string) $path, (string) $cid);
			} catch (\Throwable $e) {
				continue;
			}
		}

		$phpmailer->isMail();
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core WordPress hook, fired deliberately for compatibility.
		do_action_ref_array('phpmailer_init', array( &$phpmailer ));

		return $phpmailer;
	}
}
