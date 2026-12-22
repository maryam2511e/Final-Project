<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../core/Auth.php';
require_once __DIR__ . '/../core/helpers.php';

$database = new Database();
$conn = $database->getConnection();
if (Auth::check()) {
    $role = strtoupper(Auth::role() ?? '');
    if (!empty($_SESSION['must_change_password'])) {
        redirect('change_password.php');
    }
    if ($role === 'ADMIN') redirect('../admin/dashboard.php');
    if ($role === 'HOSPITAL') redirect('../hospital/dashboard.php');
    redirect('../parent/dashboard.php');
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($email === '') {
        $errors[] = 'Email address is required.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    }
    if ($password === '') {
        $errors[] = 'Password is required.';
    }

    if (empty($errors)) {
        $stmt = $conn->prepare("
            SELECT u.*, r.name AS role_name, hp.is_verified AS hospital_verified
            FROM users u
            LEFT JOIN user_roles ur ON ur.user_id = u.id
            LEFT JOIN roles r ON r.id = ur.role_id
            LEFT JOIN hospital_profiles hp ON hp.user_id = u.id
            WHERE u.email = ?
            LIMIT 1
        ");
        $stmt->execute([$email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$user || !password_verify($password, $user['password_hash'])) {
            $errors[] = 'Invalid email or password.';
        } elseif (empty($user['is_active'])) {
            $errors[] = 'Your account has been deactivated. Please contact admin.';
        } else {
            $role = strtoupper($user['role_name'] ?? '');

            if ($role === 'PARENT' && empty($user['is_approved'])) {
                $errors[] = 'Your parent account is pending admin approval.';
            } elseif ($role === 'HOSPITAL' && (empty($user['is_approved']) || empty($user['hospital_verified']))) {
                $errors[] = 'Your hospital account is pending admin approval.';
            } else {
                Auth::loginUser($conn, $user);
                $_SESSION['must_change_password'] = (int)($user['must_change_password'] ?? 0);

                if ($_SESSION['must_change_password'] === 1) {
                    redirect('change_password.php');
                }
                if ($role === 'ADMIN') redirect('../admin/dashboard.php');
                if ($role === 'HOSPITAL') redirect('../hospital/dashboard.php');
                redirect('../parent/dashboard.php');
            }
        }
    }
}

$flash = getFlash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Login - VaxCare</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<div class="container py-5" style="max-width: 440px;">
  <div class="card shadow-sm">
    <div class="card-body p-4">
      <h3 class="mb-3 text-center text-success">VaxCare Login</h3>
      <?php if ($flash): ?>
        <div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
      <?php endif; ?>
      <div id="js-errors" class="alert alert-danger d-none"></div>
      <?= renderErrors($errors) ?>

      <form method="POST" novalidate id="loginForm">
        <div class="mb-3">
          <label for="email" class="form-label">Email Address</label>
          <input type="email" name="email" id="email" class="form-control" value="<?= old($_POST, 'email') ?>">
        </div>
        <div class="mb-3">
          <label for="password" class="form-label">Password</label>
          <input type="password" name="password" id="password" class="form-control">
        </div>
        <button type="submit" class="btn btn-success w-100">Login</button>
      </form>

      <div class="mt-3 d-flex justify-content-between small">
        <a href="forgot_password.php">Forgot Password?</a>
        <a href="register.php">Create an Account</a>
      </div>
    </div>
  </div>
</div>
<script>
document.getElementById('loginForm').addEventListener('submit', function(e) {
  const email = document.getElementById('email').value.trim();
  const pass  = document.getElementById('password').value;
  const box   = document.getElementById('js-errors');
  const errs  = [];
  if (!email) errs.push('Email address is required.');
  else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) errs.push('Please enter a valid email address.');
  if (!pass) errs.push('Password is required.');
  if (errs.length) {
    e.preventDefault();
    box.innerHTML = '<ul class="mb-0">' + errs.map(x => '<li>' + x + '</li>').join('') + '</ul>';
    box.classList.remove('d-none');
  }
});
</script>
</body>
</html>