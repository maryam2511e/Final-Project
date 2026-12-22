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

// Logged-in hospital ki profile ID fetch karna
$hStmt = $db->prepare("SELECT id, hospital_name FROM hospital_profiles WHERE user_id = ? LIMIT 1");
$hStmt->execute([$_SESSION['user_id']]);
$hospital = $hStmt->fetch();

if (!$hospital) {
    die("Hospital profile not found. Please contact admin.");
}
$hospitalId = $hospital['id'];

// HANDLE HOSPITAL APPROVE / REJECT
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'review') {
    $appointmentId = (int)($_POST['appointment_id'] ?? 0);
    $decision      = strtoupper(trim($_POST['decision'] ?? ''));
    $remarks       = clean($_POST['hospital_remarks'] ?? '');

    if ($appointmentId > 0 && in_array($decision, ['APPROVED', 'REJECTED'], true)) {
        $stmt = $db->prepare("
            UPDATE appointments
            SET hospital_status = ?, reviewed_by_hospital_id = ?, hospital_remarks = ?
            WHERE id = ? AND hospital_id = ?
        ");
        $stmt->execute([$decision, $hospitalId, $remarks, $appointmentId, $hospitalId]);
        setFlash('success', "Booking request marked as $decision.");
    }
    redirect('dashboard.php');
}

// HANDLE MARK VACCINATION STATUS
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['appointment_id'], $_POST['status'])) {
    $appointmentId  = (int)$_POST['appointment_id'];
    $status         = $_POST['status']; // 'VACCINATED' or 'NOT_VACCINATED'
    $batchNo        = clean($_POST['batch_number'] ?? '');
    $administeredBy = clean($_POST['administered_by'] ?? $_SESSION['full_name']);
    $remarks        = clean($_POST['remarks'] ?? '');

    if (in_array($status, ['VACCINATED', 'NOT_VACCINATED'], true)) {
        try {
            $db->beginTransaction();

            // Verify ownership & that either Admin or Hospital approved it
            $checkStmt = $db->prepare("
                SELECT * FROM appointments 
                WHERE id = ? AND hospital_id = ? 
                  AND (admin_status = 'APPROVED' OR hospital_status = 'APPROVED')
                LIMIT 1
            ");
            $checkStmt->execute([$appointmentId, $hospitalId]);
            $appt = $checkStmt->fetch();

            if (!$appt) {
                throw new Exception("Appointment not found or not approved yet.");
            }

            if ($appt['requested_date'] > date('Y-m-d')) {
                throw new Exception("Vaccination status can only be updated on or after the appointment date (" . $appt['requested_date'] . ").");
            }

            // 1. Update appointment status
            $updStmt = $db->prepare("UPDATE appointments SET vaccination_status = ? WHERE id = ?");
            $updStmt->execute([$status, $appointmentId]);

            // 2. If VACCINATED, insert into vaccination_records and decrement stock
            if ($status === 'VACCINATED') {
                $recStmt = $db->prepare("
                    INSERT INTO vaccination_records 
                    (appointment_id, child_id, vaccine_id, hospital_id, administered_date, administered_time, batch_number, administered_by, remarks)
                    VALUES (?, ?, ?, ?, CURDATE(), CURTIME(), ?, ?, ?)
                ");
                $recStmt->execute([
                    $appointmentId,
                    $appt['child_id'],
                    $appt['vaccine_id'],
                    $hospitalId,
                    $batchNo,
                    $administeredBy,
                    $remarks
                ]);

                // Decrement vaccine stock by 1
                $db->prepare("
                    UPDATE hospital_vaccines
                    SET stock_quantity = GREATEST(stock_quantity - 1, 0)
                    WHERE hospital_id = ? AND vaccine_id = ?
                ")->execute([$hospitalId, $appt['vaccine_id']]);
            }

            $db->commit();
            setFlash('success', "Vaccination status updated to $status.");
        } catch (Exception $e) {
            if ($db->inTransaction()) $db->rollBack();
            setFlash('danger', 'Error: ' . $e->getMessage());
        }
    }
    redirect('dashboard.php');
}

// KPI Counts
$pendingStmt = $db->prepare("
    SELECT COUNT(*) FROM appointments 
    WHERE hospital_id = ? 
      AND (admin_status = 'APPROVED' OR hospital_status = 'APPROVED') 
      AND vaccination_status = 'PENDING'
");
$pendingStmt->execute([$hospitalId]);
$pendingCount = $pendingStmt->fetchColumn();

$doneStmt = $db->prepare("SELECT COUNT(*) FROM vaccination_records WHERE hospital_id = ?");
$doneStmt->execute([$hospitalId]);
$doneCount = $doneStmt->fetchColumn();

// Fetch All Appointments for this Hospital
$aStmt = $db->prepare("
    SELECT 
        a.*,
        c.full_name AS child_name,
        c.date_of_birth,
        v.name AS vaccine_name,
        v.recommended_age_days,
        v.description AS vaccine_desc,
        u.full_name AS parent_name,
        u.phone_number AS parent_phone
    FROM appointments a
    JOIN children c ON a.child_id = c.id
    JOIN parent_profiles pp ON c.parent_id = pp.id
    JOIN users u ON pp.user_id = u.id
    JOIN vaccines v ON a.vaccine_id = v.id
    WHERE a.hospital_id = ?
    ORDER BY a.requested_date ASC, a.requested_time ASC
");
$aStmt->execute([$hospitalId]);
$appointments = $aStmt->fetchAll();

$flash = getFlash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Hospital Dashboard — VaxCare</title>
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
                <h5 class="mb-0 fw-bold"><?= clean($hospital['hospital_name']) ?></h5>
                <small class="text-muted">Manage booking approvals, appointments & immunization status</small>
            </div>
            <span class="badge-soft-info"><i class="bi bi-person-circle me-1"></i> <?= clean($_SESSION['full_name']) ?></span>
        </div>

        <?php if ($flash): ?>
            <div class="alert alert-<?= e($flash['type']) ?> rounded-3"><?= e($flash['message']) ?></div>
        <?php endif; ?>

        <!-- KPI Stats -->
        <div class="row g-3 mb-4">
            <div class="col-md-6">
                <div class="stat-card">
                    <div class="text-muted small fw-semibold">Pending Approved Appointments</div>
                    <h3 class="fw-bold mt-2 mb-0 text-warning"><?= $pendingCount ?></h3>
                </div>
            </div>
            <div class="col-md-6">
                <div class="stat-card">
                    <div class="text-muted small fw-semibold">Total Vaccinations Completed</div>
                    <h3 class="fw-bold mt-2 mb-0 text-success"><?= $doneCount ?></h3>
                </div>
            </div>
        </div>

        <!-- Appointments Table -->
        <div class="card-custom">
            <div class="card-custom-header">
                <span><i class="bi bi-calendar2-check me-2 text-primary"></i>Appointments & Requests</span>
            </div>
            <div class="table-responsive">
                <table class="table mb-0">
                    <thead>
                        <tr>
                            <th>Child / Parent</th>
                            <th>Vaccine</th>
                            <th>Scheduled Date & Time</th>
                            <th>Approval</th>
                            <th>Vaccination</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($appointments)): ?>
                            <tr><td colspan="6" class="text-center text-muted py-4">No appointments found yet.</td></tr>
                        <?php else: foreach ($appointments as $a):
                            $hospStatus  = $a['hospital_status'] ?? 'PENDING';
                            $isApproved  = ($a['admin_status'] === 'APPROVED' || $hospStatus === 'APPROVED');
                            $isRejected  = ($a['admin_status'] === 'REJECTED' || $hospStatus === 'REJECTED');
                            $dateArrived = ($a['requested_date'] <= date('Y-m-d'));
                        ?>
                            <tr>
                                <td>
                                    <span class="fw-bold"><?= clean($a['child_name']) ?></span><br>
                                    <small class="text-muted"><?= clean($a['parent_name']) ?> (<?= clean($a['parent_phone']) ?>)</small>
                                </td>
                                <td>
                                    <span class="badge-soft-info"><?= clean($a['vaccine_name']) ?></span><br>
                                    <small class="text-muted">Age: <?= e(formatRecommendedAge((int)$a['recommended_age_days'])) ?></small>
                                </td>
                                <td><?= date('d M Y', strtotime($a['requested_date'])) ?><br><small class="text-muted"><?= date('h:i A', strtotime($a['requested_time'])) ?></small></td>
                                <td>
                                    <small>
                                        Admin: <strong><?= e($a['admin_status']) ?></strong><br>
                                        Hospital: <strong><?= e($hospStatus) ?></strong>
                                    </small>
                                </td>
                                <td>
                                    <?php if ($a['vaccination_status'] === 'VACCINATED'): ?>
                                        <span class="badge-soft-success">Vaccinated</span>
                                    <?php elseif ($a['vaccination_status'] === 'NOT_VACCINATED'): ?>
                                        <span class="badge-soft-danger">Not Vaccinated</span>
                                    <?php else: ?>
                                        <span class="badge-soft-warning">Pending</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if (!$isApproved && !$isRejected): ?>
                                        <form method="POST" class="d-flex gap-1">
                                            <input type="hidden" name="action" value="review">
                                            <input type="hidden" name="appointment_id" value="<?= (int)$a['id'] ?>">
                                            <button type="submit" name="decision" value="APPROVED" class="btn btn-sm btn-success" title="Approve">
                                                <i class="bi bi-check-lg"></i> Approve
                                            </button>
                                            <button type="submit" name="decision" value="REJECTED" class="btn btn-sm btn-danger" title="Reject">
                                                <i class="bi bi-x-lg"></i>
                                            </button>
                                        </form>
                                    <?php elseif ($isRejected): ?>
                                        <small class="text-danger">Rejected</small>
                                    <?php elseif ($a['vaccination_status'] === 'PENDING' && $dateArrived): ?>
                                        <button class="btn btn-sm btn-success me-1" data-bs-toggle="modal" data-bs-target="#vaccinateModal<?= (int)$a['id'] ?>">
                                            <i class="bi bi-check2-circle"></i> Mark Vaccinated
                                        </button>
                                        <form method="POST" class="d-inline">
                                            <input type="hidden" name="appointment_id" value="<?= (int)$a['id'] ?>">
                                            <button type="submit" name="status" value="NOT_VACCINATED" class="btn btn-sm btn-outline-danger" onclick="return confirm('Mark as Not Vaccinated?')">
                                                <i class="bi bi-x-circle"></i>
                                            </button>
                                        </form>

                                        <!-- Vaccinate Modal -->
                                        <div class="modal fade" id="vaccinateModal<?= (int)$a['id'] ?>" tabindex="-1">
                                            <div class="modal-dialog">
                                                <form method="POST" class="modal-content">
                                                    <input type="hidden" name="appointment_id" value="<?= (int)$a['id'] ?>">
                                                    <input type="hidden" name="status" value="VACCINATED">
                                                    <div class="modal-header">
                                                        <h5 class="modal-title fw-bold">Complete Vaccination</h5>
                                                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                    </div>
                                                    <div class="modal-body">
                                                        <p class="small text-muted mb-3">Recording <strong><?= clean($a['vaccine_name']) ?></strong> for <strong><?= clean($a['child_name']) ?></strong></p>
                                                        <div class="mb-3">
                                                            <label class="form-label">Batch Number</label>
                                                            <input type="text" name="batch_number" class="form-control" placeholder="e.g., BTX-2026-09">
                                                        </div>
                                                        <div class="mb-3">
                                                            <label class="form-label">Administered By (Doctor/Nurse)</label>
                                                            <input type="text" name="administered_by" class="form-control" value="<?= clean($_SESSION['full_name']) ?>">
                                                        </div>
                                                        <div class="mb-3">
                                                            <label class="form-label">Remarks (Optional)</label>
                                                            <textarea name="remarks" class="form-control" rows="2" placeholder="No adverse reaction observed..."></textarea>
                                                        </div>
                                                    </div>
                                                    <div class="modal-footer">
                                                        <button type="submit" class="btn btn-success">Save & Complete</button>
                                                    </div>
                                                </form>
                                            </div>
                                        </div>
                                    <?php elseif ($a['vaccination_status'] === 'PENDING' && !$dateArrived): ?>
                                        <span class="badge-soft-warning">Wait until <?= date('d M Y', strtotime($a['requested_date'])) ?></span>
                                    <?php else: ?>
                                        <small class="text-muted">Completed</small>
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

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>