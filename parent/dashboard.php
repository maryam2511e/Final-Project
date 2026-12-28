<?php
require_once '../config/database.php';
require_once '../core/Auth.php';
require_once '../core/helpers.php';

Auth::requirePermission('child.manage_own');

$database = new Database();
$db =$database->getConnection();

// Logged-in parent ki profile ID fetch karna
$pStmt =$db->prepare("SELECT id FROM parent_profiles WHERE user_id = ? LIMIT 1");
$pStmt->execute([$_SESSION['user_id']]);
$parentId =$pStmt->fetchColumn();

if (!$parentId) {
    die("Parent profile not found. Please contact admin.");
}

// KPI Counts
$cStmt =$db->prepare("SELECT COUNT(*) FROM children WHERE parent_id = ?");
$cStmt->execute([$parentId]);
$totalChildren =$cStmt->fetchColumn();

$bStmt =$db->prepare("
    SELECT COUNT(*) FROM appointments a
    JOIN children c ON a.child_id = c.id
    WHERE c.parent_id = ? AND a.admin_status = 'PENDING' AND a.hospital_status = 'PENDING'
");
$bStmt->execute([$parentId]);
$pendingBookings =$bStmt->fetchColumn();

$vStmt =$db->prepare("
    SELECT COUNT(*) FROM vaccination_records vr
    JOIN children c ON vr.child_id = c.id
    WHERE c.parent_id = ?
");
$vStmt->execute([$parentId]);
$completedShots =$vStmt->fetchColumn();

// Upcoming Vaccination Alerts (DOB + recommended_age_days)
$uStmt =$db->prepare("
    SELECT 
        c.full_name AS child_name,
        v.name AS vaccine_name,
        v.recommended_age_days,
        DATE_ADD(c.date_of_birth, INTERVAL v.recommended_age_days DAY) AS due_date,
        DATEDIFF(DATE_ADD(c.date_of_birth, INTERVAL v.recommended_age_days DAY), CURDATE()) AS days_left
    FROM children c
    CROSS JOIN vaccines v
    LEFT JOIN vaccination_records vr ON vr.child_id = c.id AND vr.vaccine_id = v.id
    WHERE c.parent_id = ?
      AND vr.id IS NULL
    ORDER BY due_date ASC
");
$uStmt->execute([$parentId]);
$upcoming =$uStmt->fetchAll();

// Recent Appointments Status
$aStmt =$db->prepare("
    SELECT a.*, c.full_name AS child_name, v.name AS vaccine_name, v.recommended_age_days, hp.hospital_name
    FROM appointments a
    JOIN children c ON a.child_id = c.id
    JOIN vaccines v ON a.vaccine_id = v.id
    JOIN hospital_profiles hp ON a.hospital_id = hp.id
    WHERE c.parent_id = ?
    ORDER BY a.created_at DESC
    LIMIT 5
");
$aStmt->execute([$parentId]);
$appointments =$aStmt->fetchAll();

$flash = getFlash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Parent Dashboard — VaxCare</title>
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
                <h5 class="mb-0 fw-bold">Parent Dashboard</h5>
                <small class="text-muted">Track your children's immunization schedule & appointments</small>
            </div>
            <span class="badge-soft-info"><i class="bi bi-person-circle me-1"></i> <?= clean($_SESSION['full_name']) ?></span>
        </div>

        <?php if ($flash): ?>
            <div class="alert alert-<?= e($flash['type']) ?> rounded-3"><?= e($flash['message']) ?></div>
        <?php endif; ?>

        <!-- KPI Stats -->
        <div class="row g-3 mb-4">
            <div class="col-md-4">
                <div class="stat-card">
                    <div class="text-muted small fw-semibold">Registered Children</div>
                    <h3 class="fw-bold mt-2 mb-0" style="color: var(--primary);"><?= $totalChildren ?></h3>
                </div>
            </div>
            <div class="col-md-4">
                <div class="stat-card">
                    <div class="text-muted small fw-semibold">Pending Appointments</div>
                    <h3 class="fw-bold mt-2 mb-0 text-warning"><?= $pendingBookings ?></h3>
                </div>
            </div>
            <div class="col-md-4">
                <div class="stat-card">
                    <div class="text-muted small fw-semibold">Completed Vaccinations</div>
                    <h3 class="fw-bold mt-2 mb-0 text-success"><?= $completedShots ?></h3>
                </div>
            </div>
        </div>

        <!-- Upcoming Vaccination Alerts -->
        <div class="card-custom mb-4">
            <div class="card-custom-header">
                <span><i class="bi bi-bell me-2 text-warning"></i>Upcoming Vaccination Alerts</span>
                <a href="book_hospital.php" class="btn btn-sm btn-primary">Book Now</a>
            </div>
            <div class="table-responsive">
                <table class="table mb-0">
                    <thead>
                        <tr>
                            <th>Child Name</th>
                            <th>Vaccine</th>
                            <th>Due Date</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($upcoming)): ?>
                            <tr><td colspan="4" class="text-center text-muted py-3">No upcoming vaccinations due. Add a child profile to get started!</td></tr>
                        <?php else: foreach ($upcoming as$u): ?>
                            <tr>
                                <td class="fw-semibold"><?= clean($u['child_name']) ?></td>
                                <td>
                                    <span class="badge-soft-info"><?= clean($u['vaccine_name']) ?></span><br>
                                    <small class="text-muted">Age: <?= e(formatRecommendedAge((int)$u['recommended_age_days'])) ?></small>
                                </td>
                                <td><?= date('d M Y', strtotime($u['due_date'])) ?></td>
                                <td>
                                    <?php if ($u['days_left'] < 0): ?>
                                        <span class="badge bg-danger">Missed (<?= abs((int)$u['days_left']) ?> days)</span>
                                    <?php elseif ($u['days_left'] <= 7): ?>
                                        <span class="badge-soft-danger">Due in <?= (int)$u['days_left'] ?> days</span>
                                    <?php else: ?>
                                        <span class="badge-soft-warning">In <?= (int)$u['days_left'] ?> days</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Recent Appointments -->
        <div class="card-custom">
            <div class="card-custom-header">
                <span><i class="bi bi-calendar-check me-2 text-primary"></i>Recent Appointment Requests</span>
            </div>
            <div class="table-responsive">
                <table class="table mb-0">
                    <thead>
                        <tr>
                            <th>Child</th>
                            <th>Hospital</th>
                            <th>Vaccine</th>
                            <th>Date & Time</th>
                            <th>Admin Status</th>
                            <th>Hospital Status</th>
                            <th>Vaccination</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($appointments)): ?>
                            <tr><td colspan="7" class="text-center text-muted py-3">No appointments booked yet.</td></tr>
                        <?php else: foreach ($appointments as$a): ?>
                            <tr>
                                <td class="fw-semibold"><?= clean($a['child_name']) ?></td>
                                <td><?= clean($a['hospital_name']) ?></td>
                                <td>
                                    <span class="badge-soft-info"><?= clean($a['vaccine_name']) ?></span><br>
                                    <small class="text-muted">Age: <?= e(formatRecommendedAge((int)$a['recommended_age_days'])) ?></small>
                                </td>
                                <td><?= date('d M Y', strtotime($a['requested_date'])) ?> <small class="text-muted"><?= date('h:i A', strtotime($a['requested_time'])) ?></small></td>
                                <td>
                                    <?php if ($a['admin_status'] === 'APPROVED'): ?>
                                        <span class="badge-soft-success">Approved</span>
                                    <?php elseif ($a['admin_status'] === 'REJECTED'): ?>
                                        <span class="badge-soft-danger">Rejected</span>
                                    <?php else: ?>
                                        <span class="badge-soft-warning">Pending</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if (($a['hospital_status'] ?? 'PENDING') === 'APPROVED'): ?>
                                        <span class="badge-soft-success">Approved</span>
                                    <?php elseif (($a['hospital_status'] ?? 'PENDING') === 'REJECTED'): ?>
                                        <span class="badge-soft-danger">Rejected</span>
                                    <?php else: ?>
                                        <span class="badge-soft-warning">Pending</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($a['vaccination_status'] === 'VACCINATED'): ?>
                                        <span class="badge-soft-success">Vaccinated</span>
                                    <?php else: ?>
                                        <span class="badge-soft-info"><?= clean($a['vaccination_status']) ?></span>
                                    <?php endif; ?>
                                </td>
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