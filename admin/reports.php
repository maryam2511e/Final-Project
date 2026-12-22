<?php
require_once '../config/database.php';
require_once '../core/Auth.php';
require_once '../core/helpers.php';

Auth::requirePermission('report.view_all');

$database = new Database();
$db = $database->getConnection();

$startDate = $_GET['start_date'] ?? date('Y-m-01');
$endDate   = $_GET['end_date'] ?? date('Y-m-d');

$stmt = $db->prepare("
    SELECT 
        vr.*,
        c.full_name AS child_name,
        v.name AS vaccine_name,
        v.recommended_age_days,
        hp.hospital_name
    FROM vaccination_records vr
    JOIN children c ON vr.child_id = c.id
    JOIN vaccines v ON vr.vaccine_id = v.id
    JOIN hospital_profiles hp ON vr.hospital_id = hp.id
    WHERE vr.administered_date BETWEEN ? AND ?
    ORDER BY vr.administered_date DESC, vr.administered_time DESC
");
$stmt->execute([$startDate, $endDate]);
$records = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Vaccination Reports — VaxCare Admin</title>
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
                <h5 class="mb-0 fw-bold">Date-Wise Vaccination Report</h5>
                <small class="text-muted">Filter and review completed immunizations</small>
            </div>
            <button onclick="window.print()" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-printer me-1"></i> Print Report
            </button>
        </div>

        <div class="card-custom mb-4 p-3">
            <form method="GET" class="row g-3 align-items-end">
                <div class="col-md-4">
                    <label class="form-label">Start Date</label>
                    <input type="date" name="start_date" class="form-control" value="<?= clean($startDate) ?>" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label">End Date</label>
                    <input type="date" name="end_date" class="form-control" value="<?= clean($endDate) ?>" required>
                </div>
                <div class="col-md-4">
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="bi bi-funnel me-1"></i> Filter Report
                    </button>
                </div>
            </form>
        </div>

        <div class="card-custom">
            <div class="table-responsive">
                <table class="table mb-0">
                    <thead>
                        <tr>
                            <th>Date & Time</th>
                            <th>Child Name</th>
                            <th>Vaccine</th>
                            <th>Hospital</th>
                            <th>Batch #</th>
                            <th>Administered By</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($records)): ?>
                            <tr><td colspan="6" class="text-center text-muted py-4">No vaccination records found for selected dates.</td></tr>
                        <?php else: foreach ($records as $r): ?>
                            <tr>
                                <td><?= date('d M Y', strtotime($r['administered_date'])) ?><br><small class="text-muted"><?= date('h:i A', strtotime($r['administered_time'])) ?></small></td>
                                <td class="fw-bold"><?= clean($r['child_name']) ?></td>
                                <td>
                                    <span class="badge-soft-success"><?= clean($r['vaccine_name']) ?></span><br>
                                    <small class="text-muted">Age: <?= e(formatRecommendedAge((int)$r['recommended_age_days'])) ?></small>
                                </td>
                                <td><?= clean($r['hospital_name']) ?></td>
                                <td><?= clean($r['batch_number'] ?: 'N/A') ?></td>
                                <td><?= clean($r['administered_by'] ?: 'Staff') ?></td>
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