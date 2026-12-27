<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../core/helpers.php';
require_once __DIR__ . '/../core/Mailer.php';
$database = new Database();
$conn = $database->getConnection();
$errors = [];
$countries = $conn->query("SELECT id, name FROM countries ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
$states    = $conn->query("SELECT id, country_id, name FROM states ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
$cities    = $conn->query("SELECT id, state_id, name FROM cities ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $role         = strtoupper(trim($_POST['role'] ?? 'PARENT'));
    $fullName     = trim($_POST['full_name'] ?? '');
    $email        = trim($_POST['email'] ?? '');
    $phone        = trim($_POST['phone_number'] ?? '');
    $address      = trim($_POST['address'] ?? '');
    $countryId    = (int)($_POST['country_id'] ?? 0);
    $stateId      = (int)($_POST['state_id'] ?? 0);
    $cityId       = (int)($_POST['city_id'] ?? 0);
    $cnic         = trim($_POST['cnic_or_id'] ?? '');
    $hospitalName = trim($_POST['hospital_name'] ?? '');
    $coords       = trim($_POST['location_coords'] ?? '');

    if ($fullName === '') {
        $errors[] = 'Full name is required.';
    } elseif (!preg_match('/^[A-Za-z\s]+$/', $fullName)) {
        $errors[] = 'Full name can only contain alphabets and spaces.';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'A valid email address is required.';
    }
    if ($phone === '') {
        $errors[] = 'Phone number is required.';
    } elseif (!preg_match('/^[0-9]{10,15}$/', normalizePhone($phone))) {
        $errors[] = 'Phone number must contain 10 to 15 digits.';
    }
    if ($address === '') {
        $errors[] = 'Address is required.';
    }
    if (!$countryId || !$stateId || !$cityId) {
        $errors[] = 'Country, State, and City are required.';
    }
    if ($role === 'PARENT') {
        if ($cnic === '') {
            $errors[] = 'CNIC / ID is required for parents.';
        } else {
            [$cnicValid, $cnicErr] = validateCNIC($cnic);
            if (!$cnicValid) $errors[] = $cnicErr;
        }
    }
    if ($role === 'HOSPITAL') {
        if ($hospitalName === '') {
            $errors[] = 'Hospital name is required.';
        } elseif (!isValidHospitalName($hospitalName)) {
            $errors[] = 'Hospital name cannot contain only numbers (must include letters).';
        }
    }

    $cityName = '';
    if ($countryId && $stateId && $cityId) {
        $stmt = $conn->prepare("
            SELECT ct.name
            FROM cities ct
            JOIN states s ON s.id = ct.state_id
            WHERE ct.id = ? AND ct.state_id = ? AND s.country_id = ?
        ");
        $stmt->execute([$cityId, $stateId, $countryId]);
        $cityName = $stmt->fetchColumn();
        if (!$cityName) $errors[] = 'Selected city does not match the selected state/country.';
    }

    if (empty($errors)) {
        $chk = $conn->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
        $chk->execute([$email]);
        if ($chk->fetch()) {
            $errors[] = 'An account with this email already exists.';
        }
        if (isPhoneDuplicate($conn, $phone)) {
            $errors[] = 'This phone number is already registered. Duplicate phone numbers are not allowed.';
        }
    }

    if (empty($errors)) {
        $tempPassword = generateTempPassword(10);
        $hash = password_hash($tempPassword, PASSWORD_DEFAULT);
        $conn->beginTransaction();
        try {
            $uStmt = $conn->prepare("
                INSERT INTO users (full_name, email, password_hash, phone_number, is_active, is_approved, must_change_password)
                VALUES (?, ?, ?, ?, 1, 0, 1)
            ");
            $uStmt->execute([$fullName, $email, $hash, normalizePhone($phone)]);
            $userId = (int)$conn->lastInsertId();

            $rStmt = $conn->prepare("SELECT id FROM roles WHERE name = ? LIMIT 1");
            $rStmt->execute([$role]);
            $roleId = (int)$rStmt->fetchColumn();
            $conn->prepare("INSERT INTO user_roles (user_id, role_id) VALUES (?, ?)")->execute([$userId, $roleId]);

            if ($role === 'PARENT') {
                $conn->prepare("
                    INSERT INTO parent_profiles (user_id, address, country_id, state_id, city_id, city, cnic_or_id)
                    VALUES (?, ?, ?, ?, ?, ?, ?)
                ")->execute([$userId, $address, $countryId, $stateId, $cityId, $cityName, $cnic]);
            } else {
                $conn->prepare("
                    INSERT INTO hospital_profiles (user_id, hospital_name, address, country_id, state_id, city_id, city, location_coords, is_verified, entry_origin)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, 'USER')
                ")->execute([$userId, $hospitalName, $address, $countryId, $stateId, $cityId, $cityName, $coords]);
            }
            $conn->commit();
            sendWelcomeOtpEmail($email, $fullName, $tempPassword, $role, true);
            setFlash('success', 'Registration successful! Your temporary password has been emailed to you. Please wait for Admin approval before logging in.');
            redirect('login.php');
        } catch (Exception $e) {
            $conn->rollBack();
            $errors[] = 'Registration failed: ' . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Register - VaxCare</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="../assets/style.css" rel="stylesheet">
</head>
<body>
<div class="auth-wrapper">
  <div class="auth-card wide">
    <div class="auth-header">
      <div class="brand-badge"><i class="bi bi-shield-plus"></i>+</div>
      <h3>Create Account</h3>
      <p>Register as a Parent or Hospital on VaxCare</p>
    </div>
    <div class="auth-body">
      <div id="js-errors" class="alert alert-danger d-none"></div>
      <?= renderErrors($errors) ?>
      <form method="POST" novalidate id="registerForm">
        <div class="mb-3">
          <label for="role" class="form-label">Register As</label>
          <select name="role" id="role" class="form-select">
            <option value="PARENT" <?= old($_POST, 'role', 'PARENT') === 'PARENT' ? 'selected' : '' ?>>Parent</option>
            <option value="HOSPITAL" <?= old($_POST, 'role') === 'HOSPITAL' ? 'selected' : '' ?>>Hospital</option>
          </select>
        </div>
        <div class="row g-3 mb-3">
          <div class="col-md-6">
            <label for="full_name" class="form-label">Full Name *</label>
            <input type="text" name="full_name" id="full_name" class="form-control" value="<?= old($_POST, 'full_name') ?>">
          </div>
          <div class="col-md-6">
            <label for="email" class="form-label">Email Address *</label>
            <input type="email" name="email" id="email" class="form-control" value="<?= old($_POST, 'email') ?>">
          </div>
          <div class="col-md-6">
            <label for="phone_number" class="form-label">Phone Number *</label>
            <input type="text" name="phone_number" id="phone_number" class="form-control" placeholder="03001234567" maxlength="15" value="<?= old($_POST, 'phone_number') ?>">
          </div>
          <div class="col-md-6 parent-field">
            <label for="cnic_or_id" class="form-label">CNIC (00000-0000000-0) *</label>
            <input type="text" name="cnic_or_id" id="cnic_or_id" class="form-control cnic-input" placeholder="42101-1234567-1" maxlength="15" value="<?= old($_POST, 'cnic_or_id') ?>">
          </div>
          <div class="col-md-6 hospital-field d-none">
            <label for="hospital_name" class="form-label">Hospital Name *</label>
            <input type="text" name="hospital_name" id="hospital_name" class="form-control" value="<?= old($_POST, 'hospital_name') ?>">
          </div>
          <div class="col-md-6 hospital-field d-none">
            <label for="location_coords" class="form-label">Location Coords (Optional)</label>
            <input type="text" name="location_coords" id="location_coords" class="form-control" value="<?= old($_POST, 'location_coords') ?>">
          </div>
          <div class="col-12">
            <label for="address" class="form-label">Address *</label>
            <input type="text" name="address" id="address" class="form-control" value="<?= old($_POST, 'address') ?>">
          </div>
        </div>
        <?php
          $defaultCountry = 1;
          $defaultState = '';
          $defaultCity = '';
          include __DIR__ . '/../includes/location_picker.php';
        ?>
        <button type="submit" class="btn btn-primary w-100 mt-4">Register</button>
      </form>
      <div class="mt-3 text-center">
        <a href="login.php" class="text-decoration-none">Already have an account? Login</a>
      </div>
    </div>
  </div>
</div>
<script>
const roleSel = document.getElementById('role');
function toggleRoleFields() {
  const isHospital = roleSel.value === 'HOSPITAL';
  document.querySelectorAll('.parent-field').forEach(el => el.classList.toggle('d-none', isHospital));
  document.querySelectorAll('.hospital-field').forEach(el => el.classList.toggle('d-none', !isHospital));
}
roleSel.addEventListener('change', toggleRoleFields);
toggleRoleFields();

// Auto-format CNIC: 00000-0000000-0 (digits only)
document.querySelectorAll('.cnic-input').forEach(input => {
  input.addEventListener('input', function() {
    let digits = this.value.replace(/\D/g, '').slice(0, 13);
    let formatted = '';
    if (digits.length > 5) {
      formatted += digits.slice(0, 5) + '-';
      if (digits.length > 12) {
        formatted += digits.slice(5, 12) + '-' + digits.slice(12);
      } else {
        formatted += digits.slice(5);
      }
    } else {
      formatted = digits;
    }
    this.value = formatted;
  });
});

function validateCnicJS(cnic) {
  if (!/^\d{5}-\d{7}-\d{1}$/.test(cnic)) return 'CNIC must be 13 digits in 00000-0000000-0 format.';
  const d = cnic.replace(/-/g, '');
  if (/^(\d)\1{12}$/.test(d)) return 'CNIC cannot consist of repeated identical digits.';
  if (/(\d)\1{6,}/.test(d)) return 'CNIC cannot contain repeated digit sequences (e.g., 1111111).';
  const asc = '01234567890123456789';
  const desc = '98765432109876543210';
  for (let i = 0; i <= d.length - 6; i++) {
    const sub = d.slice(i, i + 6);
    if (asc.includes(sub) || desc.includes(sub)) {
      return 'CNIC cannot contain sequential numbers (e.g., 123456 or 654321).';
    }
  }
  return '';
}

document.getElementById('registerForm').addEventListener('submit', function(e) {
  const errs = [];
  const role = roleSel.value;
  const fullName = document.getElementById('full_name').value.trim();
  if (!fullName) errs.push('Full name is required.');
  else if (!/^[A-Za-z\s]+$/.test(fullName)) errs.push('Full name can only contain alphabets and spaces.');
  const email = document.getElementById('email').value.trim();
  if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) errs.push('A valid email address is required.');
  const phone = document.getElementById('phone_number').value.trim().replace(/\D/g, '');
  if (!phone || phone.length < 10 || phone.length > 15) errs.push('Phone number must contain 10 to 15 digits.');
  if (!document.getElementById('address').value.trim()) errs.push('Address is required.');
  if (!document.getElementById('country_id').value || !document.getElementById('state_id').value || !document.getElementById('city_id').value) {
    errs.push('Country, State, and City are required.');
  }
  if (role === 'PARENT') {
    const cnicErr = validateCnicJS(document.getElementById('cnic_or_id').value.trim());
    if (cnicErr) errs.push(cnicErr);
  }
  const hospitalName = document.getElementById('hospital_name').value.trim();
  if (role === 'HOSPITAL') {
    if (!hospitalName) errs.push('Hospital name is required.');
    else if (!/[A-Za-z]/.test(hospitalName)) errs.push('Hospital name cannot contain only numbers.');
  }
  if (errs.length) {
    e.preventDefault();
    const box = document.getElementById('js-errors');
    box.innerHTML = '<ul class="mb-0">' + errs.map(x => '<li>' + x + '</li>').join('') + '</ul>';
    box.classList.remove('d-none');
  }
});
</script>
</body>
</html>