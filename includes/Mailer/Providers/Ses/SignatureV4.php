<?php
/**
 * AWS Signature Version 4 signer for SES.
 *
 * @package KeluneSmtp
 */

declare(strict_types=1);

namespace KeluneSmtp\Mailer\Providers\Ses;

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Hand-rolled SigV4 for SES HTTP requests.
 */
final class SignatureV4 {

	/**
	 * Sign a request and return headers to merge.
	 *
	 * @param string $method HTTP method.
	 * @param string $host Host.
	 * @param string $uri Path (e.g. /v2/email/outbound-emails).
	 * @param string $query Query string without ?.
	 * @param string $payload Body.
	 * @param string $region Region.
	 * @param string $service Service (ses).
	 * @param string $accessKey Access key.
	 * @param string $secretKey Secret key.
	 * @param array<string,string> $extraHeaders Extra headers.
	 * @return array<string,string>
	 */
	public function sign(
		string $method,
		string $host,
		string $uri,
		string $query,
		string $payload,
		string $region,
		string $service,
		string $accessKey,
		string $secretKey,
		array $extraHeaders = array()
	): array {
		$amzDate = gmdate('Ymd\THis\Z');
		$dateStamp = gmdate('Ymd');
		$payloadHash = hash('sha256', $payload);

		$headers = array(
			'host' => $host,
			'x-amz-date' => $amzDate,
			'x-amz-content-sha256' => $payloadHash,
		);
		foreach ($extraHeaders as $k => $v) {
			$headers[ strtolower($k) ] = $v;
		}

		// SigV4 requires the canonical headers sorted by their lowercased name.
		$canonicalHeaders = '';
		$signedHeadersList = array();
		ksort($headers);
		foreach ($headers as $k => $v) {
			$signedHeadersList[] = $k;
			$canonicalHeaders .= $k . ':' . trim((string) preg_replace('/\s+/', ' ', $v)) . "\n";
		}
		$signedHeaders = implode(';', $signedHeadersList);

		$canonicalRequest = implode(
			"\n",
			array(
				strtoupper($method),
				$this->canonicalUri($uri),
				$query,
				$canonicalHeaders,
				$signedHeaders,
				$payloadHash,
			)
		);

		$credentialScope = $dateStamp . '/' . $region . '/' . $service . '/aws4_request';
		$stringToSign = implode(
			"\n",
			array(
				'AWS4-HMAC-SHA256',
				$amzDate,
				$credentialScope,
				hash('sha256', $canonicalRequest),
			)
		);

		$signingKey = $this->signingKey($secretKey, $dateStamp, $region, $service);
		$signature = hash_hmac('sha256', $stringToSign, $signingKey);

		$authorization = 'AWS4-HMAC-SHA256 Credential=' . $accessKey . '/' . $credentialScope .
			', SignedHeaders=' . $signedHeaders . ', Signature=' . $signature;

		$out = array(
			'Authorization' => $authorization,
			'X-Amz-Date' => $amzDate,
			'X-Amz-Content-Sha256' => $payloadHash,
		);
		foreach ($extraHeaders as $k => $v) {
			$out[ $k ] = $v;
		}
		return $out;
	}

	/**
	 * Canonical URI for the string to sign.
	 *
	 * Outside S3, SigV4 encodes each path segment a second time: %40 signs as %2540
	 * while the request line still sends %40. Unreserved paths come back unchanged.
	 *
	 * @param string $uri Request path, already URI-encoded.
	 * @return string
	 */
	private function canonicalUri(string $uri): string {
		if ('' === $uri) {
			return '/';
		}

		$segments = explode('/', $uri);
		foreach ($segments as $i => $segment) {
			$segments[ $i ] = rawurlencode($segment);
		}

		return implode('/', $segments);
	}

	/**
	 * Derive signing key.
	 *
	 * @param string $secret Secret.
	 * @param string $dateStamp Date.
	 * @param string $region Region.
	 * @param string $service Service.
	 * @return string Binary key.
	 */
	private function signingKey(string $secret, string $dateStamp, string $region, string $service): string {
		$kDate = hash_hmac('sha256', $dateStamp, 'AWS4' . $secret, true);
		$kRegion = hash_hmac('sha256', $region, $kDate, true);
		$kService = hash_hmac('sha256', $service, $kRegion, true);
		return hash_hmac('sha256', 'aws4_request', $kService, true);
	}
}
