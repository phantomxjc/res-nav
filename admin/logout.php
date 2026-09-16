<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require __DIR__ . '/../includes/functions.php';
session_destroy();
header('Location: login.php');
exit;
