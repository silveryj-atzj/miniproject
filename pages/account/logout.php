<?php
require_once __DIR__ . '/../_base.php';

unset($_SESSION['user']);
session_regenerate_id(true);

temp('success', 'You have been logged out.');
redirect('/pages/account/login.php');