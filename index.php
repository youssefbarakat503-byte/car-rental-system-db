<?php
require_once "../config/db.php";
require_once "../config/auth.php";
require_once "../config/layout.php";
require_admin();

$total_offices = (int)$conn->query("SELECT COUNT(*) AS cnt FROM offices")->fetch_assoc()["cnt"];
$total_customers = (int)$conn->query("SELECT COUNT(*) AS cnt FROM customers WHERE role = 'customer'")->fetch_assoc()["cnt"];
$total_cars = (int)$conn->query("SELECT COUNT(*) AS cnt FROM cars")->fetch_assoc()["cnt"];
$available_cars = (int)$conn->query("SELECT COUNT(*) AS cnt FROM cars WHERE car_status = 'Available'")->fetch_assoc()["cnt"];
$active_reservations = (int)$conn->query("SELECT COUNT(*) AS cnt FROM reservations WHERE reservation_status IN ('Reserved', 'Picked Up')")->fetch_assoc()["cnt"];

$today = date("Y-m-d");
$pay_stmt = $conn->prepare("
    SELECT COUNT(payment_id) AS tx_count,
           COALESCE(SUM(CASE WHEN payment_status = 'Paid' THEN amount ELSE 0 END), 0) AS total_today
    FROM payments
    WHERE payment_date = ?
");
$pay_stmt->bind_param("s", $today);
$pay_stmt->execute();
$today_payments = $pay_stmt->get_result()->fetch_assoc();
$pay_stmt->close();

$latest_reservations = $conn->query("
    SELECT r.reservation_id, r.start_date, r.end_date, r.reservation_status, r.total_amount,
           c.full_name AS customer_name, car.brand, car.model, car.plate_id
    FROM reservations r
    JOIN customers c ON r.customer_id = c.customer_id
    JOIN cars car ON r.car_id = car.car_id
    ORDER BY r.reservation_id DESC
    LIMIT 5
")->fetch_all(MYSQLI_ASSOC);

render_header("Dashboard", "dashboard");
?>
<div class="page-header">
    <div>
        <h1>Dashboard</h1>
        <p>Live overview of offices, fleet availability, active bookings, and today's revenue.</p>
    </div>
    <div class="form-actions">
        <a href="reservations.php" class="btn btn-primary">New Reservation</a>
        <a href="reports.php" class="btn btn-secondary">View Reports</a>
    </div>
</div>

<div class="kpi-grid">
    <div class="kpi-card">
        <div class="kpi-icon navy" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 21h18"/><path d="M5 21V7l8-4v18"/><path d="M19 21V11l-6-4"/></svg>
        </div>
        <div>
            <div class="kpi-label">Offices</div>
            <div class="kpi-value"><?= number_format($total_offices) ?></div>
        </div>
    </div>

    <div class="kpi-card">
        <div class="kpi-icon navy" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/></svg>
        </div>
        <div>
            <div class="kpi-label">Registered Customers</div>
            <div class="kpi-value"><?= number_format($total_customers) ?></div>
        </div>
    </div>

    <div class="kpi-card">
        <div class="kpi-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 17h2c.6 0 1-.4 1-1v-3c0-.9-.7-1.7-1.5-1.9C18.7 10.6 16 10 16 10s-1.3-1.4-2.2-2.3c-.5-.4-1.1-.7-1.8-.7H5c-.6 0-1.1.4-1.4.9l-1.4 2.9A3.7 3.7 0 0 0 2 12v4c0 .6.4 1 1 1h2"/><circle cx="7" cy="17" r="2"/><path d="M9 17h6"/><circle cx="17" cy="17" r="2"/></svg>
        </div>
        <div>
            <div class="kpi-label">Total Cars</div>
            <div class="kpi-value"><?= number_format($total_cars) ?></div>
        </div>
    </div>

    <div class="kpi-card">
        <div class="kpi-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
        </div>
        <div>
            <div class="kpi-label">Available Cars</div>
            <div class="kpi-value"><?= number_format($available_cars) ?></div>
        </div>
    </div>

    <div class="kpi-card">
        <div class="kpi-icon navy" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
        </div>
        <div>
            <div class="kpi-label">Active Reservations</div>
            <div class="kpi-value"><?= number_format($active_reservations) ?></div>
        </div>
    </div>
</div>

<div class="grid-2">
    <section class="card">
        <div class="card-header">
            <div>
                <h2>Today's Payments Total</h2>
                <p>Date: <?= htmlspecialchars($today) ?></p>
            </div>
        </div>
        <div class="highlight-amount"><?= number_format((float)$today_payments["total_today"], 2) ?> EGP</div>
        <p class="cell-sub"><?= (int)$today_payments["tx_count"] ?> payment transaction(s) recorded today.</p>
    </section>

    <section class="card">
        <div class="card-header">
            <div>
                <h2>Latest Reservations</h2>
                <p>Most recent 5 bookings across all offices.</p>
            </div>
            <a href="reservations.php" class="btn btn-secondary btn-sm">See all</a>
        </div>
        <?php if (empty($latest_reservations)): ?>
            <div class="empty-state">No reservations found yet.</div>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Customer</th>
                            <th>Car</th>
                            <th>Dates</th>
                            <th>Status</th>
                            <th>Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($latest_reservations as $row): ?>
                            <tr>
                                <td>#<?= (int)$row["reservation_id"] ?></td>
                                <td class="cell-primary"><?= htmlspecialchars($row["customer_name"]) ?></td>
                                <td>
                                    <?= htmlspecialchars($row["brand"] . " " . $row["model"]) ?>
                                    <div><span class="plate-pill" dir="auto"><?= htmlspecialchars($row["plate_id"]) ?></span></div>
                                </td>
                                <td><?= htmlspecialchars($row["start_date"] . " to " . $row["end_date"]) ?></td>
                                <td><span class="badge <?= status_badge_class($row["reservation_status"]) ?>"><?= htmlspecialchars($row["reservation_status"]) ?></span></td>
                                <td><?= number_format((float)$row["total_amount"], 2) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</div>
<?php render_footer(); ?>