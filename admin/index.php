<?php
require_once __DIR__ . '/includes/auth.php';
if (is_admin_logged_in()) {
    header('Location: ' . app_url('admin/dashboard.php'));
} else {
    header('Location: ' . app_url('admin/login.php'));
}
exit;
