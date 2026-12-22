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
$flash = getFlash();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if (empty($email) || empty($password)) {
        $error = "Please enter both email and password.";
    } else {
        $stmt = $db->prepare("SELECT * FROM users WHERE email = ? AND is_active = 1 LIMIT 1");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password_hash'])) {
            Auth::loginUser($db, $user);
            redirect("/$folder/index.php");
        } else {
            $error = "Invalid email, password, or inactive account.";
            $errors['email'] = ' ';
            $errors['password'] = 'Invalid email or password.';

        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login — VaxCare E-Vaccination</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../assets/style.css" rel="stylesheet">
</head>
<body>
<div class="auth-wrapper">
    <div class="auth-card">
        <div class="auth-header">
            <div class="brand-badge">
                <i class="bi bi-shield-plus"></i>
            </div>
            <h3>Welcome Back</h3>
            <p>Sign in to VaxCare Immunization Portal</p>
        </div>
        <div class="auth-body">
           <?php if (!empty($flash) && is_array($flash)): ?>
    <div class="alert alert-<?= htmlspecialchars($flash['type'] ?? 'info', ENT_QUOTES, 'UTF-8') ?> rounded-3 py-2 small">
        <?= htmlspecialchars($flash['message'] ?? '', ENT_QUOTES, 'UTF-8') ?>
    </div>
<?php endif; ?>


            <?php if ($error): ?>
                <div class="alert alert-danger rounded-3 py-2 small"><i class="bi bi-exclamation-circle me-1"></i> <?= $error ?></div>
            <?php endif; ?>

          <form method="POST" action="" id="loginForm" novalidate>

                <div class="mb-3">
                    <label class="form-label">Email Address</label>
                    <div class="input-group">
                        <span class="input-group-text bg-light border-end-0"><i class="bi bi-envelope text-muted"></i></span>
                        <input type="email" name="email" class="form-control border-start-0" placeholder="name@example.com" required>
                    </div>
                </div>

                <div class="mb-4">
                    <label class="form-label">Password</label>
                    <div class="input-group">
                        <span class="input-group-text bg-light border-end-0"><i class="bi bi-lock text-muted"></i></span>
                        <input type="password" name="password" class="form-control border-start-0" placeholder="••••••••" required>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary w-100">
                    Sign In <i class="bi bi-arrow-right ms-1"></i>
                </button>
            </form>

            <div class="text-center mt-4 pt-3 border-top">
                <span class="text-muted small">Don't have an account?</span>
                <a href="register.php" class="text-decoration-none fw-semibold ms-1" style="color: var(--primary);">Create Account</a>
            </div>
        </div>
    </div>
</div>
<script>
document.getElementById('loginForm').addEventListener('submit', function (e) {
    let ok = true;
    this.querySelectorAll('.js-err').forEach(el => el.remove());
    this.querySelectorAll('.is-invalid').forEach(el => el.classList.remove('is-invalid'));

    const showErr = (name, msg) => {
        ok = false;
        const input = this.querySelector(`[name="${name}"]`);
        if (!input) return;
     if (name === 'email' || name === 'password') input.value = '';

        input.classList.add('is-invalid');
        const box = input.closest('.mb-3, .mb-4');
        if (box) box.insertAdjacentHTML('beforeend', `<div class="text-danger small mt-1 js-err">${msg}</div>`);
    };

    const emailVal = this.email.value.trim();
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(emailVal)) {
        showErr('email', 'Please enter a valid email address.');
    }
   if (!this.password.value || document.querySelector('.alert-danger')) {
    showErr('password', 'Please enter a valid password.');
}

    if (!ok) e.preventDefault();
});
</script>

</body>
</html>