<?php
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

require_once 'config/db.php';
require_once 'config/google_auth.php';

function googlePostForm($url, $fields) {
    $payload = http_build_query($fields);

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/x-www-form-urlencoded']);
        $response = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return [$status, $response];
    }

    $context = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/x-www-form-urlencoded\r\n",
            'content' => $payload,
            'ignore_errors' => true,
        ]
    ]);

    $response = @file_get_contents($url, false, $context);
    $status = 200;
    if (!empty($http_response_header) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $matches)) {
        $status = (int)$matches[1];
    }

    return [$status, $response];
}

function googleGetJson($url, $headers = []) {
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        if (!empty($headers)) {
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        }
        $response = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return [$status, $response];
    }

    $headerString = '';
    if (!empty($headers)) {
        $headerString = implode("\r\n", $headers) . "\r\n";
    }

    $context = stream_context_create([
        'http' => [
            'method' => 'GET',
            'header' => $headerString,
            'ignore_errors' => true,
        ]
    ]);

    $response = @file_get_contents($url, false, $context);
    $status = 200;
    if (!empty($http_response_header) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $matches)) {
        $status = (int)$matches[1];
    }

    return [$status, $response];
}

if (!isGoogleAuthConfigured()) {
    header('Location: login.php?error=' . urlencode('Google sign-in is not configured.'));
    exit();
}

$state = $_GET['state'] ?? '';
$code = $_GET['code'] ?? '';

if (empty($state) || empty($code)) {
    header('Location: login.php?error=' . urlencode('Invalid Google sign-in response.'));
    exit();
}

$decodedState = json_decode(base64_decode($state), true);
if (!is_array($decodedState) || empty($decodedState['csrf']) || empty($decodedState['mode'])) {
    header('Location: login.php?error=' . urlencode('Invalid Google state.'));
    exit();
}

$mode = in_array($decodedState['mode'], ['login', 'register'], true) ? $decodedState['mode'] : 'login';
$sessionCsrf = $_SESSION['google_oauth_csrf'] ?? '';
unset($_SESSION['google_oauth_csrf']);

if (empty($sessionCsrf) || !hash_equals($sessionCsrf, $decodedState['csrf'])) {
    header('Location: login.php?error=' . urlencode('Google sign-in security validation failed.'));
    exit();
}

[$tokenStatus, $tokenResponse] = googlePostForm('https://oauth2.googleapis.com/token', [
    'code' => $code,
    'client_id' => GOOGLE_CLIENT_ID,
    'client_secret' => GOOGLE_CLIENT_SECRET,
    'redirect_uri' => getGoogleRedirectUri(),
    'grant_type' => 'authorization_code',
]);

$tokenJson = json_decode((string)$tokenResponse, true);
$accessToken = $tokenJson['access_token'] ?? '';

if ($tokenStatus < 200 || $tokenStatus >= 300 || empty($accessToken)) {
    $target = $mode === 'register' ? 'register.php' : 'login.php';
    header('Location: ' . $target . '?error=' . urlencode('Unable to authenticate with Google.'));
    exit();
}

[$userStatus, $userResponse] = googleGetJson('https://www.googleapis.com/oauth2/v3/userinfo', [
    'Authorization: Bearer ' . $accessToken,
]);

$userInfo = json_decode((string)$userResponse, true);
$email = strtolower(trim($userInfo['email'] ?? ''));
$givenName = trim($userInfo['given_name'] ?? '');
$familyName = trim($userInfo['family_name'] ?? '');
$googleSub = trim($userInfo['sub'] ?? '');

if ($userStatus < 200 || $userStatus >= 300 || empty($email)) {
    $target = $mode === 'register' ? 'register.php' : 'login.php';
    header('Location: ' . $target . '?error=' . urlencode('Unable to get Google profile information.'));
    exit();
}

if ($mode === 'login') {
    $loginQuery = "SELECT user_id, role, is_approved, first_name FROM users WHERE email = ?";
    $loginStmt = $conn->prepare($loginQuery);
    $loginStmt->bind_param('s', $email);
    $loginStmt->execute();
    $loginResult = $loginStmt->get_result();

    if ($loginResult->num_rows === 0) {
        header('Location: register.php?error=' . urlencode('No account found for this Google email. Please register first.'));
        exit();
    }

    $user = $loginResult->fetch_assoc();
    if ($user['role'] === 'student' && (int)$user['is_approved'] !== 1) {
        header('Location: login.php?error=' . urlencode('Your student account is pending admin approval.'));
        exit();
    }

    $_SESSION['user_id'] = $user['user_id'];
    $_SESSION['user_role'] = $user['role'];
    $_SESSION['user_name'] = $user['first_name'];

    if ($user['role'] === 'admin') {
        header('Location: pages/admin_dashboard.php');
    } elseif ($user['role'] === 'instructor') {
        header('Location: pages/instructor_dashboard.php');
    } else {
        header('Location: pages/student_dashboard.php');
    }
    exit();
}

$existingEmailQuery = "SELECT user_id FROM users WHERE email = ?";
$existingEmailStmt = $conn->prepare($existingEmailQuery);
$existingEmailStmt->bind_param('s', $email);
$existingEmailStmt->execute();

if ($existingEmailStmt->get_result()->num_rows > 0) {
    header('Location: login.php?success=' . urlencode('Google account already registered. Continue to login with Google.'));
    exit();
}

$_SESSION['google_registration'] = [
    'email' => $email,
    'first_name' => $givenName,
    'last_name' => $familyName,
    'google_sub' => $googleSub,
];

header('Location: register_google.php');
exit();
