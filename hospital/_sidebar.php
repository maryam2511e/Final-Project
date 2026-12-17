<?php $currentPage = basename($_SERVER['PHP_SELF']); ?>
<aside class="sidebar">
    <div class="sidebar-brand">
        <i class="bi bi-hospital"></i>
        <span>VaxCare Hospital</span>
    </div>
    <nav class="sidebar-nav">
        <a href="dashboard.php" class="nav-link-item <?= $currentPage === 'dashboard.php' ? 'active' : '' ?>">
            <i class="bi bi-grid-1x2"></i> Dashboard
        </a>
        <a href="update_vaccine.php" class="nav-link-item <?= $currentPage === 'update_vaccine.php' ? 'active' : '' ?>">
            <i class="bi bi-capsule"></i> Vaccine Stock
        </a>
        <a href="../auth/logout.php" class="nav-link-item text-danger mt-4">
            <i class="bi bi-box-arrow-left"></i> Logout
        </a>
    </nav>
</aside>