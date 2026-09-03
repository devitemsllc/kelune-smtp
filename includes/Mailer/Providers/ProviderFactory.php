<?php
/**
 * Provider factory.
 *
 * @package KeluneSmtp
 */

declare(strict_types=1);

namespace KeluneSmtp\Mailer\Providers;

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Builds provider drivers by key.
 */
final class ProviderFactory {

	/**
	 * Instantiate a provider.
	 *
	 * @param string $key Provider key.
	 */
	public function make(string $key): ?ProviderInterface {
		switch ($key) {
			case 'smtp':
				return new SmtpProvider();
			case 'ses':
				return new SesProvider();
			case 'mailgun':
				return new MailgunProvider();
			case 'sendgrid':
				return new SendGridProvider();
			default:
				return null;
		}
	}
}
