<?php
session_start();
require_once "../config/db.php";

$error_msg = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $email = trim($_POST["email"] ?? "");
    $password = $_POST["password"] ?? "";

    $stmt = $conn->prepare("SELECT customer_id, full_name, password_hash, role FROM customers WHERE email = ?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($user && ($user["password_hash"] === "" || password_verify($password, $user["password_hash"]))) {
        $_SESSION["user_id"] = (int)$user["customer_id"];
        $_SESSION["full_name"] = $user["full_name"];
        $_SESSION["role"] = $user["role"];

        if ($user["role"] === "admin") {
            header("Location: index.php");
        } else {
            header("Location: customer_dashboard.php");
        }
        exit;
    } else {
        $error_msg = "Invalid email or password.";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Car Rental System</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body class="auth-page">
<div class="auth-card">
    <h1>Car Rental System</h1>
    <p class="subtitle">Sign in to continue</p>

    <?php if ($error_msg !== ""): ?>
        <div class="msg-error"><?= htmlspecialchars($error_msg) ?></div>
    <?php endif; ?>

    <form method="POST" action="login.php" class="stack-form">
        <input type="email" name="email" placeholder="Email Address" required>
        <input type="password" name="password" placeholder="Password" required>
        <button type="submit">Login</button>
    </form>

    <p class="auth-footer">Don't have an account? <a href="register.php">Create Customer Account</a></p>
</div>
</body>
</html>