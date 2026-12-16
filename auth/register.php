<?php
require_once '../config/database.php';
require_once '../core/Auth.php';
require_once '../core/helpers.php';

if (Auth::check()) {
    redirect('/vaccination-system/index.php');
}

$database = new Database();
$db = $database->getConnection();
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $roleType     = clean($_POST['role_type'] ?? ''); // 'PARENT' or 'HOSPITAL'
    $fullName     = clean($_POST['full_name'] ?? '');
    $email        = clean($_POST['email'] ?? '');
    $phone        = clean($_POST['phone_number'] ?? '');
    $password     = $_POST['password'] ?? '';
    $address      = clean($_POST['address'] ?? '');
    $city         = clean($_POST['city'] ?? '');
    
    // Role-specific fields
    $cnic         = clean($_POST['cnic_or_id'] ?? '');
    $hospitalName = clean($_POST['hospital_name'] ?? '');
    $coords       = clean($_POST['location_coords'] ?? '');

    if (empty($roleType) || empty($fullName) || empty($email) || empty($password) || empty($city)) {
        $error = "Please fill in all required fields.";
    } elseif (!in_array($roleType, ['PARENT', 'HOSPITAL'])) {
        $error = "Invalid role selected.";
    } else {
        try {
            // Check duplicate email
            $checkStmt = $db->prepare("SELECT id FROM users WHERE email = ?");
            $checkStmt->execute([$email]);
            if ($checkStmt->fetch()) {
                $error = "Email is already registered.";
            } else {
                $db->beginTransaction();

                // 1. Insert into users
                $hashedPassword = password_hash($password, PASSWORD_BCRYPT);
                $userStmt = $db->prepare("INSERT INTO users (full_name, email, password_hash, phone_number) VALUES (?, ?, ?, ?)");
                $userStmt->execute([$fullName, $email, $hashedPassword, $phone]);
                $userId = $db->lastInsertId();

                // 2. Get role_id & insert into user_roles
                $roleStmt = $db->prepare("SELECT id FROM roles WHERE name = ?");
                $roleStmt->execute([$roleType]);
                $roleRow = $roleStmt->fetch();

                $urStmt = $db->prepare("INSERT INTO user_roles (user_id, role_id) VALUES (?, ?)");
                $urStmt->execute([$userId, $roleRow['id']]);

                // 3. Insert into respective profile table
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
                setFlash('success', 'Registration successful! Please login.');
                redirect('/vaccination-system/auth/login.php');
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
    <title>Register - E-Vaccination System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-6">
            <div class="card shadow-sm">
                <div class="card-header bg-primary text-white text-center">
                    <h4 class="mb-0">Create Account</h4>
                </div>
                <div class="card-body p-4">
                    <?php if ($error): ?>
                        <div class="alert alert-danger"><?= $error ?></div>
                    <?php endif; ?>

                    <form method="POST" action="">
                        <div class="mb-3">
                            <label class="form-label fw-bold">Register As *</label>
                            <select name="role_type" id="role_type" class="form-select" onchange="toggleFields()" required>
                                <option value="PARENT">Parent</option>
                                <option value="HOSPITAL">Hospital</option>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Full Name (Contact Person) *</label>
                            <input type="text" name="full_name" class="form-control" required>
                        </div>

                        <!-- Hospital Specific Fields -->
                        <div id="hospital_fields" style="display: none;">
                            <div class="mb-3">
                                <label class="form-label">Hospital Name *</label>
                                <input type="text" name="hospital_name" class="form-control">
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Location Coordinates / Map Link</label>
                                <input type="text" name="location_coords" class="form-control" placeholder="e.g., 24.8607, 67.0011">
                            </div>
                        </div>

                        <!-- Parent Specific Fields -->
                        <div id="parent_fields">
                            <div class="mb-3">
                                <label class="form-label">CNIC / National ID</label>
                                <input type="text" name="cnic_or_id" class="form-control" placeholder="Optional">
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Email Address *</label>
                                <input type="email" name="email" class="form-control" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Phone Number *</label>
                                <input type="text" name="phone_number" class="form-control" required>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">City *</label>
                                <input type="text" name="city" class="form-control" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Password *</label>
                                <input type="password" name="password" class="form-control" required>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Full Address *</label>
                            <textarea name="address" class="form-control" rows="2" required></textarea>
                        </div>

                        <button type="submit" class="btn btn-primary w-100">Register</button>
                    </form>
                </div>
                <div class="card-footer text-center">
                    Already have an account? <a href="login.php">Login here</a>
                </div>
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