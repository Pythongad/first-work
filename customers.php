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
$editingCustomer = null;

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CSRF Protection
    if (!isset($_POST['csrf_token']) || !Security::verifyCSRFToken($_POST['csrf_token'])) {
        $error = 'Invalid request. Please try again.';
    } else {
        if (isset($_POST['action'])) {
            switch ($_POST['action']) {
                case 'add':
                    $errors = validateRequired($_POST, ['first_name', 'last_name', 'email']);
                    
                    if (!empty($errors)) {
                        $error = implode(', ', $errors);
                    } elseif (!validateEmail($_POST['email'])) {
                        $error = 'Please enter a valid email address.';
                    } elseif (isset($_POST['phone']) && !validatePhone($_POST['phone'])) {
                        $error = 'Please enter a valid phone number.';
                    } else {
                        $first_name = Security::sanitizeInput($_POST['first_name']);
                        $last_name = Security::sanitizeInput($_POST['last_name']);
                        $email = Security::sanitizeInput($_POST['email']);
                        $phone = Security::sanitizeInput($_POST['phone'] ?? '');
                        $company = Security::sanitizeInput($_POST['company'] ?? '');
                        $address = Security::sanitizeInput($_POST['address'] ?? '');
                        $notes = Security::sanitizeInput($_POST['notes'] ?? '');
                        
                        // Handle image upload
                        $profile_image = '';
                        if (isset($_FILES['profile_image']) && $_FILES['profile_image']['error'] == 0) {
                            $allowed_types = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
                            $file_extension = strtolower(pathinfo($_FILES['profile_image']['name'], PATHINFO_EXTENSION));
                            
                            if (in_array($file_extension, $allowed_types)) {
                                $upload_dir = 'uploads/customers/';
                                if (!file_exists($upload_dir)) {
                                    mkdir($upload_dir, 0777, true);
                                }
                                
                                $file_name = uniqid('customer_') . '.' . $file_extension;
                                $upload_path = $upload_dir . $file_name;
                                
                                if (move_uploaded_file($_FILES['profile_image']['tmp_name'], $upload_path)) {
                                    $profile_image = $upload_path;
                                }
                            }
                        }
                        
                        // Check if email already exists
                        $check_stmt = mysqli_prepare($conn, "SELECT id FROM customers WHERE email = ?");
                        if ($check_stmt) {
                            mysqli_stmt_bind_param($check_stmt, "s", $email);
                            if (mysqli_stmt_execute($check_stmt)) {
                                $check_result = mysqli_stmt_get_result($check_stmt);
                            } else {
                                $error = 'Database error checking email.';
                                $check_result = false;
                            }
                        } else {
                            $error = 'Failed to prepare email check query.';
                            $check_result = false;
                        }
                        
                        if (mysqli_num_rows($check_result) > 0) {
                            $error = 'Email already exists.';
                        } else {
                            $insert_stmt = mysqli_prepare($conn, "
                                INSERT INTO customers (first_name, last_name, email, phone, company, address, notes, profile_image, created_by) 
                                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                            ");
                            if ($insert_stmt) {
                                mysqli_stmt_bind_param($insert_stmt, "sssssssss", $first_name, $last_name, $email, $phone, $company, $address, $notes, $profile_image, $_SESSION['user_id']);
                                
                                if (mysqli_stmt_execute($insert_stmt)) {
                                    // Log the activity
                                    $log_stmt = mysqli_prepare($conn, "INSERT INTO activity_log (user_id, action, ip_address, user_agent) VALUES (?, 'create', ?, ?)");
                                    if ($log_stmt) {
                                        $ip = $_SERVER['REMOTE_ADDR'];
                                        $user_agent = $_SERVER['HTTP_USER_AGENT'];
                                        mysqli_stmt_bind_param($log_stmt, "iss", $_SESSION['user_id'], $ip, $user_agent);
                                        mysqli_stmt_execute($log_stmt);
                                        mysqli_stmt_close($log_stmt);
                                    }
                                    
                                    $message = 'Customer added successfully!';
                                } else {
                                    $error = 'Failed to add customer.';
                                }
                                mysqli_stmt_close($insert_stmt);
                            } else {
                                $error = 'Failed to prepare insert statement.';
                            }
                        }
                        if ($check_stmt) {
                            mysqli_stmt_close($check_stmt);
                        }
                    }
                    break;
                    
                case 'edit':
                    $customer_id = (int) $_POST['customer_id'];
                    $errors = validateRequired($_POST, ['first_name', 'last_name', 'email']);
                    
                    if (!empty($errors)) {
                        $error = implode(', ', $errors);
                    } elseif (!validateEmail($_POST['email'])) {
                        $error = 'Please enter a valid email address.';
                    } elseif (isset($_POST['phone']) && !validatePhone($_POST['phone'])) {
                        $error = 'Please enter a valid phone number.';
                    } else {
                        // Get old data for logging
                        $old_stmt = mysqli_prepare($conn, "SELECT * FROM customers WHERE id = ?");
                        if ($old_stmt) {
                            mysqli_stmt_bind_param($old_stmt, "i", $customer_id);
                            if (mysqli_stmt_execute($old_stmt)) {
                                $old_result = mysqli_stmt_get_result($old_stmt);
                                $old_data = mysqli_fetch_assoc($old_result);
                            } else {
                                $error = 'Failed to retrieve customer data.';
                                $old_data = false;
                            }
                        } else {
                            $error = 'Failed to prepare customer data query.';
                            $old_data = false;
                        }
                        
                        $first_name = Security::sanitizeInput($_POST['first_name']);
                        $last_name = Security::sanitizeInput($_POST['last_name']);
                        $email = Security::sanitizeInput($_POST['email']);
                        $phone = Security::sanitizeInput($_POST['phone'] ?? '');
                        $company = Security::sanitizeInput($_POST['company'] ?? '');
                        $address = Security::sanitizeInput($_POST['address'] ?? '');
                        $notes = Security::sanitizeInput($_POST['notes'] ?? '');
                        
                        // Handle image upload
                        $profile_image = $old_data['profile_image'] ?? '';
                        if (isset($_FILES['profile_image']) && $_FILES['profile_image']['error'] == 0) {
                            $allowed_types = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
                            $file_extension = strtolower(pathinfo($_FILES['profile_image']['name'], PATHINFO_EXTENSION));
                            
                            if (in_array($file_extension, $allowed_types)) {
                                $upload_dir = 'uploads/customers/';
                                if (!file_exists($upload_dir)) {
                                    mkdir($upload_dir, 0777, true);
                                }
                                
                                $file_name = uniqid('customer_') . '.' . $file_extension;
                                $upload_path = $upload_dir . $file_name;
                                
                                if (move_uploaded_file($_FILES['profile_image']['tmp_name'], $upload_path)) {
                                    // Delete old image if exists
                                    if ($profile_image && file_exists($profile_image)) {
                                        unlink($profile_image);
                                    }
                                    $profile_image = $upload_path;
                                }
                            }
                        }
                        
                        // Check if email already exists (excluding current customer)
                        $check_stmt = mysqli_prepare($conn, "SELECT id FROM customers WHERE email = ? AND id != ?");
                        if ($check_stmt) {
                            mysqli_stmt_bind_param($check_stmt, "si", $email, $customer_id);
                            if (mysqli_stmt_execute($check_stmt)) {
                                $check_result = mysqli_stmt_get_result($check_stmt);
                                
                                if (mysqli_num_rows($check_result) > 0) {
                                    $error = 'Email already exists.';
                                } else {
                                    $update_stmt = mysqli_prepare($conn, "
                                        UPDATE customers SET first_name = ?, last_name = ?, email = ?, phone = ?, company = ?, address = ?, notes = ?, profile_image = ? WHERE id = ?
                                    ");
                                    if ($update_stmt) {
                                        mysqli_stmt_bind_param($update_stmt, "ssssssssi", $first_name, $last_name, $email, $phone, $company, $address, $notes, $profile_image, $customer_id);
                                        
                                        if (mysqli_stmt_execute($update_stmt)) {
                                            // Log the activity
                                            $log_stmt = mysqli_prepare($conn, "INSERT INTO activity_log (user_id, action, ip_address, user_agent) VALUES (?, 'update', ?, ?)");
                                            if ($log_stmt) {
                                                $ip = $_SERVER['REMOTE_ADDR'];
                                                $user_agent = $_SERVER['HTTP_USER_AGENT'];
                                                mysqli_stmt_bind_param($log_stmt, "iss", $_SESSION['user_id'], $ip, $user_agent);
                                                mysqli_stmt_execute($log_stmt);
                                                mysqli_stmt_close($log_stmt);
                                            }
                                            
                                            $message = 'Customer updated successfully!';
                                        } else {
                                            $error = 'Failed to update customer.';
                                        }
                                        mysqli_stmt_close($update_stmt);
                                    } else {
                                        $error = 'Failed to prepare update statement.';
                                    }
                                }
                            } else {
                                $error = 'Database error checking email.';
                            }
                        } else {
                            $error = 'Failed to prepare email check query.';
                        }
                        if ($check_stmt) {
                            mysqli_stmt_close($check_stmt);
                        }
                        if ($old_stmt) {
                            mysqli_stmt_close($old_stmt);
                        }
                    }
                    break;
                    
                case 'delete':
                    $customer_id = (int) $_POST['customer_id'];
                    
                    // Get old data for logging
                    $old_stmt = mysqli_prepare($conn, "SELECT * FROM customers WHERE id = ?");
                    if ($old_stmt) {
                        mysqli_stmt_bind_param($old_stmt, "i", $customer_id);
                        if (mysqli_stmt_execute($old_stmt)) {
                            $old_result = mysqli_stmt_get_result($old_stmt);
                            $old_data = mysqli_fetch_assoc($old_result);
                        } else {
                            $error = 'Failed to retrieve customer data for logging.';
                            $old_data = false;
                        }
                    } else {
                        $error = 'Failed to prepare customer data query.';
                        $old_data = false;
                    }
                    
                    // Soft delete by setting is_active = 0
                    $delete_stmt = mysqli_prepare($conn, "UPDATE customers SET is_active = 0 WHERE id = ?");
                    if ($delete_stmt) {
                        mysqli_stmt_bind_param($delete_stmt, "i", $customer_id);
                        
                        if (mysqli_stmt_execute($delete_stmt)) {
                            // Log the activity
                            $log_stmt = mysqli_prepare($conn, "INSERT INTO activity_log (user_id, action, ip_address, user_agent) VALUES (?, 'delete', ?, ?)");
                            if ($log_stmt) {
                                $ip = $_SERVER['REMOTE_ADDR'];
                                $user_agent = $_SERVER['HTTP_USER_AGENT'];
                                mysqli_stmt_bind_param($log_stmt, "iss", $_SESSION['user_id'], $ip, $user_agent);
                                mysqli_stmt_execute($log_stmt);
                                mysqli_stmt_close($log_stmt);
                            }
                            
                            $message = 'Customer deleted successfully!';
                        } else {
                            $error = 'Failed to delete customer.';
                        }
                        mysqli_stmt_close($delete_stmt);
                    } else {
                        $error = 'Failed to prepare delete statement.';
                    }
                    if ($old_stmt) {
                        mysqli_stmt_close($old_stmt);
                    }
                    break;
            }
        }
    }
}

// Handle edit request
if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    $customer_id = (int) $_GET['edit'];
    $edit_stmt = mysqli_prepare($conn, "SELECT * FROM customers WHERE id = ? AND is_active = 1");
    if ($edit_stmt) {
        mysqli_stmt_bind_param($edit_stmt, "i", $customer_id);
        if (mysqli_stmt_execute($edit_stmt)) {
            $edit_result = mysqli_stmt_get_result($edit_stmt);
            $editingCustomer = mysqli_fetch_assoc($edit_result);
        } else {
            $error = 'Failed to retrieve customer for editing.';
            $editingCustomer = null;
        }
        mysqli_stmt_close($edit_stmt);
    } else {
        $error = 'Failed to prepare edit query.';
        $editingCustomer = null;
    }
}

// Get customers with pagination
$page = isset($_GET['page']) ? (int) $_GET['page'] : 1;
$recordsPerPage = 10;
$search = isset($_GET['search']) ? Security::sanitizeInput($_GET['search']) : '';

$whereClause = "WHERE is_active = 1";
$params = [];
$types = '';

if (!empty($search)) {
    $whereClause .= " AND (first_name LIKE ? OR last_name LIKE ? OR email LIKE ? OR company LIKE ?)";
    $searchParam = "%$search%";
    $params = array_merge($params, [$searchParam, $searchParam, $searchParam, $searchParam]);
    $types .= "ssss";
}

// Get total records
$count_sql = "SELECT COUNT(*) as total FROM customers $whereClause";
$count_stmt = mysqli_prepare($conn, $count_sql);
if ($count_stmt) {
    if (!empty($params)) {
        mysqli_stmt_bind_param($count_stmt, $types, ...$params);
    }
    if (mysqli_stmt_execute($count_stmt)) {
        $count_result = mysqli_stmt_get_result($count_stmt);
        $totalRecords = mysqli_fetch_assoc($count_result)['total'];
    } else {
        $totalRecords = 0;
    }
    mysqli_stmt_close($count_stmt);
} else {
    $totalRecords = 0;
}

$pagination = getPaginationData($page, $totalRecords, $recordsPerPage);

// Get customers
$sql = "SELECT * FROM customers $whereClause ORDER BY created_at DESC LIMIT ? OFFSET ?";
$stmt = mysqli_prepare($conn, $sql);

if ($stmt) {
    // Combine all parameters into one array
    $allParams = $params;
    $allTypes = $types;

    // Add pagination parameters
    $allParams[] = $recordsPerPage;
    $allParams[] = $pagination['offset'];
    $allTypes .= "ii";

    // Bind all parameters at once
    mysqli_stmt_bind_param($stmt, $allTypes, ...$allParams);
    if (mysqli_stmt_execute($stmt)) {
        $customers = mysqli_stmt_get_result($stmt);
    } else {
        $customers = false;
    }
    mysqli_stmt_close($stmt);
} else {
    $customers = false;
}

mysqli_close($conn);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Customers - Business Management System</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .customers-container {
            padding: 30px;
        }
        
        .customer-form {
            background: white;
            border-radius: 15px;
            padding: 30px;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
            margin-bottom: 30px;
        }
        
        .form-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 25px;
            border-radius: 15px 15px 0 0;
            margin: -30px -30px 30px -30px;
        }
        
        .form-title {
            font-size: 1.8rem;
            font-weight: 700;
            margin-bottom: 5px;
        }
        
        .form-subtitle {
            opacity: 0.9;
            font-size: 1rem;
        }
        
        .form-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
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
        
        .image-upload {
            border: 2px dashed #e5e7eb;
            border-radius: 8px;
            padding: 20px;
            text-align: center;
            background: #f9fafb;
            transition: all 0.3s ease;
        }
        
        .image-upload:hover {
            border-color: #667eea;
            background: #f3f4f6;
        }
        
        .image-upload.has-image {
            border-style: solid;
            padding: 10px;
        }
        
        .image-preview {
            max-width: 150px;
            max-height: 150px;
            margin: 10px auto;
            border-radius: 8px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
        }
        
        .customer-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
            gap: 25px;
            margin-bottom: 30px;
        }
        
        .customer-card {
            background: white;
            border-radius: 15px;
            overflow: hidden;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }
        
        .customer-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.15);
        }
        
        .customer-header {
            display: flex;
            align-items: center;
            padding: 20px;
            background: linear-gradient(135deg, #f8fafc 0%, #e5e7eb 100%);
            border-bottom: 1px solid #e5e7eb;
        }
        
        .customer-avatar {
            width: 60px;
            height: 60px;
            border-radius: 50%;
            object-fit: cover;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1.5rem;
            font-weight: 700;
            margin-right: 15px;
            flex-shrink: 0;
        }
        
        .customer-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            border-radius: 50%;
        }
        
        .customer-basic-info {
            flex: 1;
        }
        
        .customer-name {
            font-size: 1.2rem;
            font-weight: 700;
            color: #1a202c;
            margin-bottom: 4px;
        }
        
        .customer-email {
            color: #64748b;
            font-size: 0.9rem;
            margin-bottom: 2px;
        }
        
        .customer-company {
            color: #667eea;
            font-size: 0.85rem;
            font-weight: 600;
        }
        
        .customer-content {
            padding: 20px;
        }
        
        .customer-details {
            margin-bottom: 15px;
        }
        
        .detail-row {
            display: flex;
            align-items: center;
            margin-bottom: 8px;
            font-size: 0.9rem;
        }
        
        .detail-icon {
            width: 20px;
            color: #64748b;
            margin-right: 10px;
        }
        
        .customer-actions {
            display: flex;
            gap: 10px;
        }
        
        .btn {
            padding: 8px 16px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-size: 14px;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        
        .btn-primary {
            background: #667eea;
            color: white;
        }
        
        .btn-primary:hover {
            background: #5a67d8;
            transform: translateY(-1px);
        }
        
        .btn-warning {
            background: #f59e0b;
            color: white;
        }
        
        .btn-warning:hover {
            background: #d97706;
            transform: translateY(-1px);
        }
        
        .btn-danger {
            background: #ef4444;
            color: white;
        }
        
        .btn-danger:hover {
            background: #dc2626;
            transform: translateY(-1px);
        }
        
        .filter-section {
            background: white;
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
            margin-bottom: 30px;
        }
        
        .filter-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 20px;
            border-radius: 15px 15px 0 0;
            margin: -25px -25px 25px -25px;
        }
        
        .filter-title {
            font-size: 1.5rem;
            font-weight: 700;
            margin-bottom: 10px;
        }
        
        .filter-form {
            display: flex;
            gap: 15px;
            align-items: center;
            flex-wrap: wrap;
        }
        
        .filter-input {
            padding: 10px 15px;
            border: 1px solid #e5e7eb;
            border-radius: 8px;
            background: white;
            font-size: 14px;
            flex: 1;
            min-width: 200px;
        }
        
        .filter-btn {
            background: #667eea;
            color: white;
            padding: 10px 20px;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-size: 14px;
            transition: all 0.3s ease;
        }
        
        .filter-btn:hover {
            background: #5a67d8;
        }
        
        .no-customers {
            text-align: center;
            padding: 60px 20px;
            color: #64748b;
        }
        
        .no-customers i {
            font-size: 4rem;
            margin-bottom: 20px;
            opacity: 0.5;
        }
        
        @media (max-width: 768px) {
            .customer-grid {
                grid-template-columns: 1fr;
            }
            
            .filter-form {
                flex-direction: column;
                align-items: stretch;
            }
            
            .form-row {
                grid-template-columns: 1fr;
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
                <li class="active">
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
                    <a href="settings.php">
                        <span class="icon">⚙️</span>
                        Settings
                    </a>
                </li>
                <li>
                    <a href="reports.php">
                        <span class="icon">📈</span>
                        Reports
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
                <h1>Customers Management</h1>
                <p>Manage your customer relationships with profile images and detailed information</p>
            </header>
            
            <div class="customers-container">
                <?php if ($message): ?>
                    <div class="alert alert-success"><?php echo $message; ?></div>
                <?php endif; ?>
                
                <?php if ($error): ?>
                    <div class="alert alert-danger"><?php echo $error; ?></div>
                <?php endif; ?>
                
                <!-- Customer Form -->
                <div class="customer-form">
                    <div class="form-header">
                        <h2 class="form-title">
                            <?php echo $editingCustomer ? 'Edit Customer' : 'Add New Customer'; ?>
                        </h2>
                        <p class="form-subtitle">
                            <?php echo $editingCustomer ? 'Update customer information and profile image' : 'Create a new customer with profile image'; ?>
                        </p>
                    </div>
                    
                    <form method="POST" action="" enctype="multipart/form-data">
                        <input type="hidden" name="csrf_token" value="<?php echo Security::generateCSRFToken(); ?>">
                        <input type="hidden" name="action" value="<?php echo $editingCustomer ? 'edit' : 'add'; ?>">
                        <?php if ($editingCustomer): ?>
                            <input type="hidden" name="customer_id" value="<?php echo $editingCustomer['id']; ?>">
                        <?php endif; ?>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label for="first_name" class="form-label">First Name *</label>
                                <input type="text" id="first_name" name="first_name" class="form-input" required 
                                       value="<?php echo $editingCustomer ? sanitizeOutput($editingCustomer['first_name']) : ''; ?>">
                            </div>
                            
                            <div class="form-group">
                                <label for="last_name" class="form-label">Last Name *</label>
                                <input type="text" id="last_name" name="last_name" class="form-input" required 
                                       value="<?php echo $editingCustomer ? sanitizeOutput($editingCustomer['last_name']) : ''; ?>">
                            </div>
                        </div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label for="email" class="form-label">Email Address *</label>
                                <input type="email" id="email" name="email" class="form-input" required 
                                       value="<?php echo $editingCustomer ? sanitizeOutput($editingCustomer['email']) : ''; ?>">
                            </div>
                            
                            <div class="form-group">
                                <label for="phone" class="form-label">Phone Number</label>
                                <input type="tel" id="phone" name="phone" class="form-input"
                                       value="<?php echo $editingCustomer ? sanitizeOutput($editingCustomer['phone']) : ''; ?>">
                            </div>
                        </div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label for="company" class="form-label">Company</label>
                                <input type="text" id="company" name="company" class="form-input"
                                       value="<?php echo $editingCustomer ? sanitizeOutput($editingCustomer['company']) : ''; ?>">
                            </div>
                            
                            <div class="form-group">
                                <label for="address" class="form-label">Address</label>
                                <input type="text" id="address" name="address" class="form-input"
                                       value="<?php echo $editingCustomer ? sanitizeOutput($editingCustomer['address']) : ''; ?>">
                            </div>
                        </div>
                        
                        <div class="form-group">
                            <label for="notes" class="form-label">Notes</label>
                            <textarea id="notes" name="notes" class="form-textarea"><?php echo $editingCustomer ? sanitizeOutput($editingCustomer['notes']) : ''; ?></textarea>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Profile Image</label>
                            <div class="image-upload <?php echo ($editingCustomer && $editingCustomer['profile_image']) ? 'has-image' : ''; ?>">
                                <?php if ($editingCustomer && $editingCustomer['profile_image']): ?>
                                    <img src="<?php echo sanitizeOutput($editingCustomer['profile_image']); ?>" alt="Profile Image" class="image-preview">
                                <?php endif; ?>
                                <input type="file" id="profile_image" name="profile_image" accept="image/*" class="form-input">
                                <p style="margin: 10px 0; color: #64748b; font-size: 14px;">
                                    <?php echo $editingCustomer && $editingCustomer['profile_image'] ? 'Change image or leave empty to keep current' : 'Upload profile image (JPG, PNG, GIF, WebP)'; ?>
                                </p>
                            </div>
                        </div>
                        
                        <div class="form-actions" style="margin-top: 30px;">
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-save"></i>
                                <?php echo $editingCustomer ? 'Update Customer' : 'Add Customer'; ?>
                            </button>
                            <?php if ($editingCustomer): ?>
                                <a href="customers.php" class="btn btn-secondary">Cancel</a>
                            <?php endif; ?>
                        </div>
                    </form>
                </div>
                
                <!-- Filter Section -->
                <div class="filter-section">
                    <div class="filter-header">
                        <h3 class="filter-title">🔍 Search Customers</h3>
                    </div>
                    <form method="GET" action="" class="filter-form">
                        <input type="text" name="search" class="filter-input" placeholder="Search by name, email, or company..." 
                               value="<?php echo sanitizeOutput($search); ?>">
                        
                        <button type="submit" class="filter-btn">
                            <i class="fas fa-search"></i>
                            Search
                        </button>
                        <?php if (!empty($search)): ?>
                            <a href="customers.php" class="filter-btn">
                                <i class="fas fa-times"></i>
                                Clear
                            </a>
                        <?php endif; ?>
                    </form>
                </div>
                
                <!-- Customers Grid -->
                <?php if ($customers && mysqli_num_rows($customers) > 0): ?>
                    <div class="customer-grid">
                        <?php while ($customer = mysqli_fetch_assoc($customers)): ?>
                            <div class="customer-card">
                                <div class="customer-header">
                                    <div class="customer-avatar">
                                        <?php if ($customer['profile_image'] && file_exists($customer['profile_image'])): ?>
                                            <img src="<?php echo sanitizeOutput($customer['profile_image']); ?>" alt="<?php echo sanitizeOutput($customer['first_name'] . ' ' . $customer['last_name']); ?>">
                                        <?php else: ?>
                                            <?php echo strtoupper(substr($customer['first_name'], 0, 1) . substr($customer['last_name'], 0, 1)); ?>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <div class="customer-basic-info">
                                        <h3 class="customer-name"><?php echo sanitizeOutput($customer['first_name'] . ' ' . $customer['last_name']); ?></h3>
                                        <div class="customer-email"><?php echo sanitizeOutput($customer['email']); ?></div>
                                        <?php if ($customer['company']): ?>
                                            <div class="customer-company"><?php echo sanitizeOutput($customer['company']); ?></div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                
                                <div class="customer-content">
                                    <div class="customer-details">
                                        <?php if ($customer['phone']): ?>
                                            <div class="detail-row">
                                                <i class="fas fa-phone detail-icon"></i>
                                                <?php echo sanitizeOutput($customer['phone']); ?>
                                            </div>
                                        <?php endif; ?>
                                        
                                        <?php if ($customer['address']): ?>
                                            <div class="detail-row">
                                                <i class="fas fa-map-marker-alt detail-icon"></i>
                                                <?php echo sanitizeOutput($customer['address']); ?>
                                            </div>
                                        <?php endif; ?>
                                        
                                        <div class="detail-row">
                                            <i class="fas fa-calendar detail-icon"></i>
                                            Customer since <?php echo formatDate($customer['created_at']); ?>
                                        </div>
                                        
                                        <?php if ($customer['notes']): ?>
                                            <div class="detail-row">
                                                <i class="fas fa-sticky-note detail-icon"></i>
                                                <?php echo sanitizeOutput(substr($customer['notes'], 0, 50)) . (strlen($customer['notes']) > 50 ? '...' : ''); ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <div class="customer-actions">
                                        <a href="customers.php?edit=<?php echo $customer['id']; ?>" class="btn btn-warning">
                                            <i class="fas fa-edit"></i>
                                            Edit
                                        </a>
                                        
                                        <form method="POST" action="" style="display: inline-block;" 
                                              onsubmit="return confirm('Are you sure you want to delete this customer?');">
                                            <input type="hidden" name="csrf_token" value="<?php echo Security::generateCSRFToken(); ?>">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="customer_id" value="<?php echo $customer['id']; ?>">
                                            <button type="submit" class="btn btn-danger">
                                                <i class="fas fa-trash"></i>
                                                Delete
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        <?php endwhile; ?>
                    </div>
                    
                    <?php echo renderPagination($pagination, 'customers.php?search=' . urlencode($search)); ?>
                <?php else: ?>
                    <div class="no-customers">
                        <i class="fas fa-users"></i>
                        <h3>No Customers Found</h3>
                        <p>Start by adding your first customer using the form above.</p>
                    </div>
                <?php endif; ?>
            </div>
        </main>
    </div>
</body>
</html>
