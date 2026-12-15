<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();

$response = ['success' => false];

include '../buwanaconn_env.php'; // Buwana connection

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    // Sanitize and validate email input
    $credential_value = filter_var($_POST['credential_value'], FILTER_SANITIZE_EMAIL);
    if (!filter_var($credential_value, FILTER_VALIDATE_EMAIL)) {
        $response['error'] = 'invalid_email';
        echo json_encode($response);
        exit();
    }

    // Check if the email already exists in the Buwana database
    // Ignore users with the 'legacy account activated' status, and the caller's own
    // signup if it is still unfinished (no earthling_emoji yet), so someone who steps
    // back from signup-3 can keep their email
    $buwana_id = (int) ($_SESSION['signup_owner_id'] ?? 0);
    $sql_check_email = "SELECT COUNT(*) FROM users_tb WHERE email = ? AND account_status <> 'legacy account activated'
                        AND NOT (buwana_id = ? AND COALESCE(earthling_emoji, '') = '')";
    $stmt_check_email = $buwana_conn->prepare($sql_check_email);
    if ($stmt_check_email) {
        $stmt_check_email->bind_param("si", $credential_value, $buwana_id);
        $stmt_check_email->execute();
        $stmt_check_email->bind_result($email_count);
        $stmt_check_email->fetch();
        $stmt_check_email->close();

        if ($email_count > 0) {
            $response['error'] = 'duplicate_email';
            echo json_encode($response);
            exit();
        }
    } else {
        $response['error'] = 'db_error';
        echo json_encode($response);
        exit();
    }

    // Check if the email already exists in the GoBrik database
    include '../gobrikconn_env.php'; // GoBrik connection

    $sql_check_gobrik_email = "SELECT COUNT(*) FROM tb_ecobrickers WHERE email_addr = ?";
    $stmt_check_gobrik_email = $gobrik_conn->prepare($sql_check_gobrik_email);
    if ($stmt_check_gobrik_email) {
        $stmt_check_gobrik_email->bind_param("s", $credential_value);
        $stmt_check_gobrik_email->execute();
        $stmt_check_gobrik_email->bind_result($gobrik_email_count);
        $stmt_check_gobrik_email->fetch();
        $stmt_check_gobrik_email->close();

        if ($gobrik_email_count > 0) {
            $response['error'] = 'duplicate_gobrik_email';
            echo json_encode($response);
            exit();
        }
    } else {
        $response['error'] = 'db_error';
        echo json_encode($response);
        exit();
    }

    // Close database connections
    $buwana_conn->close();
    $gobrik_conn->close();

    // No duplicate found in either database
    $response['success'] = true;
} else {
    $response['error'] = 'invalid_request';
}

// Return the JSON response
echo json_encode($response);
exit();
?>
