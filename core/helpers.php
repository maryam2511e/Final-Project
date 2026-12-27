<?php
// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Clean incoming form data
function clean($data) {
    return htmlspecialchars(strip_tags(trim((string)$data)), ENT_QUOTES, 'UTF-8');
}

// Set flash message
function setFlash($type, $message) {
    $_SESSION['flash'] = [
        'type' => $type,
        'message' => $message
    ];
}

// Get flash message and remove it from session
function getFlash() {
    if (isset($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

// Redirect to another page
function redirect($path) {
    header("Location: " . $path);
    exit;
}

// Escape HTML output (XSS protection)
function e($val): string {
    return htmlspecialchars((string)($val ?? ''), ENT_QUOTES, 'UTF-8');
}

// Preserve previously entered form values
function old(array $data, string $key, string $default = ''): string {
    return isset($data[$key]) ? e($data[$key]) : e($default);
}

// Display all validation errors together in one Bootstrap 5 alert
function renderErrors(array $errors): string {
    if (empty($errors)) {
        return '';
    }
    $html = '<div class="alert alert-danger" role="alert">';
    $html .= '<ul class="mb-0">';
    foreach ($errors as $error) {
        $html .= '<li>' . e($error) . '</li>';
    }
    $html .= '</ul></div>';
    return $html;
}

// Format vaccine recommended age (Days / Weeks / Months)
function formatRecommendedAge(int $days): string {
    if ($days === 0) {
        return 'At Birth (0 days)';
    }
    if ($days < 28) {
        $weeks = round($days / 7);
        return $days . ' days (' . $weeks . ' ' .
            ($weeks == 1 ? 'week' : 'weeks') . ')';
    }
    if ($days % 30 === 0 || $days >= 90) {
        $months = round($days / 30);
        return $months . ' ' .
            ($months == 1 ? 'month' : 'months') .
            ' (' . $days . ' days)';
    }
    $weeks = round($days / 7);
    return $weeks . ' ' .
        ($weeks == 1 ? 'week' : 'weeks') .
        ' (' . $days . ' days)';
}

// Generate secure random one-time password
function generateTempPassword(int $length = 10): string {
    $chars = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ23456789@#$';
    $out = '';
    for ($i = 0; $i < $length; $i++) {
        $out .= $chars[random_int(0, strlen($chars) - 1)];
    }
    return $out;
}

// Get standard blood group options
function getBloodGroups(): array {
    return [
        'A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-', 'Unknown'
    ];
}

// Normalize phone number to digits only for duplicate comparison
function normalizePhone(string $phone): string {
    $digits = preg_replace('/\D+/', '', $phone);
    // 00923001234567 ya 923001234567 => 03001234567
    return preg_replace('/^(0092|92)(?=3\d{9}$)/', '0', $digits);
}

// Check if phone number already exists (excluding optional user ID)
function isPhoneDuplicate(PDO $db, string $phone, ?int $excludeUserId = null): bool {
    $digits = normalizePhone($phone);
    if ($digits === '') {
        return false;
    }
    $sql = "SELECT id FROM users WHERE REPLACE(REPLACE(REPLACE(REPLACE(phone_number, '-', ''), ' ', ''), '+', ''), '(', '') = ?";
    $params = [$digits];
    if ($excludeUserId !== null && $excludeUserId > 0) {
        $sql .= " AND id != ?";
        $params[] = $excludeUserId;
    }
    $sql .= " LIMIT 1";
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    return (bool)$stmt->fetchColumn();
}

// Validate Hospital Name: cannot be only numbers/symbols, must contain at least one letter
function isValidHospitalName(string $name): bool {
    $trimmed = trim($name);
    if ($trimmed === '' || strlen($trimmed) < 3) {
        return false;
    }
    return (bool)preg_match('/[A-Za-z]/', $trimmed);
}

// Validate CNIC: 00000-0000000-0, 13 digits only, no repeated/sequential patterns
function validateCNIC(string $cnic): array {
    $cnic = trim($cnic);
    if (!preg_match('/^\d{5}-\d{7}-\d{1}$/', $cnic)) {
        return [false, 'CNIC must be 13 digits in 00000-0000000-0 format.'];
    }
    $digits = str_replace('-', '', $cnic);
    if (strlen($digits) !== 13) {
        return [false, 'CNIC must contain exactly 13 digits.'];
    }
    // Reject all identical digits (e.g., 1111111111111, 2222222222222)
    if (preg_match('/^(\d)\1{12}$/', $digits)) {
        return [false, 'CNIC cannot consist of repeated identical digits.'];
    }
    // Reject 7 or more identical consecutive digits (e.g., 42101-1111111-1)
    if (preg_match('/(\d)\1{6,}/', $digits)) {
        return [false, 'CNIC cannot contain long repeated digit sequences (e.g., 1111111).'];
    }
    // Reject ascending or descending sequences of 6+ digits (e.g., 123456, 654321)
    $asc  = '01234567890123456789';
    $desc = '98765432109876543210';
    for ($i = 0; $i <= strlen($digits) - 6; $i++) {
        $sub = substr($digits, $i, 6);
        if (strpos($asc, $sub) !== false || strpos($desc, $sub) !== false) {
            return [false, 'CNIC cannot contain sequential numbers (e.g., 123456 or 654321).'];
        }
    }
    return [true, ''];
}