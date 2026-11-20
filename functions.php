<?php
/**
 * Core Business Logic and Helper Functions
 * Metro Kitchen Innovations Inc. (MKI)
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * Sanitize input data
 */
function sanitize($data) {
    return htmlspecialchars(trim($data), ENT_QUOTES, 'UTF-8');
}

/**
 * Check if user is authenticated and authorized for specific role
 */
function require_role($allowed_roles) {
    if (!isset($_SESSION['user_id']) || !isset($_SESSION['role'])) {
        header("Location: index.php?error=unauthorized");
        exit();
    }
    
    if (!in_array($_SESSION['role'], (array)$allowed_roles)) {
        header("Location: index.php?error=forbidden");
        exit();
    }
}

/**
 * Calculate VAT (12% VAT inclusive calculation standard in PH)
 */
function calculate_vat($total_amount, $is_vatable = true) {
    if (!$is_vatable) return 0.00;
    return round($total_amount - ($total_amount / 1.12), 2);
}

/**
 * Format Currency in Philippine Peso (PHP)
 */
function format_currency($amount) {
    return '₱' . number_format((float)$amount, 2, '.', ',');
}

/**
 * Log System Activity
 */
function log_audit($pdo, $user_id, $action) {
    $stmt = $pdo->prepare("INSERT INTO audit_logs (user_id, action_performed, ip_address) VALUES (?, ?, ?)");
    $stmt->execute([$user_id, $action, $_SERVER['REMOTE_ADDR'] ?? 'CLI']);
}