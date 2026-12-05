<?php

require dirname(__DIR__) . '/system/src/Registration/AvatarRegistration.php';

use MyAAC\Registration\AvatarRegistration;

function check(bool $condition, string $message): void
{
	if (!$condition) {
		throw new RuntimeException($message);
	}
}

function config(string $name): array
{
	return $GLOBALS['registrationSettings'];
}

$registrationSettings = [];
check(!AvatarRegistration::enabled(), 'Registration should be disabled by default');
check(!AvatarRegistration::ownsAccount(42), 'Disabled mode should not read P5 schema');
$registrationSettings['enabled'] = 'true';
check(!AvatarRegistration::enabled(), 'Only boolean true should enable this profile');

$dir = sys_get_temp_dir() . '/myaac-registration-' . bin2hex(random_bytes(8));
mkdir($dir, 0700);
$key = str_repeat('a', 64);
$registration = new AvatarRegistration(['delivery_directory' => $dir]);
$attempts = 0;
$send = static function () use (&$attempts): bool {
	return ++$attempts > 1;
};

try {
	check(!$registration->confirm(str_repeat('A', 64)), 'Malformed token should be rejected without a network call');
	check(!$registration->deliverOnce($key, $send), 'Mail failure should remain retryable');
	check($registration->deliverOnce($key, $send), 'Retry should send and record delivery');
	check($registration->deliverOnce($key, $send), 'Completed delivery should be replayable');
	check($attempts === 2, 'Replay should not send the email again');
	check(file_get_contents($dir . '/' . $key) === '1', 'Delivery record must contain no email or token');
}
finally {
	if (is_file($dir . '/' . $key)) {
		unlink($dir . '/' . $key);
	}
	rmdir($dir);
}

echo "9 avatar registration checks passed\n";
