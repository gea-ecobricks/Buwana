<?php
// Tests api/buwana2_accounts.php and 1.0's password logins. Run it with compose.yaml, never on the live server.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit();
}

const KEY = 'test-only-key-test-only-key-test-only-key';
const PASSWORD = 'made-up-password';

$db = new mysqli('db', 'root', 'test-only', 'buwana_test');
$failed = 0;

function check(string $name, bool $ok): void
{
    global $failed;
    $failed += $ok ? 0 : 1;
    echo ($ok ? 'PASS  ' : 'FAIL  ') . $name . "\n";
}

function request(array $body, array $headers = ['X-Buwana-Key: ' . KEY], string $method = 'POST')
{
    $curl = curl_init('http://api:8000/api/buwana2_accounts.php');
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_POSTFIELDS => json_encode($body),
        CURLOPT_HTTPHEADER => array_merge(['Content-Type: application/json'], $headers),
    ]);
    return $curl;
}

/** Sends the requests at the same time. Returns [status, body] for each. */
function send(...$requests): array
{
    $multi = curl_multi_init();
    foreach ($requests as $request) {
        curl_multi_add_handle($multi, $request);
    }
    do {
        curl_multi_exec($multi, $running);
        curl_multi_select($multi);
    } while ($running);
    return array_map(
        fn($r) => [curl_getinfo($r, CURLINFO_RESPONSE_CODE), curl_multi_getcontent($r)],
        $requests
    );
}

function login_request(string $credential, string $password = PASSWORD)
{
    return request(['action' => 'log_in', 'credential' => $credential, 'password' => $password]);
}

function find(string $subject): ?array
{
    [[, $reply]] = send(request(['action' => 'find', 'subject' => $subject]));
    return json_decode($reply, true)['account'];
}

function log_in(string $credential, string $password = PASSWORD): ?array
{
    [[, $reply]] = send(login_request($credential, $password));
    return json_decode($reply, true)['account'];
}

function credential(string $key): array
{
    global $db;
    return $db->query("SELECT * FROM credentials_tb WHERE credential_key = '$key'")->fetch_assoc();
}

// Start afresh, because Buwana 2.0's tests may have used these accounts.
$db->query('UPDATE credentials_tb SET times_used = 0, failed_password_count = 0, failed_last_tm = NULL');
$db->query('UPDATE users_tb SET login_count = 0');

$find_maya = ['action' => 'find', 'subject' => '7d9f3c1e-made-up-open-id'];

// Who may call
check('refuses a call without the key', send(request($find_maya, []))[0] === [401, '{"error":"not_allowed"}']);
check('refuses a wrong key', send(request($find_maya, ['X-Buwana-Key: wrong']))[0][0] === 401);
check('refuses GET', send(request($find_maya, method: 'GET'))[0][0] === 405);
check(
    'refuses an address that is not on the list',
    send(request($find_maya, ['X-Buwana-Key: ' . KEY, 'X-Test-Address-List: 192.0.2.1']))[0][0] === 403
);
check('refuses an unknown action', send(request(['action' => 'list']))[0][0] === 400);
check('refuses a missing password', send(login_request('maya@example.org', ''))[0][0] === 400);
check('refuses a value that is not text', send(request(['action' => 'find', 'subject' => ['x']]))[0][0] === 400);

// Finding a person
$expected = [
    'buwanaId' => 101, 'openId' => '7d9f3c1e-made-up-open-id', 'email' => 'maya@example.org',
    'firstName' => 'Maya', 'lastName' => 'Test', 'emoji' => '🐢', 'colorMode' => 'dark',
    'createdAt' => '2025-06-01 08:30:00', 'role' => 'user', 'geaStatus' => 'null', 'profilePic' => 'null',
    'birthDate' => '1990-02-03', 'timeZone' => 'Etc/GMT', 'brikcoinBalance' => '12.50000',
    'connectedAppIds' => null, 'communityId' => 7, 'locationFull' => 'Test Town, Philippines',
    'locationWatershed' => 'Test River', 'watershedId' => 3, 'language' => 'English',
    'country' => 'Philippines', 'continent' => 'Asia', 'community' => 'Test Village',
    'watershed' => 'Test River',
];
check('sends exactly the agreed details, and no password hash', find('7d9f3c1e-made-up-open-id') === $expected);
check('finds an older account by buwana_<id>', (find('buwana_102')['buwanaId'] ?? 0) === 102);
check('does not find a person by an ID they have outgrown', find('buwana_101') === null);
check('does not ignore letter case', find('7D9F3C1E-MADE-UP-OPEN-ID') === null);
check('does not find a number alone', find('102') === null);
check('treats SQL as text', find("' OR 1=1 -- ") === null);
$nobody = [200, '{"account":null}'];
check('does not find an ID the table cannot hold', send(request(['action' => 'find', 'subject' => '🐢']))[0] === $nobody);

// Logging in
check('logs in with the right password', log_in('maya@example.org') === $expected);
$row = credential('maya@example.org');
check('counts the login, and clears the failed tries', $row['times_used'] === '1' && $row['failed_password_count'] === '0');
$count = $db->query('SELECT login_count FROM users_tb WHERE buwana_id = 101')->fetch_row()[0];
check('counts the login on the account', $count === '1');
$replies = send(login_request('budi@example.org', 'wrong'), login_request('nobody@example.org', 'wrong'));
check('replies the same way to a wrong password and an unknown person', $replies[0] === $replies[1] && $replies[0][0] === 200);
check('refuses an email that belongs to two accounts', log_in('shared@example.org') === null);
check('refuses an email that a deleted account also left behind', log_in('reused@example.org') === null);
check('treats an email the table cannot hold as unknown', send(login_request('名前@example.org'))[0] === $nobody);

// Finding by email, for 2.0's emailed codes
function find_by_email(string $email): ?array
{
    [[, $reply]] = send(request(['action' => 'find_by_email', 'credential' => $email]));
    return json_decode($reply, true)['account'];
}

check('finds a person by email', find_by_email('maya@example.org') === $expected);
check('ignores letter case in an email', find_by_email('Maya@Example.org') === $expected);
check('does not find a look-alike email', find_by_email('máya@example.org') === null);
check('does not find an unknown email', find_by_email('nobody@example.org') === null);
check('does not find an email that belongs to two accounts', find_by_email('shared@example.org') === null);
check('does not find an email that a deleted account also left behind', find_by_email('reused@example.org') === null);

// Setting a password
function set_password(string $subject, string $password): array
{
    return send(request(['action' => 'set_password', 'subject' => $subject, 'password' => $password]))[0];
}

$before = $db->query('SELECT password_hash FROM users_tb WHERE buwana_id = 101')->fetch_row()[0];
$db->query("UPDATE users_tb SET password_reset_token = 'old-link', password_reset_expires = NOW() + INTERVAL 1 HOUR WHERE buwana_id = 101");
foreach (['too short' => 'short', 'too long' => str_repeat('x', 73), 'with a zero byte' => "zero\0byte-password"] as $name => $bad) {
    check("refuses a password that is $name", set_password('7d9f3c1e-made-up-open-id', $bad)[0] === 400);
}
check('sets no password for an unknown person', set_password('buwana_101', 'a new password') === $nobody);
check('leaves the password alone after a refusal', log_in('maya@example.org') === $expected);
log_in('maya@example.org', 'wrong');
$reply = set_password('7d9f3c1e-made-up-open-id', 'a new password');
check('sets a password', $reply[0] === 200 && json_decode($reply[1], true)['account'] === $expected);
check('setting a password clears the failed tries', credential('maya@example.org')['failed_password_count'] === '0');
check('refuses the old password', log_in('maya@example.org') === null);
check('accepts the new password', log_in('maya@example.org', 'a new password') === $expected);
$row = $db->query('SELECT password_reset_token, password_last_reset_dt FROM users_tb WHERE buwana_id = 101')->fetch_row();
check("cancels 1.0's reset link, and records the time", $row[0] === null && $row[1] !== null);
check('leaves other people alone', $db->query('SELECT password_last_reset_dt FROM users_tb WHERE buwana_id = 102')->fetch_row()[0] === null);
$db->query("UPDATE users_tb SET password_hash = '$before', password_last_reset_dt = NULL WHERE buwana_id = 101");

// The limit: budi has 1 failed try so far.
$guesses = array_map(fn($i) => login_request('budi@example.org', "guess $i"), range(1, 20));
send(...$guesses);
check('stops after 5 tries, even at the same time', credential('budi@example.org')['failed_password_count'] === '5');
check('refuses the right password while locked', log_in('budi@example.org') === null);
$db->query("UPDATE credentials_tb SET failed_last_tm = NOW() - INTERVAL 11 MINUTE WHERE credential_key = 'budi@example.org'");
check('unlocks after 10 minutes', (log_in('budi@example.org')['buwanaId'] ?? 0) === 102);

// 1.0's old login page shares the limit. Each guess has its own session, as an attacker's would.
function old_login_request(string $password, array $more = [])
{
    $curl = curl_init('http://api:8000/test_session.php');
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => '']);
    $token = curl_exec($curl);
    curl_setopt_array($curl, [
        CURLOPT_URL => 'http://api:8000/en/login_process.php',
        CURLOPT_POSTFIELDS => http_build_query([
            'csrf_token' => $token, 'credential_key' => 'budi@example.org', 'password' => $password,
        ] + $more),
    ]);
    return $curl;
}

function old_login(string $password): string
{
    $request = old_login_request($password);
    send($request);
    return (string) curl_getinfo($request, CURLINFO_REDIRECT_URL);
}

check('old login: accepts the right password', str_ends_with(old_login(PASSWORD), '/dashboard.php'));
check('old login: refuses a wrong password', str_contains(old_login('wrong'), 'status=invalid_password'));
check('old login: counts the wrong password', credential('budi@example.org')['failed_password_count'] === '1');
old_login(PASSWORD);
check('old login: the right password clears the count', credential('budi@example.org')['failed_password_count'] === '0');
$guesses = array_map(fn($i) => old_login_request("guess $i"), range(1, 20));
send(...$guesses);
$checked = array_filter($guesses, fn($g) => str_contains(curl_getinfo($g, CURLINFO_REDIRECT_URL), 'invalid_password'));
check('old login: checks only 5 of 20 guesses made at once', count($checked) === 5);
check('old login: refuses the right password while locked', str_contains(old_login(PASSWORD), 'status=too_many_attempts'));
check('old login: the lock covers the API too', log_in('budi@example.org') === null);
$db->query("UPDATE credentials_tb SET failed_last_tm = NOW() - INTERVAL 11 MINUTE WHERE credential_key = 'budi@example.org'");
check('old login: unlocks after 10 minutes', str_ends_with(old_login(PASSWORD), '/dashboard.php'));

// 1.0's main login page, and the login that apps call. Each guess has its own session.
function main_login_request(string $password)
{
    $curl = old_login_request($password, ['client_id' => 'test-app']);
    curl_setopt($curl, CURLOPT_URL, 'http://api:8000/processes/login_process_jwt.php');
    return $curl;
}

function app_login_request(string $password)
{
    $curl = curl_init('http://api:8000/api/login_process.php');
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POSTFIELDS => http_build_query(['credential_key' => 'budi@example.org', 'password' => $password]),
    ]);
    return $curl;
}

/** Sends the logins at the same time. Returns what each one said: the redirect, or the status and message. */
function answers(...$requests): array
{
    $replies = send(...$requests);
    return array_map(fn($request, $reply) => curl_getinfo($request, CURLINFO_REDIRECT_URL)
        ?: $reply[0] . ' ' . (json_decode($reply[1], true)['message'] ?? $reply[1]), $requests, $replies);
}

$logins = [
    'main login' => ['main_login_request', '/dashboard.php', 'status=invalid_password', 'status=too_many_attempts'],
    'app login' => ['app_login_request', '200 login_successful', '401 invalid_password', '429 too_many_attempts'],
];
foreach ($logins as $name => [$login, $welcome, $wrong, $locked]) {
    $answer = fn(string $password) => answers($login($password))[0];
    $db->query("UPDATE credentials_tb SET failed_password_count = 0, failed_last_tm = NULL WHERE credential_key = 'budi@example.org'");
    check("$name: accepts the right password", str_contains($answer(PASSWORD), $welcome));
    check("$name: refuses a wrong password", str_contains($answer('wrong'), $wrong));
    check("$name: counts the wrong password", credential('budi@example.org')['failed_password_count'] === '1');
    $answer(PASSWORD);
    check("$name: the right password clears the count", credential('budi@example.org')['failed_password_count'] === '0');
    $said = array_map(fn($i) => $answer("guess $i"), range(1, 5));
    check("$name: says so at the 5th wrong password", str_contains($said[3], $wrong) && str_contains($said[4], $locked));
    check("$name: refuses the right password while locked", str_contains($answer(PASSWORD), $locked));
    $db->query("UPDATE credentials_tb SET failed_last_tm = NOW() - INTERVAL 11 MINUTE WHERE credential_key = 'budi@example.org'");
    check("$name: unlocks after 10 minutes", str_contains($answer(PASSWORD), $welcome));
    $said = answers(...array_map(fn($i) => $login("guess $i"), range(1, 20)));
    $checked = array_filter($said, fn($text) => str_contains($text, $wrong));
    check("$name: 20 guesses at once get no more than 5 tries", count($checked) <= 4
        && count($said) === count(array_filter($said, fn($text) => str_contains($text, $wrong) || str_contains($text, $locked)))
        && credential('budi@example.org')['failed_password_count'] === '5');
}

// Leave nobody locked out, because Buwana 2.0's tests may use these accounts next.
$db->query('UPDATE credentials_tb SET failed_password_count = 0, failed_last_tm = NULL');

// Faults
$reply = send(request($find_maya, ['X-Buwana-Key: ' . KEY, 'X-Test-Broken-Database: 1']))[0];
check('says nothing about a database fault', $reply === [500, '{"error":"server_error"}']);
$db->set_charset('utf8mb4');
$db->query("UPDATE users_tb SET first_name = 'José' WHERE buwana_id = 101");
$reply = send(request($find_maya, ['X-Buwana-Key: ' . KEY, 'X-Test-Latin1: 1']))[0];
$db->query("UPDATE users_tb SET first_name = 'Maya' WHERE buwana_id = 101");
check('says so when a reply cannot be written as JSON', $reply === [500, '{"error":"server_error"}']);

echo $failed ? "\nRESULT: $failed failed\n" : "\nRESULT: all passed\n";
exit($failed ? 1 : 0);
