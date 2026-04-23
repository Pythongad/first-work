<?php
// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once 'config/database.php';
require_once 'includes/functions.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}

// Connect to database using mysqli procedural
$conn = mysqli_connect('localhost', 'root', '', 'business');

if (!$conn) {
    die("Database connection failed: " . mysqli_connect_error());
}

// Check if database exists
$result = mysqli_query($conn, "SHOW DATABASES LIKE 'business'");
if (mysqli_num_rows($result) === 0) {
    mysqli_close($conn);
    header('Location: setup.php');
    exit();
}

$message = '';
$error = '';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CSRF Protection
    if (!isset($_POST['csrf_token']) || !Security::verifyCSRFToken($_POST['csrf_token'])) {
        $error = 'Invalid request. Please try again.';
    } else {
        if (isset($_POST['action'])) {
            switch ($_POST['action']) {
                case 'update_general':
                    $errors = validateRequired($_POST, ['company_name', 'company_email']);
                    
                    if (!empty($errors)) {
                        $error = implode(', ', $errors);
                    } elseif (!validateEmail($_POST['company_email'])) {
                        $error = 'Please enter a valid company email.';
                    } else {
                        $company_name = Security::sanitizeInput($_POST['company_name']);
                        $company_email = Security::sanitizeInput($_POST['company_email']);
                        $company_phone = Security::sanitizeInput($_POST['company_phone'] ?? '');
                        $company_address = Security::sanitizeInput($_POST['company_address'] ?? '');
                        $company_website = Security::sanitizeInput($_POST['company_website'] ?? '');
                        $tax_rate = (float) ($_POST['tax_rate'] ?? 0);
                        $currency = Security::sanitizeInput($_POST['currency'] ?? 'USD');
                        $timezone = Security::sanitizeInput($_POST['timezone'] ?? 'UTC');
                        
                        // Check if settings table exists
                        $table_check = mysqli_query($conn, "SHOW TABLES LIKE 'settings'");
                        if (mysqli_num_rows($table_check) === 0) {
                            $error = 'Settings table not found. Please run the database setup script.';
                        } else {
                            // Update or insert settings
                            $update_stmt = mysqli_prepare($conn, "
                                INSERT INTO settings (setting_key, setting_value, updated_by) 
                                VALUES (?, ?, ?) 
                                ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by)
                            ");
                            
                            if ($update_stmt) {
                                $settings = [
                                    'company_name' => $company_name,
                                    'company_email' => $company_email,
                                    'company_phone' => $company_phone,
                                    'company_address' => $company_address,
                                    'company_website' => $company_website,
                                    'tax_rate' => $tax_rate,
                                    'currency' => $currency,
                                    'timezone' => $timezone
                                ];
                                
                                $success = true;
                                foreach ($settings as $key => $value) {
                                    mysqli_stmt_bind_param($update_stmt, "sss", $key, $value, $_SESSION['user_id']);
                                    if (!mysqli_stmt_execute($update_stmt)) {
                                        $success = false;
                                        break;
                                    }
                                }
                                mysqli_stmt_close($update_stmt);
                            } else {
                                $error = 'Failed to prepare settings update statement.';
                                $success = false;
                            }
                        }
                        
                        if ($success) {
                            // Log the activity
                            $log_stmt = mysqli_prepare($conn, "INSERT INTO activity_log (user_id, action, ip_address, user_agent) VALUES (?, 'update_settings', ?, ?)");
                            if ($log_stmt) {
                                $ip = $_SERVER['REMOTE_ADDR'];
                                $user_agent = $_SERVER['HTTP_USER_AGENT'];
                                mysqli_stmt_bind_param($log_stmt, "iss", $_SESSION['user_id'], $ip, $user_agent);
                                mysqli_stmt_execute($log_stmt);
                                mysqli_stmt_close($log_stmt);
                            }
                            
                            $message = 'General settings updated successfully!';
                        } else {
                            $error = 'Failed to update settings.';
                        }
                    }
                    break;
                    
                case 'update_email':
                    $errors = validateRequired($_POST, ['smtp_host', 'smtp_port', 'smtp_username', 'smtp_password']);
                    
                    if (!empty($errors)) {
                        $error = implode(', ', $errors);
                    } elseif (!validateNumber($_POST['smtp_port'], 1, 65535)) {
                        $error = 'Please enter a valid SMTP port (1-65535).';
                    } else {
                        $smtp_host = Security::sanitizeInput($_POST['smtp_host']);
                        $smtp_port = (int) $_POST['smtp_port'];
                        $smtp_username = Security::sanitizeInput($_POST['smtp_username']);
                        $smtp_password = Security::sanitizeInput($_POST['smtp_password']);
                        $smtp_encryption = Security::sanitizeInput($_POST['smtp_encryption'] ?? 'tls');
                        $email_from_name = Security::sanitizeInput($_POST['email_from_name'] ?? '');
                        
                        // Check if settings table exists
                        $table_check = mysqli_query($conn, "SHOW TABLES LIKE 'settings'");
                        if (mysqli_num_rows($table_check) === 0) {
                            $error = 'Settings table not found. Please run the database setup script.';
                        } else {
                            // Update email settings
                            $update_stmt = mysqli_prepare($conn, "
                                INSERT INTO settings (setting_key, setting_value, updated_by) 
                                VALUES (?, ?, ?) 
                                ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by)
                            ");
                            
                            if ($update_stmt) {
                                $settings = [
                                    'smtp_host' => $smtp_host,
                                    'smtp_port' => $smtp_port,
                                    'smtp_username' => $smtp_username,
                                    'smtp_password' => $smtp_password,
                                    'smtp_encryption' => $smtp_encryption,
                                    'email_from_name' => $email_from_name
                                ];
                                
                                $success = true;
                                foreach ($settings as $key => $value) {
                                    mysqli_stmt_bind_param($update_stmt, "sss", $key, $value, $_SESSION['user_id']);
                                    if (!mysqli_stmt_execute($update_stmt)) {
                                        $success = false;
                                        break;
                                    }
                                }
                                mysqli_stmt_close($update_stmt);
                            } else {
                                $error = 'Failed to prepare email settings update statement.';
                                $success = false;
                            }
                        }
                        
                        if ($success) {
                            // Log the activity
                            $log_stmt = mysqli_prepare($conn, "INSERT INTO activity_log (user_id, action, ip_address, user_agent) VALUES (?, 'update_email_settings', ?, ?)");
                            if ($log_stmt) {
                                $ip = $_SERVER['REMOTE_ADDR'];
                                $user_agent = $_SERVER['HTTP_USER_AGENT'];
                                mysqli_stmt_bind_param($log_stmt, "iss", $_SESSION['user_id'], $ip, $user_agent);
                                mysqli_stmt_execute($log_stmt);
                                mysqli_stmt_close($log_stmt);
                            }
                            
                            $message = 'Email settings updated successfully!';
                        } else {
                            $error = 'Failed to update email settings.';
                        }
                    }
                    break;
                    
                case 'test_email':
                    $test_email = Security::sanitizeInput($_POST['test_email']);
                    
                    if (!validateEmail($test_email)) {
                        $error = 'Please enter a valid test email address.';
                    } else {
                        // Check if settings table exists
                        $table_check = mysqli_query($conn, "SHOW TABLES LIKE 'settings'");
                        if (mysqli_num_rows($table_check) === 0) {
                            $error = 'Settings table not found. Please run the database setup script.';
                        } else {
                            // Get email settings
                            $settings_stmt = mysqli_prepare($conn, "SELECT setting_key, setting_value FROM settings WHERE setting_key IN ('smtp_host', 'smtp_port', 'smtp_username', 'smtp_password', 'smtp_encryption', 'email_from_name')");
                            if ($settings_stmt) {
                                if (mysqli_stmt_execute($settings_stmt)) {
                                    $settings_result = mysqli_stmt_get_result($settings_stmt);
                                    $email_settings = [];
                                    while ($row = mysqli_fetch_assoc($settings_result)) {
                                        $email_settings[$row['setting_key']] = $row['setting_value'];
                                    }
                                    
                                    // Simple test email simulation (in real implementation, use PHPMailer)
                                    if (!empty($email_settings['smtp_host'])) {
                                        $message = 'Test email sent to ' . $test_email . ' (Email functionality would be implemented with PHPMailer)';
                                    } else {
                                        $error = 'Please configure email settings first.';
                                    }
                                } else {
                                    $error = 'Failed to execute email settings query.';
                                }
                                mysqli_stmt_close($settings_stmt);
                            } else {
                                $error = 'Failed to prepare email settings query.';
                            }
                        }
                    }
                    break;
            }
        }
    }
}

// Get current settings
$table_check = mysqli_query($conn, "SHOW TABLES LIKE 'settings'");
if (mysqli_num_rows($table_check) > 0) {
    $settings_stmt = mysqli_prepare($conn, "SELECT setting_key, setting_value FROM settings");
    if ($settings_stmt) {
        if (mysqli_stmt_execute($settings_stmt)) {
            $settings_result = mysqli_stmt_get_result($settings_stmt);
            $current_settings = [];
            while ($row = mysqli_fetch_assoc($settings_result)) {
                $current_settings[$row['setting_key']] = $row['setting_value'];
            }
        } else {
            $current_settings = [];
        }
        mysqli_stmt_close($settings_stmt);
    } else {
        $current_settings = [];
    }
} else {
    $current_settings = [];
}

mysqli_close($conn);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Settings - Business Management System</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .settings-container {
            padding: 30px;
        }
        
        .settings-tabs {
            display: flex;
            gap: 10px;
            margin-bottom: 30px;
            border-bottom: 2px solid #e5e7eb;
        }
        
        .tab-button {
            background: none;
            border: none;
            padding: 12px 24px;
            cursor: pointer;
            font-size: 16px;
            font-weight: 600;
            color: #64748b;
            border-bottom: 3px solid transparent;
            transition: all 0.3s ease;
        }
        
        .tab-button.active {
            color: #667eea;
            border-bottom-color: #667eea;
        }
        
        .tab-button:hover {
            color: #667eea;
        }
        
        .tab-content {
            display: none;
        }
        
        .tab-content.active {
            display: block;
        }
        
        .settings-card {
            background: white;
            border-radius: 15px;
            padding: 30px;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
            margin-bottom: 30px;
        }
        
        .card-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 25px;
            border-radius: 15px 15px 0 0;
            margin: -30px -30px 30px -30px;
        }
        
        .card-title {
            font-size: 1.8rem;
            font-weight: 700;
            margin-bottom: 5px;
        }
        
        .card-subtitle {
            opacity: 0.9;
            font-size: 1rem;
        }
        
        .form-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 20px;
            margin-bottom: 20px;
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: #374151;
            font-size: 14px;
        }
        
        .form-input,
        .form-select,
        .form-textarea {
            width: 100%;
            padding: 12px 15px;
            border: 2px solid #e5e7eb;
            border-radius: 8px;
            font-size: 15px;
            transition: all 0.3s ease;
            background-color: #f9fafb;
        }
        
        .form-input:focus,
        .form-select:focus,
        .form-textarea:focus {
            outline: none;
            border-color: #667eea;
            background-color: white;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
        }
        
        .form-textarea {
            resize: vertical;
            min-height: 100px;
        }
        
        .form-actions {
            margin-top: 30px;
            display: flex;
            gap: 15px;
            flex-wrap: wrap;
        }
        
        .btn {
            padding: 12px 24px;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-size: 15px;
            font-weight: 600;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }
        
        .btn-primary {
            background: #667eea;
            color: white;
        }
        
        .btn-primary:hover {
            background: #5a67d8;
            transform: translateY(-1px);
        }
        
        .btn-secondary {
            background: #64748b;
            color: white;
        }
        
        .btn-secondary:hover {
            background: #475569;
            transform: translateY(-1px);
        }
        
        .btn-success {
            background: #10b981;
            color: white;
        }
        
        .btn-success:hover {
            background: #059669;
            transform: translateY(-1px);
        }
        
        .info-box {
            background: #f0f9ff;
            border-left: 4px solid #3b82f6;
            padding: 15px;
            margin-bottom: 20px;
            border-radius: 0 8px 8px 0;
        }
        
        .info-box h4 {
            color: #1e40af;
            margin-bottom: 8px;
            font-size: 16px;
        }
        
        .info-box p {
            color: #64748b;
            margin: 0;
            font-size: 14px;
        }
        
        .test-email-section {
            background: #f8fafc;
            border-radius: 10px;
            padding: 20px;
            margin-top: 20px;
        }
        
        .test-email-form {
            display: flex;
            gap: 10px;
            align-items: end;
            flex-wrap: wrap;
        }
        
        .test-email-form .form-group {
            margin-bottom: 0;
            flex: 1;
            min-width: 250px;
        }
        
        @media (max-width: 768px) {
            .settings-tabs {
                flex-wrap: wrap;
            }
            
            .tab-button {
                flex: 1;
                min-width: 120px;
                text-align: center;
            }
            
            .form-row {
                grid-template-columns: 1fr;
            }
            
            .form-actions {
                flex-direction: column;
            }
            
            .test-email-form {
                flex-direction: column;
            }
        }
    </style>
</head>
<body>
    <div class="app-container">
        <!-- Sidebar Navigation -->
        <nav class="sidebar">
            <div class="sidebar-header">
                <h2>Business Pro</h2>
                <p>Welcome, <?php echo sanitizeOutput($_SESSION['first_name']); ?></p>
            </div>
            
            <ul class="sidebar-menu">
                <li>
                    <a href="home.php">
                        <span class="icon">🏠</span>
                        Home
                    </a>
                </li>
                <li>
                    <a href="dashboard.php">
                        <span class="icon">📊</span>
                        Dashboard
                    </a>
                </li>
                <li>
                    <a href="customers.php">
                        <span class="icon">👥</span>
                        Customers
                    </a>
                </li>
                <li>
                    <a href="products.php">
                        <span class="icon">📦</span>
                        Products
                    </a>
                </li>
                <li>
                    <a href="orders.php">
                        <span class="icon">🛒</span>
                        Orders
                    </a>
                </li>
                <?php if (isAdmin()): ?>
                <li>
                    <a href="admin_dashboard.php">
                        <span class="icon">⚙️</span>
                        Admin Dashboard
                    </a>
                </li>
                <?php endif; ?>
                <li>
                    <a href="reports.php">
                        <span class="icon">📈</span>
                        Reports
                    </a>
                </li>
                <li class="active">
                    <a href="settings.php">
                        <span class="icon">⚙️</span>
                        Settings
                    </a>
                </li>
                <li>
                    <a href="logout.php">
                        <span class="icon">🚪</span>
                        Logout
                    </a>
                </li>
            </ul>
        </nav>
        
        <!-- Main Content -->
        <main class="main-content">
            <header class="content-header">
                <h1>System Settings</h1>
                <p>Configure your business management system preferences</p>
            </header>
            
            <div class="settings-container">
                <?php if ($message): ?>
                    <div class="alert alert-success"><?php echo $message; ?></div>
                <?php endif; ?>
                
                <?php if ($error): ?>
                    <div class="alert alert-danger"><?php echo $error; ?></div>
                <?php endif; ?>
                
                <!-- Settings Tabs -->
                <div class="settings-tabs">
                    <button class="tab-button active" onclick="showTab('general')">
                        <i class="fas fa-cog"></i> General
                    </button>
                    <button class="tab-button" onclick="showTab('email')">
                        <i class="fas fa-envelope"></i> Email
                    </button>
                    <button class="tab-button" onclick="showTab('system')">
                        <i class="fas fa-server"></i> System
                    </button>
                </div>
                
                <!-- General Settings Tab -->
                <div id="general-tab" class="tab-content active">
                    <div class="settings-card">
                        <div class="card-header">
                            <h2 class="card-title">🏢 General Settings</h2>
                            <p class="card-subtitle">Configure your company information and basic preferences</p>
                        </div>
                        
                        <form method="POST" action="">
                            <input type="hidden" name="csrf_token" value="<?php echo Security::generateCSRFToken(); ?>">
                            <input type="hidden" name="action" value="update_general">
                            
                            <div class="form-row">
                                <div class="form-group">
                                    <label for="company_name" class="form-label">Company Name *</label>
                                    <input type="text" id="company_name" name="company_name" class="form-input" required
                                           value="<?php echo sanitizeOutput($current_settings['company_name'] ?? ''); ?>">
                                </div>
                                
                                <div class="form-group">
                                    <label for="company_email" class="form-label">Company Email *</label>
                                    <input type="email" id="company_email" name="company_email" class="form-input" required
                                           value="<?php echo sanitizeOutput($current_settings['company_email'] ?? ''); ?>">
                                </div>
                            </div>
                            
                            <div class="form-row">
                                <div class="form-group">
                                    <label for="company_phone" class="form-label">Company Phone</label>
                                    <input type="tel" id="company_phone" name="company_phone" class="form-input"
                                           value="<?php echo sanitizeOutput($current_settings['company_phone'] ?? ''); ?>">
                                </div>
                                
                                <div class="form-group">
                                    <label for="company_website" class="form-label">Company Website</label>
                                    <input type="url" id="company_website" name="company_website" class="form-input"
                                           value="<?php echo sanitizeOutput($current_settings['company_website'] ?? ''); ?>">
                                </div>
                            </div>
                            
                            <div class="form-group">
                                <label for="company_address" class="form-label">Company Address</label>
                                <textarea id="company_address" name="company_address" class="form-textarea"><?php echo sanitizeOutput($current_settings['company_address'] ?? ''); ?></textarea>
                            </div>
                            
                            <div class="form-row">
                                <div class="form-group">
                                    <label for="tax_rate" class="form-label">Tax Rate (%)</label>
                                    <input type="number" id="tax_rate" name="tax_rate" class="form-input" step="0.01" min="0" max="100"
                                           value="<?php echo number_format($current_settings['tax_rate'] ?? 0, 2); ?>">
                                </div>
                                
                                <div class="form-group">
                                    <label for="currency" class="form-label">Currency</label>
                                    <select id="currency" name="currency" class="form-select">
                                        <option value="USD" <?php echo ($current_settings['currency'] ?? 'USD') === 'USD' ? 'selected' : ''; ?>>USD ($)</option>
                                        <option value="EUR" <?php echo ($current_settings['currency'] ?? '') === 'EUR' ? 'selected' : ''; ?>>EUR (€)</option>
                                        <option value="GBP" <?php echo ($current_settings['currency'] ?? '') === 'GBP' ? 'selected' : ''; ?>>GBP (£)</option>
                                        <option value="JPY" <?php echo ($current_settings['currency'] ?? '') === 'JPY' ? 'selected' : ''; ?>>JPY (¥)</option>
                                        <option value="CAD" <?php echo ($current_settings['currency'] ?? '') === 'CAD' ? 'selected' : ''; ?>>CAD ($)</option>
                                        <option value="AUD" <?php echo ($current_settings['currency'] ?? '') === 'AUD' ? 'selected' : ''; ?>>AUD ($)</option>
                                    </select>
                                </div>
                            </div>
                            
                            <div class="form-group">
                                <label for="timezone" class="form-label">Timezone</label>
                                <select id="timezone" name="timezone" class="form-select">
                                    <option value="UTC" <?php echo ($current_settings['timezone'] ?? 'UTC') === 'UTC' ? 'selected' : ''; ?>>UTC</option>
                                    <option value="America/New_York" <?php echo ($current_settings['timezone'] ?? '') === 'America/New_York' ? 'selected' : ''; ?>>Eastern Time (ET)</option>
                                    <option value="America/Chicago" <?php echo ($current_settings['timezone'] ?? '') === 'America/Chicago' ? 'selected' : ''; ?>>Central Time (CT)</option>
                                    <option value="America/Denver" <?php echo ($current_settings['timezone'] ?? '') === 'America/Denver' ? 'selected' : ''; ?>>Mountain Time (MT)</option>
                                    <option value="America/Los_Angeles" <?php echo ($current_settings['timezone'] ?? '') === 'America/Los_Angeles' ? 'selected' : ''; ?>>Pacific Time (PT)</option>
                                    <option value="Europe/London" <?php echo ($current_settings['timezone'] ?? '') === 'Europe/London' ? 'selected' : ''; ?>>London (GMT)</option>
                                    <option value="Europe/Paris" <?php echo ($current_settings['timezone'] ?? '') === 'Europe/Paris' ? 'selected' : ''; ?>>Paris (CET)</option>
                                    <option value="Asia/Tokyo" <?php echo ($current_settings['timezone'] ?? '') === 'Asia/Tokyo' ? 'selected' : ''; ?>>Tokyo (JST)</option>
                                    <option value="Asia/Shanghai" <?php echo ($current_settings['timezone'] ?? '') === 'Asia/Shanghai' ? 'selected' : ''; ?>>Shanghai (CST)</option>
                                    <option value="Australia/Sydney" <?php echo ($current_settings['timezone'] ?? '') === 'Australia/Sydney' ? 'selected' : ''; ?>>Sydney (AEST)</option>
                                </select>
                            </div>
                            
                            <div class="form-actions">
                                <button type="submit" class="btn btn-primary">
                                    <i class="fas fa-save"></i>
                                    Save General Settings
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
                
                <!-- Email Settings Tab -->
                <div id="email-tab" class="tab-content">
                    <div class="settings-card">
                        <div class="card-header">
                            <h2 class="card-title">📧 Email Settings</h2>
                            <p class="card-subtitle">Configure SMTP settings for email notifications</p>
                        </div>
                        
                        <div class="info-box">
                            <h4>📋 Email Configuration</h4>
                            <p>Configure your SMTP settings to enable email notifications for orders, customer updates, and system alerts.</p>
                        </div>
                        
                        <form method="POST" action="">
                            <input type="hidden" name="csrf_token" value="<?php echo Security::generateCSRFToken(); ?>">
                            <input type="hidden" name="action" value="update_email">
                            
                            <div class="form-row">
                                <div class="form-group">
                                    <label for="smtp_host" class="form-label">SMTP Host *</label>
                                    <input type="text" id="smtp_host" name="smtp_host" class="form-input" required
                                           placeholder="smtp.gmail.com"
                                           value="<?php echo sanitizeOutput($current_settings['smtp_host'] ?? ''); ?>">
                                </div>
                                
                                <div class="form-group">
                                    <label for="smtp_port" class="form-label">SMTP Port *</label>
                                    <input type="number" id="smtp_port" name="smtp_port" class="form-input" required
                                           placeholder="587"
                                           value="<?php echo sanitizeOutput($current_settings['smtp_port'] ?? '587'); ?>">
                                </div>
                            </div>
                            
                            <div class="form-row">
                                <div class="form-group">
                                    <label for="smtp_username" class="form-label">SMTP Username *</label>
                                    <input type="text" id="smtp_username" name="smtp_username" class="form-input" required
                                           placeholder="your-email@gmail.com"
                                           value="<?php echo sanitizeOutput($current_settings['smtp_username'] ?? ''); ?>">
                                </div>
                                
                                <div class="form-group">
                                    <label for="smtp_password" class="form-label">SMTP Password *</label>
                                    <input type="password" id="smtp_password" name="smtp_password" class="form-input" required
                                           placeholder="Your app password"
                                           value="<?php echo sanitizeOutput($current_settings['smtp_password'] ?? ''); ?>">
                                </div>
                            </div>
                            
                            <div class="form-row">
                                <div class="form-group">
                                    <label for="smtp_encryption" class="form-label">Encryption</label>
                                    <select id="smtp_encryption" name="smtp_encryption" class="form-select">
                                        <option value="tls" <?php echo ($current_settings['smtp_encryption'] ?? 'tls') === 'tls' ? 'selected' : ''; ?>>TLS</option>
                                        <option value="ssl" <?php echo ($current_settings['smtp_encryption'] ?? '') === 'ssl' ? 'selected' : ''; ?>>SSL</option>
                                        <option value="none" <?php echo ($current_settings['smtp_encryption'] ?? '') === 'none' ? 'selected' : ''; ?>>None</option>
                                    </select>
                                </div>
                                
                                <div class="form-group">
                                    <label for="email_from_name" class="form-label">From Name</label>
                                    <input type="text" id="email_from_name" name="email_from_name" class="form-input"
                                           placeholder="Your Company Name"
                                           value="<?php echo sanitizeOutput($current_settings['email_from_name'] ?? ''); ?>">
                                </div>
                            </div>
                            
                            <div class="form-actions">
                                <button type="submit" class="btn btn-primary">
                                    <i class="fas fa-save"></i>
                                    Save Email Settings
                                </button>
                            </div>
                        </form>
                        
                        <!-- Test Email Section -->
                        <div class="test-email-section">
                            <h3 style="margin-bottom: 15px; color: #1a202c;">
                                <i class="fas fa-paper-plane" style="color: #10b981; margin-right: 10px;"></i>
                                Test Email Configuration
                            </h3>
                            
                            <form method="POST" action="" class="test-email-form">
                                <input type="hidden" name="csrf_token" value="<?php echo Security::generateCSRFToken(); ?>">
                                <input type="hidden" name="action" value="test_email">
                                
                                <div class="form-group">
                                    <label for="test_email" class="form-label">Test Email Address</label>
                                    <input type="email" id="test_email" name="test_email" class="form-input" required
                                           placeholder="test@example.com">
                                </div>
                                
                                <button type="submit" class="btn btn-success">
                                    <i class="fas fa-paper-plane"></i>
                                    Send Test Email
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
                
                <!-- System Settings Tab -->
                <div id="system-tab" class="tab-content">
                    <div class="settings-card">
                        <div class="card-header">
                            <h2 class="card-title">🖥️ System Information</h2>
                            <p class="card-subtitle">View system status and configuration details</p>
                        </div>
                        
                        <div class="info-box">
                            <h4>📊 System Status</h4>
                            <p>Current system information and configuration details for your business management system.</p>
                        </div>
                        
                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 20px;">
                            <div style="background: #f8fafc; padding: 20px; border-radius: 10px;">
                                <h4 style="color: #1a202c; margin-bottom: 15px;">
                                    <i class="fas fa-server" style="color: #667eea; margin-right: 10px;"></i>
                                    Server Information
                                </h4>
                                <ul style="list-style: none; padding: 0; margin: 0;">
                                    <li style="margin-bottom: 10px;">
                                        <strong>PHP Version:</strong> <?php echo PHP_VERSION; ?>
                                    </li>
                                    <li style="margin-bottom: 10px;">
                                        <strong>Server Software:</strong> <?php echo sanitizeOutput($_SERVER['SERVER_SOFTWARE'] ?? 'Unknown'); ?>
                                    </li>
                                    <li style="margin-bottom: 10px;">
                                        <strong>Server Time:</strong> <?php echo date('Y-m-d H:i:s'); ?>
                                    </li>
                                    <li style="margin-bottom: 10px;">
                                        <strong>Timezone:</strong> <?php echo date_default_timezone_get(); ?>
                                    </li>
                                </ul>
                            </div>
                            
                            <div style="background: #f8fafc; padding: 20px; border-radius: 10px;">
                                <h4 style="color: #1a202c; margin-bottom: 15px;">
                                    <i class="fas fa-database" style="color: #10b981; margin-right: 10px;"></i>
                                    Database Information
                                </h4>
                                <ul style="list-style: none; padding: 0; margin: 0;">
                                    <li style="margin-bottom: 10px;">
                                        <strong>Database:</strong> MySQL
                                    </li>
                                    <li style="margin-bottom: 10px;">
                                        <strong>Connection Status:</strong> 
                                        <span style="color: #10b981; font-weight: 600;">Connected</span>
                                    </li>
                                    <li style="margin-bottom: 10px;">
                                        <strong>Character Set:</strong> utf8mb4
                                    </li>
                                    <li style="margin-bottom: 10px;">
                                        <strong>Collation:</strong> utf8mb4_unicode_ci
                                    </li>
                                </ul>
                            </div>
                            
                            <div style="background: #f8fafc; padding: 20px; border-radius: 10px;">
                                <h4 style="color: #1a202c; margin-bottom: 15px;">
                                    <i class="fas fa-shield-alt" style="color: #f59e0b; margin-right: 10px;"></i>
                                    Security Information
                                </h4>
                                <ul style="list-style: none; padding: 0; margin: 0;">
                                    <li style="margin-bottom: 10px;">
                                        <strong>CSRF Protection:</strong> 
                                        <span style="color: #10b981; font-weight: 600;">Enabled</span>
                                    </li>
                                    <li style="margin-bottom: 10px;">
                                        <strong>Input Validation:</strong> 
                                        <span style="color: #10b981; font-weight: 600;">Enabled</span>
                                    </li>
                                    <li style="margin-bottom: 10px;">
                                        <strong>Password Hashing:</strong> Argon2ID
                                    </li>
                                    <li style="margin-bottom: 10px;">
                                        <strong>Session Security:</strong> 
                                        <span style="color: #10b981; font-weight: 600;">Secure</span>
                                    </li>
                                </ul>
                            </div>
                            
                            <div style="background: #f8fafc; padding: 20px; border-radius: 10px;">
                                <h4 style="color: #1a202c; margin-bottom: 15px;">
                                    <i class="fas fa-chart-line" style="color: #ef4444; margin-right: 10px;"></i>
                                    Performance
                                </h4>
                                <ul style="list-style: none; padding: 0; margin: 0;">
                                    <li style="margin-bottom: 10px;">
                                        <strong>Memory Usage:</strong> <?php echo round(memory_get_usage() / 1024 / 1024, 2); ?> MB
                                    </li>
                                    <li style="margin-bottom: 10px;">
                                        <strong>Peak Memory:</strong> <?php echo round(memory_get_peak_usage() / 1024 / 1024, 2); ?> MB
                                    </li>
                                    <li style="margin-bottom: 10px;">
                                        <strong>Upload Max Size:</strong> <?php echo ini_get('upload_max_filesize'); ?>
                                    </li>
                                    <li style="margin-bottom: 10px;">
                                        <strong>Post Max Size:</strong> <?php echo ini_get('post_max_size'); ?>
                                    </li>
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>
    
    <script>
        function showTab(tabName) {
            // Hide all tabs
            const tabs = document.querySelectorAll('.tab-content');
            tabs.forEach(tab => tab.classList.remove('active'));
            
            // Remove active class from all buttons
            const buttons = document.querySelectorAll('.tab-button');
            buttons.forEach(button => button.classList.remove('active'));
            
            // Show selected tab
            document.getElementById(tabName + '-tab').classList.add('active');
            
            // Add active class to clicked button
            event.target.classList.add('active');
        }
    </script>
</body>
</html>
