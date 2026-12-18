<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function require_login() {
    if (!isset($_SESSION["user_id"])) {
        header("Location: login.php");
        exit;
    }
}

function require_admin() {
    require_login();
    if (($_SESSION["role"] ?? "") !== "admin") {
        die("Access denied. Admins only. <a href='customer_dashboard.php'>Go Back</a>");
    }
}
?>