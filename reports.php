<?php
require_once "../config/db.php";

require_once "../config/auth.php";
require_admin();

// قيم افتراضية للفلاتر
$period_from = $_GET["period_from"] ?? "2026-12-15";
$period_to = $_GET["period_to"] ?? "2026-12-25";
$status_day = $_GET["status_day"] ?? "2026-12-17";
$customer_id = (int)($_GET["customer_id"] ?? 1);
$pay_from = $_GET["pay_from"] ?? "2026-12-15";
$pay_to = $_GET["pay_to"] ?? "2026-12-18";

// قائمة العملاء لاختيار عميل في التقرير الثالث
$customers = $conn->query("SELECT customer_id, full_name FROM customers ORDER BY full_name ASC")->fetch_all(MYSQLI_ASSOC);

// 1. تقرير كل الحجوزات خلال فترة محددة (مع بيانات السيارة والعميل)
$stmt1 = $conn->prepare("
    SELECT
        r.reservation_id,
        r.start_date,
        r.end_date,
        r.reservation_status,
        r.total_amount,
        c.full_name AS customer_name,
        c.phone AS customer_phone,
        c.email AS customer_email,
        car.brand,
        car.model,
        car.manufacture_year,
        car.plate_id,
        car.color
    FROM reservations r
    JOIN customers c ON r.customer_id = c.customer_id
    JOIN cars car ON r.car_id = car.car_id
    WHERE r.start_date <= ?
      AND r.end_date >= ?
    ORDER BY r.start_date ASC
");
$stmt1->bind_param("ss", $period_to, $period_from);
$stmt1->execute();
$period_reservations = $stmt1->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt1->close();

// 2. تقرير حالة جميع السيارات في يوم معين
$stmt2 = $conn->prepare("
    SELECT
        car.car_id,
        car.plate_id,
        car.brand,
        car.model,
        o.office_name,
        CASE
            WHEN car.car_status = 'Out of Service' THEN 'Out of Service'
            WHEN EXISTS (
                SELECT 1
                FROM reservations r
                WHERE r.car_id = car.car_id
                  AND r.reservation_status IN ('Reserved', 'Picked Up')
                  AND ? BETWEEN r.start_date AND r.end_date
            ) THEN 'Rented / Reserved on Date'
            ELSE 'Available on Date'
        END AS day_status
    FROM cars car
    JOIN offices o ON car.office_id = o.office_id
    ORDER BY car.car_id ASC
");
$stmt2->bind_param("s", $status_day);
$stmt2->execute();
$cars_on_day = $stmt2->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt2->close();

// 3. تقرير كل حجوزات عميل معين (بيانات العميل + الموديل + رقم اللوحة)
$stmt3 = $conn->prepare("
    SELECT
        c.full_name,
        c.email,
        c.phone,
        c.driver_license_no,
        r.reservation_id,
        r.start_date,
        r.end_date,
        r.reservation_status,
        r.total_amount,
        car.model,
        car.plate_id
    FROM customers c
    JOIN reservations r ON c.customer_id = r.customer_id
    JOIN cars car ON r.car_id = car.car_id
    WHERE c.customer_id = ?
    ORDER BY r.start_date DESC
");
$stmt3->bind_param("i", $customer_id);
$stmt3->execute();
$customer_reservations = $stmt3->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt3->close();

// 4. تقرير المدفوعات اليومية خلال فترة محددة
$stmt4 = $conn->prepare("
    SELECT
        p.payment_date,
        COUNT(p.payment_id) AS payments_count,
        SUM(CASE WHEN p.payment_status = 'Paid' THEN p.amount ELSE 0 END) AS daily_total
    FROM payments p
    WHERE p.payment_date BETWEEN ? AND ?
    GROUP BY p.payment_date
    ORDER BY p.payment_date ASC
");
$stmt4->bind_param("ss", $pay_from, $pay_to);
$stmt4->execute();
$daily_payments = $stmt4->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt4->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reports - Car Rental System</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
<div class="container">
    <h1>System Reports</h1>
    <nav>
        <a href="index.php">Dashboard</a>
        <a href="customers.php">Customers</a>
        <a href="cars.php">Cars & Search</a>
        <a href="reservations.php">Reservations & Payments</a>
        <a href="reports.php">Reports</a>
        <a href="logout.php">Logout</a>
    </nav>

    <form method="GET" action="reports.php">
        <label>
            Reservations From:
            <input type="date" name="period_from" value="<?= htmlspecialchars($period_from) ?>">
        </label>
        <label>
            Reservations To:
            <input type="date" name="period_to" value="<?= htmlspecialchars($period_to) ?>">
        </label>
        <label>
            Cars Status Date:
            <input type="date" name="status_day" value="<?= htmlspecialchars($status_day) ?>">
        </label>
        <label>
            Customer:
            <select name="customer_id">
                <?php foreach ($customers as $cust): ?>
                    <option value="<?= (int)$cust["customer_id"] ?>" <?= $customer_id === (int)$cust["customer_id"] ? "selected" : "" ?>>
                        <?= htmlspecialchars($cust["full_name"]) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>
            Payments From:
            <input type="date" name="pay_from" value="<?= htmlspecialchars($pay_from) ?>">
        </label>
        <label>
            Payments To:
            <input type="date" name="pay_to" value="<?= htmlspecialchars($pay_to) ?>">
        </label>
        <button type="submit">Generate Reports</button>
    </form>

    <h2>1. Reservations During Specific Period (<?= htmlspecialchars($period_from) ?> to <?= htmlspecialchars($period_to) ?>)</h2>
    <table>
        <thead>
            <tr>
                <th>Res #</th>
                <th>Period</th>
                <th>Status</th>
                <th>Total</th>
                <th>Customer Info</th>
                <th>Car Info & Plate</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($period_reservations as $row): ?>
                <tr>
                    <td>#<?= (int)$row["reservation_id"] ?></td>
                    <td><?= htmlspecialchars($row["start_date"] . " → " . $row["end_date"]) ?></td>
                    <td><?= htmlspecialchars($row["reservation_status"]) ?></td>
                    <td><?= number_format((float)$row["total_amount"], 2) ?></td>
                    <td><?= htmlspecialchars($row["customer_name"] . " | " . $row["customer_phone"] . " | " . $row["customer_email"]) ?></td>
                    <td><?= htmlspecialchars($row["brand"] . " " . $row["model"] . " (" . $row["manufacture_year"] . ", " . $row["color"] . ") - Plate: " . $row["plate_id"]) ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <h2>2. Status of All Cars on Specific Day (<?= htmlspecialchars($status_day) ?>)</h2>
    <table>
        <thead>
            <tr>
                <th>Car ID</th>
                <th>Plate ID</th>
                <th>Brand & Model</th>
                <th>Office</th>
                <th>Status on Day</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($cars_on_day as $c_row): ?>
                <tr>
                    <td><?= (int)$c_row["car_id"] ?></td>
                    <td><?= htmlspecialchars($c_row["plate_id"]) ?></td>
                    <td><?= htmlspecialchars($c_row["brand"] . " " . $c_row["model"]) ?></td>
                    <td><?= htmlspecialchars($c_row["office_name"]) ?></td>
                    <td><?= htmlspecialchars($c_row["day_status"]) ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <h2>3. All Reservations for Specific Customer</h2>
    <table>
        <thead>
            <tr>
                <th>Customer Info</th>
                <th>Res #</th>
                <th>Period</th>
                <th>Car Model</th>
                <th>Plate ID</th>
                <th>Status</th>
                <th>Total</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($customer_reservations as $cr): ?>
                <tr>
                    <td><?= htmlspecialchars($cr["full_name"] . " | " . $cr["phone"] . " | " . $cr["email"] . " | Lic: " . $cr["driver_license_no"]) ?></td>
                    <td>#<?= (int)$cr["reservation_id"] ?></td>
                    <td><?= htmlspecialchars($cr["start_date"] . " → " . $cr["end_date"]) ?></td>
                    <td><?= htmlspecialchars($cr["model"]) ?></td>
                    <td><?= htmlspecialchars($cr["plate_id"]) ?></td>
                    <td><?= htmlspecialchars($cr["reservation_status"]) ?></td>
                    <td><?= number_format((float)$cr["total_amount"], 2) ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <h2>4. Daily Payments During Specific Period (<?= htmlspecialchars($pay_from) ?> to <?= htmlspecialchars($pay_to) ?>)</h2>
    <table>
        <thead>
            <tr>
                <th>Payment Date</th>
                <th>Transactions Count</th>
                <th>Daily Total Paid</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($daily_payments as $dp): ?>
                <tr>
                    <td><?= htmlspecialchars($dp["payment_date"]) ?></td>
                    <td><?= (int)$dp["payments_count"] ?></td>
                    <td><?= number_format((float)$dp["daily_total"], 2) ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
</body>
</html>