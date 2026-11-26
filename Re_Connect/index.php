<?php
require_once __DIR__ . '/includes/functions.php';
redirect(current_user() ? dashboard_path() : 'auth/login.php');
