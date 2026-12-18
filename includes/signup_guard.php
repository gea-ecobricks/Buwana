<?php
/**
 * Sends the visitor back to step 1 unless this browser session owns the signup:
 * it started it (signup-1_process.php) or proved it owns the legacy email
 * (confirm-email_process.php). The id in the URL alone proves nothing.
 * Call it after session_start() and before any output.
 */
function require_signup_owner($buwana_id): void {
    $owner_id = (int) ($_SESSION['signup_owner_id'] ?? 0);
    if (!$owner_id || $owner_id !== (int) $buwana_id) {
        header('Location: signup-1.php');
        exit();
    }
}
