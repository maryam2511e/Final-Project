<?php
require_once '../config/database.php';
require_once '../core/Auth.php';
require_once '../core/helpers.php';

Auth::requirePermission('child.view_all');

$database = new Database();
$db = $database->getConnection();

// Fetch KPI Counts
$totalChildren   = $db->query("SELECT COUNT(*) FROM children")->fetchColumn();
$totalHospitals  = $db->query("SELECT COUNT(*) FROM hospital_profiles")->fetchColumn();
$pendingBookings = $db->query("SELECT COUNT(*) FROM appointments WHERE admin_status = 'PENDING'")->fetchColumn();
$totalVaccinated = $db->query("SELECT COUNT(*) FROM vaccination_records")->fetchColumn();

// Fetch All Child Details with Parent Info & Country/State/City
$children = $db->query("
    SELECT c.*, u.full_name AS parent_name, u.phone_number AS parent_phone, pp.city,
           co.name AS country_name, st.name AS state_name, ct.name AS city_name
    FROM children c
    JOIN parent_profiles pp ON c.parent_id = pp.id
    JOIN users u ON pp.user_id = u.id
    LEFT JOIN countries co ON pp.country_id = co.id
    LEFT JOIN states st ON pp.state_id = st.id
    LEFT JOIN cities ct ON pp.city_id = ct.id
    ORDER BY c.created_at DESC
")->fetchAll();

// Fetch Upcoming Vaccination Dates (Dynamically calculated from DOB + recommended_age_days)
$upcoming = $db->query("
    SELECT 
        c.full_name AS child_name,
        v.name AS vaccine_name,
        v.recommended_age_days,
        DATE_ADD(c.date_of_birth, INTERVAL v.recommended_age_days DAY) AS due_date,
        u.full_name AS parent_name
    FROM children c
    CROSS JOIN vaccines v
    JOIN parent_profiles pp ON c.parent_id = pp.id
    JOIN users u ON pp.user_id = u.id
    LEFT JOIN vaccination_records vr ON vr.child_id = c.id AND vr.vaccine_id = v.id
    WHERE vr.id IS NULL
    ORDER BY due_date ASC
")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Admin Dashboard — VaxCare</title>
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
                <h5 class="mb-0 fw-bold">Admin Dashboard</h5>
                <small class="text-muted">Overview of children, hospitals & immunization schedules</small>
            </div>
            <div class="d-flex align-items-center gap-2">
                <span class="badge-soft-info"><i class="bi bi-person-circle me-1"></i> <?= clean($_SESSION['full_name']) ?></span>
            </div>
        </div>

        <!-- KPI Stats -->
        <div class="row g-3 mb-4">
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="text-muted small fw-semibold">Registered Children</div>
                    <h3 class="fw-bold mt-2 mb-0" style="color: var(--primary);"><?= $totalChildren ?></h3>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="text-muted small fw-semibold">Active Hospitals</div>
                    <h3 class="fw-bold mt-2 mb-0 text-primary"><?= $totalHospitals ?></h3>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="text-muted small fw-semibold">Pending Requests</div>
                    <h3 class="fw-bold mt-2 mb-0 text-warning"><?= $pendingBookings ?></h3>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="text-muted small fw-semibold">Total Vaccinated</div>
                    <h3 class="fw-bold mt-2 mb-0 text-success"><?= $totalVaccinated ?></h3>
                </div>
            </div>
        </div>

        <!-- Upcoming Vaccination Dates -->
        <div class="card-custom mb-4">
            <div class="card-custom-header">
                <span><i class="bi bi-calendar-event me-2 text-primary"></i>Upcoming Vaccination Dates</span>
            </div>
            <div class="table-responsive">
                <table class="table mb-0">
                    <thead>
                        <tr>
                            <th>Child Name</th>
                            <th>Vaccine</th>
                            <th>Due Date</th>
                            <th>Parent</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($upcoming)): ?>
                            <tr><td colspan="4" class="text-center text-muted py-3">No upcoming vaccinations found.</td></tr>
                        <?php else: foreach ($upcoming as $row): ?>
                            <tr>
                                <td class="fw-semibold"><?= clean($row['child_name']) ?></td>
                                <td>
                                    <span class="badge-soft-info"><?= clean($row['vaccine_name']) ?></span><br>
                                    <small class="text-muted">Age: <?= e(formatRecommendedAge((int)$row['recommended_age_days'])) ?></small>
                                </td>
                                <td><?= date('d M Y', strtotime($row['due_date'])) ?><?php if ($row['due_date'] < date('Y-m-d')): ?> <span class="badge bg-danger">Missed</span><?php endif; ?></td>
                                <td><?= clean($row['parent_name']) ?></td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- All Child Details -->
        <div class="card-custom">
            <div class="card-custom-header">
                <span><i class="bi bi-people me-2 text-primary"></i>All Registered Children</span>
            </div>
            <div class="table-responsive">
                <table class="table mb-0">
                    <thead>
                        <tr>
                            <th>Child Name</th>
                            <th>DOB</th>
                            <th>Gender</th>
                            <th>Blood Group</th>
                            <th>Parent Name</th>
                            <th>Location</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($children)): ?>
                            <tr><td colspan="6" class="text-center text-muted py-3">No children registered yet.</td></tr>
                        <?php else: foreach ($children as $child): ?>
                            <tr>
                                <td class="fw-semibold"><?= clean($child['full_name']) ?></td>
                                <td><?= date('d M Y', strtotime($child['date_of_birth'])) ?></td>
                                <td><?= clean($child['gender']) ?></td>
                                <td><?= clean($child['blood_group'] ?: 'Unknown') ?></td>
                                <td><?= clean($child['parent_name']) ?> <br><small class="text-muted"><?= clean($child['parent_phone']) ?></small></td>
                                <td><?= e($child['city_name'] ?: $child['city']) ?><?= $child['state_name'] ? ', ' . e($child['state_name']) : '' ?><?= $child['country_name'] ? ', ' . e($child['country_name']) : '' ?></td>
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