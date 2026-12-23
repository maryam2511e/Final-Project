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
        $stmt = $db->prepare("
    UPDATE users
    SET is_active = ?, is_approved = ?
    WHERE id = ?
");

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
    if (!$userId || $userId <= 0) {
        $errors[] = 'Invalid parent selected.';
    }
    if ($fullName === '' || strlen($fullName) < 3 || strlen($fullName) > 100) {
        $errors[] = 'Full name must be between 3 and 100 characters.';
    }
    if (!preg_match('/^[0-9+\-\s]{10,15}$/', $phone)) {
        $errors[] = 'Enter a valid phone number (10–15 digits).';
    }
    if ($city === '' || strlen($city) > 80) {
        $errors[] = 'City is required (max 80 characters).';
    }
    if ($address === '' || strlen($address) > 255) {
        $errors[] = 'Address is required (max 255 characters).';
    }
    if ($cnic !== '' && !preg_match('/^[0-9\-]{13,15}$/', $cnic)) {
        $errors[] = 'Enter valid CNIC format (e.g., 42101-1234567-1).';
    }

    if (!empty($errors)) {
        setFlash('danger', implode('<br>', $errors));
        redirect('parents.php');
    }

    try {
        $db->beginTransaction();
        $uStmt = $db->prepare("UPDATE users SET full_name = ?, phone_number = ? WHERE id = ?");
        $uStmt->execute([clean($fullName), clean($phone), $userId]);

        $pStmt = $db->prepare("UPDATE parent_profiles SET city = ?, address = ?, cnic_or_id = ? WHERE user_id = ?");
        $pStmt->execute([clean($city), clean($address), clean($cnic), $userId]);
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

    $stmt = $db->prepare("DELETE FROM users WHERE id = ?"); // Cascades to parent_profiles & children
    $stmt->execute([$userId]);
    setFlash('success', 'Parent account deleted successfully!');
    redirect('parents.php');
}

// Fetch All Parents
$parents = $db->query("
    SELECT u.id AS user_id, u.full_name, u.email, u.phone_number,
           u.is_active, u.is_approved, u.created_at,
           pp.city, pp.address, pp.cnic_or_id
    FROM users u
    JOIN user_roles ur ON ur.user_id = u.id
    JOIN roles r ON r.id = ur.role_id AND r.name = 'PARENT'
    LEFT JOIN parent_profiles pp ON pp.user_id = u.id
    ORDER BY u.is_active ASC, u.created_at DESC
")->fetchAll();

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
                <small class="text-muted">Approve, edit, or delete parent accounts</small>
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
                        <?php else: foreach ($parents as $p): ?>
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
                                    <?php if (
    (int)$p['is_active'] === 1 &&
    (int)$p['is_approved'] === 1
): ?>
    <span class="badge-soft-success">Approved</span>
<?php else: ?>
    <span class="badge-soft-danger">Pending</span>
<?php endif; ?>
                                </td>
                                <td>
                                    <?php if (
    (int)$p['is_active'] === 0 ||
    (int)$p['is_approved'] === 0
): ?>
                                        <a href="parents.php?toggle_status=<?= (int)$p['user_id'] ?>&status=1" class="btn btn-sm btn-success me-1" title="Approve">
                                            <i class="bi bi-check-lg"></i> Approve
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

                            <!-- Edit Parent Modal -->
                            <div class="modal fade" id="editParentModal<?= (int)$p['user_id'] ?>" tabindex="-1">
                                <div class="modal-dialog">
                                    <form method="POST" class="modal-content needs-validation" novalidate>
                                        <input type="hidden" name="action" value="update">
                                        <input type="hidden" name="user_id" value="<?= (int)$p['user_id'] ?>">
                                        <div class="modal-header">
                                            <h5 class="modal-title fw-bold">Edit Parent</h5>
                                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                        </div>
                                        <div class="modal-body">
                                            <div class="mb-3">
                                                <label class="form-label">Full Name *</label>
                                                <input type="text" name="full_name" class="form-control" value="<?= clean($p['full_name']) ?>" minlength="3" maxlength="100" required>
                                                <div class="invalid-feedback">Enter full name (3–100 characters).</div>
                                            </div>
                                            <div class="mb-3">
                                                <label class="form-label">Phone Number *</label>
                                                <input type="tel" name="phone_number" class="form-control" value="<?= clean($p['phone_number']) ?>" pattern="[0-9+\-\s]{10,15}" required>
                                                <div class="invalid-feedback">Enter a valid phone number (10–15 digits).</div>
                                            </div>
                                            <div class="mb-3">
                                                <label class="form-label">CNIC (Optional)</label>
                                                <input type="text" name="cnic_or_id" class="form-control" value="<?= clean($p['cnic_or_id']) ?>" pattern="[0-9\-]{13,15}">
                                                <div class="invalid-feedback">Valid CNIC format: 42101-1234567-1.</div>
                                            </div>
                                            <div class="mb-3">
                                                <label class="form-label">City *</label>
                                                <input type="text" name="city" class="form-control" value="<?= clean($p['city']) ?>" maxlength="80" required>
                                                <div class="invalid-feedback">Please enter the city.</div>
                                            </div>
                                            <div class="mb-3">
                                                <label class="form-label">Address *</label>
                                                <textarea name="address" class="form-control" maxlength="255" required><?= clean($p['address']) ?></textarea>
                                                <div class="invalid-feedback">Please enter the complete address.</div>
                                            </div>
                                        </div>
                                        <div class="modal-footer">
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
document.querySelectorAll('.needs-validation').forEach(form => {
    form.addEventListener('submit', event => {
        if (!form.checkValidity()) {
            event.preventDefault();
            event.stopPropagation();
        }
        form.classList.add('was-validated');
    });
});
</script>
</body>
</html>
