<?php
require_once '../config/database.php';
require_once '../core/Auth.php';
require_once '../core/helpers.php';

Auth::requirePermission('hospital.view_all');

$database = new Database();
$db = $database->getConnection();

// HANDLE ADD HOSPITAL
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add') {
    Auth::requirePermission('hospital.create');
    $hospitalName = clean($_POST['hospital_name']);
    $contactName  = clean($_POST['full_name']);
    $email        = trim($_POST['email']);
    $phone        = clean($_POST['phone_number']);
    $password     = $_POST['password'];
    $city         = clean($_POST['city']);
    $address      = clean($_POST['address']);
    $coords       = clean($_POST['location_coords']);

    try {
        $db->beginTransaction();
        $hashed = password_hash($password, PASSWORD_BCRYPT);
        $uStmt = $db->prepare("INSERT INTO users (full_name, email, password_hash, phone_number) VALUES (?, ?, ?, ?)");
        $uStmt->execute([$contactName, $email, $hashed, $phone]);
        $userId = $db->lastInsertId();

        $rStmt = $db->prepare("SELECT id FROM roles WHERE name = 'HOSPITAL'");
        $rStmt->execute();
        $roleId = $rStmt->fetchColumn();

        $urStmt = $db->prepare("INSERT INTO user_roles (user_id, role_id) VALUES (?, ?)");
        $urStmt->execute([$userId, $roleId]);

        $hStmt = $db->prepare("INSERT INTO hospital_profiles (user_id, hospital_name, address, city, location_coords, is_verified) VALUES (?, ?, ?, ?, ?, 1)");
        $hStmt->execute([$userId, $hospitalName, $address, $city, $coords]);

        $db->commit();
        setFlash('success', 'Hospital added successfully!');
    } catch (Exception $e) {
        if ($db->inTransaction()) $db->rollBack();
        setFlash('danger', 'Error: ' . $e->getMessage());
    }
    redirect('hospitals.php');
}

// HANDLE UPDATE HOSPITAL
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update') {
    Auth::requirePermission('hospital.update');
    $id           = (int)$_POST['hospital_id'];
    $hospitalName = clean($_POST['hospital_name']);
    $city         = clean($_POST['city']);
    $address      = clean($_POST['address']);
    $coords       = clean($_POST['location_coords']);

    $stmt = $db->prepare("UPDATE hospital_profiles SET hospital_name = ?, city = ?, address = ?, location_coords = ? WHERE id = ?");
    $stmt->execute([$hospitalName, $city, $address, $coords, $id]);
    setFlash('success', 'Hospital updated successfully!');
    redirect('hospitals.php');
}

// HANDLE DELETE HOSPITAL
if (isset($_GET['delete'])) {
    Auth::requirePermission('hospital.delete');
    $userId = (int)$_GET['delete'];
    $stmt = $db->prepare("DELETE FROM users WHERE id = ?"); // Cascades to hospital_profiles
    $stmt->execute([$userId]);
    setFlash('success', 'Hospital deleted successfully!');
    redirect('hospitals.php');
}

// Fetch All Hospitals
$hospitals = $db->query("
    SELECT hp.*, u.full_name AS contact_person, u.email, u.phone_number
    FROM hospital_profiles hp
    JOIN users u ON hp.user_id = u.id
    ORDER BY hp.created_at DESC
")->fetchAll();

$flash = getFlash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Manage Hospitals — VaxCare Admin</title>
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
                <h5 class="mb-0 fw-bold">Manage Hospitals</h5>
                <small class="text-muted">Add, update, or remove vaccination centers</small>
            </div>
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addHospitalModal">
                <i class="bi bi-plus-lg me-1"></i> Add Hospital
            </button>
        </div>

        <?php if ($flash): ?>
            <div class="alert alert-<?= $flash['type'] ?> rounded-3"><?= $flash['message'] ?></div>
        <?php endif; ?>

        <div class="card-custom">
            <div class="table-responsive">
                <table class="table mb-0">
                    <thead>
                        <tr>
                            <th>Hospital Name</th>
                            <th>Contact Person</th>
                            <th>Email / Phone</th>
                            <th>City & Address</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($hospitals)): ?>
                            <tr><td colspan="5" class="text-center text-muted py-4">No hospitals registered yet.</td></tr>
                        <?php else: foreach ($hospitals as $h): ?>
                            <tr>
                                <td class="fw-bold"><?= clean($h['hospital_name']) ?></td>
                                <td><?= clean($h['contact_person']) ?></td>
                                <td><?= clean($h['email']) ?><br><small class="text-muted"><?= clean($h['phone_number']) ?></small></td>
                                <td><strong><?= clean($h['city']) ?></strong><br><small class="text-muted"><?= clean($h['address']) ?></small></td>
                                <td>
                                    <button class="btn btn-sm btn-outline-primary me-1" data-bs-toggle="modal" data-bs-target="#editModal<?= $h['id'] ?>">
                                        <i class="bi bi-pencil"></i>
                                    </button>
                                    <a href="hospitals.php?delete=<?= $h['user_id'] ?>" class="btn btn-sm btn-outline-danger" onclick="return confirm('Delete this hospital?')">
                                        <i class="bi bi-trash"></i>
                                    </a>
                                </td>
                            </tr>

                            <!-- Edit Modal -->
                            <div class="modal fade" id="editModal<?= $h['id'] ?>" tabindex="-1">
                                <div class="modal-dialog">
                                    <form method="POST" class="modal-content">
                                        <input type="hidden" name="action" value="update">
                                        <input type="hidden" name="hospital_id" value="<?= $h['id'] ?>">
                                        <div class="modal-header">
                                            <h5 class="modal-title">Edit Hospital</h5>
                                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                        </div>
                                        <div class="modal-body">
                                            <div class="mb-3">
                                                <label class="form-label">Hospital Name</label>
                                                <input type="text" name="hospital_name" class="form-control" value="<?= clean($h['hospital_name']) ?>" required>
                                            </div>
                                            <div class="mb-3">
                                                <label class="form-label">City</label>
                                                <input type="text" name="city" class="form-control" value="<?= clean($h['city']) ?>" required>
                                            </div>
                                            <div class="mb-3">
                                                <label class="form-label">Address</label>
                                                <textarea name="address" class="form-control" required><?= clean($h['address']) ?></textarea>
                                            </div>
                                            <div class="mb-3">
                                                <label class="form-label">Coordinates / Map Link</label>
                                                <input type="text" name="location_coords" class="form-control" value="<?= clean($h['location_coords']) ?>">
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

<!-- Add Hospital Modal -->
<div class="modal fade" id="addHospitalModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form method="POST" class="modal-content">
            <input type="hidden" name="action" value="add">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">Add New Hospital</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Hospital Name *</label>
                        <input type="text" name="hospital_name" class="form-control" required>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Contact Person Name *</label>
                        <input type="text" name="full_name" class="form-control" required>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Email *</label>
                        <input type="email" name="email" class="form-control" required>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Phone Number *</label>
                        <input type="text" name="phone_number" class="form-control" required>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Password *</label>
                        <input type="password" name="password" class="form-control" required>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">City *</label>
                        <input type="text" name="city" class="form-control" required>
                    </div>
                    <div class="col-md-12 mb-3">
                        <label class="form-label">Address *</label>
                        <textarea name="address" class="form-control" rows="2" required></textarea>
                    </div>
                    <div class="col-md-12 mb-3">
                        <label class="form-label">Location Coordinates / Map Link</label>
                        <input type="text" name="location_coords" class="form-control" placeholder="e.g., 24.8607, 67.0011">
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="submit" class="btn btn-primary">Create Hospital</button>
            </div>
        </form>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>