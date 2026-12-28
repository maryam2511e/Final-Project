<?php
require_once '../config/database.php';
require_once '../core/Auth.php';
require_once '../core/helpers.php';

Auth::requirePermission('booking.create');

$database = new Database();
$db = $database->getConnection();

$pStmt = $db->prepare("SELECT id FROM parent_profiles WHERE user_id = ? LIMIT 1");
$pStmt->execute([$_SESSION['user_id']]);
$parentId = $pStmt->fetchColumn();

// HANDLE BOOKING SUBMISSION (with Vaccine Stock Check)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $childId       = (int)($_POST['child_id'] ?? 0);
    $hospitalId    = (int)($_POST['hospital_id'] ?? 0);
    $vaccineId     = (int)($_POST['vaccine_id'] ?? 0);
    $requestedDate = trim($_POST['requested_date'] ?? '');
    $requestedTime = trim($_POST['requested_time'] ?? '');

    $errors = [];
    if (!$childId) $errors[] = 'Please select a child.';
    if (!$hospitalId) $errors[] = 'Invalid hospital selected.';
    if (!$vaccineId) $errors[] = 'Please select a vaccine.';
    if ($requestedDate === '') $errors[] = 'Please select a preferred date.';
    if ($requestedTime === '') $errors[] = 'Please select a preferred time.';

    // Child must belong to this parent
    $own = $db->prepare("SELECT id FROM children WHERE id = ? AND parent_id = ?");
    $own->execute([$childId, $parentId]);
    if ($childId && !$own->fetch()) $errors[] = 'Invalid child selected.';
    // No past dates
    if ($requestedDate !== '' && $requestedDate < date('Y-m-d')) $errors[] = 'Past date is not allowed.';

    // Verify hospital vaccine stock before inserting request
    if (empty($errors)) {
        $stockStmt = $db->prepare("
            SELECT availability_status, stock_quantity
            FROM hospital_vaccines
            WHERE hospital_id = ? AND vaccine_id = ?
            LIMIT 1
        ");
        $stockStmt->execute([$hospitalId, $vaccineId]);
        $stock = $stockStmt->fetch(PDO::FETCH_ASSOC);

        if (!$stock || $stock['availability_status'] !== 'AVAILABLE' || (int)$stock['stock_quantity'] <= 0) {
            $errors[] = 'Selected vaccine is currently out of stock at this hospital. Please choose another vaccine or hospital.';
        }
    }

    if (empty($errors)) {
        $stmt = $db->prepare("
            INSERT INTO appointments (child_id, hospital_id, vaccine_id, requested_date, requested_time, admin_status, hospital_status, vaccination_status)
            VALUES (?, ?, ?, ?, ?, 'PENDING', 'PENDING', 'PENDING')
        ");
        $stmt->execute([$childId, $hospitalId, $vaccineId, $requestedDate, $requestedTime]);
        setFlash('success', 'Appointment request submitted! Waiting for Admin or Hospital approval.');
        redirect('dashboard.php');
    } else {
        setFlash('danger', implode(' ', $errors));
    }
}

// Fetch Parent's Children
$cStmt = $db->prepare("SELECT id, full_name FROM children WHERE parent_id = ? ORDER BY full_name ASC");
$cStmt->execute([$parentId]);
$children = $cStmt->fetchAll();

// Fetch Vaccines with recommended age & description
$vaccines = $db->query("SELECT id, name, description, recommended_age_days FROM vaccines ORDER BY recommended_age_days ASC")->fetchAll();

// Search Approved Hospitals by Name, City, State, or Country
$search = trim($_GET['search'] ?? '');
if ($search !== '') {
    $hStmt = $db->prepare("
        SELECT hp.*, co.name AS country_name, st.name AS state_name, ct.name AS city_name
        FROM hospital_profiles hp
        LEFT JOIN countries co ON hp.country_id = co.id
        LEFT JOIN states st ON hp.state_id = st.id
        LEFT JOIN cities ct ON hp.city_id = ct.id
        WHERE hp.is_verified = 1
          AND (hp.hospital_name LIKE ? OR hp.city LIKE ? OR ct.name LIKE ? OR st.name LIKE ? OR co.name LIKE ?)
        ORDER BY hp.hospital_name ASC
    ");
    $like = "%$search%";
    $hStmt->execute([$like, $like, $like, $like, $like]);
    $hospitals = $hStmt->fetchAll();
} else {
    $hospitals = $db->query("
        SELECT hp.*, co.name AS country_name, st.name AS state_name, ct.name AS city_name
        FROM hospital_profiles hp
        LEFT JOIN countries co ON hp.country_id = co.id
        LEFT JOIN states st ON hp.state_id = st.id
        LEFT JOIN cities ct ON hp.city_id = ct.id
        WHERE hp.is_verified = 1
        ORDER BY hp.hospital_name ASC
    ")->fetchAll();
}

$flash = getFlash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Book Hospital — VaxCare Parent</title>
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
                <h5 class="mb-0 fw-bold">Book Hospital Appointment</h5>
                <small class="text-muted">Search approved hospitals and schedule vaccination dates for your child</small>
            </div>
        </div>

        <?php if ($flash): ?>
            <div class="alert alert-<?= e($flash['type']) ?> rounded-3"><?= e($flash['message']) ?></div>
        <?php endif; ?>

        <!-- Search Bar -->
        <div class="card-custom p-3 mb-4">
            <form method="GET" class="row g-2">
                <div class="col-md-10">
                    <input type="text" name="search" class="form-control" placeholder="Search hospital by name, city, state or country..." value="<?= clean($search) ?>">
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-primary w-100"><i class="bi bi-search me-1"></i> Search</button>
                </div>
            </form>
        </div>

        <!-- Booking Cards -->
        <div class="row g-3">
            <?php if (empty($hospitals)): ?>
                <div class="col-12"><div class="alert alert-info">No approved hospitals found matching your search.</div></div>
            <?php else: foreach ($hospitals as $h): ?>
                <div class="col-md-6">
                    <div class="stat-card h-100">
                        <h6 class="fw-bold mb-1"><i class="bi bi-hospital me-2" style="color: var(--primary);"></i><?= clean($h['hospital_name']) ?></h6>
                        <p class="text-muted small mb-3">
                            <i class="bi bi-geo-alt me-1"></i><?= clean($h['address']) ?>,
                            <strong><?= e($h['city_name'] ?: $h['city']) ?><?= $h['state_name'] ? ', ' . e($h['state_name']) : '' ?><?= $h['country_name'] ? ', ' . e($h['country_name']) : '' ?></strong>
                        </p>

                        <?php if (empty($children)): ?>
                            <a href="children.php" class="btn btn-sm btn-outline-warning">Add a child profile first to book</a>
                        <?php else: ?>
                            <form method="POST" novalidate>
                                <input type="hidden" name="hospital_id" value="<?= (int)$h['id'] ?>">
                                <div class="row g-2 mb-2">
                                    <div class="col-6">
                                        <select name="child_id" class="form-select form-select-sm">
                                            <option value="">Select Child</option>
                                            <?php foreach ($children as $c): ?>
                                                <option value="<?= (int)$c['id'] ?>"><?= clean($c['full_name']) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-6">
                                        <select name="vaccine_id" class="form-select form-select-sm">
                                            <option value="">Select Vaccine</option>
                                            <?php foreach ($vaccines as $v): ?>
                                                <option value="<?= (int)$v['id'] ?>">
                                                    <?= clean($v['name']) ?> (<?= e(formatRecommendedAge((int)$v['recommended_age_days'])) ?>)
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                                <div class="row g-2 mb-3">
                                    <div class="col-6">
                                        <input type="date" name="requested_date" class="form-control form-control-sm" min="<?= date('Y-m-d') ?>">
                                    </div>
                                    <div class="col-6">
                                        <input type="time" name="requested_time" class="form-control form-control-sm">
                                    </div>
                                </div>
                                <button type="submit" class="btn btn-sm btn-primary w-100">Request Appointment</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; endif; ?>
        </div>
    </main>
</div>
</body>
</html>