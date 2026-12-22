<?php
require_once '../config/database.php';
require_once '../core/Auth.php';
require_once '../core/helpers.php';

Auth::requirePermission('report.view_own');

$database = new Database();
$db = $database->getConnection();

$pStmt = $db->prepare("SELECT id FROM parent_profiles WHERE user_id = ? LIMIT 1");
$pStmt->execute([$_SESSION['user_id']]);
$parentId = $pStmt->fetchColumn();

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
    WHERE c.parent_id = ?
    ORDER BY vr.administered_date DESC
");
$stmt->execute([$parentId]);
$records = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Vaccination History — VaxCare Parent</title>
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
                <h5 class="mb-0 fw-bold">Child Vaccination History</h5>
                <small class="text-muted">Official immunization records of your children</small>
            </div>
            <button onclick="window.print()" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-printer me-1"></i> Print History
            </button>
        </div>

        <div class="card-custom">
            <div class="table-responsive">
                <table class="table mb-0">
                    <thead>
                        <tr>
                            <th>Child Name</th>
                            <th>Vaccine</th>
                            <th>Hospital</th>
                            <th>Date & Time</th>
                            <th>Batch #</th>
                            <th>Remarks</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($records)): ?>
                            <tr><td colspan="6" class="text-center text-muted py-4">No completed vaccinations recorded yet.</td></tr>
                        <?php else: foreach ($records as $r): ?>
                            <tr>
                                <td class="fw-bold"><?= clean($r['child_name']) ?></td>
                                <td>
                                    <span class="badge-soft-success"><?= clean($r['vaccine_name']) ?></span><br>
                                    <small class="text-muted">Age: <?= e(formatRecommendedAge((int)$r['recommended_age_days'])) ?></small>
                                </td>
                                <td><?= clean($r['hospital_name']) ?></td>
                                <td><?= date('d M Y', strtotime($r['administered_date'])) ?><br><small class="text-muted"><?= date('h:i A', strtotime($r['administered_time'])) ?></small></td>
                                <td><?= clean($r['batch_number'] ?: 'N/A') ?></td>
                                <td><?= clean($r['remarks'] ?: '—') ?></td>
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