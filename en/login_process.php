<?php
require_once '../earthenAuth_helper.php'; // Include the authentication helper functions

// Start a secure session with regeneration to prevent session fixation
startSecureSession();

// PART 0: CSRF token validation
$submitted_csrf = $_POST['csrf_token'] ?? '';
if (empty($submitted_csrf) || !hash_equals($_SESSION['csrf_token'] ?? '', $submitted_csrf)) {
    http_response_code(403);
    die('Invalid or missing CSRF token.');
}

// PART 1: Grab user credentials from the login form submission
$credential_key = $_POST['credential_key'] ?? '';
$password = $_POST['password'] ?? '';
$lang = basename(dirname($_SERVER['SCRIPT_NAME']));
$redirect = $_POST['redirect'] ?? ''; // Capture the redirect variable from POST
$status = isset($_POST['status']) ? filter_var($_POST['status'], FILTER_SANITIZE_SPECIAL_CHARS) : '';

// Sanitize the redirect value using FILTER_SANITIZE_SPECIAL_CHARS
$redirect = filter_var($redirect, FILTER_SANITIZE_SPECIAL_CHARS);

if (empty($credential_key) || empty($password)) {
    header("Location: ../$lang/login.php?status=empty_fields&key=" . urlencode($credential_key));
    exit();
}

// PART 2: GoBrik Account validation
require_once("../gobrikconn_env.php");

// Check the GoBrik database to see if the user has an unactivated account
$sql_check_email = "SELECT ecobricker_id, buwana_activated FROM tb_ecobrickers WHERE email_addr = ?";
$stmt_check_email = $gobrik_conn->prepare($sql_check_email);

if ($stmt_check_email) {
    $stmt_check_email->bind_param('s', $credential_key);
    $stmt_check_email->execute();
    $stmt_check_email->store_result();

    if ($stmt_check_email->num_rows === 1) {
        $stmt_check_email->bind_result($ecobricker_id, $buwana_activated);
        $stmt_check_email->fetch();
//If Account is unactivated send them to activate
        if ($buwana_activated == '0') {
            header("Location: https://gobrik.com/$lang/activate.php?id=$ecobricker_id");
            exit();
        }

        $stmt_check_email->close();
    } else {
        $stmt_check_email->close();
    }
} else {
    error_log('Error preparing statement for checking email: ' . $gobrik_conn->error);
    die('Database query failed.');
}

// PART 3: Check Buwana Database for specific Buwana_id to login
require_once("../buwanaconn_env.php");

// SQL query to get buwana_id from credentials_tb using credential_key
$sql_credential = "SELECT buwana_id FROM credentials_tb WHERE credential_key = ?";
$stmt_credential = $buwana_conn->prepare($sql_credential);

if ($stmt_credential) {
    $stmt_credential->bind_param('s', $credential_key);
    $stmt_credential->execute();
    $stmt_credential->store_result();

    if ($stmt_credential->num_rows === 1) {
        $stmt_credential->bind_result($buwana_id);
        $stmt_credential->fetch();
        $stmt_credential->close();

        // SQL query to get password_hash from users_tb using buwana_id in Buwana database
        $sql_user = "SELECT password_hash, first_name FROM users_tb WHERE buwana_id = ?";
        $stmt_user = $buwana_conn->prepare($sql_user);

        if ($stmt_user) {
            $stmt_user->bind_param('i', $buwana_id);
            $stmt_user->execute();
            $stmt_user->store_result();

            if ($stmt_user->num_rows === 1) {
                $stmt_user->bind_result($password_hash, $first_name);
                $stmt_user->fetch();

                // Count the try before checking it, so parallel guesses can't get past the limit:
                // 5 tries, then 10 minutes' wait. api/buwana2_accounts.php shares this count.
                $sql_attempt = "UPDATE credentials_tb
                                SET failed_password_count = IF(failed_last_tm >= NOW() - INTERVAL 10 MINUTE,
                                                               failed_password_count, 0) + 1,
                                    failed_last_tm = NOW()
                                WHERE credential_key = ?
                                  AND NOT (COALESCE(failed_last_tm >= NOW() - INTERVAL 10 MINUTE, 0)
                                           AND failed_password_count >= 5)";
                $stmt_attempt = $buwana_conn->prepare($sql_attempt);
                if (!$stmt_attempt) {
                    error_log('Error preparing statement for counting login attempts: ' . $buwana_conn->error);
                    die('Database query failed.');
                }
                $stmt_attempt->bind_param('s', $credential_key);
                $stmt_attempt->execute();
                $attempt_allowed = $stmt_attempt->affected_rows > 0;
                $stmt_attempt->close();

                if (!$attempt_allowed) {
                    header("Location: ../$lang/login.php?status=too_many_attempts&key=" . urlencode($credential_key));
                    exit();
                }

                // Verify the password entered by the user
                if (password_verify($password, $password_hash)) {

                    // PART 4: If login successfull Update Buwana Account
                    $sql_update_user = "UPDATE users_tb SET last_login = NOW(), login_count = login_count + 1 WHERE buwana_id = ?";
                    $stmt_update_user = $buwana_conn->prepare($sql_update_user);

                    if ($stmt_update_user) {
                        $stmt_update_user->bind_param('i', $buwana_id);
                        $stmt_update_user->execute();
                        $stmt_update_user->close();
                    } else {
                        die('Error preparing statement for updating users_tb: ' . $buwana_conn->error);
                    }

                    $sql_update_credential = "UPDATE credentials_tb SET failed_password_count = 0, last_login = NOW(), times_used = times_used + 1 WHERE buwana_id = ?";
                    $stmt_update_credential = $buwana_conn->prepare($sql_update_credential);

                    if ($stmt_update_credential) {
                        $stmt_update_credential->bind_param('i', $buwana_id);
                        $stmt_update_credential->execute();
                        $stmt_update_credential->close();
                    } else {
                        die('Error preparing statement for updating credentials_tb: ' . $buwana_conn->error);
                    }

       // Set session variable to indicate the user is logged in
       $_SESSION['buwana_id'] = $buwana_id;
       if (!empty($first_name)) {
           $_SESSION['first_name'] = $first_name;
       }

       $client_id = $_SESSION['client_id'] ?? null;
       $app_dashboard_url = 'dashboard.php'; // default fallback

       if ($client_id) {
           // Get app's dashboard URL
           $sql = "SELECT app_dashboard_url FROM apps_tb WHERE client_id = ?";
           $stmt = $buwana_conn->prepare($sql);
           if ($stmt) {
               $stmt->bind_param('s', $client_id);
               $stmt->execute();
               $stmt->bind_result($app_dashboard_url);
               $stmt->fetch();
               $stmt->close();
           }

           // 🔍 Check if the user is already connected to this app and grab the connection id
           $check_sql = "SELECT id FROM user_app_connections_tb WHERE buwana_id = ? AND client_id = ? LIMIT 1";
           $check_stmt = $buwana_conn->prepare($check_sql);
           if ($check_stmt) {
               $check_stmt->bind_param('is', $buwana_id, $client_id);
               $check_stmt->execute();
               $check_stmt->bind_result($connection_id);
               $check_stmt->fetch();
               $check_stmt->close();

               if (!$connection_id) {
                   // 🚪 Not yet connected → send to app-connect page
                   header("Location: app-connect.php?id=$buwana_id&client_id=$client_id");
                   exit();
               } else {
                   $_SESSION['connection_id'] = $connection_id;
               }
           }
       }

       // ✅ Default redirect
       $redirect_url = !empty($redirect) ? $redirect : $app_dashboard_url;
       if ($status === 'firsttime' && empty($redirect)) {
           $additional_params = [];
           if (strpos($redirect_url, 'status=') === false) {
               $additional_params[] = 'status=firsttime';
           }
           if (strpos($redirect_url, 'id=') === false) {
               $additional_params[] = 'id=' . urlencode($buwana_id);
           }
           if (!empty($first_name) && strpos($redirect_url, 'firstname=') === false) {
               $additional_params[] = 'firstname=' . urlencode($first_name);
           }
           if (!empty($additional_params)) {
               $delimiter = (strpos($redirect_url, '?') !== false) ? '&' : '?';
               $redirect_url .= $delimiter . implode('&', $additional_params);
           }
       }
       header("Location: $redirect_url");
       exit();


                } else {
                    // PART 6: Wrong password. The try was already counted above.
                    // Redirect the user to the login page with an error status
                    header("Location: ../$lang/login.php?status=invalid_password&key=" . urlencode($credential_key));
                    exit();

                }
            } else {
                header("Location: ../$lang/login.php?status=invalid_user&key=" . urlencode($credential_key));
                exit();
            }
            $stmt_user->close();
        } else {
            die('Error preparing statement for users_tb: ' . $buwana_conn->error);
        }
    } else {
        header("Location: ../$lang/login.php?status=invalid_credential&key=" . urlencode($credential_key));
        exit();
    }
} else {
    die('Error preparing statement for credentials_tb: ' . $buwana_conn->error);
}

$buwana_conn->close();
$gobrik_conn->close();
?>
