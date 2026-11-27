<?php
/**
 * VEXIL - superseded by account/calendar.php.
 * Kept only so older links and bookmarks keep working. Safe to delete.
 */
require_once __DIR__ . '/../includes/bootstrap.php';

$id = (int) query('id', 0);
redirect('account/calendar.php' . ($id ? '?id=' . $id : ''));
