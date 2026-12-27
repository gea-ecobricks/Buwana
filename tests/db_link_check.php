<?php
// Reports whether 1.0's database can accept an encrypted connection from the
// Buwana 2.0 server. Read-only, and prints no secrets. CLI only: this file sits
// in the web root. Run it on the 1.0 server:
//   php tests/db_link_check.php
// The other half of the test is `npm run check:db-link` in Buwana-org.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit();
}

chdir(__DIR__);
require_once '../buwanaconn_env.php';

function db_variable(mysqli $conn, string $name): string
{
    $result = $conn->query("SHOW GLOBAL VARIABLES LIKE '$name'");
    $row = $result ? $result->fetch_row() : null;
    return (string) ($row[1] ?? '');
}

$have_ssl = db_variable($buwana_conn, 'have_ssl');
$networking = db_variable($buwana_conn, 'skip_networking') !== 'ON';
$bind = db_variable($buwana_conn, 'bind_address');

echo 'Server version:      ' . $buwana_conn->server_info . "\n";
echo 'Port:                ' . db_variable($buwana_conn, 'port') . "\n";
echo 'Accepts TCP:         ' . ($networking ? 'yes' : 'no') . "\n";
echo 'Listens on:          ' . ($bind === '' ? 'all addresses' : $bind) . "\n";
// YES = ready. DISABLED = supported, but no certificate is set up.
echo 'Encryption (TLS):    ' . ($have_ssl === '' ? 'unknown' : $have_ssl) . "\n";
echo 'TLS required:        ' . (db_variable($buwana_conn, 'require_secure_transport') ?: 'unknown') . "\n";

$tables_ok = true;
foreach (['users_tb', 'credentials_tb', 'communities_tb', 'user_app_connections_tb', 'countries_tb', 'languages_tb'] as $table) {
    $result = $buwana_conn->query("SHOW TABLES LIKE '$table'");
    $found = $result && $result->num_rows === 1;
    $tables_ok = $tables_ok && $found;
    echo str_pad($table . ':', 26) . ($found ? 'found' : 'MISSING') . "\n";
}
$buwana_conn->close();

$direct = $have_ssl === 'YES' && $networking;
echo "\n";
if ($direct) {
    echo "RESULT: a direct encrypted link is possible.\n";
} elseif ($networking) {
    echo "RESULT: no direct encrypted link. Ask the host to turn on TLS, or try an SSH tunnel.\n";
} else {
    echo "RESULT: the database takes local connections only. Use the accounts API.\n";
}
exit($direct && $tables_ok ? 0 : 1);
