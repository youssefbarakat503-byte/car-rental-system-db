<?php
session_start();
require_once "../config/db.php";

$success_msg = "";
$error_msg = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $full_name = trim($_POST["full_name"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $phone = trim($_POST["phone"] ?? "");
    $national_id = trim($_POST["national_id"] ?? "");
    $driver_license_no = trim($_POST["driver_license_no"] ?? "");
    $password = $_POST["password"] ?? "";

    if ($full_name === "" || $email === "" || $phone === "" || $national_id === "" || $driver_license_no === "" || $password === "") {
        $error_msg = "Please fill in all required fields.";
    } else {
        $password_hash = password_hash($password, PASSWORD_DEFAULT);
        $role = "customer";

        $stmt = $conn->prepare("
            INSERT INTO customers (full_name, email, phone, national_id, driver_license_no, password_hash, role)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->bind_param("sssssss", $full_name, $email, $phone, $national_id, $driver_license_no, $password_hash, $role);

        if ($stmt->execute()) {
            $success_msg = "Account created successfully. You can now log in.";
        } else {
            $error_msg = "Could not create account. Email, national ID, or driver license may already be registered.";
        }
        $stmt->close();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Account - Car Rental System</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body class="auth-page">
<div class="auth-card">
    <h1>Create Customer Account</h1>
    <p class="subtitle">Register your details to search and reserve cars</p>

    <?php if ($success_msg !== ""): ?>
        <div class="msg-success"><?= htmlspecialchars($success_msg) ?></div>
    <?php endif; ?>

    <?php if ($error_msg !== ""): ?>
        <div class="msg-error"><?= htmlspecialchars($error_msg) ?></div>
    <?php endif; ?>

    <form method="POST" action="register.php" class="stack-form">
        <input type="text" name="full_name" placeholder="Full Name" required>
        <input type="email" name="email" placeholder="Email Address" required>
        <input type="text" name="phone" placeholder="Phone Number" required>
        <input type="text" name="national_id" placeholder="National ID / Passport" required>
        <input type="text" name="driver_license_no" placeholder="Driver License No." required>
        <input type="password" name="password" placeholder="Password" required>
        <button type="submit">Register</button>
    </form>

    <p class="auth-footer">Already have an account? <a href="login.php">Sign In</a></p>
</div>
</body>
</html>