<?php
require_once "../config/db.php";
require_once "../config/auth.php";
require_login();

if (($_SESSION["role"] ?? "") === "admin") {
    header("Location: index.php");
    exit;
}

$customer_id = (int)$_SESSION["user_id"];
$customer_name = $_SESSION["full_name"] ?? "Customer";
$success_msg = "";
$error_msg = "";

// حجز سيارة من صفحة العميل
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["book_car"])) {
    $car_id = (int)($_POST["car_id"] ?? 0);
    $pickup_office_id = (int)($_POST["pickup_office_id"] ?? 0);
    $return_office_id = (int)($_POST["return_office_id"] ?? 0);
    $start_date = $_POST["start_date"] ?? "";
    $end_date = $_POST["end_date"] ?? "";

    if ($car_id <= 0 || $pickup_office_id <= 0 || $return_office_id <= 0 || $start_date === "" || $end_date === "") {
        $error_msg = "Please select a car, offices, and rental dates.";
    } elseif ($end_date < $start_date) {
        $error_msg = "End date cannot be earlier than start date.";
    } else {
        $car_stmt = $conn->prepare("SELECT daily_rate, car_status FROM cars WHERE car_id = ?");
        $car_stmt->bind_param("i", $car_id);
        $car_stmt->execute();
        $car_info = $car_stmt->get_result()->fetch_assoc();
        $car_stmt->close();

        if (!$car_info || $car_info["car_status"] !== "Available") {
            $error_msg = "Selected car is not available.";
        } else {
            $conflict_stmt = $conn->prepare("
                SELECT COUNT(*) AS cnt
                FROM reservations
                WHERE car_id = ?
                  AND reservation_status IN ('Reserved', 'Picked Up')
                  AND start_date <= ?
                  AND end_date >= ?
            ");
            $conflict_stmt->bind_param("iss", $car_id, $end_date, $start_date);
            $conflict_stmt->execute();
            $conflict_cnt = (int)$conflict_stmt->get_result()->fetch_assoc()["cnt"];
            $conflict_stmt->close();

            if ($conflict_cnt > 0) {
                $error_msg = "Car is already booked during those dates.";
            } else {
                $days = max(1, (int)((strtotime($end_date) - strtotime($start_date)) / 86400) + 1);
                $total_amount = $days * (float)$car_info["daily_rate"];

                $ins = $conn->prepare("
                    INSERT INTO reservations
                        (customer_id, car_id, pickup_office_id, return_office_id, start_date, end_date, reservation_status, total_amount)
                    VALUES (?, ?, ?, ?, ?, ?, 'Reserved', ?)
                ");
                $ins->bind_param("iiiissd", $customer_id, $car_id, $pickup_office_id, $return_office_id, $start_date, $end_date, $total_amount);

                if ($ins->execute()) {
                    $success_msg = "Reservation created successfully! Total amount: " . number_format($total_amount, 2);
                } else {
                    $error_msg = "Could not complete your reservation.";
                }
                $ins->close();
            }
        }
    }
}

$offices = $conn->query("SELECT office_id, office_name, city FROM offices ORDER BY office_name ASC")->fetch_all(MYSQLI_ASSOC);

// البحث عن السيارات المتاحة حسب المواصفات
$brand = trim($_GET["brand"] ?? "");
$model = trim($_GET["model"] ?? "");
$max_rate = trim($_GET["max_rate"] ?? "");

$sql = "SELECT c.*, o.office_name, o.city
        FROM cars c
        JOIN offices o ON c.office_id = o.office_id
        WHERE c.car_status = 'Available'";
$params = [];
$types = "";

if ($brand !== "") {
    $sql .= " AND c.brand LIKE ?";
    $params[] = "%" . $brand . "%";
    $types .= "s";
}
if ($model !== "") {
    $sql .= " AND c.model LIKE ?";
    $params[] = "%" . $model . "%";
    $types .= "s";
}
if ($max_rate !== "") {
    $sql .= " AND c.daily_rate <= ?";
    $params[] = (float)$max_rate;
    $types .= "d";
}
$sql .= " ORDER BY c.daily_rate ASC";

$stmt = $conn->prepare($sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$available_cars = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// حجوزات العميل الحالي فقط
$my_res_stmt = $conn->prepare("
    SELECT r.reservation_id, r.start_date, r.end_date, r.reservation_status, r.total_amount,
           c.brand, c.model, c.plate_id, po.office_name AS pickup_office, ro.office_name AS return_office
    FROM reservations r
    JOIN cars c ON r.car_id = c.car_id
    JOIN offices po ON r.pickup_office_id = po.office_id
    JOIN offices ro ON r.return_office_id = ro.office_id
    WHERE r.customer_id = ?
    ORDER BY r.reservation_id DESC
");
$my_res_stmt->bind_param("i", $customer_id);
$my_res_stmt->execute();
$my_reservations = $my_res_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$my_res_stmt->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Customer Portal - Car Rental System</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
<div class="container">
    <h1>Welcome, <?= htmlspecialchars($customer_name) ?></h1>
    <nav>
        <a href="customer_dashboard.php">Search & Reserve</a>
        <a href="logout.php">Logout</a>
    </nav>

    <?php if ($success_msg !== ""): ?>
        <div class="msg-success"><?= htmlspecialchars($success_msg) ?></div>
    <?php endif; ?>
    <?php if ($error_msg !== ""): ?>
        <div class="msg-error"><?= htmlspecialchars($error_msg) ?></div>
    <?php endif; ?>

    <h2>Search Available Cars</h2>
    <form method="GET" action="customer_dashboard.php">
        <input type="text" name="brand" placeholder="Brand (e.g. Hyundai)" value="<?= htmlspecialchars($brand) ?>">
        <input type="text" name="model" placeholder="Model (e.g. Tucson)" value="<?= htmlspecialchars($model) ?>">
        <input type="number" step="0.01" name="max_rate" placeholder="Max Daily Rate" value="<?= htmlspecialchars($max_rate) ?>">
        <button type="submit">Search</button>
    </form>

    <h2>Reserve a Car</h2>
    <form method="POST" action="customer_dashboard.php">
        <select name="car_id" required>
            <option value="">Select Available Car</option>
            <?php foreach ($available_cars as $ac): ?>
                <option value="<?= (int)$ac["car_id"] ?>">
                    <?= htmlspecialchars($ac["brand"] . " " . $ac["model"] . " [" . $ac["plate_id"] . "] - " . $ac["daily_rate"] . "/day (" . $ac["office_name"] . ")") ?>
                </option>
            <?php endforeach; ?>
        </select>

        <select name="pickup_office_id" required>
            <option value="">Pickup Office</option>
            <?php foreach ($offices as $off): ?>
                <option value="<?= (int)$off["office_id"] ?>"><?= htmlspecialchars($off["office_name"] . " - " . $off["city"]) ?></option>
            <?php endforeach; ?>
        </select>

        <select name="return_office_id" required>
            <option value="">Return Office</option>
            <?php foreach ($offices as $off): ?>
                <option value="<?= (int)$off["office_id"] ?>"><?= htmlspecialchars($off["office_name"] . " - " . $off["city"]) ?></option>
            <?php endforeach; ?>
        </select>

        <input type="date" name="start_date" required>
        <input type="date" name="end_date" required>
        <button type="submit" name="book_car">Reserve Now</button>
    </form>

    <h2>My Reservations</h2>
    <table>
        <thead>
            <tr>
                <th>ID</th>
                <th>Car & Plate</th>
                <th>Pickup → Return</th>
                <th>Dates</th>
                <th>Status</th>
                <th>Total</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($my_reservations as $mr): ?>
                <tr>
                    <td>#<?= (int)$mr["reservation_id"] ?></td>
                    <td><?= htmlspecialchars($mr["brand"] . " " . $mr["model"] . " (" . $mr["plate_id"] . ")") ?></td>
                    <td><?= htmlspecialchars($mr["pickup_office"] . " → " . $mr["return_office"]) ?></td>
                    <td><?= htmlspecialchars($mr["start_date"] . " to " . $mr["end_date"]) ?></td>
                    <td><?= htmlspecialchars($mr["reservation_status"]) ?></td>
                    <td><?= number_format((float)$mr["total_amount"], 2) ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
</body>
</html>