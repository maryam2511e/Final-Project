
<?php

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Clean incoming form data
function clean($data) {
    return htmlspecialchars(strip_tags(trim($data)), ENT_QUOTES, 'UTF-8');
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
        'A+',
        'A-',
        'B+',
        'B-',
        'AB+',
        'AB-',
        'O+',
        'O-',
        'Unknown'
    ];
}
