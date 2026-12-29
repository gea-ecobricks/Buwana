<?php
// A stand-in for the live server's file. For tests only.
$accounts_api_key_hashes = [hash('sha256', 'test-only-key-test-only-key-test-only-key')];
$accounts_api_ips = array_filter([$_SERVER['HTTP_X_TEST_ADDRESS_LIST'] ?? '']);
