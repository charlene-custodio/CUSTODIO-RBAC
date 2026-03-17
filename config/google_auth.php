<?php
// Google OAuth configuration
// 1) Environment variables (recommended)
// 2) Optional local override file: config/google_auth.local.php
//    Define GOOGLE_CLIENT_ID and GOOGLE_CLIENT_SECRET there.
$googleAuthLocalFile = __DIR__ . '/google_auth.local.php';
if (file_exists($googleAuthLocalFile)) {
    require_once $googleAuthLocalFile;
}

if (!defined('GOOGLE_CLIENT_ID')) {
    define('GOOGLE_CLIENT_ID', getenv('GOOGLE_CLIENT_ID') ?: '');
}

if (!defined('GOOGLE_CLIENT_SECRET')) {
    define('GOOGLE_CLIENT_SECRET', getenv('GOOGLE_CLIENT_SECRET') ?: '');
}

define('GOOGLE_OAUTH_REDIRECT_PATH', 'google_callback.php');

function isGoogleAuthConfigured() {
    return !empty(GOOGLE_CLIENT_ID) && !empty(GOOGLE_CLIENT_SECRET);
}

function getGoogleRedirectUri() {
    $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https://' : 'http://';
    $host = $_SERVER['HTTP_HOST'];
    $script = $_SERVER['SCRIPT_NAME'];

    $path_parts = explode('/', $script);
    $project_index = array_search('CUSTODIO-RBAC', $path_parts);

    if ($project_index !== false) {
        $base_path = implode('/', array_slice($path_parts, 0, $project_index + 1));
        return $protocol . $host . $base_path . '/' . GOOGLE_OAUTH_REDIRECT_PATH;
    }

    $script_dir = rtrim(dirname($script), '/\\');
    return $protocol . $host . $script_dir . '/' . GOOGLE_OAUTH_REDIRECT_PATH;
}
