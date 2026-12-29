<?php
// A stand-in for the live server's file. For tests only.
$buwana_conn = new mysqli('db', 'root', 'test-only', isset($_SERVER['HTTP_X_TEST_BROKEN_DATABASE']) ? 'missing' : 'buwana_test');
// Like a server whose connection doesn't use UTF-8.
if (isset($_SERVER['HTTP_X_TEST_LATIN1'])) {
    $buwana_conn->set_charset('latin1');
}
