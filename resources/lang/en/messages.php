<?php

return [
    // The page that asks for a code at login.
    'challenge' => [
        'title' => 'Two-Factor Authentication',
        'intro' => 'Please enter your authentication code to continue.',
        'or' => 'OR',
        'recovery_code' => 'Recovery Code',
        'recovery_code_placeholder' => 'Enter recovery code',
        'verify' => 'Verify',
        'back_to_login' => 'Back to Login',
    ],

    // The field for a code, at login and in the setup.
    'code' => [
        'label' => 'Authenticator Code',
        'placeholder' => 'Enter 6-digit code',
    ],

    'setup' => [
        'title' => 'Set up Two-Factor Authentication',
        'required' => 'Your account must use 2FA. Set it up to continue.',
        'intro' => 'You will scan a QR code with an authenticator app, then enter the code that the app shows. Have the app ready before you start.',
        'start' => 'Start setup',
        'scan' => '1. Scan this QR code with your authenticator app',
        'on_your_phone' => 'On your phone?',
        'open_app' => 'Open your authenticator app',
        'copy_key' => 'Or copy this key into the app:',
        'any_app' => 'You can use any TOTP app, such as Google Authenticator, Microsoft Authenticator or Authy.',
        'enter_code' => '2. Enter the code that the app shows',
        'turn_on' => 'Turn on 2FA',
        'stays_off' => '2FA stays off until you enter a correct code.',
        'cancel' => 'Cancel',
    ],

    'settings' => [
        'title' => 'Two-Factor Authentication',
        'apps' => 'Popular TOTP Apps',
        'apps_intro' => 'Install one of these apps on your device to use TOTP Login:',
        'enable' => 'Enable 2FA',
        'manage' => 'Manage 2FA',
        'current_password' => 'Current password',
        'download' => 'Download Codes',
        'regenerate' => 'Regenerate Codes',
        'regenerate_confirm' => 'Replace your recovery codes? The old codes will stop working.',
        'disable' => 'Disable 2FA',
        'disable_confirm' => 'Disable 2FA? Your account will then need only a password to log in.',
    ],

    'status' => [
        'enabled' => '2FA is now on. Download your recovery codes and keep them in a safe place.',
        'already_enabled' => '2FA is already enabled.',
        'disabled' => '2FA disabled successfully.',
        'codes_regenerated' => 'Recovery codes regenerated.',
        'setup_cancelled' => '2FA setup cancelled.',
        'nothing_to_cancel' => 'There is no unfinished 2FA setup to cancel.',
    ],

    'errors' => [
        'not_enabled' => '2FA is not enabled.',
        'blank_code' => 'Enter an authentication code or a recovery code.',
        'invalid_code' => 'The provided two factor authentication code was invalid.',
        'invalid_recovery_code' => 'The provided two factor recovery code was invalid.',
        'code_required' => 'Two factor authentication required.',
        'unauthenticated' => 'Unauthenticated.',
        // One form for each plural of the language, with "|" between them.
        'locked' => 'Too many attempts. Please try again in :count minute.|Too many attempts. Please try again in :count minutes.',
    ],
];
