<?php
/**
 * Email log data object.
 *
 * @package KeluneSmtp
 */

declare(strict_types=1);

namespace KeluneSmtp\Models;

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Plain email log model.
 */
final class EmailLog {

	/** @var int */
	public $id = 0;

	/** @var int|null */
	public $connection_id = null;

	/** @var string|null */
	public $provider = null;

	/** @var string|null */
	public $from_email = null;

	/** @var string|null */
	public $from_name = null;

	/** @var string|null */
	public $to_primary = null;

	/** @var array<string,mixed> */
	public $recipients = array();

	/** @var string|null */
	public $subject = null;

	/** @var string|null */
	public $body = null;

	/** @var array<string,mixed>|array<int,mixed> */
	public $headers = array();

	/** @var array<int,mixed> */
	public $attachments = array();

	/** @var string */
	public $status = 'sent';

	/** @var array<string,mixed>|string|null */
	public $response = null;

	/** @var array<string,mixed> */
	public $extra = array();

	/** @var int */
	public $resent_count = 0;

	/** @var string|null */
	public $source = null;

	/** @var string */
	public $created_at = '';

	/** @var string */
	public $updated_at = '';

	/**
	 * Hydrate from a DB row.
	 *
	 * @param object|array<string,mixed> $row Row.
	 */
	public static function fromRow($row): self {
		$data = is_object($row) ? get_object_vars($row) : $row;
		$m = new self();

		$m->id = isset($data['id']) ? (int) $data['id'] : 0;
		$m->connection_id = isset($data['connection_id']) ? (int) $data['connection_id'] : null;
		$m->provider = isset($data['provider']) ? (string) $data['provider'] : null;
		$m->from_email = isset($data['from_email']) ? (string) $data['from_email'] : null;
		$m->from_name = isset($data['from_name']) ? (string) $data['from_name'] : null;
		$m->to_primary = isset($data['to_primary']) ? (string) $data['to_primary'] : null;
		$m->subject = isset($data['subject']) ? (string) $data['subject'] : null;
		$m->body = isset($data['body']) ? (string) $data['body'] : null;
		$m->status = (string) ($data['status'] ?? 'sent');
		$m->resent_count = isset($data['resent_count']) ? (int) $data['resent_count'] : 0;
		$m->source = isset($data['source']) ? (string) $data['source'] : null;
		$m->created_at = (string) ($data['created_at'] ?? '');
		$m->updated_at = (string) ($data['updated_at'] ?? '');

		$m->recipients = self::decodeJson($data['recipients'] ?? null, array());
		$m->headers = self::decodeJson($data['headers'] ?? null, array());
		$m->attachments = self::decodeJson($data['attachments'] ?? null, array());
		$m->extra = self::decodeJson($data['extra'] ?? null, array());
		$response = self::decodeJson($data['response'] ?? null, null);
		$m->response = null !== $response ? $response : (isset($data['response']) ? $data['response'] : null);

		return $m;
	}

	/**
	 * Array representation.
	 *
	 * @return array<string,mixed>
	 */
	public function toArray(): array {
		return array(
			'id' => $this->id,
			'connection_id' => $this->connection_id,
			'provider' => $this->provider,
			'from_email' => $this->from_email,
			'from_name' => $this->from_name,
			'to_primary' => $this->to_primary,
			'recipients' => $this->recipients,
			'subject' => $this->subject,
			'body' => $this->body,
			'headers' => $this->headers,
			'attachments' => $this->attachments,
			'status' => $this->status,
			'response' => $this->response,
			'extra' => $this->extra,
			'resent_count' => $this->resent_count,
			'source' => $this->source,
			'created_at' => $this->created_at,
			'updated_at' => $this->updated_at,
		);
	}

	/**
	 * Decode JSON column.
	 *
	 * @param mixed $value Raw.
	 * @param mixed $default Fallback.
	 * @return mixed
	 */
	private static function decodeJson($value, $default) {
		if (null === $value || '' === $value) {
			return $default;
		}
		if (is_array($value)) {
			return $value;
		}
		if (!is_string($value)) {
			return $default;
		}
		$decoded = json_decode($value, true);
		return (JSON_ERROR_NONE === json_last_error()) ? $decoded : $default;
	}
}
