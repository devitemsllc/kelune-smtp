<?php
/**
 * Provider catalogue — schemas, labels, regions.
 *
 * @package KeluneSmtp
 */

declare(strict_types=1);

namespace KeluneSmtp\Mailer\Providers;

use KeluneSmtp\Support\Validator;

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Static catalogue driving the dynamic connection form.
 */
final class ProviderCatalogue {

	/**
	 * All providers.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function all(): array {
		return array(
			'smtp' => array(
				'key' => 'smtp',
				'label' => __('SMTP', 'kelune-smtp'),
				'fields' => array(
					array(
						'key' => 'host',
						'label' => __('Host', 'kelune-smtp'),
						'type' => 'text',
						'required' => true,
					),
					array(
						'key' => 'port',
						'label' => __('Port', 'kelune-smtp'),
						'type' => 'number',
						'required' => true,
						'default' => 587,
					),
					array(
						'key' => 'encryption',
						'label' => __('Encryption', 'kelune-smtp'),
						'type' => 'select',
						'options' => array(
							array( 'value' => 'none', 'label' => __('None', 'kelune-smtp') ),
							array( 'value' => 'ssl', 'label' => __('SSL', 'kelune-smtp') ),
							array( 'value' => 'tls', 'label' => __('TLS', 'kelune-smtp') ),
						),
						'default' => 'tls',
					),
					array(
						'key' => 'auto_tls',
						'label' => __('Auto TLS', 'kelune-smtp'),
						'type' => 'yesno',
						'default' => 'yes',
					),
					array(
						'key' => 'auth',
						'label' => __('Authentication', 'kelune-smtp'),
						'type' => 'yesno',
						'default' => 'yes',
					),
					array(
						'key' => 'username',
						'label' => __('Username', 'kelune-smtp'),
						'type' => 'text',
						'required' => false,
					),
					array(
						'key' => 'password',
						'label' => __('Password', 'kelune-smtp'),
						'type' => 'password',
						'secret' => true,
						'required' => false,
					),
				),
			),
			'ses' => array(
				'key' => 'ses',
				'label' => __('Amazon SES', 'kelune-smtp'),
				'fields' => array(
					array(
						'key' => 'access_key',
						'label' => __('Access key', 'kelune-smtp'),
						'type' => 'text',
						'required' => true,
					),
					array(
						'key' => 'secret_key',
						'label' => __('Secret key', 'kelune-smtp'),
						'type' => 'password',
						'secret' => true,
						'required' => true,
					),
					array(
						'key' => 'region',
						'label' => __('Region', 'kelune-smtp'),
						'type' => 'select',
						'required' => true,
						'options' => self::sesRegions(),
						'default' => 'us-east-1',
					),
				),
			),
			'mailgun' => array(
				'key' => 'mailgun',
				'label' => __('Mailgun', 'kelune-smtp'),
				'fields' => array(
					array(
						'key' => 'api_key',
						'label' => __('API key', 'kelune-smtp'),
						'type' => 'password',
						'secret' => true,
						'required' => true,
					),
					array(
						'key' => 'domain',
						'label' => __('Domain', 'kelune-smtp'),
						'type' => 'text',
						'required' => true,
					),
					array(
						'key' => 'region',
						'label' => __('Region', 'kelune-smtp'),
						'type' => 'select',
						'options' => array(
							array( 'value' => 'us', 'label' => __('US', 'kelune-smtp') ),
							array( 'value' => 'eu', 'label' => __('EU', 'kelune-smtp') ),
						),
						'default' => 'us',
					),
				),
			),
			'sendgrid' => array(
				'key' => 'sendgrid',
				'label' => __('SendGrid', 'kelune-smtp'),
				'fields' => array(
					array(
						'key' => 'api_key',
						'label' => __('API key', 'kelune-smtp'),
						'type' => 'password',
						'secret' => true,
						'required' => true,
					),
				),
			),
		);
	}

	/**
	 * One provider or null.
	 *
	 * @param string $key Provider key.
	 * @return array<string,mixed>|null
	 */
	public static function get(string $key): ?array {
		$all = self::all();
		return $all[ $key ] ?? null;
	}

	/**
	 * Allowed provider keys.
	 *
	 * @return string[]
	 */
	public static function keys(): array {
		return array_keys(self::all());
	}

	/**
	 * Keep only the fields this provider declares, each coerced to its declared type.
	 *
	 * Anything not in the schema is dropped, so nothing a client invents is stored —
	 * including the `<key>_set` booleans the API emits in place of masked secrets.
	 *
	 * @param string $key Provider key.
	 * @param array<string,mixed> $settings Raw settings.
	 * @return array<string,mixed>
	 */
	public static function sanitizeSettings(string $key, array $settings): array {
		$provider = self::get($key);
		if (null === $provider) {
			return array();
		}

		$clean = array();
		foreach ($provider['fields'] as $field) {
			$name = (string) $field['key'];
			if (!array_key_exists($name, $settings)) {
				continue;
			}

			$clean[ $name ] = self::sanitizeField($field, $settings[ $name ]);
		}

		return $clean;
	}

	/**
	 * Coerce one submitted value to the type its schema entry declares.
	 *
	 * @param array<string,mixed> $field Catalogue field entry.
	 * @param mixed $value Raw value.
	 * @return mixed
	 */
	private static function sanitizeField(array $field, $value) {
		$type = (string) ($field['type'] ?? 'text');

		switch ($type) {
			case 'number':
				return Validator::absInt($value);
			case 'yesno':
				return Validator::yesNo($value);
			case 'select':
				$allowed = array();
				foreach ((array) ($field['options'] ?? array()) as $option) {
					$allowed[] = (string) $option['value'];
				}
				$value = is_scalar($value) ? (string) $value : '';
				return in_array($value, $allowed, true) ? $value : (string) ($field['default'] ?? '');
			case 'password':
				// Verbatim: sanitize_text_field() would mangle a password holding '<'.
				// Only control bytes that could forge a header are removed.
				$value = is_scalar($value) ? (string) $value : '';
				return (string) preg_replace('/[\x00-\x1F\x7F]/', '', $value);
			default:
				return sanitize_text_field(is_scalar($value) ? (string) $value : '');
		}
	}

	/**
	 * Common SES regions.
	 *
	 * @return array<int,array{value:string,label:string}>
	 */
	private static function sesRegions(): array {
		$regions = array(
			'us-east-1',
			'us-east-2',
			'us-west-1',
			'us-west-2',
			'eu-west-1',
			'eu-west-2',
			'eu-west-3',
			'eu-central-1',
			'eu-north-1',
			'ap-south-1',
			'ap-northeast-1',
			'ap-northeast-2',
			'ap-southeast-1',
			'ap-southeast-2',
			'ca-central-1',
			'sa-east-1',
		);
		$out = array();
		foreach ($regions as $r) {
			$out[] = array(
				'value' => $r,
				'label' => $r,
			);
		}
		return $out;
	}
}
