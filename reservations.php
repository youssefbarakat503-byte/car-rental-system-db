<?php
require_once "../config/db.php";
require_once "../config/auth.php";
require_once "../config/layout.php";
require_admin();

$today = date("Y-m-d");

// 1. Create reservation
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["create_reservation"])) {
    verify_csrf();

    $customer_id = (int)($_POST["customer_id"] ?? 0);
    $car_id = (int)($_POST["car_id"] ?? 0);
    $pickup_office_id = (int)($_POST["pickup_office_id"] ?? 0);
    $return_office_id = (int)($_POST["return_office_id"] ?? 0);
    $start_date = trim($_POST["start_date"] ?? "");
    $end_date = trim($_POST["end_date"] ?? "");
    $initial_payment = (float)($_POST["initial_payment"] ?? 0);
    $payment_method = $_POST["payment_method"] ?? "Card";
    $allowed_methods = ["Cash", "Card", "Bank Transfer", "Online"];

    if ($customer_id <= 0 || $car_id <= 0 || $pickup_office_id <= 0 || $return_office_id <= 0 || $start_date === "" || $end_date === "") {
        set_flash("error", "Please complete all required reservation fields.");
    } elseif ($start_date < $today) {
        set_flash("error", "Start date cannot be in the past.");
    } elseif ($end_date < $start_date) {
        set_flash("error", "End date cannot be earlier than start date.");
    } elseif (!in_array($payment_method, $allowed_methods, true)) {
        set_flash("error", "Invalid payment method.");
    } elseif ($initial_payment < 0) {
        set_flash("error", "Initial payment cannot be negative.");
    } else {
        $car_stmt = $conn->prepare("SELECT daily_rate, car_status FROM cars WHERE car_id = ?");
        $car_stmt->bind_param("i", $car_id);
        $car_stmt->execute();
        $car_data = $car_stmt->get_result()->fetch_assoc();
        $car_stmt->close();

        if (!$car_data) {
            set_flash("error", "Selected car was not found.");
        } elseif ($car_data["car_status"] === "Out of Service") {
            set_flash("error", "Selected car is out of service and cannot be reserved.");
        } else {
            $days = max(1, (int)((strtotime($end_date) - strtotime($start_date)) / 86400) + 1);
            $total_amount = round($days * (float)$car_data["daily_rate"], 2);

            if ($initial_payment > $total_amount) {
                set_flash("error", "Initial payment (" . number_format($initial_payment, 2) . ") cannot exceed reservation total (" . number_format($total_amount, 2) . ").");
            } else {
                $conn->begin_transaction();
                try {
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
                        $conn->rollback();
                        set_flash("error", "This car already has an active reservation overlapping those dates.");
                    } else {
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
                            $pay_stmt = $conn->prepare("
                                INSERT INTO payments (reservation_id, amount, payment_date, payment_method, payment_status)
                                VALUES (?, ?, ?, ?, 'Paid')
                            ");
                            $pay_stmt->bind_param("idss", $new_res_id, $initial_payment, $today, $payment_method);
                            $pay_stmt->execute();
                            $pay_stmt->close();
                        }

                        $conn->commit();
                        set_flash("success", "Reservation #{$new_res_id} created successfully (Total: " . number_format($total_amount, 2) . " EGP).");
                    }
                } catch (Exception $e) {
                    $conn->rollback();
                    set_flash("error", "Failed to create reservation. Please try again.");
                }
            }
        }
    }
    redirect_to("reservations.php");
}

// 2. Workflow actions (strict state transitions)
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["update_reservation_action"])) {
    verify_csrf();

    $res_id = (int)($_POST["reservation_id"] ?? 0);
    $action = $_POST["action_type"] ?? "";

    $q = $conn->prepare("SELECT car_id, return_office_id, reservation_status FROM reservations WHERE reservation_id = ?");
    $q->bind_param("i", $res_id);
    $q->execute();
    $res_row = $q->get_result()->fetch_assoc();
    $q->close();

    if (!$res_row) {
        set_flash("error", "Reservation not found.");
    } else {
        $current_status = $res_row["reservation_status"];
        $target_car_id = (int)$res_row["car_id"];
        $return_office_id = (int)$res_row["return_office_id"];
        $now = date("Y-m-d H:i:s");

        if ($action === "pickup") {
            if ($current_status !== "Reserved") {
                set_flash("error", "Only reservations with status 'Reserved' can be picked up.");
            } else {
                $conn->begin_transaction();
                try {
                    $u1 = $conn->prepare("UPDATE reservations SET reservation_status = 'Picked Up', actual_pickup_at = ? WHERE reservation_id = ?");
                    $u1->bind_param("si", $now, $res_id);
                    $u1->execute();
                    $u1->close();

                    $u2 = $conn->prepare("UPDATE cars SET car_status = 'Rented' WHERE car_id = ?");
                    $u2->bind_param("i", $target_car_id);
                    $u2->execute();
                    $u2->close();

                    $conn->commit();
                    set_flash("success", "Reservation #{$res_id} marked as Picked Up; car status set to Rented.");
                } catch (Exception $e) {
                    $conn->rollback();
                    set_flash("error", "Could not complete Pick Up action.");
                }
            }
        } elseif ($action === "return") {
            if ($current_status !== "Picked Up") {
                set_flash("error", "Only reservations with status 'Picked Up' can be returned.");
            } else {
                $conn->begin_transaction();
                try {
                    $u1 = $conn->prepare("UPDATE reservations SET reservation_status = 'Returned', actual_return_at = ? WHERE reservation_id = ?");
                    $u1->bind_param("si", $now, $res_id);
                    $u1->execute();
                    $u1->close();

                    $u2 = $conn->prepare("
                        UPDATE cars
                        SET office_id = ?,
                            car_status = CASE WHEN car_status = 'Out of Service' THEN 'Out of Service' ELSE 'Available' END
                        WHERE car_id = ?
                    ");
                    $u2->bind_param("ii", $return_office_id, $target_car_id);
                    $u2->execute();
                    $u2->close();

                    $conn->commit();
                    set_flash("success", "Reservation #{$res_id} returned; car moved to return office and released.");
                } catch (Exception $e) {
                    $conn->rollback();
                    set_flash("error", "Could not complete Return action.");
                }
            }
        } elseif ($action === "cancel") {
            if ($current_status !== "Reserved") {
                set_flash("error", "Only reservations with status 'Reserved' can be cancelled.");
            } else {
                $conn->begin_transaction();
                try {
                    $u1 = $conn->prepare("UPDATE reservations SET reservation_status = 'Cancelled' WHERE reservation_id = ?");
                    $u1->bind_param("i", $res_id);
                    $u1->execute();
                    $u1->close();

                    $u2 = $conn->prepare("UPDATE cars SET car_status = 'Available' WHERE car_id = ? AND car_status <> 'Out of Service'");
                    $u2->bind_param("i", $target_car_id);
                    $u2->execute();
                    $u2->close();

                    $conn->commit();
                    set_flash("success", "Reservation #{$res_id} cancelled.");
                } catch (Exception $e) {
                    $conn->rollback();
                    set_flash("error", "Could not cancel reservation.");
                }
            }
        } else {
            set_flash("error", "Unknown reservation action.");
        }
    }
    redirect_to("reservations.php");
}

// 3. Record payment (cannot exceed remaining balance)
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["add_payment"])) {
    verify_csrf();

    $res_id = (int)($_POST["reservation_id"] ?? 0);
    $amount = round((float)($_POST["amount"] ?? 0), 2);
    $payment_date = trim($_POST["payment_date"] ?? $today);
    $payment_method = $_POST["payment_method"] ?? "Card";
    $allowed_methods = ["Cash", "Card", "Bank Transfer", "Online"];

    if ($res_id <= 0 || $amount <= 0 || $payment_date === "" || !in_array($payment_method, $allowed_methods, true)) {
        set_flash("error", "Please enter a valid reservation, positive amount, date, and method.");
    } else {
        $bal_stmt = $conn->prepare("
            SELECT r.total_amount,
                   COALESCE(SUM(CASE WHEN p.payment_status = 'Paid' THEN p.amount ELSE 0 END), 0) AS paid_amount
            FROM reservations r
            LEFT JOIN payments p ON r.reservation_id = p.reservation_id
            WHERE r.reservation_id = ?
            GROUP BY r.reservation_id
        ");
        $bal_stmt->bind_param("i", $res_id);
        $bal_stmt->execute();
        $bal = $bal_stmt->get_result()->fetch_assoc();
        $bal_stmt->close();

        if (!$bal) {
            set_flash("error", "Selected reservation was not found.");
        } else {
            $remaining = round((float)$bal["total_amount"] - (float)$bal["paid_amount"], 2);
            if ($amount > $remaining) {
                set_flash("error", "Payment rejected. Amount (" . number_format($amount, 2) . ") exceeds remaining balance (" . number_format(max(0, $remaining), 2) . " EGP).");
            } else {
                $p_stmt = $conn->prepare("INSERT INTO payments (reservation_id, amount, payment_date, payment_method, payment_status) VALUES (?, ?, ?, ?, 'Paid')");
                $p_stmt->bind_param("idss", $res_id, $amount, $payment_date, $payment_method);
                if ($p_stmt->execute()) {
                    set_flash("success", "Payment of " . number_format($amount, 2) . " EGP recorded for Reservation #{$res_id}.");
                } else {
                    set_flash("error", "Could not record payment.");
                }
                $p_stmt->close();
            }
        }
    }
    redirect_to("reservations.php");
}

$customers = $conn->query("SELECT customer_id, full_name, phone FROM customers WHERE role = 'customer' ORDER BY full_name ASC")->fetch_all(MYSQLI_ASSOC);
$bookable_cars = $conn->query("SELECT car_id, brand, model, plate_id, daily_rate, car_status FROM cars WHERE car_status <> 'Out of Service' ORDER BY brand ASC, model ASC")->fetch_all(MYSQLI_ASSOC);
$offices = $conn->query("SELECT office_id, office_name, city FROM offices ORDER BY office_name ASC")->fetch_all(MYSQLI_ASSOC);

$reservations = $conn->query("
    SELECT
        r.reservation_id,
        r.start_date,
        r.end_date,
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
")->fetch_all(MYSQLI_ASSOC);

render_header("Reservations & Payments", "reservations");
?>
<div class="page-header">
    <div>
        <h1>Reservations &amp; Payments</h1>
        <p>Manage bookings across offices, enforce pick up / return transitions, and track payments.</p>
    </div>
</div>

<div class="grid-2">
    <section class="card">
        <div class="card-header">
            <div>
                <h2>Create New Reservation</h2>
                <p>Cars currently rented can still be booked for non-overlapping future dates.</p>
            </div>
        </div>
        <form method="POST" action="reservations.php" class="form-grid">
            <?= csrf_field() ?>
            <div class="field">
                <label for="r_cust">Customer</label>
                <select id="r_cust" name="customer_id" required>
                    <option value="">Select customer</option>
                    <?php foreach ($customers as $cust): ?>
                        <option value="<?= (int)$cust["customer_id"] ?>">
                            <?= htmlspecialchars($cust["full_name"] . " (" . $cust["phone"] . ")") ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label for="r_car">Car</label>
                <select id="r_car" name="car_id" required>
                    <option value="">Select car</option>
                    <?php foreach ($bookable_cars as $bc): ?>
                        <option value="<?= (int)$bc["car_id"] ?>">
                            <?= htmlspecialchars($bc["brand"] . " " . $bc["model"] . " [" . $bc["plate_id"] . "] — " . number_format((float)$bc["daily_rate"], 2) . "/day (" . $bc["car_status"] . ")") ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label for="r_po">Pickup office</label>
                <select id="r_po" name="pickup_office_id" required>
                    <option value="">Select office</option>
                    <?php foreach ($offices as $off): ?>
                        <option value="<?= (int)$off["office_id"] ?>"><?= htmlspecialchars($off["office_name"]) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label for="r_ro">Return office</label>
                <select id="r_ro" name="return_office_id" required>
                    <option value="">Select office</option>
                    <?php foreach ($offices as $off): ?>
                        <option value="<?= (int)$off["office_id"] ?>"><?= htmlspecialchars($off["office_name"]) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label for="r_start">Start date</label>
                <input id="r_start" type="date" name="start_date" min="<?= htmlspecialchars($today) ?>" required>
            </div>
            <div class="field">
                <label for="r_end">End date</label>
                <input id="r_end" type="date" name="end_date" min="<?= htmlspecialchars($today) ?>" required>
            </div>
            <div class="field">
                <label for="r_init_pay">Initial payment (optional)</label>
                <input id="r_init_pay" type="number" step="0.01" min="0" name="initial_payment" placeholder="0.00">
            </div>
            <div class="field">
                <label for="r_method">Payment method</label>
                <select id="r_method" name="payment_method">
                    <option value="Card">Card</option>
                    <option value="Cash">Cash</option>
                    <option value="Bank Transfer">Bank Transfer</option>
                    <option value="Online">Online</option>
                </select>
            </div>
            <div class="form-actions">
                <button type="submit" name="create_reservation" class="btn btn-primary">Create Reservation</button>
            </div>
        </form>
    </section>

    <section class="card">
        <div class="card-header">
            <div>
                <h2>Record Payment</h2>
                <p>Amounts larger than the remaining balance are automatically rejected.</p>
            </div>
        </div>
        <form method="POST" action="reservations.php" class="form-grid">
            <?= csrf_field() ?>
            <div class="field">
                <label for="p_res">Reservation</label>
                <select id="p_res" name="reservation_id" required>
                    <option value="">Select reservation</option>
                    <?php foreach ($reservations as $r_item): ?>
                        <?php $rem = max(0, (float)$r_item["total_amount"] - (float)$r_item["paid_amount"]); ?>
                        <option value="<?= (int)$r_item["reservation_id"] ?>" data-remaining="<?= htmlspecialchars(number_format($rem, 2, '.', '')) ?>">
                            #<?= (int)$r_item["reservation_id"] ?> — <?= htmlspecialchars($r_item["customer_name"]) ?> (Rem: <?= number_format($rem, 2) ?> EGP)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label for="p_amount">Amount (EGP) <span id="remainingHint" class="cell-sub"></span></label>
                <input id="p_amount" type="number" step="0.01" min="0.01" name="amount" required>
            </div>
            <div class="field">
                <label for="p_date">Payment date</label>
                <input id="p_date" type="date" name="payment_date" value="<?= htmlspecialchars($today) ?>" required>
            </div>
            <div class="field">
                <label for="p_method">Method</label>
                <select id="p_method" name="payment_method">
                    <option value="Card">Card</option>
                    <option value="Cash">Cash</option>
                    <option value="Bank Transfer">Bank Transfer</option>
                    <option value="Online">Online</option>
                </select>
            </div>
            <div class="form-actions">
                <button type="submit" name="add_payment" class="btn btn-navy">Record Payment</button>
            </div>
        </form>
    </section>
</div>

<section class="card">
    <div class="card-header">
        <div>
            <h2>All Reservations</h2>
            <p><?= count($reservations) ?> reservation(s) in system.</p>
        </div>
    </div>
    <?php if (empty($reservations)): ?>
        <div class="empty-state">No reservations found.</div>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Customer</th>
                        <th>Car &amp; Plate</th>
                        <th>Route</th>
                        <th>Dates</th>
                        <th>Status</th>
                        <th>Payment Progress</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($reservations as $res): ?>
                        <?php
                        $total = (float)$res["total_amount"];
                        $paid = (float)$res["paid_amount"];
                        $remaining = max(0, $total - $paid);
                        $pct = $total > 0 ? min(100, (int)round(($paid / $total) * 100)) : 0;
                        ?>
                        <tr>
                            <td class="cell-primary">#<?= (int)$res["reservation_id"] ?></td>
                            <td><?= htmlspecialchars($res["customer_name"]) ?></td>
                            <td>
                                <div class="cell-primary"><?= htmlspecialchars($res["brand"] . " " . $res["model"]) ?></div>
                                <span class="plate-pill" dir="auto"><?= htmlspecialchars($res["plate_id"]) ?></span>
                            </td>
                            <td>
                                <div><?= htmlspecialchars($res["pickup_office"]) ?></div>
                                <div class="cell-sub">&rarr; <?= htmlspecialchars($res["return_office"]) ?></div>
                            </td>
                            <td>
                                <div><?= htmlspecialchars($res["start_date"]) ?></div>
                                <div class="cell-sub">to <?= htmlspecialchars($res["end_date"]) ?></div>
                            </td>
                            <td><span class="badge <?= status_badge_class($res["reservation_status"]) ?>"><?= htmlspecialchars($res["reservation_status"]) ?></span></td>
                            <td class="pay-progress">
                                <div class="cell-sub">Paid <?= number_format($paid, 2) ?> / <?= number_format($total, 2) ?></div>
                                <div class="progress-track"><div class="progress-fill" style="width: <?= $pct ?>%;"></div></div>
                                <div class="cell-sub">Rem: <strong><?= number_format($remaining, 2) ?> EGP</strong></div>
                            </td>
                            <td>
                                <?php if ($res["reservation_status"] === "Reserved"): ?>
                                    <div class="inline-form">
                                        <form method="POST" action="reservations.php">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="reservation_id" value="<?= (int)$res["reservation_id"] ?>">
                                            <input type="hidden" name="action_type" value="pickup">
                                            <button type="submit" name="update_reservation_action" class="btn btn-primary btn-sm">Pick Up</button>
                                        </form>
                                        <form method="POST" action="reservations.php" onsubmit="return confirm('Cancel reservation #<?= (int)$res["reservation_id"] ?>?');">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="reservation_id" value="<?= (int)$res["reservation_id"] ?>">
                                            <input type="hidden" name="action_type" value="cancel">
                                            <button type="submit" name="update_reservation_action" class="btn btn-danger btn-sm">Cancel</button>
                                        </form>
                                    </div>
                                <?php elseif ($res["reservation_status"] === "Picked Up"): ?>
                                    <form method="POST" action="reservations.php" onsubmit="return confirm('Confirm return for reservation #<?= (int)$res["reservation_id"] ?>? The car will be moved to the return office.');">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="reservation_id" value="<?= (int)$res["reservation_id"] ?>">
                                        <input type="hidden" name="action_type" value="return">
                                        <button type="submit" name="update_reservation_action" class="btn btn-navy btn-sm">Return</button>
                                    </form>
                                <?php else: ?>
                                    <span class="cell-sub">&mdash;</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<script>
(function () {
    var rStart = document.getElementById('r_start');
    var rEnd = document.getElementById('r_end');
    if (rStart && rEnd) {
        rStart.addEventListener('change', function () {
            if (rStart.value) {
                rEnd.min = rStart.value;
                if (rEnd.value && rEnd.value < rStart.value) {
                    rEnd.value = rStart.value;
                }
            }
        });
    }

    var pRes = document.getElementById('p_res');
    var pHint = document.getElementById('remainingHint');
    var pAmount = document.getElementById('p_amount');
    if (pRes && pHint && pAmount) {
        pRes.addEventListener('change', function () {
            var opt = pRes.options[pRes.selectedIndex];
            var rem = opt ? opt.getAttribute('data-remaining') : null;
            if (rem !== null && rem !== '') {
                pHint.textContent = '(Max: ' + rem + ' EGP)';
                pAmount.max = rem;
            } else {
                pHint.textContent = '';
                pAmount.removeAttribute('max');
            }
        });
    }
})();
</script>
<?php render_footer(); ?>