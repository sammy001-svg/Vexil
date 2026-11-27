<?php
require_once __DIR__ . '/includes/bootstrap.php';

if (is_logged_in()) {
    audit('user.logout', 'user', current_user()['id']);
}
auth_logout();

session_start();
flash('success', 'You have been signed out. Thank you for visiting Vexil.');
redirect('login.php');
