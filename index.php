<?php
require_once "../config/db.php";

require_once "../config/auth.php";
require_admin();


$total_offices = $conn->query("SELECT COUNT(*) AS cnt FROM offices")->fetch_assoc()['cnt'];
$total_customers = $conn->query("SELECT COUNT(*) AS cnt FROM customers")->fetch_assoc()['cnt'];
$total_cars = $conn->query("SELECT COUNT(*) AS cnt FROM cars")->fetch_assoc()['cnt'];
$available_cars = $conn->query("SELECT COUNT(*) AS cnt FROM cars WHERE car_status = 'Available'")->fetch_assoc()['cnt'];
$active_reservations = $conn->query("SELECT COUNT(*) AS cnt FROM reservations WHERE reservation_status IN ('Reserved', 'Picked Up')")->fetch_assoc()['cnt'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Car Rental System - Home</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
<div class="container">
    <h1>Car Rental System</h1>
    <nav>
        <a href="index.php">Dashboard</a>
        <a href="customers.php">Customers</a>
        <a href="cars.php">Cars & Search</a>
        <a href="reservations.php">Reservations & Payments</a>
        <a href="reports.php">Reports</a>
        <a href="logout.php">Logout</a>

    </nav>

    <h2>System Overview</h2>
    <table>
        <thead>
            <tr>
                <th>Offices</th>
                <th>Registered Customers</th>
                <th>Total Cars</th>
                <th>Available Cars</th>
                <th>Active Reservations</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td><?= (int)$total_offices ?></td>
                <td><?= (int)$total_customers ?></td>
                <td><?= (int)$total_cars ?></td>
                <td><?= (int)$available_cars ?></td>
                <td><?= (int)$active_reservations ?></td>
            </tr>
        </tbody>
    </table>
</div>
</body>
</html>