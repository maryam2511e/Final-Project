<?php
require_once '../config/database.php';
require_once '../core/Auth.php';
require_once '../core/helpers.php';
if (!Auth::check() || Auth::role() !== 'HOSPITAL') {
    http_response_code(403);
    die("<h3>403 Forbidden: Only Hospital accounts can access this page.</h3>");
}
$database = new Database();
$db = $database->getConnection();
$userId = (int)$_SESSION['user_id'];

$countries = $db->query("SELECT id, name FROM countries ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
$states    = $db->query("SELECT id, country_id, name FROM states ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
$cities    = $db->query("SELECT id, state_id, name FROM cities ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $hospitalName = trim($_POST['hospital_name'] ?? '');
    $contactName  = trim($_POST['full_name'] ?? '');
    $phone        = trim($_POST['phone_number'] ?? '');
    $countryId    = (int)($_POST['country_id'] ?? 0);
    $stateId      = (int)($_POST['state_id'] ?? 0);
    $cityId       = (int)($_POST['city_id'] ?? 0);
    $address      = trim($_POST['address'] ?? '');
    $coords       = trim($_POST['location_coords'] ?? '');

    if ($hospitalName === '' || !isValidHospitalName($hospitalName)) {
        $errors[] = 'Hospital name is required and cannot contain only numbers.';
    }
    if ($contactName === '' || !preg_match('/^[A-Za-z\s]+$/', $contactName)) {
        $errors[] = 'Contact person name is required (letters and spaces only).';
    }
    if ($phone === '' || !preg_match('/^[0-9]{10,15}$/', normalizePhone($phone))) {
        $errors[] = 'Valid phone number (10–15 digits) is required.';
    } elseif (isPhoneDuplicate($db, $phone, $userId)) {
        $errors[] = 'This phone number is already used by another account.';
    }
    if (!$countryId || !$stateId || !$cityId) {
        $errors[] = 'Country, State, and City are required.';
    }
    if ($address === '') {
        $errors[] = 'Address is required.';
    }

    $cityName = '';
    if ($countryId && $stateId && $cityId) {
        $cStmt = $db->prepare("
            SELECT ct.name FROM cities ct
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
            $db->prepare("UPDATE users SET full_name = ?, phone_number = ? WHERE id = ?")
               ->execute([clean($contactName), normalizePhone($phone), $userId]);
            $db->prepare("
                UPDATE hospital_profiles
                SET hospital_name = ?, address = ?, country_id = ?, state_id = ?, city_id = ?, city = ?, location_coords = ?
                WHERE user_id = ?
            ")->execute([clean($hospitalName), clean($address), $countryId, $stateId, $cityId, clean($cityName), clean($coords), $userId]);
            $db->commit();
            $_SESSION['full_name'] = clean($contactName);
            setFlash('success', 'Hospital profile updated successfully!');
            redirect('profile.php');
        } catch (Exception $e) {
            if ($db->inTransaction()) $db->rollBack();
            $errors[] = 'Error updating hospital profile: ' . $e->getMessage();
        }
    }
}

$stmt = $db->prepare("
    SELECT hp.*, u.full_name, u.email, u.phone_number
    FROM hospital_profiles hp
    JOIN users u ON hp.user_id = u.id
    WHERE hp.user_id = ?
    LIMIT 1
");
$stmt->execute([$userId]);
$h = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$h) {
    die("Hospital profile not found.");
}
$flash = getFlash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Edit Hospital — VaxCare</title>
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
                <h5 class="mb-0 fw-bold">Edit Hospital Details</h5>
                <small class="text-muted">Update your hospital information and location</small>
            </div>
            <span class="badge-soft-info"><i class="bi bi-hospital me-1"></i> <?= clean($h['hospital_name']) ?></span>
        </div>

        <?php if ($flash): ?>
            <div class="alert alert-<?= e($flash['type']) ?> rounded-3"><?= e($flash['message']) ?></div>
        <?php endif; ?>
        <?= renderErrors($errors) ?>

        <div class="card-custom p-4" style="max-width: 820px;">
            <form method="POST" novalidate>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Hospital Name *</label>
                        <input type="text" name="hospital_name" class="form-control" value="<?= old($_POST, 'hospital_name', $h['hospital_name']) ?>" required>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Contact Person Name *</label>
                        <input type="text" name="full_name" class="form-control" value="<?= old($_POST, 'full_name', $h['full_name']) ?>" required>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Email</label>
                        <input type="email" class="form-control bg-light" value="<?= e($h['email']) ?>" readonly>
                        <small class="text-muted">Email cannot be changed.</small>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Phone Number *</label>
                        <input type="text" name="phone_number" class="form-control" value="<?= old($_POST, 'phone_number', $h['phone_number']) ?>" required>
                    </div>
                </div>
                <div class="row g-2 mb-3 loc-group">
                    <div class="col-md-4">
                        <label class="form-label">Country *</label>
                        <select name="country_id" class="form-select loc-country" required>
                            <option value="">-- Select Country --</option>
                            <?php foreach ($countries as $c): ?>
                                <option value="<?= (int)$c['id'] ?>" <?= (int)($h['country_id'] ?: 1) === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">State / Province *</label>
                        <select name="state_id" class="form-select loc-state" required>
                            <option value="">-- Select State --</option>
                            <?php foreach ($states as $s): ?>
                                <option value="<?= (int)$s['id'] ?>" data-country="<?= (int)$s['country_id'] ?>" <?= (int)$h['state_id'] === (int)$s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">City *</label>
                        <input type="text" class="form-control form-control-sm mb-1 loc-city-search" placeholder="Search city (e.g. K)...">
                        <select name="city_id" class="form-select loc-city" required>
                            <option value="">-- Select City --</option>
                            <?php foreach ($cities as $ct): ?>
                                <option value="<?= (int)$ct['id'] ?>" data-state="<?= (int)$ct['state_id'] ?>" <?= (int)$h['city_id'] === (int)$ct['id'] ? 'selected' : '' ?>><?= e($ct['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Address *</label>
                    <textarea name="address" class="form-control" rows="2" required><?= old($_POST, 'address', $h['address']) ?></textarea>
                </div>
                <div class="mb-4">
                    <label class="form-label">Location Coordinates / Map Link</label>
                    <input type="text" name="location_coords" class="form-control" value="<?= old($_POST, 'location_coords', $h['location_coords']) ?>" placeholder="e.g., 24.8607, 67.0011">
                </div>
                <button type="submit" class="btn btn-primary">
                    <i class="bi bi-check-lg me-1"></i> Save Hospital Changes
                </button>
            </form>
        </div>
    </main>
</div>
<script>
document.querySelectorAll('.loc-group').forEach(group => {
    const country = group.querySelector('.loc-country');
    const state   = group.querySelector('.loc-state');
    const city    = group.querySelector('.loc-city');
    const search  = group.querySelector('.loc-city-search');
    function filterStates() {
        const cid = country.value;
        Array.from(state.options).forEach((opt, i) => {
            if (i === 0) return;
            opt.hidden = cid !== '' && opt.dataset.country !== cid;
        });
        filterCities();
    }
    function filterCities() {
        const sid = state.value;
        const term = (search ? search.value : '').trim().toLowerCase();
        Array.from(city.options).forEach((opt, i) => {
            if (i === 0) return;
            const matchState = sid === '' || opt.dataset.state === sid;
            const text = opt.text.toLowerCase();
            const matchText = term === '' || text.startsWith(term) || text.includes(term);
            opt.hidden = !(matchState && matchText);
        });
    }
    country.addEventListener('change', filterStates);
    state.addEventListener('change', filterCities);
    if (search) search.addEventListener('input', filterCities);
    filterStates();
});
</script>
</body>
</html>