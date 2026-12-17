<?php
require_once '../config/database.php';
require_once '../core/Auth.php';
require_once '../core/helpers.php';

Auth::requirePermission('child.manage_own');

$database = new Database();
$db = $database->getConnection();

$pStmt = $db->prepare("SELECT id FROM parent_profiles WHERE user_id = ? LIMIT 1");
$pStmt->execute([$_SESSION['user_id']]);
$parentId = $pStmt->fetchColumn();

// ADD CHILD
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add') {
    $name        = clean($_POST['full_name']);
    $dob         = $_POST['date_of_birth'];
    $gender      = clean($_POST['gender']);
    $bloodGroup  = clean($_POST['blood_group']);
    $birthWeight = !empty($_POST['birth_weight_kg']) ? (float)$_POST['birth_weight_kg'] : null;
    $notes       = clean($_POST['medical_notes']);

    $stmt = $db->prepare("
        INSERT INTO children (parent_id, full_name, date_of_birth, gender, blood_group, birth_weight_kg, medical_notes)
        VALUES (?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([$parentId, $name, $dob, $gender, $bloodGroup, $birthWeight, $notes]);
    setFlash('success', 'Child profile added successfully!');
    redirect('children.php');
}

// UPDATE CHILD
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update') {
    $childId     = (int)$_POST['child_id'];
    $name        = clean($_POST['full_name']);
    $dob         = $_POST['date_of_birth'];
    $gender      = clean($_POST['gender']);
    $bloodGroup  = clean($_POST['blood_group']);
    $birthWeight = !empty($_POST['birth_weight_kg']) ? (float)$_POST['birth_weight_kg'] : null;
    $notes       = clean($_POST['medical_notes']);

    $stmt = $db->prepare("
        UPDATE children 
        SET full_name = ?, date_of_birth = ?, gender = ?, blood_group = ?, birth_weight_kg = ?, medical_notes = ?
        WHERE id = ? AND parent_id = ?
    ");
    $stmt->execute([$name, $dob, $gender, $bloodGroup, $birthWeight, $notes, $childId, $parentId]);
    setFlash('success', 'Child profile updated successfully!');
    redirect('children.php');
}

// Fetch Children
$cStmt = $db->prepare("SELECT * FROM children WHERE parent_id = ? ORDER BY created_at DESC");
$cStmt->execute([$parentId]);
$children = $cStmt->fetchAll();

$flash = getFlash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>My Children — VaxCare Parent</title>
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
                <h5 class="mb-0 fw-bold">My Children</h5>
                <small class="text-muted">Manage your children's profiles and birth details</small>
            </div>
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addChildModal">
                <i class="bi bi-plus-lg me-1"></i> Add Child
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
                            <th>Child Name</th>
                            <th>Date of Birth</th>
                            <th>Gender</th>
                            <th>Blood Group</th>
                            <th>Birth Weight</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($children)): ?>
                            <tr><td colspan="6" class="text-center text-muted py-4">No child profiles added yet. Click "Add Child" to start.</td></tr>
                        <?php else: foreach ($children as $c): ?>
                            <tr>
                                <td class="fw-bold"><?= clean($c['full_name']) ?></td>
                                <td><?= date('d M Y', strtotime($c['date_of_birth'])) ?></td>
                                <td><?= clean($c['gender']) ?></td>
                                <td><?= clean($c['blood_group'] ?: 'N/A') ?></td>
                                <td><?= $c['birth_weight_kg'] ? clean($c['birth_weight_kg']) . ' kg' : 'N/A' ?></td>
                                <td>
                                    <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editChildModal<?= $c['id'] ?>">
                                        <i class="bi bi-pencil"></i> Edit
                                    </button>
                                </td>
                            </tr>

                            <!-- Edit Child Modal -->
                            <div class="modal fade" id="editChildModal<?= $c['id'] ?>" tabindex="-1">
                                <div class="modal-dialog">
                                    <form method="POST" class="modal-content">
                                        <input type="hidden" name="action" value="update">
                                        <input type="hidden" name="child_id" value="<?= $c['id'] ?>">
                                        <div class="modal-header">
                                            <h5 class="modal-title fw-bold">Edit Child Profile</h5>
                                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                        </div>
                                        <div class="modal-body">
                                            <div class="mb-3">
                                                <label class="form-label">Full Name *</label>
                                                <input type="text" name="full_name" class="form-control" value="<?= clean($c['full_name']) ?>" required>
                                            </div>
                                            <div class="row">
                                                <div class="col-md-6 mb-3">
                                                    <label class="form-label">Date of Birth *</label>
                                                    <input type="date" name="date_of_birth" class="form-control" value="<?= clean($c['date_of_birth']) ?>" required>
                                                </div>
                                                <div class="col-md-6 mb-3">
                                                    <label class="form-label">Gender *</label>
                                                    <select name="gender" class="form-select" required>
                                                        <option value="MALE" <?= $c['gender'] === 'MALE' ? 'selected' : '' ?>>Male</option>
                                                        <option value="FEMALE" <?= $c['gender'] === 'FEMALE' ? 'selected' : '' ?>>Female</option>
                                                        <option value="OTHER" <?= $c['gender'] === 'OTHER' ? 'selected' : '' ?>>Other</option>
                                                    </select>
                                                </div>
                                            </div>
                                            <div class="row">
                                                <div class="col-md-6 mb-3">
                                                    <label class="form-label">Blood Group</label>
                                                    <input type="text" name="blood_group" class="form-control" value="<?= clean($c['blood_group']) ?>">
                                                </div>
                                                <div class="col-md-6 mb-3">
                                                    <label class="form-label">Birth Weight (kg)</label>
                                                    <input type="number" step="0.01" name="birth_weight_kg" class="form-control" value="<?= clean($c['birth_weight_kg']) ?>">
                                                </div>
                                            </div>
                                            <div class="mb-3">
                                                <label class="form-label">Medical Notes</label>
                                                <textarea name="medical_notes" class="form-control" rows="2"><?= clean($c['medical_notes']) ?></textarea>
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

<!-- Add Child Modal -->
<div class="modal fade" id="addChildModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" class="modal-content">
            <input type="hidden" name="action" value="add">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">Add Child Profile</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Child Full Name *</label>
                    <input type="text" name="full_name" class="form-control" required>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Date of Birth *</label>
                        <input type="date" name="date_of_birth" class="form-control" required>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Gender *</label>
                        <select name="gender" class="form-select" required>
                            <option value="MALE">Male</option>
                            <option value="FEMALE">Female</option>
                            <option value="OTHER">Other</option>
                        </select>
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Blood Group</label>
                        <input type="text" name="blood_group" class="form-control" placeholder="e.g., O+">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Birth Weight (kg)</label>
                        <input type="number" step="0.01" name="birth_weight_kg" class="form-control" placeholder="e.g., 3.2">
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Medical Notes / Allergies</label>
                    <textarea name="medical_notes" class="form-control" rows="2" placeholder="Optional"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="submit" class="btn btn-primary">Add Child</button>
            </div>
        </form>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>