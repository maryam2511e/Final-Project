<?php
require_once '../config/database.php';
require_once '../core/Auth.php';
require_once '../core/helpers.php';

Auth::requirePermission('child.manage_own');

$database = new Database();
$db = $database->getConnection();
$userId = $_SESSION['user_id'];

// Load Countries, States, Cities
$countries = $db->query("SELECT id, name FROM countries ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
$states    = $db->query("SELECT id, country_id, name FROM states ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
$cities    = $db->query("SELECT id, state_id, name FROM cities ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);

$errors = [];

// HANDLE PROFILE UPDATE
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fullName  = clean($_POST['full_name'] ?? '');
    $phone     = clean($_POST['phone_number'] ?? '');
    $countryId = (int)($_POST['country_id'] ?? 0);
    $stateId   = (int)($_POST['state_id'] ?? 0);
    $cityId    = (int)($_POST['city_id'] ?? 0);
    $address   = clean($_POST['address'] ?? '');

    if ($fullName === '') {
        $errors[] = 'Full name is required.';
    }
    if (!$countryId || !$stateId || !$cityId) {
        $errors[] = 'Country, State, and City are required.';
    }

    $cityName = '';
    if ($countryId && $stateId && $cityId) {
        $cStmt = $db->prepare("
            SELECT ct.name
            FROM cities ct
            JOIN states s ON ct.state_id = s.id
            WHERE ct.id = ? AND ct.state_id = ? AND s.country_id = ?
        ");
        $cStmt->execute([$cityId, $stateId, $countryId]);
        $cityName = $cStmt->fetchColumn();
        if (!$cityName) {
            $errors[] = 'Selected city does not belong to the selected state/country.';
        }
    }

    if (empty($errors)) {
        try {
            $db->beginTransaction();

            // 1. Update users table
            $uStmt = $db->prepare("UPDATE users SET full_name = ?, phone_number = ? WHERE id = ?");
            $uStmt->execute([$fullName, $phone, $userId]);

            // 2. Update parent_profiles table
            $pStmt = $db->prepare("
                UPDATE parent_profiles
                SET country_id = ?, state_id = ?, city_id = ?, city = ?, address = ?
                WHERE user_id = ?
            ");
            $pStmt->execute([$countryId, $stateId, $cityId, $cityName, $address, $userId]);

            $db->commit();

            // Session mein naya naam update karein
            $_SESSION['full_name'] = $fullName;
            setFlash('success', 'Your profile has been updated successfully!');
            redirect('profile.php');
        } catch (Exception $e) {
            if ($db->inTransaction()) $db->rollBack();
            $errors[] = 'Error updating profile: ' . $e->getMessage();
        }
    }
}

// Fetch Current Profile Data
$stmt = $db->prepare("
    SELECT u.full_name, u.email, u.phone_number, pp.country_id, pp.state_id, pp.city_id, pp.city, pp.address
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
            <div class="alert alert-<?= e($flash['type']) ?> rounded-3"><?= e($flash['message']) ?></div>
        <?php endif; ?>
        <?= renderErrors($errors) ?>

        <div class="card-custom p-4" style="max-width: 720px;">
            <form method="POST" novalidate>
                <div class="mb-3">
                    <label class="form-label fw-semibold">Full Name *</label>
                    <input type="text" name="full_name" class="form-control" value="<?= old($_POST, 'full_name', $profile['full_name'] ?? '') ?>">
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">Email Address</label>
                    <input type="email" class="form-control bg-light" value="<?= clean($profile['email']) ?>" readonly>
                    <small class="text-muted">Email cannot be changed.</small>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">Phone Number</label>
                    <input type="text" name="phone_number" class="form-control" value="<?= old($_POST, 'phone_number', $profile['phone_number'] ?? '') ?>" placeholder="e.g., 0300-1234567">
                </div>

                <div class="mb-3">
                    <?php
                        $defaultCountry = $profile['country_id'] ?: 1;
                        $defaultState   = $profile['state_id'] ?: '';
                        $defaultCity    = $profile['city_id'] ?: '';
                        include __DIR__ . '/../includes/location_picker.php';
                    ?>
                </div>

                <div class="mb-4">
                    <label class="form-label fw-semibold">Home Address</label>
                    <textarea name="address" class="form-control" rows="2" placeholder="Enter your address"><?= old($_POST, 'address', $profile['address'] ?? '') ?></textarea>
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