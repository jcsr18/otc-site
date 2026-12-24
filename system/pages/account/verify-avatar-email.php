<?php

use MyAAC\Registration\AvatarRegistration;

defined('MYAAC') or die('Direct access not allowed!');

if (!AvatarRegistration::enabled()) {
	http_response_code(404);
	return;
}

$title = 'Verify Email';
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
csrfProtect();

if (isRequestMethod('post')) {
	$token = $_POST['verification_token'] ?? null;
	try {
		if (AvatarRegistration::isKey($token) && (new AvatarRegistration(config('avatar_registration')))->confirm($token)) {
			success('Your email has been verified. You can now sign in.');
			return;
		}
		error('The confirmation could not be completed. Check that the code is current and try again.');
	}
	catch (Throwable) {
		http_response_code(503);
		error('The confirmation service is unavailable. Reopen the link and try again.');
	}
}

$twig->display('account.verify-avatar-email.html.twig');
