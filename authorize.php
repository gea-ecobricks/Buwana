<?php
session_start();
require_once 'buwanaconn_env.php';
require_once __DIR__ . '/includes/security-headers.php';
send_security_headers(true);

// 🔒 Log helper
function auth_log($msg) {
    error_log("[AUTHORIZE] $msg");
}

// Normalize redirect URIs to ensure consistent parameter ordering
function normalize_redirect_uri($uri) {
    $parts = parse_url($uri);
    if (!$parts) {
        return $uri;
    }
    $scheme = $parts['scheme'] ?? '';
    $host   = $parts['host'] ?? '';
    $port   = isset($parts['port']) ? ':' . $parts['port'] : '';
    $path   = $parts['path'] ?? '';
    $normalized = $scheme . '://' . $host . $port . $path;
    if (isset($parts['query'])) {
        parse_str($parts['query'], $query);
        ksort($query);
        $normalized .= '?' . http_build_query($query);
    }
    return $normalized;
}

// Allow only GET requests
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['error' => 'method_not_allowed']);
    exit;
}

// --- Capture OAuth query params
$client_id             = $_GET['client_id'] ?? null;
$response_type         = $_GET['response_type'] ?? null;
$redirect_uri          = $_GET['redirect_uri'] ?? null;
if ($redirect_uri) {
    $redirect_uri = normalize_redirect_uri($redirect_uri);
}
$scope                 = $_GET['scope'] ?? '';
$state                 = $_GET['state'] ?? null;
$nonce                 = $_GET['nonce'] ?? null;
$lang                  = $_GET['lang'] ?? 'en';
if (!in_array($lang, ['en', 'fr', 'es', 'id'], true)) {
    $lang = 'en';
}
$code_challenge        = $_GET['code_challenge'] ?? null;
$code_challenge_method = $_GET['code_challenge_method'] ?? null;
$prompt                = $_GET['prompt'] ?? '';
$mode                  = $_GET['mode'] ?? null;
if (!in_array($mode, ['light', 'dark'], true)) {
    $mode = null;
}
// mode_source=system: the client is showing its device's default, not something the
// user chose. Match it on our pages, but don't save it as their preference.
$mode_is_choice        = ($_GET['mode_source'] ?? '') !== 'system';

// --- Basic parameter validation
if (!$client_id || !$response_type || !$redirect_uri || !$state || !$nonce) {
    auth_log("Rejecting request: missing required parameters");
    http_response_code(400);
    echo json_encode(['error' => 'missing_required_parameters']);
    exit;
}

if ($response_type !== 'code') {
    auth_log("Rejecting request: unsupported response_type = $response_type");
    http_response_code(400);
    echo json_encode(['error' => 'unsupported_response_type']);
    exit;
}

if (strpos($scope, 'openid') === false) {
    auth_log("Rejecting request: missing 'openid' scope");
    http_response_code(400);
    echo json_encode(['error' => 'missing_openid_scope']);
    exit;
}

// --- Validate client_id exists in DB and fetch registered scopes + redirect URIs
$stmt = $buwana_conn->prepare("SELECT client_id, scopes, redirect_uris FROM apps_tb WHERE client_id = ?");
$stmt->bind_param("s", $client_id);
$stmt->execute();
$stmt->store_result();
if ($stmt->num_rows !== 1) {
    auth_log("Rejecting request: invalid client_id = $client_id");
    http_response_code(400);
    echo json_encode(['error' => 'invalid_client_id']);
    exit;
}
$stmt->bind_result($db_client_id, $registered_scopes_str, $registered_redirect_uris_str);
$stmt->fetch();
$stmt->close();

// --- Validate redirect_uri against registered whitelist
if (!empty(trim($registered_redirect_uris_str))) {
    $registered_uris = array_map('trim', explode(',', $registered_redirect_uris_str));
    $normalized_registered = array_map('normalize_redirect_uri', $registered_uris);
    if (!in_array($redirect_uri, $normalized_registered, true)) {
        auth_log("Rejecting request: redirect_uri not in registered list for client_id=$client_id. Supplied: $redirect_uri");
        http_response_code(400);
        echo json_encode(['error' => 'invalid_redirect_uri']);
        exit;
    }
} else {
    auth_log("WARNING: client_id=$client_id has no registered redirect_uris — whitelist check skipped (backward compat)");
}

// --- Validate requested buwana:* scopes are permitted for this app
$registered_scopes = preg_split('/[\s,]+/', trim($registered_scopes_str ?? ''), -1, PREG_SPLIT_NO_EMPTY);
$requested_scopes  = preg_split('/[\s,]+/', trim($scope), -1, PREG_SPLIT_NO_EMPTY);
// Recognised buwana:* scopes. Any of these requested by an app MUST appear in
// that app's apps_tb.scopes allow-list or the request is rejected. The
// profile.read / profile.write scopes are API permissions (consumed by the
// Buwana profile API), not claim-bearing like buwana:profile.
$buwana_scope_names = [
    'buwana:basic', 'buwana:profile', 'buwana:community', 'buwana:bioregion',
    'buwana:profile.read', 'buwana:profile.write',
];

foreach ($requested_scopes as $s) {
    if (in_array($s, $buwana_scope_names, true) && !in_array($s, $registered_scopes, true)) {
        auth_log("Scope not permitted for $client_id: $s");
        http_response_code(400);
        echo json_encode(['error' => 'invalid_scope', 'scope' => $s]);
        exit;
    }
}

// --- Handle prompt=none (silent check) ---
if ($prompt === 'none' && !isset($_SESSION['user_id'])) {
    auth_log("Silent login failed: user not logged in");
    http_response_code(403);
    echo json_encode(['error' => 'login_required']);
    exit;
}

// --- If user NOT logged in, store request and redirect to login.php
if (!isset($_SESSION['user_id'])) {
    auth_log("User not authenticated, storing pending request and redirecting to login");
    $_SESSION['pending_oauth_request'] = [
        'client_id' => $client_id,
        'response_type' => $response_type,
        'redirect_uri' => $redirect_uri,
        'scope' => $scope,
        'state' => $state,
        'nonce' => $nonce,
        'lang' => $lang,
        'code_challenge' => $code_challenge,
        'code_challenge_method' => $code_challenge_method,
        'mode' => $mode,
        'mode_source' => $mode_is_choice ? null : 'system'
    ];
    $login_redirect = "/$lang/login.php";
    if ($mode) $login_redirect .= '?mode=' . urlencode($mode);
    header("Location: $login_redirect");
    exit;
}

// --- User is logged in: issue authorization code
$user_id = $_SESSION['user_id'];

// --- Persist canonical color mode (source of truth) if the client supplied a
// fresh preference via ?mode=. Last write wins. See docs/color-mode-policy.md
if ($mode !== null && $mode_is_choice) {
    $stmt = $buwana_conn->prepare("UPDATE users_tb SET color_mode = ? WHERE buwana_id = ?");
    $stmt->bind_param("si", $mode, $user_id);
    $stmt->execute();
    $stmt->close();
}

// --- Resolve the color mode to send back to the client. Prefer the freshly
// supplied ?mode=, else the stored canonical value, else 'light'.
$return_mode = $mode_is_choice ? $mode : null;
if ($return_mode === null) {
    $stmt = $buwana_conn->prepare("SELECT color_mode FROM users_tb WHERE buwana_id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $stmt->bind_result($stored_color_mode);
    $stmt->fetch();
    $stmt->close();
    $return_mode = ($stored_color_mode === 'dark') ? 'dark' : 'light';
}

$auth_code = bin2hex(random_bytes(32));

$stmt = $buwana_conn->prepare("INSERT INTO authorization_codes_tb
    (code, user_id, client_id, redirect_uri, scope, nonce, code_challenge, code_challenge_method, issued_at)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())");
$stmt->bind_param(
    "sissssss",
    $auth_code,
    $user_id,
    $client_id,
    $redirect_uri,
    $scope,
    $nonce,
    $code_challenge,
    $code_challenge_method
);
$stmt->execute();
$stmt->close();

auth_log("Issued auth_code for user_id=$user_id to client_id=$client_id");

// --- Redirect back to client with code. Carry the canonical color mode and
// language so the client can theme its callback before token exchange and
// avoid a flash of the wrong theme. See docs/color-mode-policy.md
$redirect = $redirect_uri . '?' . http_build_query([
    'code'  => $auth_code,
    'state' => $state,
    'mode'  => $return_mode,
    'lang'  => $lang
]);

header("Location: $redirect");
exit;
?>
