<?php
/**
 * Private accounts API for Buwana 2.0 (buwana.org), used until 1.0 retires.
 *
 * Only 2.0's server may call it. Accounts and password hashes stay here: 2.0
 * asks one question at a time, about one person, and there is no list or search.
 * But most IDs are buwana_<number>, so anyone with the key could try them all:
 * guard it, and fill in $accounts_api_ips once 2.0's server has an address.
 * The other half is src/accounts.ts in the Buwana-org repository.
 *
 * POST JSON, with the shared key in the X-Buwana-Key header:
 *   {"action": "find", "subject": "<open_id, or buwana_<id>>"}
 *   {"action": "log_in", "credential": "<email>", "password": "<password>"}
 *   {"action": "find_by_email", "credential": "<email>"}
 *   {"action": "set_password", "subject": "<as for find>", "password": "<new password>"}
 * All reply {"account": {...}}, or {"account": null} for an unknown person, a
 * wrong password or too many tries. 2.0 must not be able to tell those apart.
 *
 * The last two trust 2.0 to have checked an emailed code first, so the key can
 * open any account. Guard it like a master password.
 *
 * It needs accounts_api_env.php in the web root, which is never committed:
 *   <?php
 *   // SHA-256 of each accepted key. Two, only while replacing one.
 *   $accounts_api_key_hashes = ['...'];
 *   // Addresses that may call. Empty allows any address that has the key.
 *   $accounts_api_ips = [];
 *
 * Never log emails, IDs, names or passwords here.
 */
require_once __DIR__ . '/../includes/api_response.php';
require_once __DIR__ . '/../includes/security-headers.php';

ini_set('display_errors', '0');
init_json_api();
send_security_headers(true);

/** Runs one query. The database's own error text can hold personal details, so callers never log it. */
function accounts_query(mysqli $db, string $sql, string $types, array $values): mysqli_stmt
{
    $stmt = $db->prepare($sql);
    $stmt->bind_param($types, ...$values);
    $stmt->execute();
    return $stmt;
}

/** The same lookups as token.php, with the names 2.0 uses. */
function find_account(mysqli $db, string $where, string $type, $value): ?array
{
    $sql = "SELECT u.buwana_id AS buwanaId, u.open_id AS openId, u.email,
                   u.first_name AS firstName, u.last_name AS lastName,
                   u.earthling_emoji AS emoji, u.color_mode AS colorMode,
                   u.created_at AS createdAt, u.role, u.gea_status AS geaStatus,
                   u.profile_pic AS profilePic, u.birth_date AS birthDate,
                   u.time_zone AS timeZone, u.brikcoin_balance AS brikcoinBalance,
                   u.connected_app_ids AS connectedAppIds, u.community_id AS communityId,
                   u.location_full AS locationFull, u.location_watershed AS locationWatershed,
                   u.watershed_id AS watershedId, l.language_name_en AS language,
                   c.country_name AS country, ct.continent_name_en AS continent,
                   cm.com_name AS community, w.watershed_name_en AS watershed
              FROM users_tb u
              LEFT JOIN countries_tb c ON u.country_id = c.country_id
              LEFT JOIN languages_tb l ON u.language_id = l.language_id
              LEFT JOIN continents_tb ct ON u.continent_code = ct.continent_code
              LEFT JOIN communities_tb cm ON u.community_id = cm.community_id
              LEFT JOIN watersheds_tb w ON u.watershed_id = w.watershed_id
             WHERE $where LIMIT 1";
    return accounts_query($db, $sql, $type, [$value])->get_result()->fetch_assoc() ?: null;
}

/** Finds a person only by the exact permanent ID that token.php sends as `sub`. */
function find_by_subject(mysqli $db, string $subject): ?array
{
    $account = find_account($db, 'u.open_id = ?', 's', $subject);
    if (!$account && preg_match('/^buwana_(\d{1,10})$/D', $subject, $match)) {
        $account = find_account($db, 'u.buwana_id = ?', 'i', (int) $match[1]);
    }
    if (!$account) {
        return null;
    }
    // The database ignores letter case, and an old buwana_<id> may since have gained an open_id.
    $actual = $account['openId'] ?: 'buwana_' . $account['buwanaId'];
    return $actual === $subject ? $account : null;
}

function log_in(
    mysqli $db,
    string $credential,
    #[\SensitiveParameter]
    string $password
): ?array
{
    // Count the try before checking it, so parallel guesses can't get past the limit.
    // The count is shared with 1.0's own login: 5 tries, then 10 minutes' wait.
    $attempt = accounts_query(
        $db,
        "UPDATE credentials_tb
            SET failed_password_count = IF(failed_last_tm >= NOW() - INTERVAL 10 MINUTE,
                                           failed_password_count, 0) + 1,
                failed_last_tm = NOW()
          WHERE credential_key = ?
            AND NOT (COALESCE(failed_last_tm >= NOW() - INTERVAL 10 MINUTE, 0)
                     AND failed_password_count >= 5)",
        's',
        [$credential]
    );
    $allowed = $attempt->affected_rows > 0;

    $rows = accounts_query(
        $db,
        'SELECT u.buwana_id, u.password_hash
           FROM credentials_tb c LEFT JOIN users_tb u ON u.buwana_id = c.buwana_id
          WHERE c.credential_key = ? LIMIT 2',
        's',
        [$credential]
    )->get_result()->fetch_all(MYSQLI_ASSOC);

    // Refuse a credential with more than one row, even one left by a deleted account, as 1.0 does.
    $match = $allowed && count($rows) === 1 && $rows[0]['password_hash'] ? $rows[0] : null;

    // Without a match, check a hash nobody uses, so an unknown person's reply isn't faster.
    $unused_hash = '$2y$10$V6Dunnljk8OlYoF.HqfVkugEkZNFlRZLCFMj2kAZ98jYH4sU9rlW.';
    $correct = password_verify($password, $match ? $match['password_hash'] : $unused_hash);
    if (!$match || !$correct) {
        return null;
    }

    accounts_query(
        $db,
        'UPDATE credentials_tb
            SET failed_password_count = 0, last_login = NOW(), times_used = times_used + 1
          WHERE credential_key = ?',
        's',
        [$credential]
    );
    accounts_query(
        $db,
        'UPDATE users_tb SET last_login = NOW(), login_count = login_count + 1 WHERE buwana_id = ?',
        'i',
        [$match['buwana_id']]
    );
    return find_account($db, 'u.buwana_id = ?', 'i', $match['buwana_id']);
}

/** Finds the one person who logs in with this email. 2.0 sends a code to it, so near matches don't count. */
function find_by_email(mysqli $db, string $email): ?array
{
    $rows = accounts_query(
        $db,
        'SELECT buwana_id, credential_key FROM credentials_tb WHERE credential_key = ? LIMIT 2',
        's',
        [$email]
    )->get_result()->fetch_all(MYSQLI_ASSOC);
    // The database treats letters such as a and á as equal, but they are different mailboxes.
    if (count($rows) !== 1 || strtolower($rows[0]['credential_key']) !== strtolower($email)) {
        return null;
    }
    return find_account($db, 'u.buwana_id = ?', 'i', $rows[0]['buwana_id']);
}

/** bcrypt ignores everything after 72 bytes, and refuses a zero byte. 2.0 has the same rule. */
function is_good_password(#[\SensitiveParameter] string $password): bool
{
    return strlen($password) >= 8 && strlen($password) <= 72 && !str_contains($password, "\0");
}

function set_password(mysqli $db, string $subject, #[\SensitiveParameter] string $password): ?array
{
    $account = find_by_subject($db, $subject);
    if (!$account) {
        return null;
    }
    // Any reset link that 1.0 has sent stops working too.
    accounts_query(
        $db,
        'UPDATE users_tb
            SET password_hash = ?, password_last_reset_dt = NOW(),
                password_reset_token = NULL, password_reset_expires = NULL
          WHERE buwana_id = ?',
        'si',
        [password_hash($password, PASSWORD_DEFAULT), $account['buwanaId']]
    );
    accounts_query(
        $db,
        'UPDATE credentials_tb SET failed_password_count = 0 WHERE buwana_id = ?',
        'i',
        [$account['buwanaId']]
    );
    return $account;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    api_error('method_not_allowed', 405);
}

// Without its settings file, the API is off.
$accounts_api_key_hashes = [];
$accounts_api_ips = [];
$settings = __DIR__ . '/../accounts_api_env.php';
if (is_file($settings)) {
    require $settings;
}
$key = $_SERVER['HTTP_X_BUWANA_KEY'] ?? '';
$key_hash = hash('sha256', $key);
$known = false;
foreach ($accounts_api_key_hashes as $accepted) {
    $known = hash_equals((string) $accepted, $key_hash) || $known;
}
if ($key === '' || !$known) {
    api_error('not_allowed', 401);
}
if ($accounts_api_ips && !in_array($_SERVER['REMOTE_ADDR'] ?? '', $accounts_api_ips, true)) {
    api_error('address_not_allowed', 403);
}

$body = parse_request_body();
$text = fn(string $name): string => is_string($body[$name] ?? null) ? $body[$name] : '';

try {
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    require_once __DIR__ . '/../buwanaconn_env.php';

    if ($text('action') === 'find' && $text('subject') !== '') {
        $account = find_by_subject($buwana_conn, $text('subject'));
    } elseif ($text('action') === 'log_in' && $text('credential') !== '' && $text('password') !== '') {
        $account = log_in($buwana_conn, $text('credential'), $text('password'));
    } elseif ($text('action') === 'find_by_email' && $text('credential') !== '') {
        $account = find_by_email($buwana_conn, $text('credential'));
    } elseif ($text('action') === 'set_password' && $text('subject') !== '' && is_good_password($text('password'))) {
        $account = set_password($buwana_conn, $text('subject'), $text('password'));
    } else {
        api_error('invalid_request', 400);
    }
    // Check here, because api_json would send an empty 200 if this failed.
    json_encode($account, JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    error_log('[buwana2_accounts] ' . get_class($error) . ' ' . $error->getCode() . ' at line ' . $error->getLine());
    // 1267: the text has characters the column can't hold, so it can't be anybody's.
    if (!$error instanceof mysqli_sql_exception || $error->getCode() !== 1267) {
        api_error('server_error', 500);
    }
    $account = null;
}
api_json(['account' => $account]);
