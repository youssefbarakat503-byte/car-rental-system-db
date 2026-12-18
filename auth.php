<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function require_login(): void {
    if (!isset($_SESSION["user_id"])) {
        header("Location: login.php");
        exit;
    }
}

function require_admin(): void {
    require_login();
    if (($_SESSION["role"] ?? "") !== "admin") {
        set_flash("error", "Access denied. Administrator privileges are required.");
        header("Location: customer_dashboard.php");
        exit;
    }
}

function redirect_if_logged_in(): void {
    if (isset($_SESSION["user_id"])) {
        if (($_SESSION["role"] ?? "") === "admin") {
            header("Location: index.php");
        } else {
            header("Location: customer_dashboard.php");
        }
        exit;
    }
}

function csrf_token(): string {
    if (empty($_SESSION["csrf_token"])) {
        $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
    }
    return $_SESSION["csrf_token"];
}

function csrf_field(): string {
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
}

function verify_csrf(): void {
    $submitted = $_POST["csrf_token"] ?? "";
    $stored = $_SESSION["csrf_token"] ?? "";
    if ($stored === "" || !is_string($submitted) || !hash_equals($stored, $submitted)) {
        http_response_code(403);
        die("Invalid or missing CSRF token. Please go back, refresh the page, and try again.");
    }
}

function set_flash(string $type, string $message): void {
    $_SESSION["flash"] = [
        "type" => $type === "error" ? "error" : "success",
        "message" => $message
    ];
}

function get_flash(): ?array {
    if (!isset($_SESSION["flash"]) || !is_array($_SESSION["flash"])) {
        return null;
    }
    $flash = $_SESSION["flash"];
    unset($_SESSION["flash"]);
    return $flash;
}

function redirect_to(string $url): void {
    header("Location: " . $url);
    exit;
}

function status_badge_class(string $status): string {
    return match ($status) {
        "Available", "Returned", "Paid" => "badge-success",
        "Rented", "Reserved", "Pending" => "badge-warning",
        "Picked Up" => "badge-info",
        "Out of Service", "Cancelled", "Refunded" => "badge-danger",
        "admin" => "badge-primary",
        "customer" => "badge-neutral",
        default => "badge-neutral",
    };
}
?>