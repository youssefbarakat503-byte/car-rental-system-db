<?php
require_once "../config/db.php";

require_once "../config/auth.php";
require_admin();

$success_msg = "";
$error_msg = "";

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["add_customer"])) {
    $full_name = trim($_POST["full_name"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $phone = trim($_POST["phone"] ?? "");
    $national_id = trim($_POST["national_id"] ?? "");
    $driver_license_no = trim($_POST["driver_license_no"] ?? "");

    if ($full_name === "" || $email === "" || $phone === "" || $national_id === "" || $driver_license_no === "") {
        $error_msg = "Please fill in all customer fields.";
    } else {
        $stmt = $conn->prepare("INSERT INTO customers (full_name, email, phone, national_id, driver_license_no) VALUES (?, ?, ?, ?, ?)");
        $stmt->bind_param("sssss", $full_name, $email, $phone, $national_id, $driver_license_no);

        if ($stmt->execute()) {
            $success_msg = "Customer account created successfully.";
        } else {
            $error_msg = "Could not add customer (email, national ID, or license may already exist).";
        }
        $stmt->close();
    }
}

$customers_result = $conn->query("SELECT customer_id, full_name, email, phone, national_id, driver_license_no, created_at FROM customers ORDER BY customer_id DESC");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Customers - Car Rental System</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
<div class="container">
    <h1>Customers Management</h1>
    <nav>
        <a href="index.php">Dashboard</a>
        <a href="customers.php">Customers</a>
        <a href="cars.php">Cars & Search</a>
        <a href="reservations.php">Reservations & Payments</a>
        <a href="reports.php">Reports</a>
    </nav>

    <?php if ($success_msg !== ""): ?>
        <div class="msg-success"><?= htmlspecialchars($success_msg) ?></div>
    <?php endif; ?>

    <?php if ($error_msg !== ""): ?>
        <div class="msg-error"><?= htmlspecialchars($error_msg) ?></div>
    <?php endif; ?>

    <h2>Register New Customer</h2>
    <form method="POST" action="customers.php">
        <input type="text" name="full_name" placeholder="Full Name" required>
        <input type="email" name="email" placeholder="Email Address" required>
        <input type="text" name="phone" placeholder="Phone Number" required>
        <input type="text" name="national_id" placeholder="National ID / Passport" required>
        <input type="text" name="driver_license_no" placeholder="Driver License No." required>
        <button type="submit" name="add_customer">Create Account</button>
    </form>

    <h2>Customers List</h2>
    <table>
        <thead>
            <tr>
                <th>ID</th>
                <th>Full Name</th>
                <th>Email</th>
                <th>Phone</th>
                <th>National ID</th>
                <th>License No.</th>
                <th>Created At</th>
                <a href="logout.php">Logout</a>
            </tr>
        </thead>
        <tbody>
            <?php while ($row = $customers_result->fetch_assoc()): ?>
                <tr>
                    <td><?= (int)$row["customer_id"] ?></td>
                    <td><?= htmlspecialchars($row["full_name"]) ?></td>
                    <td><?= htmlspecialchars($row["email"]) ?></td>
                    <td><?= htmlspecialchars($row["phone"]) ?></td>
                    <td><?= htmlspecialchars($row["national_id"]) ?></td>
                    <td><?= htmlspecialchars($row["driver_license_no"]) ?></td>
                    <td><?= htmlspecialchars($row["created_at"]) ?></td>
                </tr>
            <?php endwhile; ?>
        </tbody>
    </table>
</div>
</body>
</html>