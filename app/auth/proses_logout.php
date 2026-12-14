<?php

require_once dirname(__DIR__) . '/includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('405 - Metode tidak diizinkan.');
}

verify_csrf_token();
clear_auth_session();

header('Location: ../../public/login.php?ok=logout');
exit;
