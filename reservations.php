<?php
require_once "../config/db.php";

require_once "../config/auth.php";
require_admin();

$success_msg = "";
$error_msg = "";

// 1. إنشاء حجز جديد
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["create_reservation"])) {
    $customer_id = (int)($_POST["customer_id"] ?? 0);
    $car_id = (int)($_POST["car_id"] ?? 0);
    $pickup_office_id = (int)($_POST["pickup_office_id"] ?? 0);
    $return_office_id = (int)($_POST["return_office_id"] ?? 0);
    $start_date = $_POST["start_date"] ?? "";
    $end_date = $_POST["end_date"] ?? "";
    $initial_payment = (float)($_POST["initial_payment"] ?? 0);
    $payment_method = $_POST["payment_method"] ?? "Card";

    if ($customer_id <= 0 || $car_id <= 0 || $pickup_office_id <= 0 || $return_office_id <= 0 || $start_date === "" || $end_date === "") {
        $error_msg = "Please complete all reservation fields.";
    } elseif ($end_date < $start_date) {
        $error_msg = "End date cannot be earlier than start date.";
    } else {
        // حساب عدد الأيام والسعر الإجمالي من جدول cars
        $car_stmt = $conn->prepare("SELECT daily_rate, car_status FROM cars WHERE car_id = ?");
        $car_stmt->bind_param("i", $car_id);
        $car_stmt->execute();
        $car_data = $car_stmt->get_result()->fetch_assoc();
        $car_stmt->close();

        if (!$car_data) {
            $error_msg = "Selected car was not found.";
        } elseif ($car_data["car_status"] !== "Available") {
            $error_msg = "Selected car is currently not available.";
        } else {
            // التحقق من عدم وجود تعارض في المواعيد مع حجز نشط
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
                $error_msg = "This car already has an active reservation overlapping the selected dates.";
            } else {
                $days = (strtotime($end_date) - strtotime($start_date)) / 86400;
                $days = max(1, (int)$days + 1);
                $total_amount = $days * (float)$car_data["daily_rate"];

                $conn->begin_transaction();
                try {
                    $ins_stmt = $conn->prepare("
                        INSERT INTO reservations
                            (customer_id, car_id, pickup_office_id, return_office_id, start_date, end_date, reservation_status, total_amount)
                        VALUES (?, ?, ?, ?, ?, ?, 'Reserved', ?)
                    ");
                    $ins_stmt->bind_param("iiiissd", $customer_id, $car_id, $pickup_office_id, $return_office_id, $start_date, $end_date, $total_amount);
                    $ins_stmt->execute();
                    $new_res_id = $conn->insert_id;
                    $ins_stmt->close();

                    if ($initial_payment > 0) {
                        $pay_date = date("Y-m-d");
                        $pay_stmt = $conn->prepare("
                            INSERT INTO payments (reservation_id, amount, payment_date, payment_method, payment_status)
                            VALUES (?, ?, ?, ?, 'Paid')
                        ");
                        $pay_stmt->bind_param("idss", $new_res_id, $initial_payment, $pay_date, $payment_method);
                        $pay_stmt->execute();
                        $pay_stmt->close();
                    }

                    $conn->commit();
                    $success_msg = "Reservation #" . $new_res_id . " created successfully (Total: " . number_format($total_amount, 2) . ").";
                } catch (Exception $e) {
                    $conn->rollback();
                    $error_msg = "Failed to create reservation.";
                }
            }
        }
    }
}

// 2. تحديث حالة الحجز (Pick Up / Return / Cancel)
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["update_reservation_action"])) {
    $res_id = (int)($_POST["reservation_id"] ?? 0);
    $action = $_POST["action_type"] ?? "";

    $q = $conn->prepare("SELECT car_id, reservation_status FROM reservations WHERE reservation_id = ?");
    $q->bind_param("i", $res_id);
    $q->execute();
    $res_row = $q->get_result()->fetch_assoc();
    $q->close();

    if ($res_row) {
        $target_car_id = (int)$res_row["car_id"];
        $now = date("Y-m-d H:i:s");

        if ($action === "pickup") {
            $u1 = $conn->prepare("UPDATE reservations SET reservation_status = 'Picked Up', actual_pickup_at = ? WHERE reservation_id = ?");
            $u1->bind_param("si", $now, $res_id);
            $u1->execute();
            $u1->close();

            $u2 = $conn->prepare("UPDATE cars SET car_status = 'Rented' WHERE car_id = ?");
            $u2->bind_param("i", $target_car_id);
            $u2->execute();
            $u2->close();

            $success_msg = "Car picked up and status set to Rented.";
        } elseif ($action === "return") {
            $u1 = $conn->prepare("UPDATE reservations SET reservation_status = 'Returned', actual_return_at = ? WHERE reservation_id = ?");
            $u1->bind_param("si", $now, $res_id);
            $u1->execute();
            $u1->close();

            $u2 = $conn->prepare("UPDATE cars SET car_status = 'Available' WHERE car_id = ?");
            $u2->bind_param("i", $target_car_id);
            $u2->execute();
            $u2->close();

            $success_msg = "Car returned and status set to Available.";
        } elseif ($action === "cancel") {
            $u1 = $conn->prepare("UPDATE reservations SET reservation_status = 'Cancelled' WHERE reservation_id = ?");
            $u1->bind_param("i", $res_id);
            $u1->execute();
            $u1->close();

            $u2 = $conn->prepare("UPDATE cars SET car_status = 'Available' WHERE car_id = ? AND car_status = 'Rented'");
            $u2->bind_param("i", $target_car_id);
            $u2->execute();
            $u2->close();

            $success_msg = "Reservation cancelled.";
        }
    }
}

// 3. تسجيل دفعة مالية جديدة لحجز قائم
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["add_payment"])) {
    $res_id = (int)($_POST["reservation_id"] ?? 0);
    $amount = (float)($_POST["amount"] ?? 0);
    $payment_date = $_POST["payment_date"] ?? date("Y-m-d");
    $payment_method = $_POST["payment_method"] ?? "Card";

    if ($res_id > 0 && $amount > 0) {
        $p_stmt = $conn->prepare("INSERT INTO payments (reservation_id, amount, payment_date, payment_method, payment_status) VALUES (?, ?, ?, ?, 'Paid')");
        $p_stmt->bind_param("idss", $res_id, $amount, $payment_date, $payment_method);
        if ($p_stmt->execute()) {
            $success_msg = "Payment recorded successfully.";
        } else {
            $error_msg = "Could not record payment.";
        }
        $p_stmt->close();
    } else {
        $error_msg = "Please enter a valid reservation and payment amount.";
    }
}

// قوائم الاختيار
$customers = $conn->query("SELECT customer_id, full_name, phone FROM customers ORDER BY full_name ASC")->fetch_all(MYSQLI_ASSOC);
$available_cars = $conn->query("SELECT car_id, brand, model, plate_id, daily_rate FROM cars WHERE car_status = 'Available' ORDER BY brand ASC")->fetch_all(MYSQLI_ASSOC);
$offices = $conn->query("SELECT office_id, office_name, city FROM offices ORDER BY office_name ASC")->fetch_all(MYSQLI_ASSOC);
$all_reservations_list = $conn->query("SELECT reservation_id FROM reservations ORDER BY reservation_id DESC")->fetch_all(MYSQLI_ASSOC);

// عرض الحجوزات مع إجمالي المدفوعات لكل حجز
$reservations_sql = "
    SELECT
        r.reservation_id,
        r.start_date,
        r.end_date,
        r.actual_pickup_at,
        r.actual_return_at,
        r.reservation_status,
        r.total_amount,
        c.full_name AS customer_name,
        car.brand,
        car.model,
        car.plate_id,
        po.office_name AS pickup_office,
        ro.office_name AS return_office,
        COALESCE(SUM(CASE WHEN p.payment_status = 'Paid' THEN p.amount ELSE 0 END), 0) AS paid_amount
    FROM reservations r
    JOIN customers c ON r.customer_id = c.customer_id
    JOIN cars car ON r.car_id = car.car_id
    JOIN offices po ON r.pickup_office_id = po.office_id
    JOIN offices ro ON r.return_office_id = ro.office_id
    LEFT JOIN payments p ON r.reservation_id = p.reservation_id
    GROUP BY r.reservation_id
    ORDER BY r.reservation_id DESC
";
$reservations_result = $conn->query($reservations_sql);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reservations & Payments - Car Rental System</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
<div class="container">
    <h1>Reservations, Pick Up, Return & Payments</h1>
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

    <h2>Create New Reservation</h2>
    <form method="POST" action="reservations.php">
        <select name="customer_id" required>
            <option value="">Select Customer</option>
            <?php foreach ($customers as $cust): ?>
                <option value="<?= (int)$cust["customer_id"] ?>">
                    <?= htmlspecialchars($cust["full_name"] . " (" . $cust["phone"] . ")") ?>
                </option>
            <?php endforeach; ?>
        </select>

        <select name="car_id" required>
            <option value="">Select Available Car</option>
            <?php foreach ($available_cars as $ac): ?>
                <option value="<?= (int)$ac["car_id"] ?>">
                    <?= htmlspecialchars($ac["brand"] . " " . $ac["model"] . " [" . $ac["plate_id"] . "] - " . $ac["daily_rate"] . "/day") ?>
                </option>
            <?php endforeach; ?>
        </select>

        <select name="pickup_office_id" required>
            <option value="">Pickup Office</option>
            <?php foreach ($offices as $off): ?>
                <option value="<?= (int)$off["office_id"] ?>"><?= htmlspecialchars($off["office_name"]) ?></option>
            <?php endforeach; ?>
        </select>

        <select name="return_office_id" required>
            <option value="">Return Office</option>
            <?php foreach ($offices as $off): ?>
                <option value="<?= (int)$off["office_id"] ?>"><?= htmlspecialchars($off["office_name"]) ?></option>
            <?php endforeach; ?>
        </select>

        <input type="date" name="start_date" required>
        <input type="date" name="end_date" required>
        <input type="number" step="0.01" name="initial_payment" placeholder="Initial Payment (optional)" min="0">
        <select name="payment_method">
            <option value="Card">Card</option>
            <option value="Cash">Cash</option>
            <option value="Bank Transfer">Bank Transfer</option>
            <option value="Online">Online</option>
        </select>

        <button type="submit" name="create_reservation">Create Reservation</button>
    </form>

    <h2>Record Payment for Existing Reservation</h2>
    <form method="POST" action="reservations.php">
        <select name="reservation_id" required>
            <option value="">Select Reservation ID</option>
            <?php foreach ($all_reservations_list as $r_item): ?>
                <option value="<?= (int)$r_item["reservation_id"] ?>">Reservation #<?= (int)$r_item["reservation_id"] ?></option>
            <?php endforeach; ?>
        </select>
        <input type="number" step="0.01" name="amount" placeholder="Payment Amount" min="0.01" required>
        <input type="date" name="payment_date" value="<?= date("Y-m-d") ?>" required>
        <select name="payment_method">
            <option value="Card">Card</option>
            <option value="Cash">Cash</option>
            <option value="Bank Transfer">Bank Transfer</option>
            <option value="Online">Online</option>
        </select>
        <button type="submit" name="add_payment">Add Payment</button>
    </form>

    <h2>Reservations List</h2>
    <table>
        <thead>
            <tr>
                <th>ID</th>
                <th>Customer</th>
                <th>Car & Plate</th>
                <th>Pickup → Return</th>
                <th>Period</th>
                <th>Status</th>
                <th>Total / Paid</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php while ($res = $reservations_result->fetch_assoc()): ?>
                <tr>
                    <td>#<?= (int)$res["reservation_id"] ?></td>
                    <td><?= htmlspecialchars($res["customer_name"]) ?></td>
                    <td><?= htmlspecialchars($res["brand"] . " " . $res["model"] . " (" . $res["plate_id"] . ")") ?></td>
                    <td><?= htmlspecialchars($res["pickup_office"] . " → " . $res["return_office"]) ?></td>
                    <td><?= htmlspecialchars($res["start_date"] . " to " . $res["end_date"]) ?></td>
                    <td><?= htmlspecialchars($res["reservation_status"]) ?></td>
                    <td>
                        <?= number_format((float)$res["total_amount"], 2) ?> /
                        <strong><?= number_format((float)$res["paid_amount"], 2) ?></strong>
                    </td>
                    <td>
                        <form method="POST" action="reservations.php" style="display:flex; gap:4px; padding:0; margin:0; border:none; background:none;">
                            <input type="hidden" name="reservation_id" value="<?= (int)$res["reservation_id"] ?>">
                            <?php if ($res["reservation_status"] === "Reserved"): ?>
                                <button type="submit" name="update_reservation_action" value="1" onclick="this.form.action_type.value='pickup'">Pick Up</button>
                                <button type="submit" name="update_reservation_action" value="1" onclick="this.form.action_type.value='cancel'">Cancel</button>
                            <?php elseif ($res["reservation_status"] === "Picked Up"): ?>
                                <button type="submit" name="update_reservation_action" value="1" onclick="this.form.action_type.value='return'">Return</button>
                            <?php else: ?>
                                <span>—</span>
                            <?php endif; ?>
                            <input type="hidden" name="action_type" value="">
                        </form>
                    </td>
                </tr>
            <?php endwhile; ?>
        </tbody>
    </table>
</div>
</body>
</html>