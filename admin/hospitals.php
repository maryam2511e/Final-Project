<?php
require_once '../config/database.php';
require_once '../core/Auth.php';
require_once '../core/helpers.php';
require_once '../core/Mailer.php';

Auth::requirePermission('hospital.view_all');

$database = new Database();
$db = $database->getConnection();

// Load Countries, States, Cities
$countries = $db->query("SELECT id, name FROM countries ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
$states    = $db->query("SELECT id, country_id, name FROM states ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
$cities    = $db->query("SELECT id, state_id, name FROM cities ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);

// HANDLE APPROVE / UNAPPROVE HOSPITAL
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'toggle_approve') {
    Auth::requirePermission('hospital.update');
    $hospitalId = (int)$_POST['hospital_id'];
    $userId     = (int)$_POST['user_id'];
    $status     = (int)($_POST['status'] ?? 0) === 1 ? 1 : 0;

    $db->prepare("UPDATE hospital_profiles SET is_verified = ? WHERE id = ?")->execute([$status, $hospitalId]);
    $db->prepare("UPDATE users SET is_approved = ? WHERE id = ?")->execute([$status, $userId]);
    setFlash('success', $status ? 'Hospital approved successfully!' : 'Hospital unapproved.');
    redirect('hospitals.php');
}

// HANDLE ADD HOSPITAL
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add') {
    Auth::requirePermission('hospital.create');
    $hospitalName = clean($_POST['hospital_name'] ?? '');
    $contactName  = clean($_POST['full_name'] ?? '');
    $email        = trim($_POST['email'] ?? '');
    $phone        = clean($_POST['phone_number'] ?? '');
    $countryId    = (int)($_POST['country_id'] ?? 0);
    $stateId      = (int)($_POST['state_id'] ?? 0);
    $cityId       = (int)($_POST['city_id'] ?? 0);
    $address      = clean($_POST['address'] ?? '');
    $coords       = clean($_POST['location_coords'] ?? '');

    $errors = [];
    if ($hospitalName === '') $errors[] = 'Hospital name is required.';
    if ($contactName === '') $errors[] = 'Contact person name is required.';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Valid email is required.';
    if ($phone === '') $errors[] = 'Phone number is required.';
    if (!$countryId || !$stateId || !$cityId) $errors[] = 'Country, State, and City are required.';
    if ($address === '') $errors[] = 'Address is required.';

    $cityName = '';
    if ($countryId && $stateId && $cityId) {
        $cStmt = $db->prepare("SELECT ct.name FROM cities ct JOIN states s ON ct.state_id = s.id WHERE ct.id = ? AND ct.state_id = ? AND s.country_id = ?");
        $cStmt->execute([$cityId, $stateId, $countryId]);
        $cityName = $cStmt->fetchColumn();
        if (!$cityName) $errors[] = 'Selected city does not belong to the selected state/country.';
    }

    if (!empty($errors)) {
        setFlash('danger', implode(' ', $errors));
        redirect('hospitals.php');
    }

    try {
        $tempPassword = generateTempPassword(10);
        $hashed = password_hash($tempPassword, PASSWORD_DEFAULT);

        $db->beginTransaction();
        $uStmt = $db->prepare("INSERT INTO users (full_name, email, password_hash, phone_number, is_active, is_approved, must_change_password) VALUES (?, ?, ?, ?, 1, 1, 1)");
        $uStmt->execute([$contactName, $email, $hashed, $phone]);
        $userId = $db->lastInsertId();

        $rStmt = $db->prepare("SELECT id FROM roles WHERE name = 'HOSPITAL'");
        $rStmt->execute();
        $roleId = $rStmt->fetchColumn();

        $db->prepare("INSERT INTO user_roles (user_id, role_id) VALUES (?, ?)")->execute([$userId, $roleId]);

        $hStmt = $db->prepare("
            INSERT INTO hospital_profiles (user_id, hospital_name, address, country_id, state_id, city_id, city, location_coords, is_verified, entry_origin)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, 'ADMIN')
        ");
        $hStmt->execute([$userId, $hospitalName, $address, $countryId, $stateId, $cityId, $cityName, $coords]);

        $db->commit();
        sendWelcomeOtpEmail($email, $contactName, $tempPassword, 'HOSPITAL', false);
        setFlash('success', 'Hospital added and auto-approved! One-time password sent via email.');
    } catch (Exception $e) {
        if ($db->inTransaction()) $db->rollBack();
        setFlash('danger', 'Error: ' . $e->getMessage());
    }
    redirect('hospitals.php');
}

// HANDLE UPDATE HOSPITAL (never resets is_verified / is_approved / entry_origin)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update') {
    Auth::requirePermission('hospital.update');
    $id           = (int)$_POST['hospital_id'];
    $hospitalName = clean($_POST['hospital_name'] ?? '');
    $countryId    = (int)($_POST['country_id'] ?? 0);
    $stateId      = (int)($_POST['state_id'] ?? 0);
    $cityId       = (int)($_POST['city_id'] ?? 0);
    $address      = clean($_POST['address'] ?? '');
    $coords       = clean($_POST['location_coords'] ?? '');

    $cityName = '';
    if ($cityId && $stateId) {
        $cStmt = $db->prepare("SELECT name FROM cities WHERE id = ? AND state_id = ?");
        $cStmt->execute([$cityId, $stateId]);
        $cityName = $cStmt->fetchColumn() ?: '';
    }

    if ($hospitalName === '' || $address === '' || !$countryId || !$stateId || !$cityId || $cityName === '') {
        setFlash('danger', 'Please fill in all required hospital and location fields.');
        redirect('hospitals.php');
    }

    $stmt = $db->prepare("
        UPDATE hospital_profiles
        SET hospital_name = ?, country_id = ?, state_id = ?, city_id = ?, city = ?, address = ?, location_coords = ?
        WHERE id = ?
    ");
    $stmt->execute([$hospitalName, $countryId, $stateId, $cityId, $cityName, $address, $coords, $id]);
    setFlash('success', 'Hospital updated successfully!');
    redirect('hospitals.php');
}

// HANDLE DELETE HOSPITAL
if (isset($_GET['delete'])) {
    Auth::requirePermission('hospital.delete');
    $userId = (int)$_GET['delete'];
    $stmt = $db->prepare("DELETE FROM users WHERE id = ?"); // Cascades to hospital_profiles
    $stmt->execute([$userId]);
    setFlash('success', 'Hospital deleted successfully!');
    redirect('hospitals.php');
}

// Fetch All Hospitals
$hospitals = $db->query("
    SELECT hp.*, u.full_name AS contact_person, u.email, u.phone_number, u.is_approved,
           co.name AS country_name, st.name AS state_name, ct.name AS city_name
    FROM hospital_profiles hp
    JOIN users u ON hp.user_id = u.id
    LEFT JOIN countries co ON hp.country_id = co.id
    LEFT JOIN states st ON hp.state_id = st.id
    LEFT JOIN cities ct ON hp.city_id = ct.id
    ORDER BY hp.created_at DESC
")->fetchAll();

$flash = getFlash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Manage Hospitals — VaxCare Admin</title>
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
                <h5 class="mb-0 fw-bold">Manage Hospitals</h5>
                <small class="text-muted">Add, update, approve, or remove vaccination centers</small>
            </div>
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addHospitalModal">
                <i class="bi bi-plus-lg me-1"></i> Add Hospital
            </button>
        </div>

        <?php if ($flash): ?>
            <div class="alert alert-<?= e($flash['type']) ?> rounded-3"><?= e($flash['message']) ?></div>
        <?php endif; ?>

        <div class="card-custom">
            <div class="table-responsive">
                <table class="table mb-0">
                    <thead>
                        <tr>
                            <th>Hospital Name</th>
                            <th>Contact Person</th>
                            <th>Email / Phone</th>
                            <th>Location</th>
                            <th>Origin</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($hospitals)): ?>
                            <tr><td colspan="7" class="text-center text-muted py-4">No hospitals registered yet.</td></tr>
                        <?php else: foreach ($hospitals as $h): ?>
                            <tr>
                                <td class="fw-bold"><?= clean($h['hospital_name']) ?></td>
                                <td><?= clean($h['contact_person']) ?></td>
                                <td><?= clean($h['email']) ?><br><small class="text-muted"><?= clean($h['phone_number']) ?></small></td>
                                <td>
                                    <strong><?= e($h['city_name'] ?: $h['city']) ?></strong><?= $h['state_name'] ? ', ' . e($h['state_name']) : '' ?><?= $h['country_name'] ? ', ' . e($h['country_name']) : '' ?>
                                    <br><small class="text-muted"><?= clean($h['address']) ?></small>
                                </td>
                                <td><span class="badge-soft-info"><?= e($h['entry_origin'] ?? 'USER') ?></span></td>
                                <td>
                                    <?php if ($h['is_verified'] && $h['is_approved']): ?>
                                        <span class="badge-soft-success">Approved</span>
                                    <?php else: ?>
                                        <span class="badge-soft-warning">Pending</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-nowrap">
                                    <form method="POST" class="d-inline">
                                        <input type="hidden" name="action" value="toggle_approve">
                                        <input type="hidden" name="hospital_id" value="<?= (int)$h['id'] ?>">
                                        <input type="hidden" name="user_id" value="<?= (int)$h['user_id'] ?>">
                                        <input type="hidden" name="status" value="<?= ($h['is_verified'] && $h['is_approved']) ? 0 : 1 ?>">
                                        <button type="submit" class="btn btn-sm <?= ($h['is_verified'] && $h['is_approved']) ? 'btn-outline-warning' : 'btn-success' ?> me-1" title="Toggle Approval">
                                            <i class="bi <?= ($h['is_verified'] && $h['is_approved']) ? 'bi-x-circle' : 'bi-check-circle' ?>"></i>
                                        </button>
                                    </form>
                                    <button class="btn btn-sm btn-outline-primary me-1" data-bs-toggle="modal" data-bs-target="#editModal<?= (int)$h['id'] ?>">
                                        <i class="bi bi-pencil"></i>
                                    </button>
                                    <a href="hospitals.php?delete=<?= (int)$h['user_id'] ?>" class="btn btn-sm btn-outline-danger" onclick="return confirm('Delete this hospital?')">
                                        <i class="bi bi-trash"></i>
                                    </a>
                                </td>
                            </tr>

                            <!-- Edit Modal -->
                            <div class="modal fade" id="editModal<?= (int)$h['id'] ?>" tabindex="-1">
                                <div class="modal-dialog modal-lg">
                                    <form method="POST" class="modal-content" novalidate>
                                        <input type="hidden" name="action" value="update">
                                        <input type="hidden" name="hospital_id" value="<?= (int)$h['id'] ?>">
                                        <div class="modal-header">
                                            <h5 class="modal-title">Edit Hospital</h5>
                                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                        </div>
                                        <div class="modal-body">
                                            <div class="mb-3">
                                                <label class="form-label">Hospital Name *</label>
                                                <input type="text" name="hospital_name" class="form-control" value="<?= clean($h['hospital_name']) ?>">
                                            </div>
                                            <div class="row g-2 mb-3 loc-group">
                                                <div class="col-md-4">
                                                    <label class="form-label">Country *</label>
                                                    <select name="country_id" class="form-select loc-country">
                                                        <option value="">-- Select Country --</option>
                                                        <?php foreach ($countries as $c): ?>
                                                            <option value="<?= (int)$c['id'] ?>" <?= ($h['country_id'] ?: 1) == $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                </div>
                                                <div class="col-md-4">
                                                    <label class="form-label">State / Province *</label>
                                                    <select name="state_id" class="form-select loc-state">
                                                        <option value="">-- Select State --</option>
                                                        <?php foreach ($states as $s): ?>
                                                            <option value="<?= (int)$s['id'] ?>" data-country="<?= (int)$s['country_id'] ?>" <?= $h['state_id'] == $s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                </div>
                                                <div class="col-md-4">
                                                    <label class="form-label">City *</label>
                                                    <input type="text" class="form-control form-control-sm mb-1 loc-city-search" placeholder="Search city (e.g. K)...">
                                                    <select name="city_id" class="form-select loc-city">
                                                        <option value="">-- Select City --</option>
                                                        <?php foreach ($cities as $ct): ?>
                                                            <option value="<?= (int)$ct['id'] ?>" data-state="<?= (int)$ct['state_id'] ?>" <?= $h['city_id'] == $ct['id'] ? 'selected' : '' ?>><?= e($ct['name']) ?></option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                </div>
                                            </div>
                                            <div class="mb-3">
                                                <label class="form-label">Address *</label>
                                                <textarea name="address" class="form-control"><?= clean($h['address']) ?></textarea>
                                            </div>
                                            <div class="mb-3">
                                                <label class="form-label">Coordinates / Map Link</label>
                                                <input type="text" name="location_coords" class="form-control" value="<?= clean($h['location_coords']) ?>">
                                            </div>
                                        </div>
                                        <div class="modal-footer">
                                            <button type="submit" class="btn btn-primary">Save Changes</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>
</div>

<!-- Add Hospital Modal -->
<div class="modal fade" id="addHospitalModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form method="POST" class="modal-content" novalidate>
            <input type="hidden" name="action" value="add">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">Add New Hospital (Auto-Approved)</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Hospital Name *</label>
                        <input type="text" name="hospital_name" class="form-control">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Contact Person Name *</label>
                        <input type="text" name="full_name" class="form-control">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Email *</label>
                        <input type="email" name="email" class="form-control">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Phone Number *</label>
                        <input type="text" name="phone_number" class="form-control">
                    </div>
                    <div class="col-12 mb-3">
                        <div class="alert alert-info py-2 mb-0 small">
                            <i class="bi bi-envelope-check me-1"></i> A secure one-time password will be automatically generated and emailed to the hospital.
                        </div>
                    </div>
                </div>
                <div class="row g-2 mb-3 loc-group">
                    <div class="col-md-4">
                        <label class="form-label">Country *</label>
                        <select name="country_id" class="form-select loc-country">
                            <option value="">-- Select Country --</option>
                            <?php foreach ($countries as $c): ?>
                                <option value="<?= (int)$c['id'] ?>" <?= $c['id'] == 1 ? 'selected' : '' ?>><?= e($c['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">State / Province *</label>
                        <select name="state_id" class="form-select loc-state">
                            <option value="">-- Select State --</option>
                            <?php foreach ($states as $s): ?>
                                <option value="<?= (int)$s['id'] ?>" data-country="<?= (int)$s['country_id'] ?>"><?= e($s['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">City *</label>
                        <input type="text" class="form-control form-control-sm mb-1 loc-city-search" placeholder="Search city (e.g. K)...">
                        <select name="city_id" class="form-select loc-city">
                            <option value="">-- Select City --</option>
                            <?php foreach ($cities as $ct): ?>
                                <option value="<?= (int)$ct['id'] ?>" data-state="<?= (int)$ct['state_id'] ?>"><?= e($ct['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Address *</label>
                    <textarea name="address" class="form-control" rows="2"></textarea>
                </div>
                <div class="mb-3">
                    <label class="form-label">Location Coordinates / Map Link</label>
                    <input type="text" name="location_coords" class="form-control" placeholder="e.g., 24.8607, 67.0011">
                </div>
            </div>
            <div class="modal-footer">
                <button type="submit" class="btn btn-primary">Create Hospital</button>
            </div>
        </form>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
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