<?php
/**
 * Security and Utility Functions for Business Management System
 */

require_once 'config/database.php';

// Authentication and Authorization Functions
function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

function requireLogin() {
    if (!isLoggedIn()) {
        header('Location: login.php');
        exit();
    }
}

function hasRole($role) {
    return isset($_SESSION['role']) && $_SESSION['role'] === $role;
}

function requireRole($role) {
    requireLogin();
    if (!hasRole($role)) {
        $_SESSION['error'] = 'Access denied. Insufficient permissions.';
        header('Location: dashboard.php');
        exit();
    }
}

function isAdmin() {
    return hasRole('admin');
}

function isManager() {
    return hasRole('manager') || isAdmin();
}

// Input Validation Functions
function validateRequired($data, $fields) {
    $errors = [];
    foreach ($fields as $field) {
        if (!isset($data[$field]) || empty(trim($data[$field]))) {
            $errors[$field] = ucfirst(str_replace('_', ' ', $field)) . ' is required.';
        }
    }
    return $errors;
}

function validateEmail($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL);
}

function validatePhone($phone) {
    // Basic phone validation - adjust regex as needed
    return preg_match('/^[\d\s\-\+\(\)]{10,}$/', $phone);
}

function validateNumber($value, $min = 0, $max = null) {
    if (!is_numeric($value)) {
        return false;
    }
    $value = (float) $value;
    if ($value < $min) {
        return false;
    }
    if ($max !== null && $value > $max) {
        return false;
    }
    return true;
}

function validateLength($value, $min = 1, $max = 255) {
    $length = strlen(trim($value));
    return $length >= $min && $length <= $max;
}

// Security Functions
function sanitizeOutput($string) {
    return htmlspecialchars($string, ENT_QUOTES, 'UTF-8');
}

function generateRandomString($length = 10) {
    return bin2hex(random_bytes($length / 2));
}

function logActivity($action, $tableName = null, $recordId = null, $oldValues = null, $newValues = null) {
    if (!isLoggedIn()) {
        return false;
    }
    
    try {
        $db = new Database();
        $conn = $db->getConnection();
        
        $stmt = $conn->prepare("
            INSERT INTO activity_log (user_id, action, table_name, record_id, old_values, new_values, ip_address, user_agent) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        
        $userId = $_SESSION['user_id'];
        $ip = $_SERVER['REMOTE_ADDR'];
        $userAgent = $_SERVER['HTTP_USER_AGENT'];
        
        $oldJson = $oldValues ? json_encode($oldValues) : null;
        $newJson = $newValues ? json_encode($newValues) : null;
        
        $stmt->bind_param("ississss", $userId, $action, $tableName, $recordId, $oldJson, $newJson, $ip, $userAgent);
        return $stmt->execute();
        
    } catch (Exception $e) {
        error_log("Activity logging failed: " . $e->getMessage());
        return false;
    }
}

// CSRF Protection
function generateCSRFInput() {
    $token = Security::generateCSRFToken();
    return "<input type='hidden' name='csrf_token' value='" . sanitizeOutput($token) . "'>";
}

function verifyCSRF() {
    if (!isset($_POST['csrf_token']) || !Security::verifyCSRFToken($_POST['csrf_token'])) {
        die('CSRF token validation failed. Please refresh the page and try again.');
    }
}

// File Upload Security
function validateFileUpload($file, $allowedTypes = ['jpg', 'jpeg', 'png', 'gif', 'pdf'], $maxSize = 5242880) {
    $errors = [];
    
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $errors[] = 'File upload error occurred.';
        return $errors;
    }
    
    // Check file size
    if ($file['size'] > $maxSize) {
        $errors[] = 'File size exceeds maximum allowed size.';
    }
    
    // Check file type
    $fileInfo = pathinfo($file['name']);
    $extension = strtolower($fileInfo['extension']);
    
    if (!in_array($extension, $allowedTypes)) {
        $errors[] = 'File type not allowed.';
    }
    
    // Check MIME type
    $allowedMimes = [
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'gif' => 'image/gif',
        'pdf' => 'application/pdf'
    ];
    
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mimeType = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);
    
    if (!in_array($mimeType, $allowedMimes)) {
        $errors[] = 'File MIME type not allowed.';
    }
    
    return $errors;
}

function secureFileUpload($file, $uploadDir, $prefix = '') {
    $errors = validateFileUpload($file);
    if (!empty($errors)) {
        return ['success' => false, 'errors' => $errors];
    }
    
    // Generate secure filename
    $fileInfo = pathinfo($file['name']);
    $extension = strtolower($fileInfo['extension']);
    $filename = $prefix . generateRandomString(20) . '.' . $extension;
    $filepath = $uploadDir . '/' . $filename;
    
    // Ensure upload directory exists
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }
    
    if (move_uploaded_file($file['tmp_name'], $filepath)) {
        return ['success' => true, 'filename' => $filename, 'filepath' => $filepath];
    } else {
        return ['success' => false, 'errors' => ['Failed to move uploaded file.']];
    }
}

// Pagination Functions
function getPaginationData($page, $totalRecords, $recordsPerPage = 10) {
    $page = max(1, (int) $page);
    $totalPages = ceil($totalRecords / $recordsPerPage);
    $offset = ($page - 1) * $recordsPerPage;
    
    return [
        'page' => $page,
        'total_pages' => $totalPages,
        'records_per_page' => $recordsPerPage,
        'offset' => $offset,
        'total_records' => $totalRecords
    ];
}

function renderPagination($paginationData, $baseUrl) {
    $currentPage = $paginationData['page'];
    $totalPages = $paginationData['total_pages'];
    
    if ($totalPages <= 1) {
        return '';
    }
    
    $html = '<div class="pagination">';
    
    // Previous button
    if ($currentPage > 1) {
        $html .= '<a href="' . $baseUrl . '?page=' . ($currentPage - 1) . '" class="btn btn-sm">Previous</a>';
    }
    
    // Page numbers
    $startPage = max(1, $currentPage - 2);
    $endPage = min($totalPages, $currentPage + 2);
    
    if ($startPage > 1) {
        $html .= '<a href="' . $baseUrl . '?page=1" class="btn btn-sm">1</a>';
        if ($startPage > 2) {
            $html .= '<span>...</span>';
        }
    }
    
    for ($i = $startPage; $i <= $endPage; $i++) {
        $activeClass = $i == $currentPage ? 'active' : '';
        $html .= '<a href="' . $baseUrl . '?page=' . $i . '" class="btn btn-sm ' . $activeClass . '">' . $i . '</a>';
    }
    
    if ($endPage < $totalPages) {
        if ($endPage < $totalPages - 1) {
            $html .= '<span>...</span>';
        }
        $html .= '<a href="' . $baseUrl . '?page=' . $totalPages . '" class="btn btn-sm">' . $totalPages . '</a>';
    }
    
    // Next button
    if ($currentPage < $totalPages) {
        $html .= '<a href="' . $baseUrl . '?page=' . ($currentPage + 1) . '" class="btn btn-sm">Next</a>';
    }
    
    $html .= '</div>';
    
    return $html;
}

// Date and Time Functions
function formatDate($date, $format = 'M j, Y') {
    return date($format, strtotime($date));
}

function formatDateTime($dateTime, $format = 'M j, Y H:i') {
    return date($format, strtotime($dateTime));
}

function formatCurrency($amount, $currency = '$') {
    return $currency . number_format($amount, 2);
}

// Email Functions
function sendEmail($to, $subject, $message, $from = null) {
    $headers = [];
    
    if ($from) {
        $headers[] = 'From: ' . $from;
    } else {
        $headers[] = 'From: noreply@business.com';
    }
    
    $headers[] = 'MIME-Version: 1.0';
    $headers[] = 'Content-type: text/html; charset=UTF-8';
    
    return mail($to, $subject, $message, implode("\r\n", $headers));
}

// System Information
function getSystemInfo() {
    return [
        'php_version' => PHP_VERSION,
        'server_software' => $_SERVER['SERVER_SOFTWARE'] ?? 'Unknown',
        'document_root' => $_SERVER['DOCUMENT_ROOT'] ?? 'Unknown',
        'server_name' => $_SERVER['SERVER_NAME'] ?? 'Unknown',
        'https' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on'
    ];
}

// Error Handling
function handleError($errno, $errstr, $errfile, $errline) {
    error_log("Error: [$errno] $errstr in $errfile on line $errline");
    
    if (ini_get('display_errors')) {
        echo "<div class='alert alert-danger'>
                <strong>Error:</strong> $errstr
              </div>";
    }
    
    return true;
}

function handleException($exception) {
    error_log("Uncaught exception: " . $exception->getMessage());
    
    if (ini_get('display_errors')) {
        echo "<div class='alert alert-danger'>
                <strong>Fatal Error:</strong> " . $exception->getMessage() . "
              </div>";
    }
    
    // In production, you might want to redirect to an error page
    // header('Location: error.php');
    exit();
}

// Set error handlers
set_error_handler('handleError');
set_exception_handler('handleException');

// Session Security Enhancement
function regenerateSession() {
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }
}

// Rate Limiting (Simple implementation)
function checkRateLimit($identifier, $limit = 60, $window = 3600) {
    $cacheFile = sys_get_temp_dir() . '/rate_limit_' . md5($identifier);
    $currentTime = time();
    
    if (file_exists($cacheFile)) {
        $data = json_decode(file_get_contents($cacheFile), true);
        
        // Reset if window has passed
        if ($currentTime - $data['reset_time'] > $window) {
            $data = ['count' => 0, 'reset_time' => $currentTime];
        }
        
        if ($data['count'] >= $limit) {
            return false;
        }
        
        $data['count']++;
    } else {
        $data = ['count' => 1, 'reset_time' => $currentTime];
    }
    
    file_put_contents($cacheFile, json_encode($data));
    return true;
}
?>
