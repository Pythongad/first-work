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
$editingProduct = null;

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CSRF Protection
    if (!isset($_POST['csrf_token']) || !Security::verifyCSRFToken($_POST['csrf_token'])) {
        $error = 'Invalid request. Please try again.';
    } else {
        if (isset($_POST['action'])) {
            switch ($_POST['action']) {
                case 'add':
                    $errors = validateRequired($_POST, ['name', 'sku', 'price']);
                    
                    if (!empty($errors)) {
                        $error = implode(', ', $errors);
                    } elseif (!validateNumber($_POST['price'], 0.01)) {
                        $error = 'Please enter a valid price.';
                    } elseif (!validateNumber($_POST['stock_quantity'] ?? 0, 0)) {
                        $error = 'Please enter a valid stock quantity.';
                    } else {
                        $name = Security::sanitizeInput($_POST['name']);
                        $description = Security::sanitizeInput($_POST['description'] ?? '');
                        $sku = Security::sanitizeInput($_POST['sku']);
                        $price = (float) $_POST['price'];
                        $cost = isset($_POST['cost']) ? (float) $_POST['cost'] : null;
                        $stock_quantity = (int) ($_POST['stock_quantity'] ?? 0);
                        $min_stock_level = (int) ($_POST['min_stock_level'] ?? 10);
                        $category = Security::sanitizeInput($_POST['category'] ?? '');
                        
                        // Handle image upload
                        $image_url = '';
                        if (isset($_FILES['product_image']) && $_FILES['product_image']['error'] == 0) {
                            $allowed_types = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
                            $file_extension = strtolower(pathinfo($_FILES['product_image']['name'], PATHINFO_EXTENSION));
                            
                            if (in_array($file_extension, $allowed_types)) {
                                $upload_dir = 'uploads/products/';
                                if (!file_exists($upload_dir)) {
                                    mkdir($upload_dir, 0777, true);
                                }
                                
                                $file_name = uniqid('product_') . '.' . $file_extension;
                                $upload_path = $upload_dir . $file_name;
                                
                                if (move_uploaded_file($_FILES['product_image']['tmp_name'], $upload_path)) {
                                    $image_url = $upload_path;
                                }
                            }
                        }
                        
                        // Check if SKU already exists
                        $check_stmt = mysqli_prepare($conn, "SELECT id FROM products WHERE sku = ?");
                        if ($check_stmt) {
                            mysqli_stmt_bind_param($check_stmt, "s", $sku);
                            if (mysqli_stmt_execute($check_stmt)) {
                                $check_result = mysqli_stmt_get_result($check_stmt);
                            } else {
                                $error = 'Database error checking SKU.';
                                $check_result = false;
                            }
                        } else {
                            $error = 'Failed to prepare SKU check query.';
                            $check_result = false;
                        }
                        
                        if (mysqli_num_rows($check_result) > 0) {
                            $error = 'SKU already exists.';
                        } else {
                            $insert_stmt = mysqli_prepare($conn, "
                                INSERT INTO products (name, description, sku, price, cost, stock_quantity, min_stock_level, category, image_url, created_by) 
                                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                            ");
                            if ($insert_stmt) {
                                mysqli_stmt_bind_param($insert_stmt, "sssddiisss", $name, $description, $sku, $price, $cost, $stock_quantity, $min_stock_level, $category, $image_url, $_SESSION['user_id']);
                                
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
                                    
                                    $message = 'Product added successfully!';
                                } else {
                                    $error = 'Failed to add product.';
                                }
                            } else {
                                $error = 'Failed to prepare insert statement.';
                            }
                            if ($insert_stmt) {
                                mysqli_stmt_close($insert_stmt);
                            }
                        }
                        if ($check_stmt) {
                            mysqli_stmt_close($check_stmt);
                        }
                    }
                    break;
                    
                case 'edit':
                    $product_id = (int) $_POST['product_id'];
                    $errors = validateRequired($_POST, ['name', 'sku', 'price']);
                    
                    if (!empty($errors)) {
                        $error = implode(', ', $errors);
                    } elseif (!validateNumber($_POST['price'], 0.01)) {
                        $error = 'Please enter a valid price.';
                    } else {
                        // Get old data for logging
                        $old_stmt = mysqli_prepare($conn, "SELECT * FROM products WHERE id = ?");
                        if ($old_stmt) {
                            mysqli_stmt_bind_param($old_stmt, "i", $product_id);
                            if (mysqli_stmt_execute($old_stmt)) {
                                $old_result = mysqli_stmt_get_result($old_stmt);
                                $old_data = mysqli_fetch_assoc($old_result);
                            } else {
                                $error = 'Failed to retrieve product data.';
                                $old_data = false;
                            }
                        } else {
                            $error = 'Failed to prepare product data query.';
                            $old_data = false;
                        }
                        
                        $name = Security::sanitizeInput($_POST['name']);
                        $description = Security::sanitizeInput($_POST['description'] ?? '');
                        $sku = Security::sanitizeInput($_POST['sku']);
                        $price = (float) $_POST['price'];
                        $cost = isset($_POST['cost']) ? (float) $_POST['cost'] : null;
                        $stock_quantity = (int) ($_POST['stock_quantity'] ?? 0);
                        $min_stock_level = (int) ($_POST['min_stock_level'] ?? 10);
                        $category = Security::sanitizeInput($_POST['category'] ?? '');
                        
                        // Handle image upload
                        $image_url = $old_data['image_url'] ?? '';
                        if (isset($_FILES['product_image']) && $_FILES['product_image']['error'] == 0) {
                            $allowed_types = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
                            $file_extension = strtolower(pathinfo($_FILES['product_image']['name'], PATHINFO_EXTENSION));
                            
                            if (in_array($file_extension, $allowed_types)) {
                                $upload_dir = 'uploads/products/';
                                if (!file_exists($upload_dir)) {
                                    mkdir($upload_dir, 0777, true);
                                }
                                
                                $file_name = uniqid('product_') . '.' . $file_extension;
                                $upload_path = $upload_dir . $file_name;
                                
                                if (move_uploaded_file($_FILES['product_image']['tmp_name'], $upload_path)) {
                                    // Delete old image if exists
                                    if ($image_url && file_exists($image_url)) {
                                        unlink($image_url);
                                    }
                                    $image_url = $upload_path;
                                }
                            }
                        }
                        
                        // Check if SKU already exists (excluding current product)
                        $check_stmt = mysqli_prepare($conn, "SELECT id FROM products WHERE sku = ? AND id != ?");
                        if ($check_stmt) {
                            mysqli_stmt_bind_param($check_stmt, "si", $sku, $product_id);
                            if (mysqli_stmt_execute($check_stmt)) {
                                $check_result = mysqli_stmt_get_result($check_stmt);
                                
                                if (mysqli_num_rows($check_result) > 0) {
                                    $error = 'SKU already exists.';
                                } else {
                                    $update_stmt = mysqli_prepare($conn, "
                                        UPDATE products SET name = ?, description = ?, sku = ?, price = ?, cost = ?, 
                                        stock_quantity = ?, min_stock_level = ?, category = ?, image_url = ? WHERE id = ?
                                    ");
                                    if ($update_stmt) {
                                        mysqli_stmt_bind_param($update_stmt, "sssddiisssi", $name, $description, $sku, $price, $cost, $stock_quantity, $min_stock_level, $category, $image_url, $product_id);
                                        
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
                                            
                                            $message = 'Product updated successfully!';
                                        } else {
                                            $error = 'Failed to update product.';
                                        }
                                        mysqli_stmt_close($update_stmt);
                                    } else {
                                        $error = 'Failed to prepare update statement.';
                                    }
                                }
                            } else {
                                $error = 'Database error checking SKU.';
                            }
                        } else {
                            $error = 'Failed to prepare SKU check query.';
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
                    $product_id = (int) $_POST['product_id'];
                    
                    // Get old data for logging
                    $old_stmt = mysqli_prepare($conn, "SELECT * FROM products WHERE id = ?");
                    if ($old_stmt) {
                        mysqli_stmt_bind_param($old_stmt, "i", $product_id);
                        if (mysqli_stmt_execute($old_stmt)) {
                            $old_result = mysqli_stmt_get_result($old_stmt);
                            $old_data = mysqli_fetch_assoc($old_result);
                        } else {
                            $error = 'Failed to retrieve product data for logging.';
                            $old_data = false;
                        }
                    } else {
                        $error = 'Failed to prepare product data query.';
                        $old_data = false;
                    }
                    
                    // Soft delete by setting is_active = 0
                    $delete_stmt = mysqli_prepare($conn, "UPDATE products SET is_active = 0 WHERE id = ?");
                    if ($delete_stmt) {
                        mysqli_stmt_bind_param($delete_stmt, "i", $product_id);
                        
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
                            
                            $message = 'Product deleted successfully!';
                        } else {
                            $error = 'Failed to delete product.';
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
    $product_id = (int) $_GET['edit'];
    $edit_stmt = mysqli_prepare($conn, "SELECT * FROM products WHERE id = ? AND is_active = 1");
    if ($edit_stmt) {
        mysqli_stmt_bind_param($edit_stmt, "i", $product_id);
        if (mysqli_stmt_execute($edit_stmt)) {
            $edit_result = mysqli_stmt_get_result($edit_stmt);
            $editingProduct = mysqli_fetch_assoc($edit_result);
        } else {
            $error = 'Failed to retrieve product for editing.';
            $editingProduct = null;
        }
        mysqli_stmt_close($edit_stmt);
    } else {
        $error = 'Failed to prepare edit query.';
        $editingProduct = null;
    }
}

// Get products with pagination
$page = isset($_GET['page']) ? (int) $_GET['page'] : 1;
$recordsPerPage = 10;
$search = isset($_GET['search']) ? Security::sanitizeInput($_GET['search']) : '';
$category_filter = isset($_GET['category']) ? Security::sanitizeInput($_GET['category']) : '';

$whereClause = "WHERE is_active = 1";
$params = [];
$types = '';

if (!empty($search)) {
    $whereClause .= " AND (name LIKE ? OR description LIKE ? OR sku LIKE ?)";
    $searchParam = "%$search%";
    $params = array_merge($params, [$searchParam, $searchParam, $searchParam]);
    $types .= "sss";
}

if (!empty($category_filter)) {
    $whereClause .= " AND category = ?";
    $params[] = $category_filter;
    $types .= "s";
}

// Get total records
$count_sql = "SELECT COUNT(*) as total FROM products $whereClause";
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

// Get products
$sql = "SELECT * FROM products $whereClause ORDER BY created_at DESC LIMIT ? OFFSET ?";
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
        $products = mysqli_stmt_get_result($stmt);
    } else {
        $products = false;
    }
    mysqli_stmt_close($stmt);
} else {
    $products = false;
}

// Get categories for filter
$categories_stmt = mysqli_prepare($conn, "SELECT DISTINCT category FROM products WHERE is_active = 1 AND category != '' ORDER BY category");
if ($categories_stmt) {
    if (mysqli_stmt_execute($categories_stmt)) {
        $categories = mysqli_stmt_get_result($categories_stmt);
    } else {
        $categories = false;
    }
    mysqli_stmt_close($categories_stmt);
} else {
    $categories = false;
}

mysqli_close($conn);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Products - Business Management System</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .products-container {
            padding: 30px;
        }
        
        .product-form {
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
            max-width: 200px;
            max-height: 200px;
            margin: 10px auto;
            border-radius: 8px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
        }
        
        .product-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 25px;
            margin-bottom: 30px;
        }
        
        .product-card {
            background: white;
            border-radius: 15px;
            overflow: hidden;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }
        
        .product-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.15);
        }
        
        .product-image {
            width: 100%;
            height: 200px;
            object-fit: cover;
            background: linear-gradient(135deg, #f3f4f6 0%, #e5e7eb 100%);
            position: relative;
        }
        
        .product-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        
        .product-image-placeholder {
            width: 100%;
            height: 100%;
            display: flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(135deg, #f3f4f6 0%, #e5e7eb 100%);
            color: #64748b;
            font-size: 3rem;
        }
        
        .product-content {
            padding: 20px;
        }
        
        .product-name {
            font-size: 1.2rem;
            font-weight: 700;
            color: #1a202c;
            margin-bottom: 8px;
            line-height: 1.3;
        }
        
        .product-sku {
            color: #64748b;
            font-size: 0.9rem;
            margin-bottom: 12px;
        }
        
        .product-price {
            font-size: 1.5rem;
            font-weight: 700;
            color: #10b981;
            margin-bottom: 12px;
        }
        
        .product-cost {
            color: #64748b;
            font-size: 0.9rem;
            margin-bottom: 12px;
        }
        
        .product-stock {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 12px;
        }
        
        .stock-badge {
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 0.8rem;
            font-weight: 600;
        }
        
        .stock-good {
            background: #d1fae5;
            color: #065f46;
        }
        
        .stock-low {
            background: #fef3c7;
            color: #92400e;
        }
        
        .stock-out {
            background: #fee2e2;
            color: #991b1b;
        }
        
        .product-category {
            color: #64748b;
            font-size: 0.9rem;
            margin-bottom: 15px;
        }
        
        .product-actions {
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
        
        .filter-input,
        .filter-select {
            padding: 10px 15px;
            border: 1px solid #e5e7eb;
            border-radius: 8px;
            background: white;
            font-size: 14px;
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
        
        .no-products {
            text-align: center;
            padding: 60px 20px;
            color: #64748b;
        }
        
        .no-products i {
            font-size: 4rem;
            margin-bottom: 20px;
            opacity: 0.5;
        }
        
        @media (max-width: 768px) {
            .product-grid {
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
                <li>
                    <a href="customers.php">
                        <span class="icon">👥</span>
                        Customers
                    </a>
                </li>
                <li class="active">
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
                <h1>Products Management</h1>
                <p>Manage your product inventory with images and detailed information</p>
            </header>
            
            <div class="products-container">
                <?php if ($message): ?>
                    <div class="alert alert-success"><?php echo $message; ?></div>
                <?php endif; ?>
                
                <?php if ($error): ?>
                    <div class="alert alert-danger"><?php echo $error; ?></div>
                <?php endif; ?>
                
                <!-- Product Form -->
                <div class="product-form">
                    <div class="form-header">
                        <h2 class="form-title">
                            <?php echo $editingProduct ? 'Edit Product' : 'Add New Product'; ?>
                        </h2>
                        <p class="form-subtitle">
                            <?php echo $editingProduct ? 'Update product information and image' : 'Create a new product with image'; ?>
                        </p>
                    </div>
                    
                    <form method="POST" action="" enctype="multipart/form-data">
                        <input type="hidden" name="csrf_token" value="<?php echo Security::generateCSRFToken(); ?>">
                        <input type="hidden" name="action" value="<?php echo $editingProduct ? 'edit' : 'add'; ?>">
                        <?php if ($editingProduct): ?>
                            <input type="hidden" name="product_id" value="<?php echo $editingProduct['id']; ?>">
                        <?php endif; ?>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label for="name" class="form-label">Product Name *</label>
                                <input type="text" id="name" name="name" class="form-input" required 
                                       value="<?php echo $editingProduct ? sanitizeOutput($editingProduct['name']) : ''; ?>">
                            </div>
                            
                            <div class="form-group">
                                <label for="sku" class="form-label">SKU *</label>
                                <input type="text" id="sku" name="sku" class="form-input" required 
                                       value="<?php echo $editingProduct ? sanitizeOutput($editingProduct['sku']) : ''; ?>">
                            </div>
                        </div>
                        
                        <div class="form-group">
                            <label for="description" class="form-label">Description</label>
                            <textarea id="description" name="description" class="form-textarea"><?php echo $editingProduct ? sanitizeOutput($editingProduct['description']) : ''; ?></textarea>
                        </div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label for="price" class="form-label">Selling Price ($) *</label>
                                <input type="number" id="price" name="price" class="form-input" step="0.01" min="0.01" required 
                                       value="<?php echo $editingProduct ? number_format($editingProduct['price'], 2) : ''; ?>">
                            </div>
                            
                            <div class="form-group">
                                <label for="cost" class="form-label">Cost Price ($)</label>
                                <input type="number" id="cost" name="cost" class="form-input" step="0.01" min="0" 
                                       value="<?php echo $editingProduct ? number_format($editingProduct['cost'], 2) : ''; ?>">
                            </div>
                        </div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label for="stock_quantity" class="form-label">Stock Quantity</label>
                                <input type="number" id="stock_quantity" name="stock_quantity" class="form-input" min="0" 
                                       value="<?php echo $editingProduct ? $editingProduct['stock_quantity'] : '0'; ?>">
                            </div>
                            
                            <div class="form-group">
                                <label for="min_stock_level" class="form-label">Min Stock Level</label>
                                <input type="number" id="min_stock_level" name="min_stock_level" class="form-input" min="0" 
                                       value="<?php echo $editingProduct ? $editingProduct['min_stock_level'] : '10'; ?>">
                            </div>
                        </div>
                        
                        <div class="form-group">
                            <label for="category" class="form-label">Category</label>
                            <input type="text" id="category" name="category" class="form-input" 
                                   value="<?php echo $editingProduct ? sanitizeOutput($editingProduct['category']) : ''; ?>"
                                   placeholder="e.g., Electronics, Furniture, Office Supplies">
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Product Image</label>
                            <div class="image-upload <?php echo ($editingProduct && $editingProduct['image_url']) ? 'has-image' : ''; ?>">
                                <?php if ($editingProduct && $editingProduct['image_url']): ?>
                                    <img src="<?php echo sanitizeOutput($editingProduct['image_url']); ?>" alt="Product Image" class="image-preview">
                                <?php endif; ?>
                                <input type="file" id="product_image" name="product_image" accept="image/*" class="form-input">
                                <p style="margin: 10px 0; color: #64748b; font-size: 14px;">
                                    <?php echo $editingProduct && $editingProduct['image_url'] ? 'Change image or leave empty to keep current' : 'Upload product image (JPG, PNG, GIF, WebP)'; ?>
                                </p>
                            </div>
                        </div>
                        
                        <div class="form-actions" style="margin-top: 30px;">
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-save"></i>
                                <?php echo $editingProduct ? 'Update Product' : 'Add Product'; ?>
                            </button>
                            <?php if ($editingProduct): ?>
                                <a href="products.php" class="btn btn-secondary">Cancel</a>
                            <?php endif; ?>
                        </div>
                    </form>
                </div>
                
                <!-- Filter Section -->
                <div class="filter-section">
                    <div class="filter-header">
                        <h3 class="filter-title">🔍 Search & Filter Products</h3>
                    </div>
                    <form method="GET" action="" class="filter-form">
                        <input type="text" name="search" class="filter-input" placeholder="Search products..." 
                               value="<?php echo sanitizeOutput($search); ?>">
                        
                        <select name="category" class="filter-select">
                            <option value="">All Categories</option>
                            <?php while ($cat = mysqli_fetch_assoc($categories)): ?>
                                <option value="<?php echo sanitizeOutput($cat['category']); ?>" 
                                        <?php echo $category_filter === $cat['category'] ? 'selected' : ''; ?>>
                                    <?php echo sanitizeOutput($cat['category']); ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                        
                        <button type="submit" class="filter-btn">
                            <i class="fas fa-search"></i>
                            Search
                        </button>
                        <?php if (!empty($search) || !empty($category_filter)): ?>
                            <a href="products.php" class="filter-btn">
                                <i class="fas fa-times"></i>
                                Clear
                            </a>
                        <?php endif; ?>
                    </form>
                </div>
                
                <!-- Products Grid -->
                <?php if ($products && mysqli_num_rows($products) > 0): ?>
                    <div class="product-grid">
                        <?php while ($product = mysqli_fetch_assoc($products)): ?>
                            <div class="product-card">
                                <div class="product-image">
                                    <?php if ($product['image_url'] && file_exists($product['image_url'])): ?>
                                        <img src="<?php echo sanitizeOutput($product['image_url']); ?>" alt="<?php echo sanitizeOutput($product['name']); ?>">
                                    <?php else: ?>
                                        <div class="product-image-placeholder">
                                            <i class="fas fa-box"></i>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                
                                <div class="product-content">
                                    <h3 class="product-name"><?php echo sanitizeOutput($product['name']); ?></h3>
                                    <div class="product-sku">SKU: <?php echo sanitizeOutput($product['sku']); ?></div>
                                    
                                    <div class="product-price">$<?php echo number_format($product['price'], 2); ?></div>
                                    <?php if ($product['cost']): ?>
                                        <div class="product-cost">Cost: $<?php echo number_format($product['cost'], 2); ?></div>
                                    <?php endif; ?>
                                    
                                    <div class="product-stock">
                                        <span>Stock:</span>
                                        <span class="stock-badge <?php 
                                            echo $product['stock_quantity'] == 0 ? 'stock-out' : 
                                                 ($product['stock_quantity'] <= $product['min_stock_level'] ? 'stock-low' : 'stock-good'); 
                                        ?>">
                                            <?php echo $product['stock_quantity']; ?>
                                        </span>
                                        <?php if ($product['stock_quantity'] <= $product['min_stock_level'] && $product['stock_quantity'] > 0): ?>
                                            <span style="color: #f59e0b; font-size: 0.8rem;">⚠️ Low</span>
                                        <?php elseif ($product['stock_quantity'] == 0): ?>
                                            <span style="color: #ef4444; font-size: 0.8rem;">🚫 Out</span>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <?php if ($product['category']): ?>
                                        <div class="product-category">
                                            <i class="fas fa-tag"></i> <?php echo sanitizeOutput($product['category']); ?>
                                        </div>
                                    <?php endif; ?>
                                    
                                    <div class="product-actions">
                                        <a href="products.php?edit=<?php echo $product['id']; ?>" class="btn btn-warning">
                                            <i class="fas fa-edit"></i>
                                            Edit
                                        </a>
                                        
                                        <form method="POST" action="" style="display: inline-block;" 
                                              onsubmit="return confirm('Are you sure you want to delete this product?');">
                                            <input type="hidden" name="csrf_token" value="<?php echo Security::generateCSRFToken(); ?>">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="product_id" value="<?php echo $product['id']; ?>">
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
                    
                    <?php echo renderPagination($pagination, 'products.php?search=' . urlencode($search) . '&category=' . urlencode($category_filter)); ?>
                <?php else: ?>
                    <div class="no-products">
                        <i class="fas fa-box-open"></i>
                        <h3>No Products Found</h3>
                        <p>Start by adding your first product using the form above.</p>
                    </div>
                <?php endif; ?>
            </div>
        </main>
    </div>
</body>
</html>
