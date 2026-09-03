<?php
/**
 * Authenticated encryption helpers for connection secrets.
 *
 * @package KeluneSmtp
 */

declare(strict_types=1);

namespace KeluneSmtp\Services;

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Encrypts/decrypts secrets at rest.
 *
 * Storage formats, distinguished by prefix:
 *
 * - `kelune_gcm:` AES-256-GCM, base64( iv[12] . tag[16] . ciphertext ). Preferred.
 * - `kelune_ctr:` AES-256-CTR + HMAC-SHA256, base64( iv[16] . mac[32] . ciphertext ).
 * Used only when OpenSSL lacks GCM.
 * - `kelune_plain:` OpenSSL unavailable — the value is stored as-is and flagged so it is
 * never mistaken for ciphertext. Settings diagnostics report this state.
 * - `kelune_enc:` Legacy AES-256-CTR without integrity. Read-only, never written; rows
 * are upgraded to GCM the next time their secret is saved.
 */
final class Encryption {

	private const PREFIX_GCM = 'kelune_gcm:';
	private const PREFIX_CTR = 'kelune_ctr:';
	private const PREFIX_PLAIN = 'kelune_plain:';
	private const PREFIX_LEGACY = 'kelune_enc:';

	private const GCM_IV_LEN = 12;
	private const GCM_TAG_LEN = 16;
	private const CTR_IV_LEN = 16;
	private const MAC_LEN = 32;

	/**
	 * Whether secrets can be encrypted at all (any supported cipher).
	 */
	public static function isAvailable(): bool {
		return self::hasCipher('aes-256-gcm') || self::hasCipher('aes-256-ctr');
	}

	/**
	 * Whether authenticated encryption (AES-256-GCM) is available.
	 */
	public static function hasAead(): bool {
		return self::hasCipher('aes-256-gcm');
	}

	/**
	 * Whether OpenSSL exposes a cipher. Cached: the lookup builds a full cipher list.
	 *
	 * @param string $cipher Cipher name.
	 */
	private static function hasCipher(string $cipher): bool {
		static $cache = array();

		if (isset($cache[ $cipher ])) {
			return $cache[ $cipher ];
		}

		if (!function_exists('openssl_encrypt') || !function_exists('openssl_decrypt') || !function_exists('openssl_get_cipher_methods')) {
			$cache[ $cipher ] = false;
			return false;
		}

		$cache[ $cipher ] = in_array($cipher, openssl_get_cipher_methods(), true);

		return $cache[ $cipher ];
	}

	/**
	 * Encrypt a plaintext secret. Never returns a bare string: with no cipher available
	 * the value is tagged with the plaintext prefix so the format stays unambiguous.
	 *
	 * @param string $plaintext Secret.
	 */
	public function encrypt(string $plaintext): string {
		if ('' === $plaintext) {
			return '';
		}

		if (self::hasCipher('aes-256-gcm')) {
			$iv = $this->randomBytes(self::GCM_IV_LEN);
			$tag = '';
			$raw = openssl_encrypt($plaintext, 'aes-256-gcm', $this->key(), OPENSSL_RAW_DATA, $iv, $tag, $this->aad(), self::GCM_TAG_LEN);

			if (false !== $raw && self::GCM_TAG_LEN === strlen((string) $tag)) {
				return self::PREFIX_GCM . $this->encode($iv . $tag . $raw);
			}
		}

		if (self::hasCipher('aes-256-ctr')) {
			$iv = $this->randomBytes(self::CTR_IV_LEN);
			$raw = openssl_encrypt($plaintext, 'aes-256-ctr', $this->key(), OPENSSL_RAW_DATA, $iv);

			if (false !== $raw) {
				$mac = hash_hmac('sha256', $iv . $raw, $this->macKey(), true);
				return self::PREFIX_CTR . $this->encode($iv . $mac . $raw);
			}
		}

		return self::PREFIX_PLAIN . $plaintext;
	}

	/**
	 * Decrypt a stored secret.
	 *
	 * @param string $ciphertext Stored value.
	 */
	public function decrypt(string $ciphertext): string {
		if ('' === $ciphertext) {
			return '';
		}

		if (0 === strpos($ciphertext, self::PREFIX_PLAIN)) {
			return substr($ciphertext, strlen(self::PREFIX_PLAIN));
		}

		if (0 === strpos($ciphertext, self::PREFIX_GCM)) {
			return $this->decryptGcm(substr($ciphertext, strlen(self::PREFIX_GCM)));
		}

		if (0 === strpos($ciphertext, self::PREFIX_CTR)) {
			return $this->decryptCtr(substr($ciphertext, strlen(self::PREFIX_CTR)));
		}

		if (0 === strpos($ciphertext, self::PREFIX_LEGACY)) {
			return $this->decryptLegacy(substr($ciphertext, strlen(self::PREFIX_LEGACY)));
		}

		// Value predates encryption entirely.
		return $ciphertext;
	}

	/**
	 * Whether a stored value is in one of the known wrapped formats.
	 *
	 * @param string $value Stored value.
	 */
	public function isEncrypted(string $value): bool {
		foreach (array( self::PREFIX_GCM, self::PREFIX_CTR, self::PREFIX_PLAIN, self::PREFIX_LEGACY ) as $prefix) {
			if (0 === strpos($value, $prefix)) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether a stored value should be re-wrapped in a stronger format.
	 *
	 * @param string $value Stored value.
	 */
	public function needsRewrap(string $value): bool {
		if ('' === $value) {
			return false;
		}
		if (0 === strpos($value, self::PREFIX_GCM)) {
			return false;
		}
		if (0 === strpos($value, self::PREFIX_CTR)) {
			return self::hasCipher('aes-256-gcm');
		}
		// Legacy, plaintext-tagged, or unwrapped values are upgraded whenever possible.
		return self::isAvailable();
	}

	/**
	 * AES-256-GCM decrypt.
	 *
	 * @param string $encoded Base64 payload.
	 */
	private function decryptGcm(string $encoded): string {
		if (!self::hasCipher('aes-256-gcm')) {
			return '';
		}

		$payload = $this->decode($encoded);
		if (null === $payload || strlen($payload) <= self::GCM_IV_LEN + self::GCM_TAG_LEN) {
			return '';
		}

		$iv = substr($payload, 0, self::GCM_IV_LEN);
		$tag = substr($payload, self::GCM_IV_LEN, self::GCM_TAG_LEN);
		$raw = substr($payload, self::GCM_IV_LEN + self::GCM_TAG_LEN);
		$out = openssl_decrypt($raw, 'aes-256-gcm', $this->key(), OPENSSL_RAW_DATA, $iv, $tag, $this->aad());

		return false === $out ? '' : $out;
	}

	/**
	 * AES-256-CTR + HMAC decrypt (encrypt-then-MAC, verified before decrypting).
	 *
	 * @param string $encoded Base64 payload.
	 */
	private function decryptCtr(string $encoded): string {
		if (!self::hasCipher('aes-256-ctr')) {
			return '';
		}

		$payload = $this->decode($encoded);
		if (null === $payload || strlen($payload) <= self::CTR_IV_LEN + self::MAC_LEN) {
			return '';
		}

		$iv = substr($payload, 0, self::CTR_IV_LEN);
		$mac = substr($payload, self::CTR_IV_LEN, self::MAC_LEN);
		$raw = substr($payload, self::CTR_IV_LEN + self::MAC_LEN);

		if (!hash_equals(hash_hmac('sha256', $iv . $raw, $this->macKey(), true), $mac)) {
			return '';
		}

		$out = openssl_decrypt($raw, 'aes-256-ctr', $this->key(), OPENSSL_RAW_DATA, $iv);

		return false === $out ? '' : $out;
	}

	/**
	 * Legacy unauthenticated AES-256-CTR decrypt (read path only).
	 *
	 * @param string $encoded Base64 payload.
	 */
	private function decryptLegacy(string $encoded): string {
		if (!self::hasCipher('aes-256-ctr')) {
			return '';
		}

		$payload = $this->decode($encoded);
		if (null === $payload || strlen($payload) <= self::CTR_IV_LEN) {
			return '';
		}

		$iv = substr($payload, 0, self::CTR_IV_LEN);
		$raw = substr($payload, self::CTR_IV_LEN);
		$out = openssl_decrypt($raw, 'aes-256-ctr', $this->key(), OPENSSL_RAW_DATA, $iv);

		return false === $out ? '' : $out;
	}

	/**
	 * Cryptographically secure random bytes.
	 *
	 * @param positive-int $length Byte count.
	 */
	private function randomBytes(int $length): string {
		try {
			return random_bytes($length);
		} catch (\Exception $e) {
			// Only reachable when the platform has no CSPRNG; fall back to OpenSSL's.
			$bytes = openssl_random_pseudo_bytes($length, $strong);
			if (is_string($bytes) && strlen($bytes) === $length) {
				return $bytes;
			}
			return substr(hash('sha256', wp_generate_password(64, true, true), true), 0, $length);
		}
	}

	/**
	 * Base64 encode a binary payload.
	 *
	 * @param string $binary Raw bytes.
	 */
	private function encode(string $binary): string {
		return base64_encode($binary); // Storage encoding for binary ciphertext, not code obfuscation.
	}

	/**
	 * Base64 decode a stored payload.
	 *
	 * @param string $encoded Base64 string.
	 * @return string|null Null when the payload is not valid base64.
	 */
	private function decode(string $encoded): ?string {
		$raw = base64_decode($encoded, true); // Storage encoding, see encode().
		return false === $raw ? null : $raw;
	}

	/**
	 * Additional authenticated data bound into GCM tags.
	 */
	private function aad(): string {
		return 'kelune-smtp:connection-secret';
	}

	/**
	 * Encryption key bytes.
	 *
	 * Derivation is unchanged from the first release so legacy `kelune_enc:` rows written
	 * before authenticated encryption still decrypt.
	 */
	private function key(): string {
		return hash('sha256', $this->keyMaterial(), true);
	}

	/**
	 * Separate MAC key so the cipher and HMAC never share key bytes.
	 */
	private function macKey(): string {
		return hash('sha256', 'kelune-smtp:mac:' . $this->keyMaterial() . $this->salt(), true);
	}

	/**
	 * Raw key material.
	 */
	private function keyMaterial(): string {
		if (defined('KELUNE_SMTP_ENCRYPT_KEY') && is_string(KELUNE_SMTP_ENCRYPT_KEY) && '' !== KELUNE_SMTP_ENCRYPT_KEY) {
			return KELUNE_SMTP_ENCRYPT_KEY;
		}
		return defined('LOGGED_IN_KEY') ? LOGGED_IN_KEY : 'kelune-smtp-fallback-key';
	}

	/**
	 * Salt material.
	 */
	private function salt(): string {
		if (defined('KELUNE_SMTP_ENCRYPT_SALT') && is_string(KELUNE_SMTP_ENCRYPT_SALT) && '' !== KELUNE_SMTP_ENCRYPT_SALT) {
			return KELUNE_SMTP_ENCRYPT_SALT;
		}
		return defined('LOGGED_IN_SALT') ? LOGGED_IN_SALT : 'kelune-smtp-fallback-salt';
	}
}
