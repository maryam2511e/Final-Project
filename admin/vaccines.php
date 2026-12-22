<?php
require_once '../config/database.php';
require_once '../core/Auth.php';
require_once '../core/helpers.php';

if (!Auth::check() || Auth::role() !== 'ADMIN') {
    http_response_code(403);
    die("<h3>403 Forbidden: Only Admin can access this page.</h3>");
}

$database = new Database();
$db = $database->getConnection();

// Search / Filter by vaccine name, hospital, city, state, or country
$search = trim($_GET['search'] ?? '');
$statusFilter = $_GET['status'] ?? '';

// Master Vaccines List with total hospitals having stock
$summaryStmt = $db->query("
    SELECT 
        v.id,
        v.name,
        v.description,
        v.recommended_age_days,
        SUM(CASE WHEN hv.availability_status = 'AVAILABLE' AND hv.stock_quantity > 0 THEN 1 ELSE 0 END) AS available_hospitals,
        COALESCE(SUM(hv.stock_quantity), 0) AS total_stock
    FROM vaccines v
    LEFT JOIN hospital_vaccines hv ON hv.vaccine_id = v.id
    GROUP BY v.id
    ORDER BY v.recommended_age_days ASC
");
$vaccineSummary = $summaryStmt->fetchAll();

// Detailed Hospital-wise Vaccine Availability (with Country, State, City)
$sql = "
    SELECT 
        v.name AS vaccine_name,
        v.recommended_age_days,
        v.description AS vaccine_desc,
        hp.hospital_name,
        hp.city,
        co.name AS country_name,
        st.name AS state_name,
        ct.name AS city_name,
        COALESCE(hv.stock_quantity, 0) AS stock_quantity,
        COALESCE(hv.availability_status, 'UNAVAILABLE') AS availability_status,
        hv.updated_at
    FROM vaccines v
    CROSS JOIN hospital_profiles hp
    LEFT JOIN countries co ON hp.country_id = co.id
    LEFT JOIN states st ON hp.state_id = st.id
    LEFT JOIN cities ct ON hp.city_id = ct.id
    LEFT JOIN hospital_vaccines hv ON hv.vaccine_id = v.id AND hv.hospital_id = hp.id
    WHERE 1=1
";
$params = [];

if ($search !== '') {
    $sql .= " AND (v.name LIKE ? OR hp.hospital_name LIKE ? OR hp.city LIKE ? OR ct.name LIKE ? OR st.name LIKE ? OR co.name LIKE ?)";
    $like = "%$search%";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

if ($statusFilter === 'available') {
    $sql .= " AND (hv.availability_status = 'AVAILABLE' AND hv.stock_quantity > 0)";
} elseif ($statusFilter === 'unavailable') {
    $sql .= " AND (hv.availability_status IS NULL OR hv.availability_status = 'UNAVAILABLE' OR hv.stock_quantity <= 0)";
}

$sql .= " ORDER BY v.recommended_age_days ASC, hp.hospital_name ASC";
$dStmt = $db->prepare($sql);
$dStmt->execute($params);
$details = $dStmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Vaccine Availability — VaxCare Admin</title>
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
                <h5 class="mb-0 fw-bold">Vaccine List & Availability</h5>
                <small class="text-muted">View vaccine stock status (Available / Unavailable) across all hospitals</small>
            </div>
            <span class="badge-soft-info"><i class="bi bi-shield-check me-1"></i> <?= clean($_SESSION['full_name']) ?></span>
        </div>

        <!-- Master Vaccine Summary -->
        <div class="card-custom mb-4">
            <div class="card-custom-header">
                <span><i class="bi bi-capsule me-2 text-primary"></i>Master Vaccine Summary</span>
            </div>
            <div class="table-responsive">
                <table class="table mb-0">
                    <thead>
                        <tr>
                            <th>Vaccine Name</th>
                            <th>Recommended Age</th>
                            <th>Total Stock</th>
                            <th>Hospitals Available</th>
                            <th>Overall Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($vaccineSummary as $vs): ?>
                            <tr>
                                <td>
                                    <span class="fw-bold"><?= clean($vs['name']) ?></span><br>
                                    <small class="text-muted"><?= clean($vs['description']) ?></small>
                                </td>
                                <td><?= e(formatRecommendedAge((int)$vs['recommended_age_days'])) ?></td>
                                <td><strong><?= (int)$vs['total_stock'] ?></strong> doses</td>
                                <td><?= (int)$vs['available_hospitals'] ?> hospital(s)</td>
                                <td>
                                    <?php if ($vs['total_stock'] > 0 && $vs['available_hospitals'] > 0): ?>
                                        <span class="badge-soft-success">Available</span>
                                    <?php else: ?>
                                        <span class="badge-soft-danger">Unavailable</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Filter Bar -->
        <div class="card-custom p-3 mb-4">
            <form method="GET" class="row g-2">
                <div class="col-md-6">
                    <input type="text" name="search" class="form-control" placeholder="Search vaccine, hospital, city, state or country..." value="<?= clean($search) ?>">
                </div>
                <div class="col-md-4">
                    <select name="status" class="form-select">
                        <option value="">All Statuses</option>
                        <option value="available" <?= $statusFilter === 'available' ? 'selected' : '' ?>>Available Only</option>
                        <option value="unavailable" <?= $statusFilter === 'unavailable' ? 'selected' : '' ?>>Unavailable Only</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-primary w-100"><i class="bi bi-filter me-1"></i> Filter</button>
                </div>
            </form>
        </div>

        <!-- Hospital-wise Availability Table -->
        <div class="card-custom">
            <div class="card-custom-header">
                <span><i class="bi bi-hospital me-2 text-primary"></i>Hospital-wise Vaccine Availability</span>
            </div>
            <div class="table-responsive">
                <table class="table mb-0">
                    <thead>
                        <tr>
                            <th>Vaccine</th>
                            <th>Hospital</th>
                            <th>Location</th>
                            <th>Stock Qty</th>
                            <th>Status</th>
                            <th>Last Updated</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($details)): ?>
                            <tr><td colspan="6" class="text-center text-muted py-4">No matching records found.</td></tr>
                        <?php else: foreach ($details as $d): ?>
                            <?php $isAvail = ($d['availability_status'] === 'AVAILABLE' && $d['stock_quantity'] > 0); ?>
                            <tr>
                                <td>
                                    <span class="fw-semibold"><?= clean($d['vaccine_name']) ?></span><br>
                                    <small class="text-muted">Age: <?= e(formatRecommendedAge((int)$d['recommended_age_days'])) ?></small>
                                </td>
                                <td><?= clean($d['hospital_name']) ?></td>
                                <td><?= e($d['city_name'] ?: $d['city']) ?><?= $d['state_name'] ? ', ' . e($d['state_name']) : '' ?><?= $d['country_name'] ? ', ' . e($d['country_name']) : '' ?></td>
                                <td><?= (int)$d['stock_quantity'] ?></td>
                                <td>
                                    <?php if ($isAvail): ?>
                                        <span class="badge-soft-success">Available</span>
                                    <?php else: ?>
                                        <span class="badge-soft-danger">Unavailable</span>
                                    <?php endif; ?>
                                </td>
                                <td><small class="text-muted"><?= $d['updated_at'] ? date('d M Y, h:i A', strtotime($d['updated_at'])) : 'Not updated' ?></small></td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>
</div>
</body>
</html>