<?php
/**
 * Finds people by name so an app owner can add a co-owner (en/app-view.php).
 * Only a logged-in owner of the app may search, and only among the people
 * connected to that same app.
 */
session_start();
require_once '../buwanaconn_env.php';
header('Content-Type: application/json');
header('Cache-Control: no-store');

$buwana_id = intval($_SESSION['buwana_id'] ?? 0);
if (!$buwana_id) {
    http_response_code(401);
    echo json_encode(['error' => 'not_logged_in']);
    exit();
}

$app_id = intval($_GET['app_id'] ?? 0);
$stmt = $buwana_conn->prepare("SELECT 1 FROM app_owners_tb WHERE app_id = ? AND buwana_id = ? LIMIT 1");
$is_owner = false;
if ($stmt) {
    $stmt->bind_param('ii', $app_id, $buwana_id);
    $stmt->execute();
    $stmt->store_result();
    $is_owner = $stmt->num_rows > 0;
    $stmt->close();
}
if (!$is_owner) {
    http_response_code(403);
    echo json_encode(['error' => 'not_app_owner']);
    exit();
}

$q = $_GET['q'] ?? '';
$q = is_string($q) ? trim($q) : '';
if (strlen($q) < 3) {
    echo json_encode([]);
    exit();
}
// Escape LIKE wildcards, so a search for "%%%" can't list everyone.
$q = addcslashes($q, '\\%_');

$sql = "SELECT u.buwana_id, u.full_name
        FROM users_tb u
        JOIN user_app_connections_tb c ON u.buwana_id = c.buwana_id
        JOIN apps_tb a ON c.client_id = a.client_id
        WHERE a.app_id = ? AND c.status = 'registered' AND u.full_name LIKE CONCAT('%', ?, '%')
        GROUP BY u.buwana_id
        ORDER BY u.full_name
        LIMIT 10";
$stmt = $buwana_conn->prepare($sql);
$users = [];
if ($stmt) {
    $stmt->bind_param('is', $app_id, $q);
    $stmt->execute();
    $result = $stmt->get_result();
    $users = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
    $stmt->close();
}

echo json_encode($users);
