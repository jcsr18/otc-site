<?php

namespace MyAAC\Registration;

use DateTimeImmutable;
use RuntimeException;

final class AvatarRegistration
{
	public function __construct(private array $settings)
	{
	}

	public static function enabled(): bool
	{
		return (config('avatar_registration')['enabled'] ?? false) === true;
	}

	public static function ownsAccount(int $accountId): bool
	{
		if (!self::enabled()) {
			return false;
		}

		global $db;
		$query = $db->prepare('SELECT 1 FROM v_avatar_registration_accounts WHERE account_id = ?');
		$query->execute([$accountId]);
		return $query->fetchColumn() !== false;
	}

	public static function isKey(mixed $key): bool
	{
		return is_string($key) && preg_match('/\A[0-9a-f]{64}\z/', $key) === 1;
	}

	public function register(string $key, string $account, string $email, string $password): ?string
	{
		$email = strtolower(trim($email));
		[$status, $body] = $this->request('', $key, [
			'account_name' => $account !== '' ? $account : 'p5' . substr(hash('sha256', $email), 0, 30),
			'email' => $email,
			'password' => $password,
		]);
		if ($status === 409 || $status === 410) {
			return null;
		}

		$token = $body['verification_token'] ?? null;
		$expiry = $body['expires_at'] ?? null;
		if (!in_array($status, [200, 201], true) || ($body['status'] ?? null) !== 'pending_verification'
			|| !$this->validAccount($body) || !self::isKey($token) || !is_string($expiry)
			|| !preg_match('/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|\+00:00)\z/', $expiry)
			|| new DateTimeImmutable($expiry) <= new DateTimeImmutable()) {
			throw new RuntimeException('Invalid registration response.');
		}

		return $token;
	}

	public function confirm(string $token): bool
	{
		if (!self::isKey($token)) {
			return false;
		}

		$secret = $this->settings['confirmation_key'] ?? null;
		if (!self::isKey($secret)) {
			throw new RuntimeException('Missing confirmation key.');
		}

		$key = hash_hmac('sha256', "avatar-confirmation-v1\n" . $token, hex2bin($secret));
		[$status, $body] = $this->request('/confirm', $key, ['verification_token' => $token]);
		if (in_array($status, [400, 404, 409, 410, 422], true)) {
			return false;
		}
		if ($status !== 200 || ($body['status'] ?? null) !== 'verified' || !$this->validAccount($body)) {
			throw new RuntimeException('Invalid confirmation response.');
		}

		return true;
	}

	public function deliverOnce(string $key, callable $send): bool
	{
		$directory = $this->settings['delivery_directory'] ?? '';
		$directory = is_string($directory) ? realpath($directory) : false;
		$siteRoot = realpath(dirname(__DIR__, 3));
		if (!self::isKey($key) || !$directory || !$siteRoot || $directory === $siteRoot
			|| str_starts_with($directory, $siteRoot . DIRECTORY_SEPARATOR)) {
			throw new RuntimeException('Missing private delivery directory.');
		}

		$file = @fopen($directory . DIRECTORY_SEPARATOR . $key, 'c+b');
		if ($file === false) {
			throw new RuntimeException('Cannot open delivery record.');
		}

		try {
			if (!flock($file, LOCK_EX)) {
				throw new RuntimeException('Cannot lock delivery record.');
			}
			if (fread($file, 1) === '1') {
				return true;
			}
			if (!$send()) {
				return false;
			}
			if (!rewind($file) || fwrite($file, '1') !== 1 || !fflush($file)) {
				throw new RuntimeException('Cannot record delivery.');
			}

			return true;
		}
		finally {
			fclose($file);
		}
	}

	private function validAccount(array $body): bool
	{
		return is_int($body['account_id'] ?? null) && $body['account_id'] > 0;
	}

	private function request(string $route, string $key, array $payload): array
	{
		$url = $this->settings['origin'] ?? '';
		if (!is_string($url) || !preg_match('~\Ahttps://[a-z0-9.-]+(?::[0-9]{1,5})?\z~i', $url)
			|| !self::isKey($key) || !extension_loaded('curl')) {
			throw new RuntimeException('Invalid registration service configuration.');
		}
		foreach (['certificate', 'private_key', 'ca'] as $setting) {
			if (!is_string($this->settings[$setting] ?? null) || !is_readable($this->settings[$setting])) {
				throw new RuntimeException('Registration service credentials unavailable.');
			}
		}

		$curl = curl_init($url . '/internal/v1/registrations' . $route);
		curl_setopt_array($curl, [
			CURLOPT_POST => true,
			CURLOPT_POSTFIELDS => json_encode($payload, JSON_THROW_ON_ERROR),
			CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json', 'Idempotency-Key: ' . $key],
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_CONNECTTIMEOUT => 3,
			CURLOPT_TIMEOUT => 8,
			CURLOPT_FOLLOWLOCATION => false,
			CURLOPT_SSL_VERIFYPEER => true,
			CURLOPT_SSL_VERIFYHOST => 2,
			CURLOPT_SSLCERT => $this->settings['certificate'],
			CURLOPT_SSLKEY => $this->settings['private_key'],
			CURLOPT_CAINFO => $this->settings['ca'],
			CURLOPT_PROXY => '',
		]);
		$response = curl_exec($curl);
		if (!is_string($response)) {
			throw new RuntimeException('Registration service unavailable.');
		}

		$status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
		$body = json_decode($response, true);
		return [$status, is_array($body) ? $body : []];
	}
}
