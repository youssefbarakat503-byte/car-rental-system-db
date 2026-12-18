<?php
require_once "../config/db.php";
require_once "../config/auth.php";
redirect_if_logged_in();

$error_msg = "";
$email_value = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    verify_csrf();

    $email_value = trim($_POST["email"] ?? "");
    $password = $_POST["password"] ?? "";

    if ($email_value === "" || $password === "") {
        $error_msg = "Please enter both your email address and password.";
    } else {
        $stmt = $conn->prepare("SELECT customer_id, full_name, password_hash, role FROM customers WHERE email = ?");
        $stmt->bind_param("s", $email_value);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($user && $user["password_hash"] !== "" && password_verify($password, $user["password_hash"])) {
            session_regenerate_id(true);
            $_SESSION["user_id"] = (int)$user["customer_id"];
            $_SESSION["full_name"] = $user["full_name"];
            $_SESSION["role"] = $user["role"];

            if ($user["role"] === "admin") {
                redirect_to("index.php");
            }
            redirect_to("customer_dashboard.php");
        } else {
            $error_msg = "Invalid email or password.";
        }
    }
}

$flash = get_flash();
$favicon = "data:image/svg+xml," . rawurlencode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 32 32"><rect width="32" height="32" rx="8" fill="#0f2547"/><path d="M7 20l2.2-6.2A2 2 0 0 1 11.1 12h9.8a2 2 0 0 1 1.9 1.8L25 20v3a1 1 0 0 1-1 1h-1a1 1 0 0 1-1-1v-1H10v1a1 1 0 0 1-1 1H8a1 1 0 0 1-1-1v-3z" fill="#0d9488"/></svg>');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign In — DriveDesk Car Rental</title>
    <link rel="icon" type="image/svg+xml" href="<?= htmlspecialchars($favicon, ENT_QUOTES, 'UTF-8') ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body class="auth-page">
    <div class="auth-card">
        <div class="auth-brand">
            <span class="brand-logo" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 17h2c.6 0 1-.4 1-1v-3c0-.9-.7-1.7-1.5-1.9C18.7 10.6 16 10 16 10s-1.3-1.4-2.2-2.3c-.5-.4-1.1-.7-1.8-.7H5c-.6 0-1.1.4-1.4.9l-1.4 2.9A3.7 3.7 0 0 0 2 12v4c0 .6.4 1 1 1h2"/><circle cx="7" cy="17" r="2"/><path d="M9 17h6"/><circle cx="17" cy="17" r="2"/></svg>
            </span>
            <span class="brand-name-dark">DriveDesk</span>
        </div>

        <h1>Sign in to your account</h1>
        <p class="auth-subtitle">Access the car rental portal or admin console</p>

        <?php if ($flash): ?>
            <div class="alert alert-<?= $flash['type'] === 'error' ? 'error' : 'success' ?>" role="alert">
                <span class="alert-text"><?= htmlspecialchars($flash["message"]) ?></span>
            </div>
        <?php endif; ?>

        <?php if ($error_msg !== ""): ?>
            <div class="alert alert-error" role="alert">
                <span class="alert-text"><?= htmlspecialchars($error_msg) ?></span>
            </div>
        <?php endif; ?>

        <form method="POST" action="login.php" class="form-stack">
            <?= csrf_field() ?>
            <div class="field">
                <label for="login_email">Email address</label>
                <input id="login_email" type="email" name="email" value="<?= htmlspecialchars($email_value) ?>" autocomplete="email" required>
            </div>
            <div class="field">
                <label for="login_password">Password</label>
                <div class="password-wrap">
                    <input id="login_password" type="password" name="password" autocomplete="current-password" required>
                    <button type="button" class="pw-toggle" onclick="togglePw('login_password', this)">Show</button>
                </div>
            </div>
            <button type="submit" class="btn btn-primary btn-block">Sign In</button>
        </form>

        <div class="auth-footer">
            New customer? <a href="register.php">Create an account</a>
        </div>

        <!-- Demo accounts hint (safe to remove before production) -->
        <div class="demo-box">
            <div><strong>Demo Accounts</strong></div>
            <div>Admin: <code>admin@carrental.com</code> / <code>password</code></div>
            <div>Customer: <code>youssef@example.com</code> / <code>password</code></div>
        </div>
    </div>

<script>
function togglePw(id, btn) {
    var input = document.getElementById(id);
    if (!input) return;
    if (input.type === 'password') {
        input.type = 'text';
        btn.textContent = 'Hide';
    } else {
        input.type = 'password';
        btn.textContent = 'Show';
    }
}
</script>
</body>
</html>