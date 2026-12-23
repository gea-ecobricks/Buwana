<?php
error_reporting(E_ALL);
ini_set('display_errors', 0);
session_start();
require_once '../buwanaconn_env.php'; // Ensure this path is correct and the file exists
require_once '../gobrikconn_env.php'; // Include GoBrik connection

// PART 1: Initialize
$response = array('status' => 'error', 'message' => 'Something went wrong');

// Helper function to log debug messages
function log_debug($message) {
    // PHP's own error log, never a file in the web root (it was served publicly).
    error_log("[code_login] " . $message);
}

// Helper function to send JSON response and exit
function send_response($response) {
    header('Content-Type: application/json'); // Ensure correct content type for JSON response
    echo json_encode($response);
    exit();
}

// PART 2: Check Input Fields
if (!empty($_POST['code']) && !empty($_POST['credential_key'])) {
    $credential_key = strtolower(trim($_POST['credential_key'])); // Make it case-insensitive
    $code = strtoupper(trim($_POST['code'])); // Make it case-insensitive

    // Codes are 5 hex characters. A spent code is stored as '', which must never match.
    if (!preg_match('/^[0-9A-F]{5}$/D', $code)) {
        send_response(array('status' => 'invalid', 'message' => 'Invalid code'));
    }

    // PART 3: Database Connection Check
    if ($buwana_conn->connect_error) {
        log_debug("Connection failed: " . $buwana_conn->connect_error);
        $response['message'] = "Database connection failed: " . $buwana_conn->connect_error;
        send_response($response);
    }

    // PART 4: Validate Code
    // Count this attempt before checking the code, so parallel guesses can't get
    // past the limit. Shares the password login's lockout: 5 tries, 10 minutes.
    $stmt_attempt = $buwana_conn->prepare(
        "UPDATE credentials_tb
         SET failed_password_count = IF(failed_last_tm >= NOW() - INTERVAL 10 MINUTE, COALESCE(failed_password_count, 0), 0) + 1,
             failed_last_tm = NOW()
         WHERE credential_key = ?
           AND NOT (COALESCE(failed_last_tm >= NOW() - INTERVAL 10 MINUTE, 0) AND COALESCE(failed_password_count, 0) >= 5)"
    );
    if (!$stmt_attempt) {
        log_debug('SQL preparation error: ' . $buwana_conn->error);
        send_response($response);
    }
    $stmt_attempt->bind_param('s', $credential_key);
    $stmt_attempt->execute();
    $attempt_allowed = $stmt_attempt->affected_rows > 0;
    $stmt_attempt->close();
    if (!$attempt_allowed) {
        // Locked out, or no such credential: same answer as a wrong code.
        send_response(array('status' => 'invalid', 'message' => 'Invalid code'));
    }

    // Codes last 10 minutes. code_process.php stamps them with PHP's clock.
    $oldest_valid = date('Y-m-d H:i:s', time() - 600);
    $stmt = $buwana_conn->prepare("SELECT buwana_id FROM credentials_tb WHERE credential_key = ? AND UPPER(2fa_temp_code) = ? AND 2fa_code_issued >= ?");
    if ($stmt) {
        $stmt->bind_param("sss", $credential_key, $code, $oldest_valid);
        if ($stmt->execute()) {
            $stmt->store_result(); // Store result to prevent "Commands out of sync" error
            $stmt->bind_result($buwana_id);
            if ($stmt->fetch()) {
                // Spend the code. Only the request that clears it may log in, so
                // a code can't be used twice.
                $stmt_spend = $buwana_conn->prepare("UPDATE credentials_tb SET 2fa_temp_code = '', failed_password_count = 0 WHERE credential_key = ? AND UPPER(2fa_temp_code) = ?");
                $code_spent = false;
                if ($stmt_spend) {
                    $stmt_spend->bind_param('ss', $credential_key, $code);
                    $stmt_spend->execute();
                    $code_spent = $stmt_spend->affected_rows > 0;
                    $stmt_spend->close();
                }
                if (!$code_spent) {
                    send_response(array('status' => 'invalid', 'message' => 'Invalid code'));
                }

                // Login success
                session_regenerate_id(true);
                $_SESSION['user_logged_in'] = true;
                $_SESSION['user_id'] = $buwana_id;
                $_SESSION['buwana_id'] = $buwana_id;
                log_debug("Login successful. Session started for user ID: $buwana_id");

                // PART 5: Update Buwana Account
                // Update `last_login` and `login_count` in `users_tb`
                $sql_update_user = "UPDATE users_tb SET last_login = NOW(), login_count = login_count + 1 WHERE buwana_id = ?";
                $stmt_update_user = $buwana_conn->prepare($sql_update_user);
                if ($stmt_update_user) {
                    $stmt_update_user->bind_param('i', $buwana_id);
                    if (!$stmt_update_user->execute()) {
                        log_debug('Error executing statement for updating users_tb: ' . $stmt_update_user->error);
                    }
                    $stmt_update_user->close();
                } else {
                    log_debug('Error preparing statement for updating users_tb: ' . $buwana_conn->error);
                }

                // Update `last_login` and `times_used` in `credentials_tb`
                $sql_update_credential = "UPDATE credentials_tb SET last_login = NOW(), times_used = times_used + 1 WHERE buwana_id = ?";
                $stmt_update_credential = $buwana_conn->prepare($sql_update_credential);
                if ($stmt_update_credential) {
                    $stmt_update_credential->bind_param('i', $buwana_id);
                    if (!$stmt_update_credential->execute()) {
                        log_debug('Error executing statement for updating credentials_tb: ' . $stmt_update_credential->error);
                    }
                    $stmt_update_credential->close();
                } else {
                    log_debug('Error preparing statement for updating credentials_tb: ' . $buwana_conn->error);
                }

                // PART 6: Update GoBrik Account
                // Update `last_login` and `login_count` in `tb_ecobrickers`
                $sql_update_ecobricker = "UPDATE tb_ecobrickers SET last_login = NOW(), login_count = login_count + 1 WHERE email_addr = ?";
                $stmt_update_ecobricker = $gobrik_conn->prepare($sql_update_ecobricker);
                if ($stmt_update_ecobricker) {
                    $stmt_update_ecobricker->bind_param('s', $credential_key);
                    if (!$stmt_update_ecobricker->execute()) {
                        log_debug('Error executing statement for updating tb_ecobrickers: ' . $stmt_update_ecobricker->error);
                    }
                    $stmt_update_ecobricker->close();
                } else {
                    log_debug('Error preparing statement for updating tb_ecobrickers: ' . $gobrik_conn->error);
                }

                $response = array('status' => 'success', 'redirect' => 'dashboard.php');
            } else {
                // Invalid code
                log_debug("Invalid code for a credential");
                $response = array('status' => 'invalid', 'message' => 'Invalid code');
            }
        } else {
            // Error during statement execution
            log_debug('SQL execution error: ' . $stmt->error);
        }
        $stmt->close();
    } else {
        // SQL preparation error
        log_debug('SQL preparation error: ' . $buwana_conn->error);
    }
    $buwana_conn->close();
    $gobrik_conn->close();
} else {
    $response['message'] = 'Required fields are missing';
}

// PART 7: Send Response
send_response($response);
?>
