<?php
require_once "../config/db.php";
require_once "../config/auth.php";
require_once "../config/layout.php";
require_admin();

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["add_customer"])) {
    verify_csrf();

    $full_name = trim($_POST["full_name"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $phone = trim($_POST["phone"] ?? "");
    $national_id = trim($_POST["national_id"] ?? "");
    $driver_license_no = trim($_POST["driver_license_no"] ?? "");
    $password = $_POST["password"] ?? "";

    if ($full_name === "" || $email === "" || $phone === "" || $national_id === "" || $driver_license_no === "" || $password === "") {
        set_flash("error", "Please fill in all customer fields including a password.");
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        set_flash("error", "Please enter a valid email address.");
    } elseif (strlen($password) < 6) {
        set_flash("error", "Password must be at least 6 characters long.");
    } else {
        $password_hash = password_hash($password, PASSWORD_DEFAULT);
        $role = "customer";

        $stmt = $conn->prepare("
            INSERT INTO customers (full_name, email, phone, national_id, driver_license_no, password_hash, role)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->bind_param("sssssss", $full_name, $email, $phone, $national_id, $driver_license_no, $password_hash, $role);

        if ($stmt->execute()) {
            set_flash("success", "Customer account created successfully.");
        } else {
            set_flash("error", "Could not add customer (email, national ID, or driver license may already exist).");
        }
        $stmt->close();
    }

    redirect_to("customers.php");
}

$customers = $conn->query("
    SELECT customer_id, full_name, email, phone, national_id, driver_license_no, role, created_at
    FROM customers
    ORDER BY customer_id DESC
")->fetch_all(MYSQLI_ASSOC);

render_header("Customers", "customers");
?>
<div class="page-header">
    <div>
        <h1>Customers</h1>
        <p>Register new customer accounts and review all registered users with their roles.</p>
    </div>
</div>

<section class="card">
    <div class="card-header">
        <div>
            <h2>Register New Customer</h2>
            <p>Accounts created here are always assigned the <strong>customer</strong> role.</p>
        </div>
    </div>
    <form method="POST" action="customers.php" class="form-grid">
        <?= csrf_field() ?>
        <div class="field">
            <label for="c_name">Full name</label>
            <input id="c_name" type="text" name="full_name" required>
        </div>
        <div class="field">
            <label for="c_email">Email address</label>
            <input id="c_email" type="email" name="email" required>
        </div>
        <div class="field">
            <label for="c_phone">Phone number</label>
            <input id="c_phone" type="text" name="phone" required>
        </div>
        <div class="field">
            <label for="c_nid">National ID / Passport</label>
            <input id="c_nid" type="text" name="national_id" required>
        </div>
        <div class="field">
            <label for="c_lic">Driver license no.</label>
            <input id="c_lic" type="text" name="driver_license_no" required>
        </div>
        <div class="field">
            <label for="c_pw">Password (min 6 chars)</label>
            <input id="c_pw" type="password" name="password" minlength="6" autocomplete="new-password" required>
        </div>
        <div class="form-actions">
            <button type="submit" name="add_customer" class="btn btn-primary">Create Account</button>
        </div>
    </form>
</section>

<section class="card">
    <div class="card-header">
        <div>
            <h2>All Accounts</h2>
            <p><?= count($customers) ?> total record(s) including administrators.</p>
        </div>
    </div>
    <?php if (empty($customers)): ?>
        <div class="empty-state">No customers registered yet.</div>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Full Name</th>
                        <th>Role</th>
                        <th>Email</th>
                        <th>Phone</th>
                        <th>National ID</th>
                        <th>License No.</th>
                        <th>Created At</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($customers as $row): ?>
                        <tr>
                            <td><?= (int)$row["customer_id"] ?></td>
                            <td class="cell-primary"><?= htmlspecialchars($row["full_name"]) ?></td>
                            <td>
                                <span class="badge <?= status_badge_class($row["role"]) ?>">
                                    <?= htmlspecialchars(ucfirst($row["role"])) ?>
                                </span>
                            </td>
                            <td><?= htmlspecialchars($row["email"]) ?></td>
                            <td><?= htmlspecialchars($row["phone"]) ?></td>
                            <td><?= htmlspecialchars($row["national_id"]) ?></td>
                            <td><?= htmlspecialchars($row["driver_license_no"]) ?></td>
                            <td><?= htmlspecialchars($row["created_at"]) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php render_footer(); ?>