<?php
require_once "../config/db.php";
require_once "../config/auth.php";
require_once "../config/layout.php";
require_admin();

// 1. Add new car
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["add_car"])) {
    verify_csrf();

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

    $allowed_trans = ["Automatic", "Manual"];
    $allowed_status = ["Available", "Rented", "Out of Service"];

    if (
        $office_id <= 0 || $brand === "" || $model === "" || $plate_id === "" ||
        $color === "" || $manufacture_year < 1990 || $manufacture_year > 2030 ||
        $seats < 2 || $seats > 15 || $daily_rate <= 0 ||
        !in_array($transmission, $allowed_trans, true) ||
        !in_array($car_status, $allowed_status, true)
    ) {
        set_flash("error", "Please fill in all car fields with valid values.");
    } else {
        $stmt = $conn->prepare("
            INSERT INTO cars (office_id, brand, model, manufacture_year, plate_id, color, transmission, seats, daily_rate, car_status)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->bind_param("ississsids", $office_id, $brand, $model, $manufacture_year, $plate_id, $color, $transmission, $seats, $daily_rate, $car_status);

        if ($stmt->execute()) {
            set_flash("success", "Car added to fleet successfully.");
        } else {
            set_flash("error", "Could not add car (Plate ID may already exist).");
        }
        $stmt->close();
    }
    redirect_to("cars.php");
}

// 2. Update car status
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["update_status"])) {
    verify_csrf();

    $car_id = (int)($_POST["car_id"] ?? 0);
    $new_status = $_POST["new_status"] ?? "Available";
    $allowed_status = ["Available", "Rented", "Out of Service"];

    if ($car_id <= 0 || !in_array($new_status, $allowed_status, true)) {
        set_flash("error", "Invalid car or status value.");
    } else {
        $stmt = $conn->prepare("UPDATE cars SET car_status = ? WHERE car_id = ?");
        $stmt->bind_param("si", $new_status, $car_id);
        if ($stmt->execute()) {
            set_flash("success", "Car status updated to {$new_status}.");
        } else {
            set_flash("error", "Failed to update car status.");
        }
        $stmt->close();
    }
    redirect_to("cars.php");
}

$offices = $conn->query("SELECT office_id, office_name, city FROM offices ORDER BY office_name ASC")->fetch_all(MYSQLI_ASSOC);

// 3. Date-aware dynamic search
$f_brand = trim($_GET["brand"] ?? "");
$f_model = trim($_GET["model"] ?? "");
$f_year = trim($_GET["year"] ?? "");
$f_color = trim($_GET["color"] ?? "");
$f_trans = trim($_GET["transmission"] ?? "");
$f_min_seats = trim($_GET["min_seats"] ?? "");
$f_max_rate = trim($_GET["max_rate"] ?? "");
$f_office = trim($_GET["office_id"] ?? "");
$f_status = trim($_GET["status"] ?? "");
$f_from = trim($_GET["available_from"] ?? "");
$f_to = trim($_GET["available_to"] ?? "");

$date_filter_error = "";
$sql = "SELECT c.*, o.office_name, o.city
        FROM cars c
        JOIN offices o ON c.office_id = o.office_id
        WHERE 1=1";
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
if (in_array($f_status, ["Available", "Rented", "Out of Service"], true)) {
    $sql .= " AND c.car_status = ?";
    $params[] = $f_status;
    $types .= "s";
}

if ($f_from !== "" && $f_to !== "") {
    if ($f_to < $f_from) {
        $date_filter_error = "Available To date cannot be earlier than Available From date.";
    } else {
        $sql .= " AND c.car_status <> 'Out of Service'
                  AND NOT EXISTS (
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

$sql .= " ORDER BY c.car_id DESC";
$stmt = $conn->prepare($sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$cars = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

render_header("Cars", "cars");
?>
<div class="page-header">
    <div>
        <h1>Cars &amp; Fleet Search</h1>
        <p>Register vehicles, update operational status, and search by any specification or date window.</p>
    </div>
</div>

<section class="card">
    <div class="card-header">
        <div>
            <h2>Register New Car</h2>
            <p>Assign the vehicle to a starting branch and set its daily rate.</p>
        </div>
    </div>
    <form method="POST" action="cars.php" class="form-grid">
        <?= csrf_field() ?>
        <div class="field">
            <label for="add_office">Office</label>
            <select id="add_office" name="office_id" required>
                <option value="">Select office</option>
                <?php foreach ($offices as $office): ?>
                    <option value="<?= (int)$office["office_id"] ?>">
                        <?= htmlspecialchars($office["office_name"] . " — " . $office["city"]) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="field">
            <label for="add_brand">Brand</label>
            <input id="add_brand" type="text" name="brand" placeholder="e.g. Toyota" required>
        </div>
        <div class="field">
            <label for="add_model">Model</label>
            <input id="add_model" type="text" name="model" placeholder="e.g. Corolla" required>
        </div>
        <div class="field">
            <label for="add_year">Year</label>
            <input id="add_year" type="number" name="manufacture_year" min="1990" max="2030" value="2025" required>
        </div>
        <div class="field">
            <label for="add_plate">Plate ID</label>
            <input id="add_plate" type="text" name="plate_id" dir="auto" required>
        </div>
        <div class="field">
            <label for="add_color">Color</label>
            <input id="add_color" type="text" name="color" required>
        </div>
        <div class="field">
            <label for="add_trans">Transmission</label>
            <select id="add_trans" name="transmission">
                <option value="Automatic">Automatic</option>
                <option value="Manual">Manual</option>
            </select>
        </div>
        <div class="field">
            <label for="add_seats">Seats</label>
            <input id="add_seats" type="number" name="seats" value="5" min="2" max="15" required>
        </div>
        <div class="field">
            <label for="add_rate">Daily rate (EGP)</label>
            <input id="add_rate" type="number" step="0.01" min="1" name="daily_rate" required>
        </div>
        <div class="field">
            <label for="add_status">Initial status</label>
            <select id="add_status" name="car_status">
                <option value="Available">Available</option>
                <option value="Rented">Rented</option>
                <option value="Out of Service">Out of Service</option>
            </select>
        </div>
        <div class="form-actions">
            <button type="submit" name="add_car" class="btn btn-primary">Add Car</button>
        </div>
    </form>
</section>

<section class="card">
    <div class="card-header">
        <div>
            <h2>Filter Fleet</h2>
            <p>Combine any car specification with optional availability dates.</p>
        </div>
    </div>

    <?php if ($date_filter_error !== ""): ?>
        <div class="alert alert-error" role="alert"><span class="alert-text"><?= htmlspecialchars($date_filter_error) ?></span></div>
    <?php endif; ?>

    <form method="GET" action="cars.php" class="form-grid">
        <div class="field">
            <label for="f_brand">Brand</label>
            <input id="f_brand" type="text" name="brand" value="<?= htmlspecialchars($f_brand) ?>">
        </div>
        <div class="field">
            <label for="f_model">Model</label>
            <input id="f_model" type="text" name="model" value="<?= htmlspecialchars($f_model) ?>">
        </div>
        <div class="field">
            <label for="f_year">Year</label>
            <input id="f_year" type="number" name="year" min="1990" max="2030" value="<?= htmlspecialchars($f_year) ?>">
        </div>
        <div class="field">
            <label for="f_color">Color</label>
            <input id="f_color" type="text" name="color" value="<?= htmlspecialchars($f_color) ?>">
        </div>
        <div class="field">
            <label for="f_trans">Transmission</label>
            <select id="f_trans" name="transmission">
                <option value="">Any</option>
                <option value="Automatic" <?= $f_trans === "Automatic" ? "selected" : "" ?>>Automatic</option>
                <option value="Manual" <?= $f_trans === "Manual" ? "selected" : "" ?>>Manual</option>
            </select>
        </div>
        <div class="field">
            <label for="f_min_seats">Min seats</label>
            <input id="f_min_seats" type="number" name="min_seats" min="2" max="15" value="<?= htmlspecialchars($f_min_seats) ?>">
        </div>
        <div class="field">
            <label for="f_max_rate">Max daily rate</label>
            <input id="f_max_rate" type="number" step="0.01" min="0" name="max_rate" value="<?= htmlspecialchars($f_max_rate) ?>">
        </div>
        <div class="field">
            <label for="f_office">Office</label>
            <select id="f_office" name="office_id">
                <option value="">All offices</option>
                <?php foreach ($offices as $office): ?>
                    <option value="<?= (int)$office["office_id"] ?>" <?= $f_office === (string)$office["office_id"] ? "selected" : "" ?>>
                        <?= htmlspecialchars($office["office_name"]) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="field">
            <label for="f_status">Status</label>
            <select id="f_status" name="status">
                <option value="">Any status</option>
                <option value="Available" <?= $f_status === "Available" ? "selected" : "" ?>>Available</option>
                <option value="Rented" <?= $f_status === "Rented" ? "selected" : "" ?>>Rented</option>
                <option value="Out of Service" <?= $f_status === "Out of Service" ? "selected" : "" ?>>Out of Service</option>
            </select>
        </div>
        <div class="field">
            <label for="f_from">Available from</label>
            <input id="f_from" type="date" name="available_from" value="<?= htmlspecialchars($f_from) ?>">
        </div>
        <div class="field">
            <label for="f_to">Available to</label>
            <input id="f_to" type="date" name="available_to" value="<?= htmlspecialchars($f_to) ?>">
        </div>
        <div class="form-actions">
            <button type="submit" class="btn btn-navy">Search</button>
            <a href="cars.php" class="btn btn-secondary">Reset</a>
        </div>
    </form>
</section>

<section class="card">
    <div class="card-header">
        <div>
            <h2>Fleet List</h2>
            <p><?= count($cars) ?> vehicle(s) matching current filters.</p>
        </div>
    </div>
    <?php if (empty($cars)): ?>
        <div class="empty-state">No cars match the selected filters. Try adjusting or resetting your search.</div>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Vehicle</th>
                        <th>Plate ID</th>
                        <th>Specs</th>
                        <th>Office</th>
                        <th>Daily Rate</th>
                        <th>Status</th>
                        <th>Update Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($cars as $car): ?>
                        <tr>
                            <td><?= (int)$car["car_id"] ?></td>
                            <td>
                                <div class="cell-primary"><?= htmlspecialchars($car["brand"] . " " . $car["model"]) ?></div>
                                <div class="cell-sub"><?= (int)$car["manufacture_year"] ?></div>
                            </td>
                            <td><span class="plate-pill" dir="auto"><?= htmlspecialchars($car["plate_id"]) ?></span></td>
                            <td>
                                <div><?= htmlspecialchars($car["color"] . " · " . $car["transmission"]) ?></div>
                                <div class="cell-sub"><?= (int)$car["seats"] ?> seats</div>
                            </td>
                            <td>
                                <div><?= htmlspecialchars($car["office_name"]) ?></div>
                                <div class="cell-sub"><?= htmlspecialchars($car["city"]) ?></div>
                            </td>
                            <td class="cell-primary"><?= number_format((float)$car["daily_rate"], 2) ?> EGP</td>
                            <td><span class="badge <?= status_badge_class($car["car_status"]) ?>"><?= htmlspecialchars($car["car_status"]) ?></span></td>
                            <td>
                                <form method="POST" action="cars.php" class="inline-form">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="car_id" value="<?= (int)$car["car_id"] ?>">
                                    <select name="new_status" class="compact-select" aria-label="Status for car <?= (int)$car["car_id"] ?>">
                                        <option value="Available" <?= $car["car_status"] === "Available" ? "selected" : "" ?>>Available</option>
                                        <option value="Rented" <?= $car["car_status"] === "Rented" ? "selected" : "" ?>>Rented</option>
                                        <option value="Out of Service" <?= $car["car_status"] === "Out of Service" ? "selected" : "" ?>>Out of Service</option>
                                    </select>
                                    <button type="submit" name="update_status" class="btn btn-secondary btn-sm">Save</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php render_footer(); ?>