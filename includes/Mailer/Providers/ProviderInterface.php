<?php
/**
 * Provider contract.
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
 * Mail provider interface.
 */
interface ProviderInterface {

	/**
	 * Send using the prepared PHPMailer instance.
	 *
	 * @param PHPMailer $mailer Prepared mailer.
	 * @param Connection $connection Connection.
	 * @return array{success:bool,message:string,response?:mixed,duration_ms?:int}
	 */
	public function send(PHPMailer $mailer, Connection $connection): array;

	/**
	 * Validate provider settings (field-keyed translated errors).
	 *
	 * @param array<string,mixed> $settings Settings.
	 * @return array<string,string>
	 */
	public function validate(array $settings): array;

	/**
	 * Credential-level health probe (no mail send).
	 *
	 * @param Connection $connection Connection.
	 * @return array{success:bool,message:string}
	 */
	public function healthCheck(Connection $connection): array;
}
