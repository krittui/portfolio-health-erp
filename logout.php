<?php
require __DIR__ . '/inc/bootstrap.php';
if (user()) audit('logout', 'user', user()['id']);
$_SESSION = [];
session_destroy();
session_start();
flash('ok', 'ออกจากระบบแล้ว');
redirect('login.php');
