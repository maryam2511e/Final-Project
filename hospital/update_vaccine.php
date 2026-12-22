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

$hStmt = $db->prepare("SELECT id, hospital_name FROM hospital_profiles WHERE user_id = ? LIMIT 1");
$hStmt->execute([$_SESSION['user_id']]);
$hospital = $hStmt->fetch();
$hospitalId = $hospital['id'];

// Ensure hospital_vaccines table exists if not already created in initial schema
$db->exec("
    CREATE TABLE IF NOT EXISTS hospital_vaccines (
        id INT AUTO_INCREMENT PRIMARY KEY,
        hospital_id INT NOT NULL,
        vaccine_id INT NOT NULL,
        availability_status ENUM('AVAILABLE','UNAVAILABLE') DEFAULT 'AVAILABLE',
        stock_quantity INT DEFAULT 0,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_hosp_vax (hospital_id, vaccine_id)
    )
");

// HANDLE UPDATE STOCK
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $vaccineId          = (int)$_POST['vaccine_id'];
    $stockQty           = max(0, (int)$_POST['stock_quantity']);
    $availabilityStatus = isset($_POST['is_available']) ? 'AVAILABLE' : 'UNAVAILABLE';

    $checkStmt = $db->prepare("SELECT id FROM hospital_vaccines WHERE hospital_id = ? AND vaccine_id = ? LIMIT 1");
    $checkStmt->execute([$hospitalId, $vaccineId]);
    $existingId = $checkStmt->fetchColumn();

    if ($existingId) {
        $stmt = $db->prepare("UPDATE hospital_vaccines SET stock_quantity = ?, availability_status = ? WHERE id = ?");
        $stmt->execute([$stockQty, $availabilityStatus, $existingId]);
    } else {
        $stmt = $db->prepare("INSERT INTO hospital_vaccines (hospital_id, vaccine_id, stock_quantity, availability_status) VALUES (?, ?, ?, ?)");
        $stmt->execute([$hospitalId, $vaccineId, $stockQty, $availabilityStatus]);
    }

    setFlash('success', 'Vaccine availability updated successfully!');
    redirect('update_vaccine.php');
}

// Fetch Master Vaccines joined with Hospital's Stock
$vStmt = $db->prepare("
    SELECT 
        v.id,
        v.name,
        v.description,
        v.recommended_age_days,
        COALESCE(hv.stock_quantity, 0) AS stock_quantity,
        COALESCE(hv.availability_status, 'UNAVAILABLE') AS availability_status
    FROM vaccines v
    LEFT JOIN hospital_vaccines hv ON hv.vaccine_id = v.id AND hv.hospital_id = ?
    ORDER BY v.recommended_age_days ASC
");
$vStmt->execute([$hospitalId]);
$vaccines = $vStmt->fetchAll();

$flash = getFlash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Vaccine Stock — VaxCare Hospital</title>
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
                <h5 class="mb-0 fw-bold">Vaccine Stock & Availability</h5>
                <small class="text-muted">Update available doses for <?= clean($hospital['hospital_name']) ?></small>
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
                            <th>Vaccine Name</th>
                            <th>Recommended Age</th>
                            <th>Stock Quantity</th>
                            <th>Available</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($vaccines as $v): ?>
                            <tr>
                                <form method="POST">
                                    <input type="hidden" name="vaccine_id" value="<?= (int)$v['id'] ?>">
                                    <td>
                                        <span class="fw-bold"><?= clean($v['name']) ?></span><br>
                                        <small class="text-muted"><?= clean($v['description']) ?></small>
                                    </td>
                                    <td><?= e(formatRecommendedAge((int)$v['recommended_age_days'])) ?></td>
                                    <td style="width: 150px;">
                                        <input type="number" name="stock_quantity" min="0" class="form-control form-control-sm" value="<?= (int)$v['stock_quantity'] ?>">
                                    </td>
                                    <td>
                                        <div class="form-check form-switch">
                                            <input class="form-check-input" type="checkbox" name="is_available" value="1" <?= $v['availability_status'] === 'AVAILABLE' ? 'checked' : '' ?>>
                                        </div>
                                    </td>
                                    <td>
                                        <button type="submit" class="btn btn-sm btn-primary">
                                            <i class="bi bi-save me-1"></i> Save
                                        </button>
                                    </td>
                                </form>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>
</div>
</body>
</html>