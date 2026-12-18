<?php
require_once '../config/database.php';
require_once '../core/Auth.php';
require_once '../core/helpers.php';

$folder = basename(dirname(__DIR__));

if (Auth::check()) {
    redirect("/$folder/index.php");
}

$database = new Database();
$db = $database->getConnection();
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $roleType     = clean($_POST['role_type'] ?? '');
    $fullName     = clean($_POST['full_name'] ?? '');
    $email        = trim($_POST['email'] ?? '');
    $phone        = clean($_POST['phone_number'] ?? '');
    $password     = $_POST['password'] ?? '';
    $address      = clean($_POST['address'] ?? '');
    $city         = clean($_POST['city'] ?? '');
    $cnic         = clean($_POST['cnic_or_id'] ?? '');
    $hospitalName = clean($_POST['hospital_name'] ?? '');
    $coords       = clean($_POST['location_coords'] ?? '');

    if (empty($roleType) || empty($fullName) || empty($email) || empty($password) || empty($city)) {
        $error = "Please fill in all required fields.";
    } elseif (!in_array($roleType, ['PARENT', 'HOSPITAL'])) {
        $error = "Invalid role selected.";
    } else {
        try {
            $checkStmt = $db->prepare("SELECT id FROM users WHERE email = ?");
            $checkStmt->execute([$email]);
            if ($checkStmt->fetch()) {
                $error = "Email is already registered.";
            } else {
                $db->beginTransaction();

                $hashedPassword = password_hash($password, PASSWORD_BCRYPT);
                $userStmt = $db->prepare("INSERT INTO users (full_name, email, password_hash, phone_number) VALUES (?, ?, ?, ?)");
                $userStmt->execute([$fullName, $email, $hashedPassword, $phone]);
                $userId = $db->lastInsertId();

                $roleStmt = $db->prepare("SELECT id FROM roles WHERE name = ?");
                $roleStmt->execute([$roleType]);
                $roleRow = $roleStmt->fetch();

                $urStmt = $db->prepare("INSERT INTO user_roles (user_id, role_id) VALUES (?, ?)");
                $urStmt->execute([$userId, $roleRow['id']]);

                if ($roleType === 'PARENT') {
                    $profStmt = $db->prepare("INSERT INTO parent_profiles (user_id, address, city, cnic_or_id) VALUES (?, ?, ?, ?)");
                    $profStmt->execute([$userId, $address, $city, $cnic]);
                } elseif ($roleType === 'HOSPITAL') {
                    if (empty($hospitalName) || empty($address)) {
                        throw new Exception("Hospital name and address are required.");
                    }
                    $hospStmt = $db->prepare("INSERT INTO hospital_profiles (user_id, hospital_name, address, city, location_coords, is_verified) VALUES (?, ?, ?, ?, ?, 1)");
                    $hospStmt->execute([$userId, $hospitalName, $address, $city, $coords]);
                }

                $db->commit();
                setFlash('success', 'Account created successfully! Please sign in.');
                redirect("/$folder/auth/login.php");
            }
        } catch (Exception $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            $error = "Registration failed: " . $e->getMessage();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register — VaxCare E-Vaccination</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../assets/style.css" rel="stylesheet">
</head>
<body>
<div class="auth-wrapper">
    <div class="auth-card wide">
        <div class="auth-header">
            <div class="brand-badge">
                <i class="bi bi-heart-pulse"></i>
            </div>
            <h3>Create Your Account</h3>
            <p>Join VaxCare to manage child immunizations & appointments</p>
        </div>
        <div class="auth-body">
            <?php if ($error): ?>
                <div class="alert alert-danger rounded-3 py-2 small"><i class="bi bi-exclamation-circle me-1"></i> <?= $error ?></div>
            <?php endif; ?>

            <form method="POST" action="">
                <div class="mb-3">
                    <label class="form-label">Select Account Type *</label>
                    <select name="role_type" id="role_type" class="form-select" onchange="toggleFields()" required>
                        <option value="PARENT">Parent / Guardian</option>
                        <option value="HOSPITAL">Hospital / Vaccination Center</option>
                    </select>
                </div>

                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Full Name (Contact Person) *</label>
                        <input type="text" name="full_name" class="form-control" placeholder="e.g., Ali Raza" required>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Phone Number *</label>
                        <input type="text" name="phone_number" class="form-control" placeholder="0300-1234567" required>
                    </div>
                </div>

                <!-- Hospital Specific Fields -->
                <div id="hospital_fields" style="display: none;">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Hospital Name *</label>
                            <input type="text" name="hospital_name" class="form-control" placeholder="City Care Hospital">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Location Coordinates / Map Link</label>
                            <input type="text" name="location_coords" class="form-control" placeholder="24.8607, 67.0011">
                        </div>
                    </div>
                </div>

                <!-- Parent Specific Fields -->
                <div id="parent_fields">
                    <div class="mb-3">
                        <label class="form-label">CNIC / National ID <span class="text-muted fw-normal">(Optional)</span></label>
                        <input type="text" name="cnic_or_id" class="form-control" placeholder="42101-1234567-1">
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Email Address *</label>
                        <input type="email" name="email" class="form-control" placeholder="name@example.com" required>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Password *</label>
                        <input type="password" name="password" class="form-control" placeholder="Create strong password" required>
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-4 mb-3">
                        <label class="form-label">City *</label>
                        <input type="text" name="city" class="form-control" placeholder="Karachi" required>
                    </div>
                    <div class="col-md-8 mb-3">
                        <label class="form-label">Complete Address *</label>
                        <input type="text" name="address" class="form-control" placeholder="Street, Area, Block..." required>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary w-100 mt-2">
                    Complete Registration <i class="bi bi-check2-circle ms-1"></i>
                </button>
            </form>

            <div class="text-center mt-4 pt-3 border-top">
                <span class="text-muted small">Already registered?</span>
                <a href="login.php" class="text-decoration-none fw-semibold ms-1" style="color: var(--primary);">Sign In Here</a>
            </div>
        </div>
    </div>
</div>

<script>
function toggleFields() {
    const role = document.getElementById('role_type').value;
    document.getElementById('hospital_fields').style.display = (role === 'HOSPITAL') ? 'block' : 'none';
    document.getElementById('parent_fields').style.display = (role === 'PARENT') ? 'block' : 'none';
}
</script>
</body>
</html>