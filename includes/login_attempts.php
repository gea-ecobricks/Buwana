<?php
/**
 * The limit on wrong passwords: 5 tries, then 10 minutes' wait.
 *
 * The count is in credentials_tb, and every way of logging in shares it.
 * api/buwana2_accounts.php, en/login_process.php and
 * processes/code_login_process.php follow the same rule with their own queries.
 */

/**
 * Counts one try, and returns whether it may go ahead. Call this BEFORE checking
 * the password, so guesses sent at the same time can't get past the limit.
 * After a correct password, set failed_password_count back to 0.
 */
function claim_login_attempt(mysqli $db, string $credential_key): bool
{
    $stmt = $db->prepare(
        "UPDATE credentials_tb
         SET failed_password_count = IF(failed_last_tm >= NOW() - INTERVAL 10 MINUTE, failed_password_count, 0) + 1,
             failed_last_tm = NOW()
         WHERE credential_key = ?
           AND NOT (COALESCE(failed_last_tm >= NOW() - INTERVAL 10 MINUTE, 0) AND failed_password_count >= 5)"
    );
    if (!$stmt) {
        error_log('Could not count a login attempt: ' . $db->error);
        return false;
    }
    $stmt->bind_param('s', $credential_key);
    $stmt->execute();
    $allowed = $stmt->affected_rows > 0;
    $stmt->close();
    return $allowed;
}

/** Whether the try just claimed was the last one allowed. Only for choosing the message. */
function login_attempts_used_up(mysqli $db, string $credential_key): bool
{
    $count = 0;
    $stmt = $db->prepare("SELECT failed_password_count FROM credentials_tb WHERE credential_key = ?");
    if ($stmt) {
        $stmt->bind_param('s', $credential_key);
        $stmt->execute();
        $stmt->bind_result($count);
        $stmt->fetch();
        $stmt->close();
    }
    return $count >= 5;
}
