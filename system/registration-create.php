<?php

use MyAAC\Registration\AvatarRegistration;
use MyAAC\Validator;

defined('MYAAC') or die('Direct access not allowed!');

if ((!config('account_login_by_email') && !USE_ACCOUNT_NAME)
	|| !setting('core.mail_enabled') || !setting('core.account_mail_verify')) {
	http_response_code(503);
	error('Account registration is temporarily unavailable.');
	return;
}

header('Cache-Control: no-store');
$forms = getSession('avatar_registration_forms') ?? [];
$errors = [];
$email = '';
$name = '';
$accepted = false;

if (isRequestMethod('post')) {
	$key = $_POST['registration_key'] ?? null;
	if (!AvatarRegistration::isKey($key) || !isset($forms[$key]) || $forms[$key] <= time()) {
		http_response_code(400);
		error('This registration form has expired. Open a new form and try again.');
		return;
	}

	$email = is_string($_POST['email'] ?? null) ? strtolower(trim($_POST['email'])) : '';
	$name = !config('account_login_by_email') && is_string($_POST['account'] ?? null) ? trim($_POST['account']) : '';
	$password = $_POST['password'] ?? null;
	$accepted = ($_POST['accept_rules'] ?? null) === 'true';

	if (!Validator::email($email)) {
		$errors[] = Validator::getLastError();
	}
	if (!config('account_login_by_email') && !preg_match('/\A[A-Za-z0-9]{3,32}\z/', $name)) {
		$errors[] = 'Enter an account name with 3 to 32 ASCII letters or digits.';
	}
	if (!is_string($password) || $password !== ($_POST['password_confirm'] ?? null) || !Validator::password($password)) {
		$errors[] = 'Enter a valid password and repeat it.';
	}
	elseif ($name !== '' && strcasecmp($name, $password) === 0) {
		$errors[] = 'The account name and password must differ.';
	}
	if (!$accepted) {
		$errors[] = 'Accept the server rules to create an account.';
	}

	if (!$errors) {
		$params = [
			'account' => new OTS_Account(),
			'email' => $email,
			'country' => '',
			'password' => $password,
			'password_confirm' => $password,
			'accept_rules' => $accepted,
		];
		if ($name !== '') {
			$params['account_name'] = $name;
		}
		$hooks->trigger(HOOK_ACCOUNT_CREATE_AFTER_SUBMIT, $params);
		if (!$hooks->trigger(HOOK_ACCOUNT_CREATE_POST, $params)) {
			return;
		}

		$registration = new AvatarRegistration(config('avatar_registration'));
		try {
			$token = $registration->register($key, $name, $email, $password);
		}
		catch (Throwable) {
			http_response_code(503);
			$errors[] = 'Account registration could not be confirmed. Re-enter the same details in this form to retry.';
		}

		if (!$errors && $token === null) {
			$errors[] = 'This registration could not be completed. Check your details or contact support if the confirmation expired.';
		}
		elseif (!$errors) {
			$verifyUrl = getLink('account/verify-avatar-email') . '#' . $token;
			try {
				$sent = $registration->deliverOnce($key, static function () use ($email, $name, $verifyUrl, $twig) {
					$body = $twig->render('mail.account.verify.html.twig', [
						'account' => $name !== '' ? $name : $email,
						'verify_url' => generateLink($verifyUrl, $verifyUrl, true),
					]);

					return _mail($email, 'Verify your account', $body);
				});
			}
			catch (Throwable) {
				$sent = false;
			}
			if ($sent) {
				success('Your account is pending verification. Check your email for the confirmation link.');
				return;
			}
			$errors[] = 'Your account was saved. To retry sending the confirmation, re-enter the same details in this form.';
		}
	}
}
else {
	$forms = array_filter($forms, static fn (int $expires): bool => $expires > time());
	$key = bin2hex(random_bytes(32));
	$forms[$key] = time() + 86400;
	setSession('avatar_registration_forms', array_slice($forms, -10, null, true));
}

if ($errors) {
	$twig->display('error_box.html.twig', ['errors' => $errors]);
}
$twig->display('account.avatar-registration.html.twig', [
	'registration_key' => $key,
	'request_account_name' => !config('account_login_by_email'),
	'account_name' => $name,
	'email' => $email,
	'accept_rules' => $accepted,
]);
