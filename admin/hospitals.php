<?php
require_once '../config/database.php';
require_once '../core/Auth.php';
require_once '../core/helpers.php';
require_once '../core/Mailer.php';
Auth::requirePermission('hospital.view_all');
$database = new Database();
$db = $database->getConnection();

$countries = $db->query("SELECT id, name FROM countries ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
$states    = $db->query("SELECT id, country_id, name FROM states ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
$cities    = $db->query("SELECT id, state_id, name FROM cities ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);

// HANDLE APPROVE / UNAPPROVE HOSPITAL
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'toggle_approve') {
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
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add') {
    Auth::requirePermission('hospital.create');
    $hospitalName = trim($_POST['hospital_name'] ?? '');
    $contactName  = trim($_POST['full_name'] ?? '');
    $email        = trim($_POST['email'] ?? '');
    $phone        = trim($_POST['phone_number'] ?? '');
    $countryId    = (int)($_POST['country_id'] ?? 0);
    $stateId      = (int)($_POST['state_id'] ?? 0);
    $cityId       = (int)($_POST['city_id'] ?? 0);
    $address      = trim($_POST['address'] ?? '');
    $coords       = trim($_POST['location_coords'] ?? '');

    $errors = [];
    if ($hospitalName === '' || !isValidHospitalName($hospitalName)) $errors[] = 'Hospital name is required and cannot contain only numbers.';
    if ($contactName === '' || !preg_match('/^[A-Za-z\s]+$/', $contactName)) $errors[] = 'Valid contact person name is required.';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Valid email is required.';
    if ($phone === '' || !preg_match('/^[0-9]{10,15}$/', normalizePhone($phone))) {
        $errors[] = 'Valid phone number (10–15 digits) is required.';
    } elseif (isPhoneDuplicate($db, $phone)) {
        $errors[] = 'This phone number is already registered in the system.';
    }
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
        $uStmt->execute([clean($contactName), $email, $hashed, normalizePhone($phone)]);
        $userId = $db->lastInsertId();
        $rStmt = $db->prepare("SELECT id FROM roles WHERE name = 'HOSPITAL'");
        $rStmt->execute();
        $roleId = $rStmt->fetchColumn();
        $db->prepare("INSERT INTO user_roles (user_id, role_id) VALUES (?, ?)")->execute([$userId, $roleId]);
        $hStmt = $db->prepare("
            INSERT INTO hospital_profiles (user_id, hospital_name, address, country_id, state_id, city_id, city, location_coords, is_verified, entry_origin)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, 'ADMIN')
        ");
        $hStmt->execute([$userId, clean($hospitalName), clean($address), $countryId, $stateId, $cityId, clean($cityName), clean($coords)]);
        $db->commit();
        sendWelcomeOtpEmail($email, $contactName, $tempPassword, 'HOSPITAL', false);
        setFlash('success', 'Hospital added and auto-approved! One-time password sent via email.');
    } catch (Exception $e) {
        if ($db->inTransaction()) $db->rollBack();
        setFlash('danger', 'Error: ' . $e->getMessage());
    }
    redirect('hospitals.php');
}

// HANDLE UPDATE HOSPITAL
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update') {
    Auth::requirePermission('hospital.update');
    $id           = filter_var($_POST['hospital_id'] ?? null, FILTER_VALIDATE_INT);
    $userId       = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT);
    $hospitalName = trim($_POST['hospital_name'] ?? '');
    $contactName  = trim($_POST['full_name'] ?? '');
    $phone        = trim($_POST['phone_number'] ?? '');
    $countryId    = (int)($_POST['country_id'] ?? 0);
    $stateId      = (int)($_POST['state_id'] ?? 0);
    $cityId       = (int)($_POST['city_id'] ?? 0);
    $address      = trim($_POST['address'] ?? '');
    $coords       = trim($_POST['location_coords'] ?? '');

    $errors = [];
    if (!$id || !$userId) $errors[] = 'Invalid hospital selected.';
    if ($hospitalName === '' || !isValidHospitalName($hospitalName)) $errors[] = 'Hospital name cannot contain only numbers.';
    if ($contactName === '' || !preg_match('/^[A-Za-z\s]+$/', $contactName)) $errors[] = 'Valid contact person name is required.';
    if ($phone === '' || !preg_match('/^[0-9]{10,15}$/', normalizePhone($phone))) {
        $errors[] = 'Valid phone number (10–15 digits) is required.';
    } elseif (isPhoneDuplicate($db, $phone, $userId)) {
        $errors[] = 'This phone number is already used by another account.';
    }
    if (!$countryId || !$stateId || !$cityId) $errors[] = 'Country, State, and City are required.';
    if ($address === '') $errors[] = 'Address is required.';

    $cityName = '';
    if ($countryId && $stateId && $cityId) {
        $cStmt = $db->prepare("SELECT ct.name FROM cities ct JOIN states st ON st.id = ct.state_id WHERE ct.id = ? AND ct.state_id = ? AND st.country_id = ?");
        $cStmt->execute([$cityId, $stateId, $countryId]);
        $cityName = $cStmt->fetchColumn() ?: '';
        if ($cityName === '') $errors[] = 'Invalid Country, State, or City selection.';
    }

    if (!empty($errors)) {
        setFlash('danger', implode(' ', $errors));
        redirect('hospitals.php');
    }

    try {
        $db->beginTransaction();
        $db->prepare("UPDATE users SET full_name = ?, phone_number = ? WHERE id = ?")
           ->execute([clean($contactName), normalizePhone($phone), $userId]);
        $db->prepare("
            UPDATE hospital_profiles
            SET hospital_name = ?, country_id = ?, state_id = ?, city_id = ?, city = ?, address = ?, location_coords = ?
            WHERE id = ?
        ")->execute([clean($hospitalName), $countryId, $stateId, $cityId, clean($cityName), clean($address), clean($coords), $id]);
        $db->commit();
        setFlash('success', 'Hospital details updated successfully!');
    } catch (Exception $e) {
        if ($db->inTransaction()) $db->rollBack();
        setFlash('danger', 'Error updating hospital details.');
    }
    redirect('hospitals.php');
}

// HANDLE DELETE HOSPITAL
if (isset($_GET['delete'])) {
    Auth::requirePermission('hospital.delete');
    $userId = (int)$_GET['delete'];
    $stmt = $db->prepare("DELETE FROM users WHERE id = ?");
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

// Pre-fetch vaccine stocks per hospital
$stockRows = $db->query("
    SELECT hv.hospital_id, v.name AS vaccine_name, v.recommended_age_days, hv.stock_quantity, hv.availability_status, hv.updated_at
    FROM hospital_vaccines hv
    JOIN vaccines v ON hv.vaccine_id = v.id
    ORDER BY v.recommended_age_days ASC
")->fetchAll();
$hospitalStocks = [];
foreach ($stockRows as $sr) {
    $hospitalStocks[$sr['hospital_id']][] = $sr;
}

// Pre-fetch appointments/requests history per hospital
$reqRows = $db->query("
    SELECT a.*, c.full_name AS child_name, u.full_name AS parent_name, v.name AS vaccine_name
    FROM appointments a
    JOIN children c ON a.child_id = c.id
    JOIN parent_profiles pp ON c.parent_id = pp.id
    JOIN users u ON pp.user_id = u.id
    JOIN vaccines v ON a.vaccine_id = v.id
    ORDER BY a.created_at DESC
")->fetchAll();
$hospitalRequests = [];
foreach ($reqRows as $rr) {
    $hospitalRequests[$rr['hospital_id']][] = $rr;
}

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
                <small class="text-muted">View full details, vaccines, stock, requests history, or edit hospitals</small>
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
                        <?php else: foreach ($hospitals as $h):
                            $hid = (int)$h['id'];
                            $stocks = $hospitalStocks[$hid] ?? [];
                            $reqs   = $hospitalRequests[$hid] ?? [];
                        ?>
                            <tr>
                                <td class="fw-bold"><?= clean($h['hospital_name']) ?></td>
                                <td><?= clean($h['contact_person']) ?></td>
                                <td><?= clean($h['email']) ?><br><small class="text-muted"><?= clean($h['phone_number']) ?></small></td>
                                <td>
                                    <strong><?= e($h['city_name'] ?: $h['city']) ?></strong><?= $h['state_name'] ? ', ' . e($h['state_name']) : '' ?>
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
                                    <button class="btn btn-sm btn-outline-info me-1" data-bs-toggle="modal" data-bs-target="#viewModal<?= $hid ?>" title="View Full Details">
                                        <i class="bi bi-eye"></i>
                                    </button>
                                    <form method="POST" class="d-inline">
                                        <input type="hidden" name="action" value="toggle_approve">
                                        <input type="hidden" name="hospital_id" value="<?= $hid ?>">
                                        <input type="hidden" name="user_id" value="<?= (int)$h['user_id'] ?>">
                                        <input type="hidden" name="status" value="<?= ($h['is_verified'] && $h['is_approved']) ? 0 : 1 ?>">
                                        <button type="submit" class="btn btn-sm <?= ($h['is_verified'] && $h['is_approved']) ? 'btn-outline-warning' : 'btn-success' ?> me-1" title="Toggle Approval">
                                            <i class="bi <?= ($h['is_verified'] && $h['is_approved']) ? 'bi-x-circle' : 'bi-check-circle' ?>"></i>
                                        </button>
                                    </form>
                                    <button class="btn btn-sm btn-outline-primary me-1" data-bs-toggle="modal" data-bs-target="#editModal<?= $hid ?>" title="Edit Hospital">
                                        <i class="bi bi-pencil"></i>
                                    </button>
                                    <a href="hospitals.php?delete=<?= (int)$h['user_id'] ?>" class="btn btn-sm btn-outline-danger" onclick="return confirm('Delete this hospital?')">
                                        <i class="bi bi-trash"></i>
                                    </a>
                                </td>
                            </tr>

                            <!-- View Full Hospital Details Modal -->
                            <div class="modal fade" id="viewModal<?= $hid ?>" tabindex="-1">
                                <div class="modal-dialog modal-xl">
                                    <div class="modal-content" style="background: var(--bg-body);">
                                        <div class="modal-header" style="background: var(--sidebar-bg); color: #fff;">
                                            <h5 class="modal-title fw-bold"><i class="bi bi-hospital me-2"></i><?= clean($h['hospital_name']) ?> — Complete Details</h5>
                                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                                        </div>
                                        <div class="modal-body">
                                            <div class="card-custom p-3 mb-3">
                                                <div class="row g-3 small">
                                                    <div class="col-md-4"><strong>Contact Person:</strong> <?= clean($h['contact_person']) ?></div>
                                                    <div class="col-md-4"><strong>Email:</strong> <?= clean($h['email']) ?></div>
                                                    <div class="col-md-4"><strong>Phone:</strong> <?= clean($h['phone_number']) ?></div>
                                                    <div class="col-md-6"><strong>Location:</strong> <?= e($h['city_name'] ?: $h['city']) ?>, <?= e($h['state_name']) ?>, <?= e($h['country_name']) ?></div>
                                                    <div class="col-md-6"><strong>Address:</strong> <?= clean($h['address']) ?></div>
                                                </div>
                                            </div>
                                            <div class="card-custom mb-3">
                                                <div class="card-custom-header"><i class="bi bi-capsule me-2 text-primary"></i>Vaccine Stock (<?= count($stocks) ?>)</div>
                                                <div class="table-responsive">
                                                    <table class="table mb-0">
                                                        <thead><tr><th>Vaccine</th><th>Stock Qty</th><th>Status</th><th>Last Updated</th></tr></thead>
                                                        <tbody>
                                                            <?php if (empty($stocks)): ?>
                                                                <tr><td colspan="4" class="text-center text-muted py-3">No vaccine stock updated yet.</td></tr>
                                                            <?php else: foreach ($stocks as $st): ?>
                                                                <tr>
                                                                    <td class="fw-semibold"><?= clean($st['vaccine_name']) ?></td>
                                                                    <td><?= (int)$st['stock_quantity'] ?></td>
                                                                    <td><span class="<?= ($st['availability_status'] === 'AVAILABLE' && $st['stock_quantity'] > 0) ? 'badge-soft-success' : 'badge-soft-danger' ?>"><?= clean($st['availability_status']) ?></span></td>
                                                                    <td><small class="text-muted"><?= e($st['updated_at']) ?></small></td>
                                                                </tr>
                                                            <?php endforeach; endif; ?>
                                                        </tbody>
                                                    </table>
                                                </div>
                                            </div>
                                            <div class="card-custom">
                                                <div class="card-custom-header"><i class="bi bi-calendar-check me-2 text-primary"></i>Requests & Appointments History (<?= count($reqs) ?>)</div>
                                                <div class="table-responsive">
                                                    <table class="table mb-0">
                                                        <thead><tr><th>Child / Parent</th><th>Vaccine</th><th>Date</th><th>Admin</th><th>Hospital</th><th>Vaccination</th></tr></thead>
                                                        <tbody>
                                                            <?php if (empty($reqs)): ?>
                                                                <tr><td colspan="6" class="text-center text-muted py-3">No appointment requests yet.</td></tr>
                                                            <?php else: foreach ($reqs as $r): ?>
                                                                <tr>
                                                                    <td><strong><?= clean($r['child_name']) ?></strong><br><small class="text-muted"><?= clean($r['parent_name']) ?></small></td>
                                                                    <td><?= clean($r['vaccine_name']) ?></td>
                                                                    <td><?= date('d M Y', strtotime($r['requested_date'])) ?></td>
                                                                    <td><span class="badge-soft-info"><?= e($r['admin_status']) ?></span></td>
                                                                    <td><span class="badge-soft-info"><?= e($r['hospital_status']) ?></span></td>
                                                                    <td><span class="badge-soft-success"><?= e($r['vaccination_status']) ?></span></td>
                                                                </tr>
                                                            <?php endforeach; endif; ?>
                                                        </tbody>
                                                    </table>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Edit Hospital Modal (Styled like Add Hospital) -->
                            <div class="modal fade" id="editModal<?= $hid ?>" tabindex="-1">
                                <div class="modal-dialog modal-lg">
                                    <form method="POST" class="modal-content" style="background: var(--bg-body);" novalidate>
                                        <input type="hidden" name="action" value="update">
                                        <input type="hidden" name="hospital_id" value="<?= $hid ?>">
                                        <input type="hidden" name="user_id" value="<?= (int)$h['user_id'] ?>">
                                        <div class="modal-header" style="background: var(--sidebar-bg); color: #fff;">
                                            <h5 class="modal-title fw-bold"><i class="bi bi-pencil-square me-2"></i>Edit Hospital</h5>
                                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                                        </div>
                                        <div class="modal-body">
                                            <div class="card-custom p-3">
                                                <div class="row">
                                                    <div class="col-md-6 mb-3">
                                                        <label class="form-label">Hospital Name *</label>
                                                        <input type="text" name="hospital_name" class="form-control" value="<?= e($h['hospital_name']) ?>" required>
                                                    </div>
                                                    <div class="col-md-6 mb-3">
                                                        <label class="form-label">Contact Person Name *</label>
                                                        <input type="text" name="full_name" class="form-control" value="<?= e($h['contact_person']) ?>" required>
                                                    </div>
                                                    <div class="col-md-6 mb-3">
                                                        <label class="form-label">Email</label>
                                                        <input type="email" class="form-control bg-light" value="<?= e($h['email']) ?>" readonly>
                                                    </div>
                                                    <div class="col-md-6 mb-3">
                                                        <label class="form-label">Phone Number *</label>
                                                        <input type="text" name="phone_number" class="form-control" value="<?= e($h['phone_number']) ?>" required>
                                                    </div>
                                                </div>
                                                <div class="row g-2 mb-3 loc-group">
                                                    <div class="col-md-4">
                                                        <label class="form-label">Country *</label>
                                                        <select name="country_id" class="form-select loc-country" required>
                                                            <option value="">-- Select Country --</option>
                                                            <?php foreach ($countries as $c): ?>
                                                                <option value="<?= (int)$c['id'] ?>" <?= (int)$h['country_id'] === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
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
                                                        <input type="text" class="form-control form-control-sm mb-1 loc-city-search" placeholder="Search city...">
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
                                                    <textarea name="address" class="form-control" rows="2" required><?= e($h['address']) ?></textarea>
                                                </div>
                                                <div class="mb-0">
                                                    <label class="form-label">Location Coordinates / Map Link</label>
                                                    <input type="text" name="location_coords" class="form-control" value="<?= e($h['location_coords'] ?? '') ?>">
                                                </div>
                                            </div>
                                        </div>
                                        <div class="modal-footer">
                                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                            <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg me-1"></i> Save Changes</button>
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
        <form method="POST" class="modal-content" style="background: var(--bg-body);" novalidate>
            <input type="hidden" name="action" value="add">
            <div class="modal-header" style="background: var(--sidebar-bg); color: #fff;">
                <h5 class="modal-title fw-bold">Add New Hospital (Auto-Approved)</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="card-custom p-3">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Hospital Name *</label>
                            <input type="text" name="hospital_name" class="form-control" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Contact Person Name *</label>
                            <input type="text" name="full_name" class="form-control" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Email *</label>
                            <input type="email" name="email" class="form-control" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Phone Number *</label>
                            <input type="text" name="phone_number" class="form-control" required>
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
                    <div class="mb-0">
                        <label class="form-label">Location Coordinates / Map Link</label>
                        <input type="text" name="location_coords" class="form-control" placeholder="e.g., 24.8607, 67.0011">
                    </div>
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