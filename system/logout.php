<?php
require_once __DIR__ . '/includes/bootstrap.php';

if (is_post()) {
    csrf_verify();
    logout_user();
    flash('success', 'You have been logged out.');
}
redirect('index.php');
