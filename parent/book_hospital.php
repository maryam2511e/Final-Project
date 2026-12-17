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

// HANDLE BOOKING SUBMISSION
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $childId       = (int)$_POST['child_id'];
    $hospitalId    = (int)$_POST['hospital_id'];
    $vaccineId     = (int)$_POST['vaccine_id'];
    $requestedDate = $_POST['requested_date'];
    $requestedTime = $_POST['requested_time'];

    if ($childId && $hospitalId && $vaccineId && $requestedDate && $requestedTime) {
        $stmt = $db->prepare("
            INSERT INTO appointments (child_id, hospital_id, vaccine_id, requested_date, requested_time)
            VALUES (?, ?, ?, ?, ?)
        ");
        $stmt->execute([$childId, $hospitalId, $vaccineId, $requestedDate, $requestedTime]);
        setFlash('success', 'Appointment request submitted! Waiting for Admin approval.');
        redirect('dashboard.php');
    } else {
        setFlash('danger', 'Please fill in all fields.');
    }
}

// Fetch Parent's Children
$cStmt = $db->prepare("SELECT id, full_name FROM children WHERE parent_id = ? ORDER BY full_name ASC");
$cStmt->execute([$parentId]);
$children = $cStmt->fetchAll();

// Fetch Vaccines
$vaccines = $db->query("SELECT id, name, recommended_age_days FROM vaccines ORDER BY recommended_age_days ASC")->fetchAll();

// Search Hospitals by City or Name
$search = trim($_GET['search'] ?? '');
if ($search) {
    $hStmt = $db->prepare("SELECT * FROM hospital_profiles WHERE hospital_name LIKE ? OR city LIKE ? ORDER BY hospital_name ASC");
    $hStmt->execute(["%$search%", "%$search%"]);
    $hospitals = $hStmt->fetchAll();
} else {
    $hospitals = $db->query("SELECT * FROM hospital_profiles ORDER BY hospital_name ASC")->fetchAll();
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
                <small class="text-muted">Search hospitals and schedule vaccination dates for your child</small>
            </div>
        </div>

        <?php if ($flash): ?>
            <div class="alert alert-<?= $flash['type'] ?> rounded-3"><?= $flash['message'] ?></div>
        <?php endif; ?>

        <!-- Search Bar -->
        <div class="card-custom p-3 mb-4">
            <form method="GET" class="row g-2">
                <div class="col-md-10">
                    <input type="text" name="search" class="form-control" placeholder="Search hospital by name or city..." value="<?= clean($search) ?>">
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-primary w-100"><i class="bi bi-search me-1"></i> Search</button>
                </div>
            </form>
        </div>

        <!-- Booking Cards -->
        <div class="row g-3">
            <?php if (empty($hospitals)): ?>
                <div class="col-12"><div class="alert alert-info">No hospitals found matching your search.</div></div>
            <?php else: foreach ($hospitals as $h): ?>
                <div class="col-md-6">
                    <div class="stat-card h-100">
                        <h6 class="fw-bold mb-1"><i class="bi bi-hospital me-2" style="color: var(--primary);"></i><?= clean($h['hospital_name']) ?></h6>
                        <p class="text-muted small mb-3"><i class="bi bi-geo-alt me-1"></i><?= clean($h['address']) ?>, <strong><?= clean($h['city']) ?></strong></p>

                        <?php if (empty($children)): ?>
                            <a href="children.php" class="btn btn-sm btn-outline-warning">Add a child profile first to book</a>
                        <?php else: ?>
                            <form method="POST">
                                <input type="hidden" name="hospital_id" value="<?= $h['id'] ?>">
                                <div class="row g-2 mb-2">
                                    <div class="col-6">
                                        <select name="child_id" class="form-select form-select-sm" required>
                                            <option value="">Select Child</option>
                                            <?php foreach ($children as $c): ?>
                                                <option value="<?= $c['id'] ?>"><?= clean($c['full_name']) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-6">
                                        <select name="vaccine_id" class="form-select form-select-sm" required>
                                            <option value="">Select Vaccine</option>
                                            <?php foreach ($vaccines as $v): ?>
                                                <option value="<?= $v['id'] ?>"><?= clean($v['name']) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                                <div class="row g-2 mb-3">
                                    <div class="col-6">
                                        <input type="date" name="requested_date" class="form-control form-control-sm" min="<?= date('Y-m-d') ?>" required>
                                    </div>
                                    <div class="col-6">
                                        <input type="time" name="requested_time" class="form-control form-control-sm" required>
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