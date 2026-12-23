<?php
// Deletes a legacy GoBrik account that was never upgraded to Buwana.
// Called from en/activate-gobrik-legacy.php.
//
// These users can't log in, and the id in the URL proves nothing, so owning
// the account's email address is the proof:
//   1. POST ?id=..      emails a confirmation link to the address on file
//   2. GET  ?token=..   shows a final confirm button (never deletes: mail
//                       scanners open links)
//   3. POST token=..    deletes the account
// The token lives in this browser's session, for 30 minutes.
error_reporting(E_ALL);
ini_set('display_errors', 0);
session_start();

require_once '../vendor/autoload.php';
require_once '../gobrikconn_env.php';

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;

function show_page(string $title, string $body_html): void {
    header('Content-Type: text/html; charset=utf-8');
    header('Referrer-Policy: no-referrer');
    header('X-Frame-Options: DENY');
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>' . htmlspecialchars($title) . '</title></head>'
        . '<body style="font-family:sans-serif;max-width:34em;margin:15vh auto;padding:0 20px;text-align:center">'
        . '<h2>' . htmlspecialchars($title) . '</h2>' . $body_html . '</body></html>';
    exit();
}

// Email of a legacy account that has no Buwana account yet, or null.
function legacy_account_email(mysqli $conn, int $ecobricker_id): ?string {
    $stmt = $conn->prepare('SELECT email_addr, buwana_id FROM tb_ecobrickers WHERE ecobricker_id = ?');
    if (!$stmt) {
        return null;
    }
    $email = null;
    $buwana_id = null;
    $stmt->bind_param('i', $ecobricker_id);
    $stmt->execute();
    $stmt->bind_result($email, $buwana_id);
    $found = $stmt->fetch();
    $stmt->close();
    return ($found && empty($buwana_id) && !empty($email)) ? $email : null;
}

$method = $_SERVER['REQUEST_METHOD'];
$token = $method === 'POST' ? ($_POST['token'] ?? '') : ($_GET['token'] ?? '');

// --- Steps 2 and 3: arriving with a token ---
if (is_string($token) && $token !== '') {
    $pending = $_SESSION['legacy_deletion'] ?? null;
    if (!is_array($pending)
        || $pending['expires'] < time()
        || !hash_equals($pending['token_hash'], hash('sha256', $token))) {
        show_page('This link is invalid or has expired',
            '<p>Please open the link in the same browser you requested it from, within 30 minutes, or log in again to request a new one.</p>');
    }

    if ($method !== 'POST') {
        show_page('Delete your old GoBrik account?',
            '<p>This cannot be undone.</p><form method="post" action="delete_gobrik_account.php">'
            . '<input type="hidden" name="token" value="' . htmlspecialchars($token, ENT_QUOTES) . '">'
            . '<button type="submit">Yes, delete my account</button></form>');
    }

    unset($_SESSION['legacy_deletion']);
    $ecobricker_id = (int) $pending['ecobricker_id'];
    // The account must still be the one the email was sent to, and not upgraded since.
    if (legacy_account_email($gobrik_conn, $ecobricker_id) !== $pending['email']) {
        show_page('We could not delete this account', '<p>It has changed since you asked. Please log in and try again.</p>');
    }
    $stmt = $gobrik_conn->prepare('DELETE FROM tb_ecobrickers WHERE ecobricker_id = ? AND email_addr = ?');
    $deleted = false;
    if ($stmt) {
        $stmt->bind_param('is', $ecobricker_id, $pending['email']);
        $deleted = $stmt->execute() && $stmt->affected_rows === 1;
        $stmt->close();
    }
    if (!$deleted) {
        error_log("[delete_gobrik_account] delete failed for ecobricker_id=$ecobricker_id");
        show_page('Something went wrong', '<p>Your account was not deleted. Please try again later.</p>');
    }
    header('Location: https://gobrik.com/en/goodbye.php');
    exit();
}

// --- Step 1: send the confirmation link ---
$ecobricker_id = (int) ($_GET['id'] ?? 0);
if ($method !== 'POST' || $ecobricker_id <= 0) {
    header('Location: https://gobrik.com/');
    exit();
}

$sent_message = '<p>If this account can be deleted, we have sent a confirmation link to its email address. Open it in this same browser within 30 minutes.</p>';

if (($_SESSION['legacy_deletion']['sent_at'] ?? 0) > time() - 60) {
    show_page('Check your email', $sent_message);
}

$email = legacy_account_email($gobrik_conn, $ecobricker_id);
if ($email !== null) {
    $new_token = bin2hex(random_bytes(32));
    $link = 'https://buwana.ecobricks.org/processes/delete_gobrik_account.php?token=' . $new_token;
    try {
        $client = new Client(['base_uri' => 'https://api.eu.mailgun.net/v3/']);
        $client->post('mail.gobrik.com/messages', [
            'auth' => ['api', getenv('MAILGUN_API_KEY')],
            'form_params' => [
                'from' => 'GoBrik Team <no-reply@mail.gobrik.com>',
                'to' => $email,
                'subject' => 'Confirm deletion of your old GoBrik account',
                'html' => "Hello,<br><br>Someone asked to delete the old GoBrik account for this address. If it was you, confirm here within 30 minutes, in the same browser:<br><br><a href=\"$link\">Delete my account</a><br><br>If it wasn't you, ignore this email and nothing will change.<br><br>The GoBrik team",
                'text' => "Hello,\n\nSomeone asked to delete the old GoBrik account for this address. If it was you, confirm here within 30 minutes, in the same browser:\n\n$link\n\nIf it wasn't you, ignore this email and nothing will change.\n\nThe GoBrik team",
            ],
        ]);
    } catch (GuzzleException $e) {
        error_log('[delete_gobrik_account] Mailgun error: ' . $e->getMessage());
        show_page('We could not send the email', '<p>Your account was not deleted. Please try again later.</p>');
    }
    $_SESSION['legacy_deletion'] = [
        'ecobricker_id' => $ecobricker_id,
        'email' => $email,
        'token_hash' => hash('sha256', $new_token),
        'expires' => time() + 1800,
        'sent_at' => time(),
    ];
}

show_page('Check your email', $sent_message);
