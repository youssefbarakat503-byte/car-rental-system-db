<?php
require_once "../config/db.php";
require_once "../config/auth.php";
require_once "../config/layout.php";
require_login();

if (($_SESSION["role"] ?? "") === "admin") {
    redirect_to("index.php");
}

$customer_id = (int)$_SESSION["user_id"];
$today = date("Y-m-d");

// 1. Book a car (transaction + overlap check, allows currently Rented cars for future dates)
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["book_car"])) {
    verify_csrf();

    $car_id = (int)($_POST["car_id"] ?? 0);
    $pickup_office_id = (int)($_POST["pickup_office_id"] ?? 0);
    $return_office_id = (int)($_POST["return_office_id"] ?? 0);
    $start_date = trim($_POST["start_date"] ?? "");
    $end_date = trim($_POST["end_date"] ?? "");

    if ($car_id <= 0 || $pickup_office_id <= 0 || $return_office_id <= 0 || $start_date === "" || $end_date === "") {
        set_flash("error", "Please select a car, offices, and rental dates.");
    } elseif ($start_date < $today) {
        set_flash("error", "Start date cannot be in the past.");
    } elseif ($end_date < $start_date) {
        set_flash("error", "End date cannot be earlier than start date.");
    } else {
        $car_stmt = $conn->prepare("SELECT daily_rate, car_status FROM cars WHERE car_id = ?");
        $car_stmt->bind_param("i", $car_id);
        $car_stmt->execute();
        $car_info = $car_stmt->get_result()->fetch_assoc();
        $car_stmt->close();

        if (!$car_info || $car_info["car_status"] === "Out of Service") {
            set_flash("error", "Selected car is out of service and cannot be booked.");
        } else {
            $days = max(1, (int)((strtotime($end_date) - strtotime($start_date)) / 86400) + 1);
            $total_amount = round($days * (float)$car_info["daily_rate"], 2);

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
                    set_flash("error", "This car is already booked during the selected dates.");
                } else {
                    $ins = $conn->prepare("
                        INSERT INTO reservations
                            (customer_id, car_id, pickup_office_id, return_office_id, start_date, end_date, reservation_status, total_amount)
                        VALUES (?, ?, ?, ?, ?, ?, 'Reserved', ?)
                    ");
                    $ins->bind_param("iiiissd", $customer_id, $car_id, $pickup_office_id, $return_office_id, $start_date, $end_date, $total_amount);
                    $ins->execute();
                    $new_res_id = $conn->insert_id;
                    $ins->close();

                    $conn->commit();
                    set_flash("success", "Reservation #{$new_res_id} confirmed! Total amount: " . number_format($total_amount, 2) . " EGP.");
                }
            } catch (Exception $e) {
                $conn->rollback();
                set_flash("error", "Could not complete your reservation. Please try again.");
            }
        }
    }
    redirect_to("customer_dashboard.php#my-reservations");
}

// 2. Cancel own reservation (ownership + state verified server-side)
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["cancel_reservation"])) {
    verify_csrf();

    $res_id = (int)($_POST["reservation_id"] ?? 0);
    $chk = $conn->prepare("SELECT car_id, reservation_status FROM reservations WHERE reservation_id = ? AND customer_id = ?");
    $chk->bind_param("ii", $res_id, $customer_id);
    $chk->execute();
    $res_row = $chk->get_result()->fetch_assoc();
    $chk->close();

    if (!$res_row) {
        set_flash("error", "Reservation not found or you do not have permission to cancel it.");
    } elseif ($res_row["reservation_status"] !== "Reserved") {
        set_flash("error", "Only reservations with status 'Reserved' can be cancelled.");
    } else {
        $conn->begin_transaction();
        try {
            $u1 = $conn->prepare("UPDATE reservations SET reservation_status = 'Cancelled' WHERE reservation_id = ? AND customer_id = ?");
            $u1->bind_param("ii", $res_id, $customer_id);
            $u1->execute();
            $u1->close();

            $conn->commit();
            set_flash("success", "Reservation #{$res_id} has been cancelled.");
        } catch (Exception $e) {
            $conn->rollback();
            set_flash("error", "Could not cancel reservation.");
        }
    }
    redirect_to("customer_dashboard.php#my-reservations");
}

$offices = $conn->query("SELECT office_id, office_name, city FROM offices ORDER BY office_name ASC")->fetch_all(MYSQLI_ASSOC);

// Search filters (date-aware)
$f_brand = trim($_GET["brand"] ?? "");
$f_model = trim($_GET["model"] ?? "");
$f_year = trim($_GET["year"] ?? "");
$f_color = trim($_GET["color"] ?? "");
$f_trans = trim($_GET["transmission"] ?? "");
$f_min_seats = trim($_GET["min_seats"] ?? "");
$f_max_rate = trim($_GET["max_rate"] ?? "");
$f_office = trim($_GET["office_id"] ?? "");
$f_from = trim($_GET["available_from"] ?? "");
$f_to = trim($_GET["available_to"] ?? "");

$date_filter_error = "";
$sql = "SELECT c.*, o.office_name, o.city
        FROM cars c
        JOIN offices o ON c.office_id = o.office_id
        WHERE c.car_status <> 'Out of Service'";
$params = [];
$types = "";

if ($f_brand !== "") {
    $sql .= " AND c.brand LIKE ?";
    $params[] = "%" . $f_brand . "%";
    $types .= "s";
}
if ($f_model !== "") {
    $sql .= " AND c.model LIKE ?";
    $params[] = "%" . $f_model . "%";
    $types .= "s";
}
if ($f_year !== "") {
    $sql .= " AND c.manufacture_year = ?";
    $params[] = (int)$f_year;
    $types .= "i";
}
if ($f_color !== "") {
    $sql .= " AND c.color LIKE ?";
    $params[] = "%" . $f_color . "%";
    $types .= "s";
}
if ($f_trans === "Automatic" || $f_trans === "Manual") {
    $sql .= " AND c.transmission = ?";
    $params[] = $f_trans;
    $types .= "s";
}
if ($f_min_seats !== "") {
    $sql .= " AND c.seats >= ?";
    $params[] = (int)$f_min_seats;
    $types .= "i";
}
if ($f_max_rate !== "") {
    $sql .= " AND c.daily_rate <= ?";
    $params[] = (float)$f_max_rate;
    $types .= "d";
}
if ($f_office !== "") {
    $sql .= " AND c.office_id = ?";
    $params[] = (int)$f_office;
    $types .= "i";
}

if ($f_from !== "" && $f_to !== "") {
    if ($f_to < $f_from) {
        $date_filter_error = "Available To date cannot be earlier than Available From date.";
    } else {
        $sql .= " AND NOT EXISTS (
                      SELECT 1
                      FROM reservations r
                      WHERE r.car_id = c.car_id
                        AND r.reservation_status IN ('Reserved', 'Picked Up')
                        AND r.start_date <= ?
                        AND r.end_date >= ?
                  )";
        $params[] = $f_to;
        $params[] = $f_from;
        $types .= "ss";
    }
}

$sql .= " ORDER BY c.daily_rate ASC";
$stmt = $conn->prepare($sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$cars = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Logged-in customer's reservations with paid & remaining balance
$my_res_stmt = $conn->prepare("
    SELECT r.reservation_id, r.start_date, r.end_date, r.reservation_status, r.total_amount,
           c.brand, c.model, c.plate_id, po.office_name AS pickup_office, ro.office_name AS return_office,
           COALESCE(SUM(CASE WHEN p.payment_status = 'Paid' THEN p.amount ELSE 0 END), 0) AS paid_amount
    FROM reservations r
    JOIN cars c ON r.car_id = c.car_id
    JOIN offices po ON r.pickup_office_id = po.office_id
    JOIN offices ro ON r.return_office_id = ro.office_id
    LEFT JOIN payments p ON r.reservation_id = p.reservation_id
    WHERE r.customer_id = ?
    GROUP BY r.reservation_id
    ORDER BY r.reservation_id DESC
");
$my_res_stmt->bind_param("i", $customer_id);
$my_res_stmt->execute();
$my_reservations = $my_res_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$my_res_stmt->close();

render_header("Search & Reserve", "search");
?>
<div class="page-header" id="search-section">
    <div>
        <h1>Find Your Next Ride</h1>
        <p>Filter by any specification or travel dates, then reserve directly from our fleet.</p>
    </div>
</div>

<section class="card">
    <div class="card-header">
        <div>
            <h2>Search Available Cars</h2>
            <p>Cars currently rented can still be reserved for non-overlapping future dates.</p>
        </div>
    </div>

    <?php if ($date_filter_error !== ""): ?>
        <div class="alert alert-error" role="alert"><span class="alert-text"><?= htmlspecialchars($date_filter_error) ?></span></div>
    <?php endif; ?>

    <form method="GET" action="customer_dashboard.php" class="form-grid">
        <div class="field">
            <label for="c_brand">Brand</label>
            <input id="c_brand" type="text" name="brand" value="<?= htmlspecialchars($f_brand) ?>">
        </div>
        <div class="field">
            <label for="c_model">Model</label>
            <input id="c_model" type="text" name="model" value="<?= htmlspecialchars($f_model) ?>">
        </div>
        <div class="field">
            <label for="c_year">Year</label>
            <input id="c_year" type="number" name="year" min="1990" max="2030" value="<?= htmlspecialchars($f_year) ?>">
        </div>
        <div class="field">
            <label for="c_color">Color</label>
            <input id="c_color" type="text" name="color" value="<?= htmlspecialchars($f_color) ?>">
        </div>
        <div class="field">
            <label for="c_trans">Transmission</label>
            <select id="c_trans" name="transmission">
                <option value="">Any</option>
                <option value="Automatic" <?= $f_trans === "Automatic" ? "selected" : "" ?>>Automatic</option>
                <option value="Manual" <?= $f_trans === "Manual" ? "selected" : "" ?>>Manual</option>
            </select>
        </div>
        <div class="field">
            <label for="c_seats">Min seats</label>
            <input id="c_seats" type="number" name="min_seats" min="2" max="15" value="<?= htmlspecialchars($f_min_seats) ?>">
        </div>
        <div class="field">
            <label for="c_rate">Max daily rate</label>
            <input id="c_rate" type="number" step="0.01" min="0" name="max_rate" value="<?= htmlspecialchars($f_max_rate) ?>">
        </div>
        <div class="field">
            <label for="c_office">Office</label>
            <select id="c_office" name="office_id">
                <option value="">All offices</option>
                <?php foreach ($offices as $off): ?>
                    <option value="<?= (int)$off["office_id"] ?>" <?= $f_office === (string)$off["office_id"] ? "selected" : "" ?>>
                        <?= htmlspecialchars($off["office_name"] . " — " . $off["city"]) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="field">
            <label for="c_from">Available from</label>
            <input id="c_from" type="date" name="available_from" min="<?= htmlspecialchars($today) ?>" value="<?= htmlspecialchars($f_from) ?>">
        </div>
        <div class="field">
            <label for="c_to">Available to</label>
            <input id="c_to" type="date" name="available_to" min="<?= htmlspecialchars($today) ?>" value="<?= htmlspecialchars($f_to) ?>">
        </div>
        <div class="form-actions">
            <button type="submit" class="btn btn-primary">Search</button>
            <a href="customer_dashboard.php" class="btn btn-secondary">Reset</a>
        </div>
    </form>
</section>

<section class="card">
    <div class="card-header">
        <div>
            <h2>Available Fleet</h2>
            <p><?= count($cars) ?> car(s) ready to browse and reserve.</p>
        </div>
    </div>

    <?php if (empty($cars)): ?>
        <div class="empty-state">No cars match your filters or selected dates. Try widening your search.</div>
    <?php else: ?>
        <div class="cars-grid">
            <?php foreach ($cars as $car): ?>
                <article class="car-card">
                    <div class="car-card-top">
                        <div>
                            <h3 class="car-card-title"><?= htmlspecialchars($car["brand"] . " " . $car["model"]) ?></h3>
                            <span class="plate-pill" dir="auto"><?= htmlspecialchars($car["plate_id"]) ?></span>
                        </div>
                        <span class="badge <?= status_badge_class($car["car_status"]) ?>"><?= htmlspecialchars($car["car_status"]) ?></span>
                    </div>

                    <div class="car-specs">
                        <div><strong>Year:</strong> <?= (int)$car["manufacture_year"] ?></div>
                        <div><strong>Color:</strong> <?= htmlspecialchars($car["color"]) ?></div>
                        <div><strong>Gear:</strong> <?= htmlspecialchars($car["transmission"]) ?></div>
                        <div><strong>Seats:</strong> <?= (int)$car["seats"] ?></div>
                        <div style="grid-column: 1 / -1;"><strong>Office:</strong> <?= htmlspecialchars($car["office_name"] . " — " . $car["city"]) ?></div>
                    </div>

                    <div class="car-card-footer">
                        <div class="car-price"><?= number_format((float)$car["daily_rate"], 2) ?> <span>EGP / day</span></div>
                        <button
                            type="button"
                            class="btn btn-primary btn-sm reserve-btn"
                            data-car-id="<?= (int)$car["car_id"] ?>"
                            data-car-name="<?= htmlspecialchars($car["brand"] . " " . $car["model"], ENT_QUOTES, 'UTF-8') ?>"
                            data-rate="<?= htmlspecialchars(number_format((float)$car["daily_rate"], 2, '.', ''), ENT_QUOTES, 'UTF-8') ?>"
                            data-office-id="<?= (int)$car["office_id"] ?>"
                        >Reserve</button>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<section class="card" id="my-reservations">
    <div class="card-header">
        <div>
            <h2>My Reservations</h2>
            <p>Track your booking status, paid amounts, and remaining balances.</p>
        </div>
    </div>
    <?php if (empty($my_reservations)): ?>
        <div class="empty-state">You have not made any reservations yet. Pick a car above to get started.</div>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Car &amp; Plate</th>
                        <th>Pickup &rarr; Return</th>
                        <th>Dates</th>
                        <th>Status</th>
                        <th>Total</th>
                        <th>Paid / Remaining</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($my_reservations as $mr): ?>
                        <?php
                        $total = (float)$mr["total_amount"];
                        $paid = (float)$mr["paid_amount"];
                        $remaining = max(0, $total - $paid);
                        ?>
                        <tr>
                            <td class="cell-primary">#<?= (int)$mr["reservation_id"] ?></td>
                            <td>
                                <div class="cell-primary"><?= htmlspecialchars($mr["brand"] . " " . $mr["model"]) ?></div>
                                <span class="plate-pill" dir="auto"><?= htmlspecialchars($mr["plate_id"]) ?></span>
                            </td>
                            <td>
                                <div><?= htmlspecialchars($mr["pickup_office"]) ?></div>
                                <div class="cell-sub">&rarr; <?= htmlspecialchars($mr["return_office"]) ?></div>
                            </td>
                            <td><?= htmlspecialchars($mr["start_date"] . " to " . $mr["end_date"]) ?></td>
                            <td><span class="badge <?= status_badge_class($mr["reservation_status"]) ?>"><?= htmlspecialchars($mr["reservation_status"]) ?></span></td>
                            <td class="cell-primary"><?= number_format($total, 2) ?> EGP</td>
                            <td>
                                <div>Paid: <strong><?= number_format($paid, 2) ?></strong></div>
                                <div class="cell-sub">Remaining: <?= number_format($remaining, 2) ?> EGP</div>
                            </td>
                            <td>
                                <?php if ($mr["reservation_status"] === "Reserved"): ?>
                                    <form method="POST" action="customer_dashboard.php" onsubmit="return confirm('Cancel your reservation #<?= (int)$mr["reservation_id"] ?>?');">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="reservation_id" value="<?= (int)$mr["reservation_id"] ?>">
                                        <button type="submit" name="cancel_reservation" class="btn btn-danger btn-sm">Cancel</button>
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

<dialog id="reserveModal" class="modal">
    <div class="modal-header">
        <h3 id="modalCarTitle">Reserve Car</h3>
        <button type="button" class="icon-btn" id="closeModalBtn" aria-label="Close modal">&times;</button>
    </div>
    <div class="modal-body">
        <form method="POST" action="customer_dashboard.php" class="form-stack">
            <?= csrf_field() ?>
            <input type="hidden" name="car_id" id="modalCarId" value="">
            <div class="field">
                <label for="m_pickup">Pickup office</label>
                <select id="m_pickup" name="pickup_office_id" required>
                    <?php foreach ($offices as $off): ?>
                        <option value="<?= (int)$off["office_id"] ?>"><?= htmlspecialchars($off["office_name"] . " — " . $off["city"]) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label for="m_return">Return office</label>
                <select id="m_return" name="return_office_id" required>
                    <?php foreach ($offices as $off): ?>
                        <option value="<?= (int)$off["office_id"] ?>"><?= htmlspecialchars($off["office_name"] . " — " . $off["city"]) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="grid-2" style="gap: 12px;">
                <div class="field">
                    <label for="m_start">Start date</label>
                    <input id="m_start" type="date" name="start_date" min="<?= htmlspecialchars($today) ?>" value="<?= htmlspecialchars($f_from ?: $today) ?>" required>
                </div>
                <div class="field">
                    <label for="m_end">End date</label>
                    <input id="m_end" type="date" name="end_date" min="<?= htmlspecialchars($f_from ?: $today) ?>" value="<?= htmlspecialchars($f_to ?: ($f_from ?: $today)) ?>" required>
                </div>
            </div>
            <div class="price-preview">
                <span id="previewBreakdown">1 day &times; 0.00 EGP</span>
                <strong id="previewTotal">0.00 EGP</strong>
            </div>
            <div class="form-actions" style="justify-content: flex-end; margin-top: 8px;">
                <button type="button" class="btn btn-secondary" id="cancelModalBtn">Cancel</button>
                <button type="submit" name="book_car" class="btn btn-primary">Confirm Reservation</button>
            </div>
        </form>
    </div>
</dialog>

<script>
(function () {
    var modal = document.getElementById('reserveModal');
    var closeBtn = document.getElementById('closeModalBtn');
    var cancelBtn = document.getElementById('cancelModalBtn');
    var carIdInput = document.getElementById('modalCarId');
    var carTitle = document.getElementById('modalCarTitle');
    var mPickup = document.getElementById('m_pickup');
    var mReturn = document.getElementById('m_return');
    var mStart = document.getElementById('m_start');
    var mEnd = document.getElementById('m_end');
    var previewBreakdown = document.getElementById('previewBreakdown');
    var previewTotal = document.getElementById('previewTotal');
    var currentRate = 0;

    function updatePricePreview() {
        if (!mStart.value || !mEnd.value) return;
        mEnd.min = mStart.value;
        if (mEnd.value < mStart.value) {
            mEnd.value = mStart.value;
        }
        var d1 = new Date(mStart.value + 'T00:00:00');
        var d2 = new Date(mEnd.value + 'T00:00:00');
        var diffDays = Math.round((d2 - d1) / 86400000) + 1;
        var days = Math.max(1, diffDays);
        var total = days * currentRate;
        previewBreakdown.textContent = days + (days === 1 ? ' day' : ' days') + ' × ' + currentRate.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' EGP';
        previewTotal.textContent = total.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' EGP';
    }

    document.querySelectorAll('.reserve-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            carIdInput.value = btn.getAttribute('data-car-id');
            carTitle.textContent = 'Reserve ' + btn.getAttribute('data-car-name');
            currentRate = parseFloat(btn.getAttribute('data-rate') || '0');
            var officeId = btn.getAttribute('data-office-id');
            if (officeId) {
                mPickup.value = officeId;
                mReturn.value = officeId;
            }
            updatePricePreview();
            modal.showModal();
        });
    });

    if (mStart) mStart.addEventListener('change', updatePricePreview);
    if (mEnd) mEnd.addEventListener('change', updatePricePreview);
    if (closeBtn) closeBtn.addEventListener('click', function () { modal.close(); });
    if (cancelBtn) cancelBtn.addEventListener('click', function () { modal.close(); });
})();
</script>
<?php render_footer(); ?>