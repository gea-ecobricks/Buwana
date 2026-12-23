<?php
require_once '../earthenAuth_helper.php'; // Include the authentication helper functions

// Set page variables
$lang = basename(dirname($_SERVER['SCRIPT_NAME']));
$version = '0.81';
$page = 'reset';
$lastModified = date("Y-m-d\TH:i:s\Z", filemtime(__FILE__));

$first_name = '';
$buwana_id = '';
$is_logged_in = isLoggedIn(); // Check if the user is logged in using the helper function

// Check if user is logged in and session active
if ($is_logged_in) {
    header('Location: dashboard.php');
    exit();
}


// Get the status, id (buwana_id), code, and key (credential_key) from URL
$status       = isset($_GET['status']) ? filter_var($_GET['status'], FILTER_SANITIZE_FULL_SPECIAL_CHARS) : '';
$buwana_id    = isset($_GET['id']) ? filter_var($_GET['id'], FILTER_SANITIZE_NUMBER_INT) : '';
$code         = isset($_GET['code']) ? filter_var($_GET['code'], FILTER_SANITIZE_FULL_SPECIAL_CHARS) : '';
$credential_key = isset($_GET['key']) ? filter_var($_GET['key'], FILTER_SANITIZE_FULL_SPECIAL_CHARS) : '';
$first_name     = isset($_GET['firstname']) ? filter_var($_GET['firstname'], FILTER_SANITIZE_FULL_SPECIAL_CHARS) : '';


include '../buwanaconn_env.php'; // This file provides the database server, user, dbname information to access the server

// Determine client_id from ?app= or ?client_id=
$client_id_param = $_GET['app'] ?? ($_GET['client_id'] ?? null);
if ($client_id_param) {
    $_SESSION['client_id'] = filter_var($client_id_param, FILTER_SANITIZE_SPECIAL_CHARS);
}

require_once '../fetch_app_info.php';         // Retrieves designated app's core data

if (!empty($app_info['client_id'])) {
    $_SESSION['client_id'] = $app_info['client_id'];
}

if ($status === 'reset') {
    $login_url = build_login_url($app_info['app_login_url'], [
        'status'    => 'default',
        'firstname' => $first_name,
        'id'        => $buwana_id,
        'key'       => $credential_key
    ]);

    echo '<!DOCTYPE html>
<html lang="' . htmlspecialchars($lang, ENT_QUOTES, 'UTF-8') . '">
<head>
<meta charset="UTF-8">';
    echo '<title>Password Reset | ' . htmlspecialchars($app_info['app_display_name']) . '</title>';
    require_once("../includes/reset-inc.php");
    echo '<div id="top-page-image" class="top-page-image" style="min-height:250px;"" data-light-img="../svgs/confirmed-day.svg" data-dark-img="../svgs/confirmed-night.svg"></div>';
    echo '<div id="form-submission-box" class="landing-page-form">
        <div class="form-container" style="padding-top: 195px;">
            <div style="text-align:center;width:100%;margin: 50px auto 30px auto;">
                <h2 data-lang-id="001b-reset-title">Your Password is Reset!</h2>
                <p data-lang-id="002b-reset-subtitle" style="margin-top:12px; margin-bottom:40px;">Login now with your new Buwana account credentials.</h4>
            </p>
            <div style="text-align:center;">
                <a href="' . htmlspecialchars($login_url) . '"><button data-lang-id="000-login" class="kick-ass-submit">Login </button></a>
            </div>
        </div>
    </div>';
    require_once("../footer-2026.php");
    require_once("../scripts/app_modals.php");
    echo '</body></html>';
    exit();
}

function build_login_url($base, array $params) {
    $delimiter = (strpos($base, '?') !== false) ? '&' : '?';
    return $base . $delimiter . http_build_query($params);
}


$token = isset($_GET['token']) ? trim($_GET['token']) : '';

// Validate the token only when we're not returning from a successful reset
if ($status !== 'reset') {
    if ($token) {
        // Check if token is valid
        $stmt = $buwana_conn->prepare("SELECT email FROM users_tb WHERE password_reset_token = ? AND password_reset_expires >= ?");
        // Compared with PHP's clock, which reset_pass.php used to set the expiry
        $now = date('Y-m-d H:i:s');
        $stmt->bind_param("ss", $token, $now);
        $stmt->execute();
        $stmt->bind_result($email);
        $stmt->fetch();
        $stmt->close();

        if (!$email) {
            echo '<script>alert("This reset link is invalid or has expired. Please request a new one."); window.location.href = "login.php";</script>';
            exit();
        }
    } else {
        echo '<script>alert("No token provided. Please try again."); window.location.href = "login.php";</script>';
        exit();
    }
}

// Echo the HTML structure
echo '<!DOCTYPE html>
<html lang="' . htmlspecialchars($lang, ENT_QUOTES, 'UTF-8') . '">
<head>
<meta charset="UTF-8">';
echo '<title>Password Reset | ' . htmlspecialchars($app_info['app_display_name']) . '</title>';

require_once ("../includes/reset-inc.php");

$page = 'signup-2';
$page_key = str_replace('-', '_', $page);
echo '<div id="top-page-image"'
    . ' class="top-page-image"'
    . ' data-light-img="' . htmlspecialchars($app_info[$page_key . '_top_img_light'] ?? '') . '"'
    . ' data-dark-img="' . htmlspecialchars($app_info[$page_key . '_top_img_dark'] ?? '') . '">'
    . '</div>';

echo '<div id="form-submission-box" class="landing-page-form">
    <div class="form-container">

        <div style="text-align:center;width:100%;margin:auto;">
            <h3 data-lang-id="001-reset-title">Let\'s Reset Your Password</h3>
            <h4 data-lang-id="002-reset-subtitle" style="margin-top:12px; margin-bottom:8px;">Enter your new password...</h4>
        </div>

        <!-- Reset password form -->
        <form id="resetForm" method="post" action="../processes/process_reset.php">
            <input type="hidden" name="token" value="' . htmlspecialchars($token, ENT_QUOTES, 'UTF-8') . '">
            <input type="hidden" name="client_id" value="' . htmlspecialchars($app_info['client_id']) . '">
            <input type="hidden" name="lang" value="' . htmlspecialchars($lang, ENT_QUOTES, 'UTF-8') . '">
            <div class="form-item">
                <p data-lang-id="003-new-pass">New password:</p>
                <div class="password-wrapper" data-lang-id="004-password-field" style="position: relative;">
                    <input type="password" id="password" name="password" required placeholder="Your new password...">
                    <span toggle="#password" class="toggle-password" style="cursor: pointer; position: absolute; right: 10px; top: 50%; transform: translateY(-50%);font-size:18px;">🙈</span>
                </div>
                <p class="form-caption" data-lang-id="011-six-characters">Minimum six characters long.</p>
                <div id="password-error" class="form-field-error" style="display:none;margin-top:0px;">👉 New password is not long enough!</div>
            </div>



            <div class="form-item">
                <p data-lang-id="012-re-enter">Re-enter password to confirm:</p>
                <div data-lang-id="013-password-wrapper" class="password-wrapper" style="position: relative;">
                    <input type="password" id="confirmPassword" name="confirmPassword" required placeholder="Re-enter password...">
                    <span toggle="#confirmPassword" class="toggle-password" style="cursor: pointer; position: absolute; right: 10px; top: 50%; transform: translateY(-50%);font-size:18px;">🙈</span>
                </div>
                <div id="confirm-password-error" class="form-field-error" style="display:none;margin-top:5px;" data-lang-id="013-password-match">👉 Passwords do not match.</div>
            </div>

            <div style="text-align:center;">
                <input type="submit" style="text-align:center;margin-top:15px;width:30%; min-width:250px;" id="submit-button" value="🔑 Reset Password" class="submit-button enabled">
            </div>
        </form>
    </div>
    <div style="text-align:center;width:100%;margin:auto;margin-top:34px;"><p style="font-size:medium;" data-lang-id="015-no-need">No need to reset your password?  <a href="login.php?app=' . urlencode($app_info['client_id']) . '">Login</a></p></div>
</div>
</div>';

require_once ("../footer-2026.php");
require_once ("../scripts/app_modals.php");

echo '

<script>
document.getElementById("resetForm").addEventListener("submit", function(event) {
    var password = document.getElementById("password").value;
    var confirmPassword = document.getElementById("confirmPassword").value;
    var isValid = true;

    if (password.length < 6) {
        document.getElementById("password-error").style.display = "block";
        isValid = false;
    } else {
        document.getElementById("password-error").style.display = "none";
    }

    if (password !== confirmPassword) {
        document.getElementById("confirm-password-error").style.display = "block";
        isValid = false;
    } else {
        document.getElementById("confirm-password-error").style.display = "none";
    }

    if (!isValid) {
        event.preventDefault();
    }
});



</script>

</body>
</html>';
?>
