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
$cities = [
    'Karachi', 'Lahore', 'Islamabad', 'Rawalpindi', 'Faisalabad', 'Multan',
    'Peshawar', 'Quetta', 'Sialkot', 'Gujranwala', 'Hyderabad', 'Bahawalpur',
    'Sargodha', 'Sukkur', 'Abbottabad', 'Mardan', 'Rahim Yar Khan', 'Gujrat',
    'Jhelum', 'Sheikhupura', 'Kasur', 'Okara', 'Sahiwal', 'Larkana',
    'Mirpur Khas', 'Nawabshah', 'Mingora', 'Chiniot', 'Dera Ghazi Khan',
    'Muzaffarabad', 'Gilgit'
];

$errors = [];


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

         if (!in_array($roleType, ['PARENT', 'HOSPITAL'], true)) {
        $errors['role_type'] = "Invalid role selected.";
    }
    if ($fullName === '') {
        $errors['full_name'] = "Full name is required.";
    }
    if ($phone === '') {
        $errors['phone_number'] = "Phone number is required.";
    } elseif (!preg_match('/^[0-9+\-\s]{10,15}$/', $phone)) {
        $errors['phone_number'] = "Please enter a valid phone number.";
    }
    if ($roleType === 'HOSPITAL' && $hospitalName === '') {
        $errors['hospital_name'] = "Hospital name is required.";
    }
    if ($cnic !== '' && !preg_match('/^[0-9]{5}-[0-9]{7}-[0-9]{1}$/', $cnic)) {
        $errors['cnic_or_id'] = "CNIC format should be 42101-1234567-1.";
    }
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = "Please enter a valid email address.";
    }
    if (strlen($password) < 8) {
        $errors['password'] = "Password must be at least 8 characters.";
    }
    if ($city === '') {
        $errors['city'] = "Please select a city.";
    }
    if ($address === '') {
        $errors['address'] = "Complete address is required.";
    }

    if (empty($errors)) {
        try {
            $checkStmt = $db->prepare("SELECT id FROM users WHERE email = ?");
            $checkStmt->execute([$email]);
            if ($checkStmt->fetch()) {
                $errors['email'] = "Email is already registered.";
            } else {
                $db->beginTransaction();

                $hashedPassword = password_hash($password, PASSWORD_BCRYPT);
                $userStmt = $db->prepare("INSERT INTO users (full_name, email, password_hash, phone_number) VALUES (?, ?, ?, ?)");
                $userStmt->execute([$fullName, $email, $hashedPassword, $phone]);
                $userId = $db->lastInsertId();

                $roleStmt = $db->prepare("SELECT id FROM roles WHERE name = ?");
                $roleStmt->execute([$roleType]);
                $roleRow = $roleStmt->fetch();
                if (!$roleRow) {
                    throw new Exception("Selected role is not configured.");
                }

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
                <div class="alert alert-danger rounded-3 py-2 small"><i class="bi bi-exclamation-circle me-1"></i> <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>

            <?php endif; ?>

            <form method="POST" action="" id="registerForm" novalidate>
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
                       <select name="city" id="city" class="form-select <?= isset($errors['city']) ? 'is-invalid' : '' ?>">
    <option value="">Select City</option>
    <?php foreach ($cities as $c): ?>
        <option value="<?= htmlspecialchars($c, ENT_QUOTES, 'UTF-8') ?>" <?= (($city ?? '') === $c) ? 'selected' : '' ?>>
            <?= htmlspecialchars($c, ENT_QUOTES, 'UTF-8') ?>
        </option>
    <?php endforeach; ?>
</select>
<?php if (isset($errors['city'])): ?>
    <div class="text-danger small mt-1"><?= htmlspecialchars($errors['city'], ENT_QUOTES, 'UTF-8') ?></div>
<?php endif; ?>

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
    const hospBox = document.getElementById('hospital_fields');
    const hospInput = document.querySelector('input[name="hospital_name"]');
    const isHospital = (role === 'HOSPITAL');

    hospBox.style.display = isHospital ? 'block' : 'none';
    document.getElementById('parent_fields').style.display = isHospital ? 'none' : 'block';
    if (hospInput) hospInput.required = isHospital;
}
document.getElementById('registerForm').addEventListener('submit', function (e) {
    let valid = true;
    const clearErr = (name) => {
        const el = this.querySelector(`[name="${name}"]`);
        if (!el) return;
        el.classList.remove('is-invalid');
        const next = el.nextElementSibling;
        if (next && next.classList.contains('js-err')) next.remove();
    };
    const setErr = (name, msg) => {
        const el = this.querySelector(`[name="${name}"]`);
        if (!el) return;
        valid = false;
        el.classList.add('is-invalid');
        let next = el.nextElementSibling;
        if (!next || !next.classList.contains('js-err')) {
            next = document.createElement('div');
            next.className = 'text-danger small mt-1 js-err';
            el.insertAdjacentElement('afterend', next);
        }
        next.textContent = msg;
    };

    ['full_name','phone_number','hospital_name','cnic_or_id','email','password','city','address'].forEach(clearErr);

    const role = this.role_type.value;
    if (!this.full_name.value.trim()) setErr('full_name', 'Full name is required.');
    if (!/^[0-9+\-\s]{10,15}$/.test(this.phone_number.value.trim())) setErr('phone_number', 'Please enter a valid phone number.');
    if (role === 'HOSPITAL' && !this.hospital_name.value.trim()) setErr('hospital_name', 'Hospital name is required.');
    const cnicVal = this.cnic_or_id.value.trim();
    if (cnicVal && !/^[0-9]{5}-[0-9]{7}-[0-9]{1}$/.test(cnicVal)) setErr('cnic_or_id', 'CNIC format should be 42101-1234567-1.');
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(this.email.value.trim())) setErr('email', 'Please enter a valid email address.');
    if (this.password.value.length < 8) setErr('password', 'Password must be at least 8 characters.');
    if (!this.city.value) setErr('city', 'Please select a city.');
    if (!this.address.value.trim()) setErr('address', 'Complete address is required.');

    if (!valid) e.preventDefault();
});


</script>
</body>
</html>