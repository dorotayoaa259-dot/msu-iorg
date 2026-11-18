<?php
require 'inc.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect('index.php');
csrf_check();
$_SESSION = [];
session_regenerate_id(true);
back_with('success', 'You have logged out.', 'login.php');
