<?php
require_once "../config/db.php";
require_once "../config/auth.php";
redirect_if_logged_in();

$error_msg = "";
$old = [
    "full_name" => "",
    "email" => "",
    "phone" => "",
    "national_id" => "",
    "driver_license_no" => "",
];

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    verify_csrf();

    $old["full_name"] = trim($_POST["full_name"] ?? "");
    $old["email"] = trim($_POST["email"] ?? "");
    $old["phone"] = trim($_POST["phone"] ?? "");
    $old["national_id"] = trim($_POST["national_id"] ?? "");
    $old["driver_license_no"] = trim($_POST["driver_license_no"] ?? "");
    $password = $_POST["password"] ?? "";

    if (
        $old["full_name"] === "" ||
        $old["email"] === "" ||
        $old["phone"] === "" ||
        $old["national_id"] === "" ||
        $old["driver_license_no"] === "" ||
        $password === ""
    ) {
        $error_msg = "Please fill in all required fields.";
    } elseif (!filter_var($old["email"], FILTER_VALIDATE_EMAIL)) {
        $error_msg = "Please enter a valid email address.";
    } elseif (strlen($password) < 6) {
        $error_msg = "Password must be at least 6 characters long.";
    } else {
        $password_hash = password_hash($password, PASSWORD_DEFAULT);
        $role = "customer";

        $stmt = $conn->prepare("
            INSERT INTO customers (full_name, email, phone, national_id, driver_license_no, password_hash, role)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->bind_param(
            "sssssss",
            $old["full_name"],
            $old["email"],
            $old["phone"],
            $old["national_id"],
            $old["driver_license_no"],
            $password_hash,
            $role
        );

        if ($stmt->execute()) {
            $stmt->close();
            set_flash("success", "Account created successfully. Please sign in.");
            redirect_to("login.php");
        } else {
            $error_msg = "Could not create account. Email, national ID, or driver license may already be registered.";
            $stmt->close();
        }
    }
}

$favicon = "data:image/svg+xml," . rawurlencode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 32 32"><rect width="32" height="32" rx="8" fill="#0f2547"/><path d="M7 20l2.2-6.2A2 2 0 0 1 11.1 12h9.8a2 2 0 0 1 1.9 1.8L25 20v3a1 1 0 0 1-1 1h-1a1 1 0 0 1-1-1v-1H10v1a1 1 0 0 1-1 1H8a1 1 0 0 1-1-1v-3z" fill="#0d9488"/></svg>');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Account — DriveDesk Car Rental</title>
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

        <h1>Create customer account</h1>
        <p class="auth-subtitle">Register once to search and book cars across all offices</p>

        <?php if ($error_msg !== ""): ?>
            <div class="alert alert-error" role="alert">
                <span class="alert-text"><?= htmlspecialchars($error_msg) ?></span>
            </div>
        <?php endif; ?>

        <form method="POST" action="register.php" class="form-stack">
            <?= csrf_field() ?>
            <div class="field">
                <label for="reg_name">Full name</label>
                <input id="reg_name" type="text" name="full_name" value="<?= htmlspecialchars($old["full_name"]) ?>" required>
            </div>
            <div class="field">
                <label for="reg_email">Email address</label>
                <input id="reg_email" type="email" name="email" value="<?= htmlspecialchars($old["email"]) ?>" autocomplete="email" required>
            </div>
            <div class="field">
                <label for="reg_phone">Phone number</label>
                <input id="reg_phone" type="text" name="phone" value="<?= htmlspecialchars($old["phone"]) ?>" required>
            </div>
            <div class="field">
                <label for="reg_nid">National ID / Passport</label>
                <input id="reg_nid" type="text" name="national_id" value="<?= htmlspecialchars($old["national_id"]) ?>" required>
            </div>
            <div class="field">
                <label for="reg_lic">Driver license number</label>
                <input id="reg_lic" type="text" name="driver_license_no" value="<?= htmlspecialchars($old["driver_license_no"]) ?>" required>
            </div>
            <div class="field">
                <label for="reg_password">Password (min 6 characters)</label>
                <div class="password-wrap">
                    <input id="reg_password" type="password" name="password" minlength="6" autocomplete="new-password" required>
                    <button type="button" class="pw-toggle" onclick="togglePw('reg_password', this)">Show</button>
                </div>
            </div>
            <button type="submit" class="btn btn-primary btn-block">Create Account</button>
        </form>

        <div class="auth-footer">
            Already have an account? <a href="login.php">Sign in</a>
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