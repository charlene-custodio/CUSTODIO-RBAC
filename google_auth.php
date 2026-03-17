<?php
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

require_once 'config/google_auth.php';

$mode = $_GET['mode'] ?? 'login';
if (!in_array($mode, ['login', 'register'], true)) {
    $mode = 'login';
}

if (!isGoogleAuthConfigured()) {
    $target = $mode === 'register' ? 'register.php' : 'login.php';
    header('Location: ' . $target . '?error=' . urlencode('Google sign-in is not configured yet.'));
    exit();
}

$csrf = bin2hex(random_bytes(16));
$_SESSION['google_oauth_csrf'] = $csrf;

$statePayload = [
    'csrf' => $csrf,
    'mode' => $mode,
];
$state = base64_encode(json_encode($statePayload));

$params = [
    'client_id' => GOOGLE_CLIENT_ID,
    'redirect_uri' => getGoogleRedirectUri(),
    'response_type' => 'code',
    'scope' => 'openid email profile',
    'state' => $state,
    'access_type' => 'online',
    'prompt' => 'select_account',
];

$authUrl = 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query($params);
header('Location: ' . $authUrl);
exit();
