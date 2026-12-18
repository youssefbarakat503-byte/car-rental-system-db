<?php
require_once "../config/db.php";

require_once "../config/auth.php";
require_admin();

$success_msg = "";
$error_msg = "";

// 1. إضافة سيارة جديدة
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["add_car"])) {
    $office_id = (int)($_POST["office_id"] ?? 0);
    $brand = trim($_POST["brand"] ?? "");
    $model = trim($_POST["model"] ?? "");
    $manufacture_year = (int)($_POST["manufacture_year"] ?? 0);
    $plate_id = trim($_POST["plate_id"] ?? "");
    $color = trim($_POST["color"] ?? "");
    $transmission = $_POST["transmission"] ?? "Automatic";
    $seats = (int)($_POST["seats"] ?? 5);
    $daily_rate = (float)($_POST["daily_rate"] ?? 0);
    $car_status = $_POST["car_status"] ?? "Available";

    if ($office_id <= 0 || $brand === "" || $model === "" || $plate_id === "" || $daily_rate <= 0) {
        $error_msg = "Please fill in all required car fields correctly.";
    } else {
        $stmt = $conn->prepare("INSERT INTO cars (office_id, brand, model, manufacture_year, plate_id, color, transmission, seats, daily_rate, car_status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("ississsids", $office_id, $brand, $model, $manufacture_year, $plate_id, $color, $transmission, $seats, $daily_rate, $car_status);

        if ($stmt->execute()) {
            $success_msg = "Car added successfully.";
        } else {
            $error_msg = "Could not add car (Plate ID may already exist).";
        }
        $stmt->close();
    }
}

// 2. تحديث حالة السيارة
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["update_status"])) {
    $car_id = (int)($_POST["car_id"] ?? 0);
    $new_status = $_POST["new_status"] ?? "Available";

    $stmt = $conn->prepare("UPDATE cars SET car_status = ? WHERE car_id = ?");
    $stmt->bind_param("si", $new_status, $car_id);

    if ($stmt->execute()) {
        $success_msg = "Car status updated successfully.";
    } else {
        $error_msg = "Failed to update car status.";
    }
    $stmt->close();
}

// جلب الفروع للـ dropdown
$offices_result = $conn->query("SELECT office_id, office_name, city FROM offices ORDER BY office_name ASC");
$offices = [];
while ($o = $offices_result->fetch_assoc()) {
    $offices[] = $o;
}

// 3. فلتر البحث عن السيارات
$search_brand = trim($_GET["brand"] ?? "");
$search_model = trim($_GET["model"] ?? "");
$search_year = trim($_GET["year"] ?? "");
$search_max_rate = trim($_GET["max_rate"] ?? "");
$search_status = trim($_GET["status"] ?? "");

$sql = "SELECT c.*, o.office_name, o.city
        FROM cars c
        JOIN offices o ON c.office_id = o.office_id
        WHERE 1=1";
$params = [];
$types = "";

if ($search_brand !== "") {
    $sql .= " AND c.brand LIKE ?";
    $params[] = "%" . $search_brand . "%";
    $types .= "s";
}
if ($search_model !== "") {
    $sql .= " AND c.model LIKE ?";
    $params[] = "%" . $search_model . "%";
    $types .= "s";
}
if ($search_year !== "") {
    $sql .= " AND c.manufacture_year = ?";
    $params[] = (int)$search_year;
    $types .= "i";
}
if ($search_max_rate !== "") {
    $sql .= " AND c.daily_rate <= ?";
    $params[] = (float)$search_max_rate;
    $types .= "d";
}
if ($search_status !== "") {
    $sql .= " AND c.car_status = ?";
    $params[] = $search_status;
    $types .= "s";
}

$sql .= " ORDER BY c.car_id DESC";
$stmt = $conn->prepare($sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$cars_result = $stmt->get_result();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cars & Search - Car Rental System</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
<div class="container">
    <h1>Cars Management & Search</h1>
    <nav>
        <a href="index.php">Dashboard</a>
        <a href="customers.php">Customers</a>
        <a href="cars.php">Cars & Search</a>
        <a href="reservations.php">Reservations & Payments</a>
        <a href="reports.php">Reports</a>
        <a href="logout.php">Logout</a>
    </nav>

    <?php if ($success_msg !== ""): ?>
        <div class="msg-success"><?= htmlspecialchars($success_msg) ?></div>
    <?php endif; ?>

    <?php if ($error_msg !== ""): ?>
        <div class="msg-error"><?= htmlspecialchars($error_msg) ?></div>
    <?php endif; ?>

    <h2>Register New Car</h2>
    <form method="POST" action="cars.php">
        <select name="office_id" required>
            <option value="">Select Office</option>
            <?php foreach ($offices as $office): ?>
                <option value="<?= (int)$office["office_id"] ?>">
                    <?= htmlspecialchars($office["office_name"] . " - " . $office["city"]) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <input type="text" name="brand" placeholder="Brand (e.g. Toyota)" required>
        <input type="text" name="model" placeholder="Model (e.g. Corolla)" required>
        <input type="number" name="manufacture_year" placeholder="Year (e.g. 2024)" min="1990" max="2030" required>
        <input type="text" name="plate_id" placeholder="Plate ID" required>
        <input type="text" name="color" placeholder="Color" required>
        <select name="transmission">
            <option value="Automatic">Automatic</option>
            <option value="Manual">Manual</option>
        </select>
        <input type="number" name="seats" placeholder="Seats" value="5" min="2" max="15" required>
        <input type="number" step="0.01" name="daily_rate" placeholder="Daily Rate" required>
        <select name="car_status">
            <option value="Available">Available</option>
            <option value="Rented">Rented</option>
            <option value="Out of Service">Out of Service</option>
        </select>
        <button type="submit" name="add_car">Add Car</button>
    </form>

    <h2>Search Cars</h2>
    <form method="GET" action="cars.php">
        <input type="text" name="brand" placeholder="Brand" value="<?= htmlspecialchars($search_brand) ?>">
        <input type="text" name="model" placeholder="Model" value="<?= htmlspecialchars($search_model) ?>">
        <input type="number" name="year" placeholder="Year" value="<?= htmlspecialchars($search_year) ?>">
        <input type="number" step="0.01" name="max_rate" placeholder="Max Daily Rate" value="<?= htmlspecialchars($search_max_rate) ?>">
        <select name="status">
            <option value="">Any Status</option>
            <option value="Available" <?= $search_status === "Available" ? "selected" : "" ?>>Available</option>
            <option value="Rented" <?= $search_status === "Rented" ? "selected" : "" ?>>Rented</option>
            <option value="Out of Service" <?= $search_status === "Out of Service" ? "selected" : "" ?>>Out of Service</option>
        </select>
        <button type="submit">Search</button>
    </form>

    <h2>Cars List</h2>
    <table>
        <thead>
            <tr>
                <th>ID</th>
                <th>Office</th>
                <th>Car</th>
                <th>Year</th>
                <th>Plate ID</th>
                <th>Color / Gear</th>
                <th>Daily Rate</th>
                <th>Status</th>
                <th>Update Status</th>
            </tr>
        </thead>
        <tbody>
            <?php while ($car = $cars_result->fetch_assoc()): ?>
                <tr>
                    <td><?= (int)$car["car_id"] ?></td>
                    <td><?= htmlspecialchars($car["office_name"]) ?></td>
                    <td><?= htmlspecialchars($car["brand"] . " " . $car["model"]) ?></td>
                    <td><?= (int)$car["manufacture_year"] ?></td>
                    <td><?= htmlspecialchars($car["plate_id"]) ?></td>
                    <td><?= htmlspecialchars($car["color"] . " / " . $car["transmission"]) ?></td>
                    <td><?= number_format((float)$car["daily_rate"], 2) ?></td>
                    <td><?= htmlspecialchars($car["car_status"]) ?></td>
                    <td>
                        <form method="POST" action="cars.php" style="display:flex; gap:6px; padding:0; margin:0; border:none; background:none;">
                            <input type="hidden" name="car_id" value="<?= (int)$car["car_id"] ?>">
                            <select name="new_status">
                                <option value="Available" <?= $car["car_status"] === "Available" ? "selected" : "" ?>>Available</option>
                                <option value="Rented" <?= $car["car_status"] === "Rented" ? "selected" : "" ?>>Rented</option>
                                <option value="Out of Service" <?= $car["car_status"] === "Out of Service" ? "selected" : "" ?>>Out of Service</option>
                            </select>
                            <button type="submit" name="update_status">Save</button>
                        </form>
                    </td>
                </tr>
            <?php endwhile; ?>
        </tbody>
    </table>
</div>
</body>
</html>