<?php
require_once '../config/database.php';
require_once '../core/Auth.php';
require_once '../core/helpers.php';
if (!Auth::check() || Auth::role() !== 'ADMIN') {
    http_response_code(403);
    die("<h3>403 Forbidden: Only Super Admin can access this page.</h3>");
}
$database = new Database();
$db = $database->getConnection();

// APPROVE / REVOKE PARENT
if (isset($_GET['toggle_status'])) {
    $userId = filter_var($_GET['toggle_status'], FILTER_VALIDATE_INT);
    $newStatus = isset($_GET['status']) && $_GET['status'] == '1' ? 1 : 0;
    if ($userId && $userId > 0) {
        $stmt = $db->prepare("UPDATE users SET is_active = ?, is_approved = ? WHERE id = ?");
        $stmt->execute([$newStatus, $newStatus, $userId]);
        $msg = $newStatus === 1 ? 'Parent account approved! They can now log in.' : 'Parent account set to Pending/Blocked.';
        setFlash('success', $msg);
    }
    redirect('parents.php');
}

// UPDATE PARENT
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update') {
    $userId   = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT);
    $fullName = trim($_POST['full_name'] ?? '');
    $phone    = trim($_POST['phone_number'] ?? '');
    $city     = trim($_POST['city'] ?? '');
    $address  = trim($_POST['address'] ?? '');
    $cnic     = trim($_POST['cnic_or_id'] ?? '');

    $errors = [];
    if (!$userId || $userId <= 0) $errors[] = 'Invalid parent selected.';
    if ($fullName === '' || !preg_match('/^[A-Za-z\s]{3,100}$/', $fullName)) $errors[] = 'Full name must be 3–100 letters.';
    if (!preg_match('/^[0-9]{10,15}$/', normalizePhone($phone))) {
        $errors[] = 'Enter a valid phone number (10–15 digits).';
    } elseif (isPhoneDuplicate($db, $phone, $userId)) {
        $errors[] = 'This phone number is already registered to another account.';
    }
    if ($city === '' || strlen($city) > 80) $errors[] = 'City is required (max 80 characters).';
    if ($address === '' || strlen($address) > 255) $errors[] = 'Address is required (max 255 characters).';
    if ($cnic !== '') {
        [$cnicOk, $cnicErr] = validateCNIC($cnic);
        if (!$cnicOk) $errors[] = $cnicErr;
    }

    if (!empty($errors)) {
        setFlash('danger', implode('<br>', $errors));
        redirect('parents.php');
    }

    try {
        $db->beginTransaction();
        $db->prepare("UPDATE users SET full_name = ?, phone_number = ? WHERE id = ?")
           ->execute([clean($fullName), normalizePhone($phone), $userId]);
        $db->prepare("UPDATE parent_profiles SET city = ?, address = ?, cnic_or_id = ? WHERE user_id = ?")
           ->execute([clean($city), clean($address), clean($cnic), $userId]);
        $db->commit();
        setFlash('success', 'Parent profile updated successfully!');
    } catch (Exception $e) {
        if ($db->inTransaction()) $db->rollBack();
        setFlash('danger', 'Error updating parent: ' . $e->getMessage());
    }
    redirect('parents.php');
}

// DELETE PARENT
if (isset($_GET['delete'])) {
    $userId = filter_var($_GET['delete'], FILTER_VALIDATE_INT);
    if (!$userId || $userId <= 0 || $userId === (int)($_SESSION['user_id'] ?? 0)) {
        setFlash('danger', 'Invalid parent account selected.');
        redirect('parents.php');
    }
    $db->prepare("DELETE FROM users WHERE id = ?")->execute([$userId]);
    setFlash('success', 'Parent account deleted successfully!');
    redirect('parents.php');
}

// Fetch All Parents
$parents = $db->query("
    SELECT u.id AS user_id, u.full_name, u.email, u.phone_number,
           u.is_active, u.is_approved, u.created_at,
           pp.id AS parent_profile_id, pp.city, pp.address, pp.cnic_or_id
    FROM users u
    JOIN user_roles ur ON ur.user_id = u.id
    JOIN roles r ON r.id = ur.role_id AND r.name = 'PARENT'
    LEFT JOIN parent_profiles pp ON pp.user_id = u.id
    ORDER BY u.is_active ASC, u.created_at DESC
")->fetchAll();

// Pre-fetch children per parent
$childRows = $db->query("SELECT * FROM children ORDER BY created_at DESC")->fetchAll();
$parentChildren = [];
foreach ($childRows as $cr) {
    $parentChildren[$cr['parent_id']][] = $cr;
}

// Pre-fetch bookings per parent
$bookingRows = $db->query("
    SELECT a.*, c.parent_id, c.full_name AS child_name, v.name AS vaccine_name, hp.hospital_name
    FROM appointments a
    JOIN children c ON a.child_id = c.id
    JOIN vaccines v ON a.vaccine_id = v.id
    JOIN hospital_profiles hp ON a.hospital_id = hp.id
    ORDER BY a.created_at DESC
")->fetchAll();
$parentBookings = [];
foreach ($bookingRows as $br) {
    $parentBookings[$br['parent_id']][] = $br;
}

$flash = getFlash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Manage Parents — VaxCare Admin</title>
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
                <h5 class="mb-0 fw-bold">Manage Parents</h5>
                <small class="text-muted">View children, booking history, approve, edit, or delete parent accounts</small>
            </div>
            <span class="badge-soft-info"><i class="bi bi-people me-1"></i> Total: <?= count($parents) ?></span>
        </div>
        <?php if ($flash): ?>
            <div class="alert alert-<?= $flash['type'] ?> rounded-3"><?= $flash['message'] ?></div>
        <?php endif; ?>
        <div class="card-custom">
            <div class="table-responsive">
                <table class="table mb-0">
                    <thead>
                        <tr>
                            <th>Parent Name</th>
                            <th>Email / Phone</th>
                            <th>City & Address</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($parents)): ?>
                            <tr><td colspan="5" class="text-center text-muted py-4">No parent accounts found.</td></tr>
                        <?php else: foreach ($parents as $p):
                            $pid = (int)$p['parent_profile_id'];
                            $kids = $parentChildren[$pid] ?? [];
                            $books = $parentBookings[$pid] ?? [];
                        ?>
                            <tr>
                                <td>
                                    <span class="fw-bold"><?= clean($p['full_name']) ?></span>
                                    <?php if (!empty($p['cnic_or_id'])): ?>
                                        <br><small class="text-muted">CNIC: <?= clean($p['cnic_or_id']) ?></small>
                                    <?php endif; ?>
                                </td>
                                <td><?= clean($p['email']) ?><br><small class="text-muted"><?= clean($p['phone_number']) ?></small></td>
                                <td><strong><?= clean($p['city'] ?: 'N/A') ?></strong><br><small class="text-muted"><?= clean($p['address'] ?: 'N/A') ?></small></td>
                                <td>
                                    <?php if ((int)$p['is_active'] === 1 && (int)$p['is_approved'] === 1): ?>
                                        <span class="badge-soft-success">Approved</span>
                                    <?php else: ?>
                                        <span class="badge-soft-danger">Pending</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-nowrap">
                                    <button class="btn btn-sm btn-outline-info me-1" data-bs-toggle="modal" data-bs-target="#viewParentModal<?= (int)$p['user_id'] ?>" title="View Full Details">
                                        <i class="bi bi-eye"></i>
                                    </button>
                                    <?php if ((int)$p['is_active'] === 0 || (int)$p['is_approved'] === 0): ?>
                                        <a href="parents.php?toggle_status=<?= (int)$p['user_id'] ?>&status=1" class="btn btn-sm btn-success me-1" title="Approve">
                                            <i class="bi bi-check-lg"></i>
                                        </a>
                                    <?php else: ?>
                                        <a href="parents.php?toggle_status=<?= (int)$p['user_id'] ?>&status=0" class="btn btn-sm btn-outline-warning me-1" title="Block / Set Pending">
                                            <i class="bi bi-pause-circle"></i>
                                        </a>
                                    <?php endif; ?>
                                    <button class="btn btn-sm btn-outline-primary me-1" data-bs-toggle="modal" data-bs-target="#editParentModal<?= (int)$p['user_id'] ?>">
                                        <i class="bi bi-pencil"></i>
                                    </button>
                                    <a href="parents.php?delete=<?= (int)$p['user_id'] ?>" class="btn btn-sm btn-outline-danger" onclick="return confirm('Delete this parent and all linked children?')">
                                        <i class="bi bi-trash"></i>
                                    </a>
                                </td>
                            </tr>

                            <!-- View Full Parent Details Modal -->
                            <div class="modal fade" id="viewParentModal<?= (int)$p['user_id'] ?>" tabindex="-1">
                                <div class="modal-dialog modal-xl">
                                    <div class="modal-content" style="background: var(--bg-body);">
                                        <div class="modal-header" style="background: var(--sidebar-bg); color: #fff;">
                                            <h5 class="modal-title fw-bold"><i class="bi bi-person-vcard me-2"></i><?= clean($p['full_name']) ?> — Complete Details</h5>
                                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                                        </div>
                                        <div class="modal-body">
                                            <div class="card-custom p-3 mb-3">
                                                <div class="row g-3 small">
                                                    <div class="col-md-4"><strong>Email:</strong> <?= clean($p['email']) ?></div>
                                                    <div class="col-md-4"><strong>Phone:</strong> <?= clean($p['phone_number']) ?></div>
                                                    <div class="col-md-4"><strong>CNIC:</strong> <?= clean($p['cnic_or_id'] ?: 'N/A') ?></div>
                                                    <div class="col-md-4"><strong>City:</strong> <?= clean($p['city'] ?: 'N/A') ?></div>
                                                    <div class="col-md-8"><strong>Address:</strong> <?= clean($p['address'] ?: 'N/A') ?></div>
                                                </div>
                                            </div>
                                            <div class="card-custom mb-3">
                                                <div class="card-custom-header"><i class="bi bi-people me-2 text-primary"></i>Children Details (<?= count($kids) ?>)</div>
                                                <div class="table-responsive">
                                                    <table class="table mb-0">
                                                        <thead><tr><th>Name</th><th>DOB</th><th>Gender</th><th>Blood Group</th><th>Weight</th><th>Notes</th></tr></thead>
                                                        <tbody>
                                                            <?php if (empty($kids)): ?>
                                                                <tr><td colspan="6" class="text-center text-muted py-3">No children added yet.</td></tr>
                                                            <?php else: foreach ($kids as $k): ?>
                                                                <tr>
                                                                    <td class="fw-bold"><?= clean($k['full_name']) ?></td>
                                                                    <td><?= date('d M Y', strtotime($k['date_of_birth'])) ?></td>
                                                                    <td><?= clean($k['gender']) ?></td>
                                                                    <td><?= clean($k['blood_group'] ?: 'Unknown') ?></td>
                                                                    <td><?= $k['birth_weight_kg'] ? e($k['birth_weight_kg']) . ' kg' : 'N/A' ?></td>
                                                                    <td><small class="text-muted"><?= clean($k['medical_notes'] ?: '—') ?></small></td>
                                                                </tr>
                                                            <?php endforeach; endif; ?>
                                                        </tbody>
                                                    </table>
                                                </div>
                                            </div>
                                            <div class="card-custom">
                                                <div class="card-custom-header"><i class="bi bi-calendar-event me-2 text-primary"></i>Bookings History (<?= count($books) ?>)</div>
                                                <div class="table-responsive">
                                                    <table class="table mb-0">
                                                        <thead><tr><th>Child</th><th>Hospital</th><th>Vaccine</th><th>Date</th><th>Admin</th><th>Hospital</th><th>Vaccination</th></tr></thead>
                                                        <tbody>
                                                            <?php if (empty($books)): ?>
                                                                <tr><td colspan="7" class="text-center text-muted py-3">No bookings found.</td></tr>
                                                            <?php else: foreach ($books as $b): ?>
                                                                <tr>
                                                                    <td class="fw-semibold"><?= clean($b['child_name']) ?></td>
                                                                    <td><?= clean($b['hospital_name']) ?></td>
                                                                    <td><?= clean($b['vaccine_name']) ?></td>
                                                                    <td><?= date('d M Y', strtotime($b['requested_date'])) ?></td>
                                                                    <td><span class="badge-soft-info"><?= e($b['admin_status']) ?></span></td>
                                                                    <td><span class="badge-soft-info"><?= e($b['hospital_status']) ?></span></td>
                                                                    <td><span class="badge-soft-success"><?= e($b['vaccination_status']) ?></span></td>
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

                            <!-- Edit Parent Modal -->
                            <div class="modal fade" id="editParentModal<?= (int)$p['user_id'] ?>" tabindex="-1">
                                <div class="modal-dialog modal-lg">
                                    <form method="POST" class="modal-content" style="background: var(--bg-body);" novalidate>
                                        <input type="hidden" name="action" value="update">
                                        <input type="hidden" name="user_id" value="<?= (int)$p['user_id'] ?>">
                                        <div class="modal-header" style="background: var(--sidebar-bg); color: #fff;">
                                            <h5 class="modal-title fw-bold"><i class="bi bi-pencil-square me-2"></i>Edit Parent</h5>
                                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                                        </div>
                                        <div class="modal-body">
                                            <div class="card-custom p-3">
                                                <div class="row">
                                                    <div class="col-md-6 mb-3">
                                                        <label class="form-label">Full Name *</label>
                                                        <input type="text" name="full_name" class="form-control" value="<?= clean($p['full_name']) ?>" required>
                                                    </div>
                                                    <div class="col-md-6 mb-3">
                                                        <label class="form-label">Phone Number *</label>
                                                        <input type="tel" name="phone_number" class="form-control" value="<?= clean($p['phone_number']) ?>" required>
                                                    </div>
                                                    <div class="col-md-6 mb-3">
                                                        <label class="form-label">CNIC (00000-0000000-0)</label>
                                                        <input type="text" name="cnic_or_id" class="form-control cnic-input" value="<?= clean($p['cnic_or_id']) ?>" maxlength="15" placeholder="42101-1234567-1">
                                                    </div>
                                                    <div class="col-md-6 mb-3">
                                                        <label class="form-label">City *</label>
                                                        <input type="text" name="city" class="form-control" value="<?= clean($p['city']) ?>" required>
                                                    </div>
                                                    <div class="col-12 mb-0">
                                                        <label class="form-label">Address *</label>
                                                        <textarea name="address" class="form-control" rows="2" required><?= clean($p['address']) ?></textarea>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="modal-footer">
                                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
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
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.querySelectorAll('.cnic-input').forEach(input => {
    input.addEventListener('input', function() {
        let digits = this.value.replace(/\D/g, '').slice(0, 13);
        let formatted = '';
        if (digits.length > 5) {
            formatted += digits.slice(0, 5) + '-';
            if (digits.length > 12) {
                formatted += digits.slice(5, 12) + '-' + digits.slice(12);
            } else {
                formatted += digits.slice(5);
            }
        } else {
            formatted = digits;
        }
        this.value = formatted;
    });
});
</script>
</body>
</html>