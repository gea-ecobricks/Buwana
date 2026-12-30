<?php
// Starts a session as 1.0's login page does, and shows its CSRF token. For tests only.
session_start();
echo $_SESSION['csrf_token'] = 'test-only';
