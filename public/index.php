<?php
require_once __DIR__ . '/../app/includes/auth.php';
header('Location: ' . (!empty($_SESSION['user']) ? 'admin/dashboard.php' : 'login.php'));
exit;
