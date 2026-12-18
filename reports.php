<?php
require_once "../config/db.php";
require_once "../config/auth.php";
require_once "../config/layout.php";
require_admin();

$customers = $conn->query("SELECT customer_id, full_name FROM customers WHERE role = 'customer' ORDER BY full_name ASC")->fetch_all(MYSQLI_ASSOC);
$default_customer_id = !empty($customers) ? (int)$customers[0]["customer_id"] : 0;

$period_from = $_GET["period_from"] ?? "2026-12-15";
$period_to = $_GET["period_to"] ?? "2026-12-25";
$status_day = $_GET["status_day"] ?? "2026-12-17";
$customer_id = isset($_GET["customer_id"]) ? (int)$_GET["customer_id"] : $default_customer_id;
$pay_from = $_GET["pay_from"] ?? "2026-12-15";
$pay_to = $_GET["pay_to"] ?? "2026-12-18";

// 1. All reservations within a specified period (exact SQL logic preserved)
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

// 2. Status of all cars on a specific day (exact SQL logic preserved)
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

// 3. All reservations for a specific customer (exact SQL logic preserved)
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

// 4. Daily payments within a specified period (exact SQL logic preserved)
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

render_header("Reports", "reports");
?>
<div class="page-header">
    <div>
        <h1>System Reports</h1>
        <p>All four required database reports with date and customer filters.</p>
    </div>
    <div class="form-actions no-print">
        <button type="button" class="btn btn-secondary" onclick="window.print();">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
            <span>Print Reports</span>
        </button>
    </div>
</div>

<section class="card no-print">
    <div class="card-header">
        <div>
            <h2>Report Filters</h2>
            <p>Adjust any date range or customer below and click Generate Reports.</p>
        </div>
    </div>
    <form method="GET" action="reports.php" class="form-grid">
        <div class="field">
            <label for="period_from">Reservations from</label>
            <input id="period_from" type="date" name="period_from" value="<?= htmlspecialchars($period_from) ?>">
        </div>
        <div class="field">
            <label for="period_to">Reservations to</label>
            <input id="period_to" type="date" name="period_to" value="<?= htmlspecialchars($period_to) ?>">
        </div>
        <div class="field">
            <label for="status_day">Cars status day</label>
            <input id="status_day" type="date" name="status_day" value="<?= htmlspecialchars($status_day) ?>">
        </div>
        <div class="field">
            <label for="customer_id">Customer</label>
            <select id="customer_id" name="customer_id">
                <?php foreach ($customers as $cust): ?>
                    <option value="<?= (int)$cust["customer_id"] ?>" <?= $customer_id === (int)$cust["customer_id"] ? "selected" : "" ?>>
                        <?= htmlspecialchars($cust["full_name"]) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="field">
            <label for="pay_from">Payments from</label>
            <input id="pay_from" type="date" name="pay_from" value="<?= htmlspecialchars($pay_from) ?>">
        </div>
        <div class="field">
            <label for="pay_to">Payments to</label>
            <input id="pay_to" type="date" name="pay_to" value="<?= htmlspecialchars($pay_to) ?>">
        </div>
        <div class="form-actions">
            <button type="submit" class="btn btn-primary">Generate Reports</button>
            <a href="reports.php" class="btn btn-secondary">Reset</a>
        </div>
    </form>
</section>

<section class="card">
    <div class="card-header">
        <div>
            <h2>1. Reservations Within Period</h2>
            <p>All reservations overlapping <?= htmlspecialchars($period_from) ?> to <?= htmlspecialchars($period_to) ?>, with customer and car details.</p>
        </div>
    </div>
    <?php if (empty($period_reservations)): ?>
        <div class="empty-state">No reservations found for this date period.</div>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Res #</th>
                        <th>Period</th>
                        <th>Status</th>
                        <th>Total</th>
                        <th>Customer Info</th>
                        <th>Car Info &amp; Plate</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($period_reservations as $row): ?>
                        <tr>
                            <td class="cell-primary">#<?= (int)$row["reservation_id"] ?></td>
                            <td><?= htmlspecialchars($row["start_date"] . " to " . $row["end_date"]) ?></td>
                            <td><span class="badge <?= status_badge_class($row["reservation_status"]) ?>"><?= htmlspecialchars($row["reservation_status"]) ?></span></td>
                            <td class="cell-primary"><?= number_format((float)$row["total_amount"], 2) ?> EGP</td>
                            <td>
                                <div class="cell-primary"><?= htmlspecialchars($row["customer_name"]) ?></div>
                                <div class="cell-sub"><?= htmlspecialchars($row["customer_phone"] . " · " . $row["customer_email"]) ?></div>
                            </td>
                            <td>
                                <div><?= htmlspecialchars($row["brand"] . " " . $row["model"] . " (" . (int)$row["manufacture_year"] . ", " . $row["color"] . ")") ?></div>
                                <span class="plate-pill" dir="auto"><?= htmlspecialchars($row["plate_id"]) ?></span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<section class="card">
    <div class="card-header">
        <div>
            <h2>2. Status of All Cars on Specific Day</h2>
            <p>Operational availability of every vehicle on <?= htmlspecialchars($status_day) ?>.</p>
        </div>
    </div>
    <?php if (empty($cars_on_day)): ?>
        <div class="empty-state">No cars registered in the fleet.</div>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Car ID</th>
                        <th>Plate ID</th>
                        <th>Brand &amp; Model</th>
                        <th>Office</th>
                        <th>Status on Day</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($cars_on_day as $c_row): ?>
                        <?php
                        $day_badge = "badge-success";
                        if ($c_row["day_status"] === "Out of Service") {
                            $day_badge = "badge-danger";
                        } elseif ($c_row["day_status"] === "Rented / Reserved on Date") {
                            $day_badge = "badge-warning";
                        }
                        ?>
                        <tr>
                            <td><?= (int)$c_row["car_id"] ?></td>
                            <td><span class="plate-pill" dir="auto"><?= htmlspecialchars($c_row["plate_id"]) ?></span></td>
                            <td class="cell-primary"><?= htmlspecialchars($c_row["brand"] . " " . $c_row["model"]) ?></td>
                            <td><?= htmlspecialchars($c_row["office_name"]) ?></td>
                            <td><span class="badge <?= $day_badge ?>"><?= htmlspecialchars($c_row["day_status"]) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<section class="card">
    <div class="card-header">
        <div>
            <h2>3. All Reservations for Specific Customer</h2>
            <p>Customer profile, booking history, car model, and plate ID.</p>
        </div>
    </div>
    <?php if (empty($customer_reservations)): ?>
        <div class="empty-state">This customer has no reservations yet.</div>
    <?php else: ?>
        <div class="table-wrap">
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
                            <td>
                                <div class="cell-primary"><?= htmlspecialchars($cr["full_name"]) ?></div>
                                <div class="cell-sub"><?= htmlspecialchars($cr["phone"] . " · " . $cr["email"] . " · Lic: " . $cr["driver_license_no"]) ?></div>
                            </td>
                            <td class="cell-primary">#<?= (int)$cr["reservation_id"] ?></td>
                            <td><?= htmlspecialchars($cr["start_date"] . " to " . $cr["end_date"]) ?></td>
                            <td><?= htmlspecialchars($cr["model"]) ?></td>
                            <td><span class="plate-pill" dir="auto"><?= htmlspecialchars($cr["plate_id"]) ?></span></td>
                            <td><span class="badge <?= status_badge_class($cr["reservation_status"]) ?>"><?= htmlspecialchars($cr["reservation_status"]) ?></span></td>
                            <td class="cell-primary"><?= number_format((float)$cr["total_amount"], 2) ?> EGP</td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<section class="card">
    <div class="card-header">
        <div>
            <h2>4. Daily Payments Within Period</h2>
            <p>Daily count and total paid revenue from <?= htmlspecialchars($pay_from) ?> to <?= htmlspecialchars($pay_to) ?>.</p>
        </div>
    </div>
    <?php if (empty($daily_payments)): ?>
        <div class="empty-state">No payments recorded during this period.</div>
    <?php else: ?>
        <div class="table-wrap">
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
                            <td class="cell-primary"><?= htmlspecialchars($dp["payment_date"]) ?></td>
                            <td><?= number_format((int)$dp["payments_count"]) ?></td>
                            <td class="cell-primary"><?= number_format((float)$dp["daily_total"], 2) ?> EGP</td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php render_footer(); ?>