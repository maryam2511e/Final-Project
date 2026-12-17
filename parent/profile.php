<?php
require_once '../config/database.php';
require_once '../core/Auth.php';
require_once '../core/helpers.php';

Auth::requirePermission('child.manage_own');

$database = new Database();
$db = $database->getConnection();
$userId = $_SESSION['user_id'];

// HANDLE PROFILE UPDATE
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fullName = clean($_POST['full_name']);
    $phone    = clean($_POST['phone_number']);
    $city     = clean($_POST['city']);
    $address  = clean($_POST['address']);

    try {
        $db->beginTransaction();

        // 1. Update users table
        $uStmt = $db->prepare("UPDATE users SET full_name = ?, phone_number = ? WHERE id = ?");
        $uStmt->execute([$fullName, $phone, $userId]);

        // 2. Update parent_profiles table
        $pStmt = $db->prepare("UPDATE parent_profiles SET city = ?, address = ? WHERE user_id = ?");
        $pStmt->execute([$city, $address, $userId]);

        $db->commit();

        // Session mein naya naam update karein
        $_SESSION['full_name'] = $fullName;
        setFlash('success', 'Your profile has been updated successfully!');
    } catch (Exception $e) {
        if ($db->inTransaction()) $db->rollBack();
        setFlash('danger', 'Error updating profile: ' . $e->getMessage());
    }
    redirect('profile.php');
}

// Fetch Current Profile Data
$stmt = $db->prepare("
    SELECT u.full_name, u.email, u.phone_number, pp.city, pp.address
    FROM users u
    LEFT JOIN parent_profiles pp ON pp.user_id = u.id
    WHERE u.id = ?
    LIMIT 1
");
$stmt->execute([$userId]);
$profile = $stmt->fetch();

$flash = getFlash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>My Profile — VaxCare Parent</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <link href="../assets/style.css" rel="stylesheet">
</head>
<body>
<div class="dashboard-layout">
    <?php include '_sidebar.php'; ?>

    <main class="main-content">
        <div class="topbar">
            <div>
                <h5 class="mb-0 fw-bold">My Profile</h5>
                <small class="text-muted">Manage your personal contact information</small>
            </div>
            <span class="badge-soft-info"><i class="bi bi-person-circle me-1"></i> <?= clean($_SESSION['full_name']) ?></span>
        </div>

        <?php if ($flash): ?>
            <div class="alert alert-<?= $flash['type'] ?> rounded-3"><?= $flash['message'] ?></div>
        <?php endif; ?>

        <div class="card-custom p-4" style="max-width: 650px;">
            <form method="POST">
                <div class="mb-3">
                    <label class="form-label fw-semibold">Full Name *</label>
                    <input type="text" name="full_name" class="form-control" value="<?= clean($profile['full_name']) ?>" required>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">Email Address</label>
                    <input type="email" class="form-control bg-light" value="<?= clean($profile['email']) ?>" readonly>
                    <small class="text-muted">Email cannot be changed.</small>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label fw-semibold">Phone Number</label>
                        <input type="text" name="phone_number" class="form-control" value="<?= clean($profile['phone_number']) ?>" placeholder="e.g., 0300-1234567">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label fw-semibold">City</label>
                        <input type="text" name="city" class="form-control" value="<?= clean($profile['city']) ?>" placeholder="e.g., Karachi">
                    </div>
                </div>
                <div class="mb-4">
                    <label class="form-label fw-semibold">Home Address</label>
                    <textarea name="address" class="form-control" rows="2" placeholder="Enter your address"><?= clean($profile['address']) ?></textarea>
                </div>
                <button type="submit" class="btn btn-primary">
                    <i class="bi bi-save me-1"></i> Save Profile Changes
                </button>
            </form>
        </div>
    </main>
</div>
</body>
</html>