<?php
require_once '../config/database.php';
require_once '../core/Auth.php';
require_once '../core/helpers.php';

Auth::requirePermission('booking.view_all');

$database = new Database();
$db = $database->getConnection();

// HANDLE APPROVE / REJECT
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['appointment_id'], $_POST['status'])) {
    Auth::requirePermission('booking.approve_reject');
    $appointmentId = (int)$_POST['appointment_id'];
    $status        = $_POST['status']; // 'APPROVED' or 'REJECTED'
    $remarks       = clean($_POST['admin_remarks'] ?? '');

    if (in_array($status, ['APPROVED', 'REJECTED'], true)) {
        $stmt = $db->prepare("
            UPDATE appointments 
            SET admin_status = ?, reviewed_by_admin_id = ?, admin_remarks = ?
            WHERE id = ?
        ");
        $stmt->execute([$status, $_SESSION['user_id'], $remarks, $appointmentId]);
        setFlash('success', "Booking request marked as $status.");
    }
    redirect('bookings.php');
}

// Fetch All Bookings
$bookings = $db->query("
    SELECT 
        a.*,
        c.full_name AS child_name,
        v.name AS vaccine_name,
        v.recommended_age_days,
        v.description AS vaccine_desc,
        hp.hospital_name,
        u.full_name AS parent_name
    FROM appointments a
    JOIN children c ON a.child_id = c.id
    JOIN parent_profiles pp ON c.parent_id = pp.id
    JOIN users u ON pp.user_id = u.id
    JOIN vaccines v ON a.vaccine_id = v.id
    JOIN hospital_profiles hp ON a.hospital_id = hp.id
    ORDER BY a.created_at DESC
")->fetchAll();

$flash = getFlash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Booking Requests — VaxCare Admin</title>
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
                <h5 class="mb-0 fw-bold">Parent Booking Requests</h5>
                <small class="text-muted">Approve or reject appointment requests sent by parents</small>
            </div>
        </div>

        <?php if ($flash): ?>
            <div class="alert alert-<?= e($flash['type']) ?> rounded-3"><?= e($flash['message']) ?></div>
        <?php endif; ?>

        <div class="card-custom">
            <div class="table-responsive">
                <table class="table mb-0">
                    <thead>
                        <tr>
                            <th>Child / Parent</th>
                            <th>Hospital</th>
                            <th>Vaccine</th>
                            <th>Requested Date & Time</th>
                            <th>Admin Status</th>
                            <th>Hospital Approval</th>
                            <th>Vaccination</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($bookings)): ?>
                            <tr><td colspan="8" class="text-center text-muted py-4">No booking requests yet.</td></tr>
                        <?php else: foreach ($bookings as $b): ?>
                            <tr>
                                <td>
                                    <span class="fw-bold"><?= clean($b['child_name']) ?></span><br>
                                    <small class="text-muted"><?= clean($b['parent_name']) ?></small>
                                </td>
                                <td><?= clean($b['hospital_name']) ?></td>
                                <td>
                                    <span class="badge-soft-info"><?= clean($b['vaccine_name']) ?></span><br>
                                    <small class="text-muted">Age: <?= e(formatRecommendedAge((int)$b['recommended_age_days'])) ?></small>
                                </td>
                                <td><?= date('d M Y', strtotime($b['requested_date'])) ?><br><small class="text-muted"><?= date('h:i A', strtotime($b['requested_time'])) ?></small></td>
                                <td>
                                    <?php if ($b['admin_status'] === 'APPROVED'): ?>
                                        <span class="badge-soft-success">Approved</span>
                                    <?php elseif ($b['admin_status'] === 'REJECTED'): ?>
                                        <span class="badge-soft-danger">Rejected</span>
                                    <?php else: ?>
                                        <span class="badge-soft-warning">Pending</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if (($b['hospital_status'] ?? 'PENDING') === 'APPROVED'): ?>
                                        <span class="badge-soft-success">Approved</span>
                                    <?php elseif (($b['hospital_status'] ?? 'PENDING') === 'REJECTED'): ?>
                                        <span class="badge-soft-danger">Rejected</span>
                                    <?php else: ?>
                                        <span class="badge-soft-warning">Pending</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($b['vaccination_status'] === 'VACCINATED'): ?>
                                        <span class="badge-soft-success">Vaccinated</span>
                                    <?php elseif ($b['vaccination_status'] === 'NOT_VACCINATED'): ?>
                                        <span class="badge-soft-danger">Not Vaccinated</span>
                                    <?php else: ?>
                                        <span class="badge-soft-warning">Pending</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($b['admin_status'] === 'PENDING'): ?>
                                        <form method="POST" class="d-flex gap-1">
                                            <input type="hidden" name="appointment_id" value="<?= (int)$b['id'] ?>">
                                            <button type="submit" name="status" value="APPROVED" class="btn btn-sm btn-success" title="Approve">
                                                <i class="bi bi-check-lg"></i>
                                            </button>
                                            <button type="submit" name="status" value="REJECTED" class="btn btn-sm btn-danger" title="Reject">
                                                <i class="bi bi-x-lg"></i>
                                            </button>
                                        </form>
                                    <?php else: ?>
                                        <small class="text-muted">Reviewed</small>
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