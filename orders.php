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
$editingOrder = null;

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CSRF Protection
    if (!isset($_POST['csrf_token']) || !Security::verifyCSRFToken($_POST['csrf_token'])) {
        $error = 'Invalid request. Please try again.';
    } else {
        if (isset($_POST['action'])) {
            switch ($_POST['action']) {
                case 'add':
                    $errors = validateRequired($_POST, ['customer_id']);
                    
                    if (!empty($errors)) {
                        $error = implode(', ', $errors);
                    } else {
                        try {
                            mysqli_begin_transaction($conn);
                            
                            $customer_id = (int) $_POST['customer_id'];
                            $shipping_address = Security::sanitizeInput($_POST['shipping_address'] ?? '');
                            $notes = Security::sanitizeInput($_POST['notes'] ?? '');
                            $order_status = Security::sanitizeInput($_POST['order_status'] ?? 'pending');
                            $payment_method = Security::sanitizeInput($_POST['payment_method'] ?? 'cash');
                            
                            // Generate unique order number
                            $order_number = 'ORD-' . date('Y') . '-' . str_pad(mt_rand(1, 99999), 5, '0', STR_PAD_LEFT);
                            
                            // Calculate total amount from items
                            $total_amount = 0;
                            $items = [];
                            
                            // Process items from form
                            if (isset($_POST['product_id']) && is_array($_POST['product_id'])) {
                                foreach ($_POST['product_id'] as $key => $product_id) {
                                    if (!empty($product_id) && isset($_POST['quantity'][$key])) {
                                        $quantity = (int) $_POST['quantity'][$key];
                                        $unit_price = (float) ($_POST['unit_price'][$key] ?? 0);
                                        $item_total = $quantity * $unit_price;
                                        $total_amount += $item_total;
                                        
                                        $items[] = [
                                            'product_id' => $product_id,
                                            'quantity' => $quantity,
                                            'unit_price' => $unit_price,
                                            'item_total' => $item_total
                                        ];
                                    }
                                }
                            }
                            
                            if (empty($items)) {
                                $error = 'Please add at least one item to the order.';
                            } else {
                                // Insert order
                                $insert_order_stmt = mysqli_prepare($conn, "
                                    INSERT INTO orders (order_number, customer_id, total_amount, shipping_address, notes, order_status, payment_method, created_by) 
                                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                                ");
                                mysqli_stmt_bind_param($insert_order_stmt, "sidsssss", $order_number, $customer_id, $total_amount, $shipping_address, $notes, $order_status, $payment_method, $_SESSION['user_id']);
                                
                                if (mysqli_stmt_execute($insert_order_stmt)) {
                                    $order_id = mysqli_insert_id($conn);
                                    
                                    // Insert order items
                                    foreach ($items as $item) {
                                        $item_stmt = mysqli_prepare($conn, "
                                            INSERT INTO order_items (order_id, product_id, quantity, unit_price, total_price) 
                                            VALUES (?, ?, ?, ?, ?)
                                        ");
                                        mysqli_stmt_bind_param($item_stmt, "iiddd", $order_id, $item['product_id'], $item['quantity'], $item['unit_price'], $item['item_total']);
                                        mysqli_stmt_execute($item_stmt);
                                        mysqli_stmt_close($item_stmt);
                                        
                                        // Update product stock
                                        $update_stock_stmt = mysqli_prepare($conn, "UPDATE products SET stock_quantity = stock_quantity - ? WHERE id = ?");
                                        mysqli_stmt_bind_param($update_stock_stmt, "ii", $item['quantity'], $item['product_id']);
                                        mysqli_stmt_execute($update_stock_stmt);
                                        mysqli_stmt_close($update_stock_stmt);
                                    }
                                    
                                    // Log the activity
                                    $log_stmt = mysqli_prepare($conn, "INSERT INTO activity_log (user_id, action, ip_address, user_agent) VALUES (?, 'create', ?, ?)");
                                    $ip = $_SERVER['REMOTE_ADDR'];
                                    $user_agent = $_SERVER['HTTP_USER_AGENT'];
                                    mysqli_stmt_bind_param($log_stmt, "iss", $_SESSION['user_id'], $ip, $user_agent);
                                    mysqli_stmt_execute($log_stmt);
                                    mysqli_stmt_close($log_stmt);
                                    
                                    mysqli_commit($conn);
                                    $message = 'Order created successfully! Order #' . $order_number;
                                } else {
                                    mysqli_rollback($conn);
                                    $error = 'Failed to create order.';
                                }
                                mysqli_stmt_close($insert_order_stmt);
                            }
                        } catch (Exception $e) {
                            mysqli_rollback($conn);
                            $error = 'Error creating order: ' . $e->getMessage();
                        }
                    }
                    break;
                    
                case 'update_status':
                    $order_id = (int) $_POST['order_id'];
                    $new_status = Security::sanitizeInput($_POST['new_status']);
                    
                    // Get old data for logging
                    $old_stmt = mysqli_prepare($conn, "SELECT * FROM orders WHERE id = ?");
                    mysqli_stmt_bind_param($old_stmt, "i", $order_id);
                    mysqli_stmt_execute($old_stmt);
                    $old_result = mysqli_stmt_get_result($old_stmt);
                    $old_data = mysqli_fetch_assoc($old_result);
                    
                    // Update order status
                    $update_stmt = mysqli_prepare($conn, "UPDATE orders SET order_status = ?, updated_at = NOW() WHERE id = ?");
                    mysqli_stmt_bind_param($update_stmt, "si", $new_status, $order_id);
                    
                    if (mysqli_stmt_execute($update_stmt)) {
                        // Log the activity
                        $log_stmt = mysqli_prepare($conn, "INSERT INTO activity_log (user_id, action, ip_address, user_agent) VALUES (?, 'update', ?, ?)");
                        $ip = $_SERVER['REMOTE_ADDR'];
                        $user_agent = $_SERVER['HTTP_USER_AGENT'];
                        mysqli_stmt_bind_param($log_stmt, "iss", $_SESSION['user_id'], $ip, $user_agent);
                        mysqli_stmt_execute($log_stmt);
                        mysqli_stmt_close($log_stmt);
                        
                        $message = 'Order status updated successfully!';
                    } else {
                        $error = 'Failed to update order status.';
                    }
                    mysqli_stmt_close($update_stmt);
                    mysqli_stmt_close($old_stmt);
                    break;
                    
                case 'delete':
                    $order_id = (int) $_POST['order_id'];
                    
                    // Get old data for logging
                    $old_stmt = mysqli_prepare($conn, "SELECT * FROM orders WHERE id = ?");
                    mysqli_stmt_bind_param($old_stmt, "i", $order_id);
                    mysqli_stmt_execute($old_stmt);
                    $old_result = mysqli_stmt_get_result($old_stmt);
                    $old_data = mysqli_fetch_assoc($old_result);
                    
                    // Soft delete by setting is_active = 0
                    $delete_stmt = mysqli_prepare($conn, "UPDATE orders SET is_active = 0 WHERE id = ?");
                    mysqli_stmt_bind_param($delete_stmt, "i", $order_id);
                    
                    if (mysqli_stmt_execute($delete_stmt)) {
                        // Log the activity
                        $log_stmt = mysqli_prepare($conn, "INSERT INTO activity_log (user_id, action, ip_address, user_agent) VALUES (?, 'delete', ?, ?)");
                        $ip = $_SERVER['REMOTE_ADDR'];
                        $user_agent = $_SERVER['HTTP_USER_AGENT'];
                        mysqli_stmt_bind_param($log_stmt, "iss", $_SESSION['user_id'], $ip, $user_agent);
                        mysqli_stmt_execute($log_stmt);
                        mysqli_stmt_close($log_stmt);
                        
                        $message = 'Order deleted successfully!';
                    } else {
                        $error = 'Failed to delete order.';
                    }
                    mysqli_stmt_close($delete_stmt);
                    mysqli_stmt_close($old_stmt);
                    break;
            }
        }
    }
}

// Handle edit request
if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    $order_id = (int) $_GET['edit'];
    $edit_stmt = mysqli_prepare($conn, "SELECT * FROM orders WHERE id = ? AND is_active = 1");
    mysqli_stmt_bind_param($edit_stmt, "i", $order_id);
    mysqli_stmt_execute($edit_stmt);
    $edit_result = mysqli_stmt_get_result($edit_stmt);
    $editingOrder = mysqli_fetch_assoc($edit_result);
    mysqli_stmt_close($edit_stmt);
    
    // Get order items if editing
    if ($editingOrder) {
        $items_stmt = mysqli_prepare($conn, "SELECT oi.*, p.name as product_name FROM order_items oi JOIN products p ON oi.product_id = p.id WHERE oi.order_id = ?");
        mysqli_stmt_bind_param($items_stmt, "i", $order_id);
        mysqli_stmt_execute($items_stmt);
        $items_result = mysqli_stmt_get_result($items_stmt);
        $editingOrder['items'] = [];
        while ($item = mysqli_fetch_assoc($items_result)) {
            $editingOrder['items'][] = $item;
        }
        mysqli_stmt_close($items_stmt);
    }
}

// Get orders with pagination
$page = isset($_GET['page']) ? (int) $_GET['page'] : 1;
$recordsPerPage = 10;
$search = isset($_GET['search']) ? Security::sanitizeInput($_GET['search']) : '';
$status_filter = isset($_GET['status']) ? Security::sanitizeInput($_GET['status']) : '';

$whereClause = "WHERE o.is_active = 1";
$params = [];
$types = '';

if (!empty($search)) {
    $whereClause .= " AND (o.order_number LIKE ? OR c.first_name LIKE ? OR c.last_name LIKE ? OR c.email LIKE ?)";
    $searchParam = "%$search%";
    $params = array_merge($params, [$searchParam, $searchParam, $searchParam, $searchParam]);
    $types .= "ssss";
}

if (!empty($status_filter)) {
    $whereClause .= " AND o.order_status = ?";
    $params[] = $status_filter;
    $types .= "s";
}

// Get total records
$count_sql = "SELECT COUNT(*) as total FROM orders o JOIN customers c ON o.customer_id = c.id $whereClause";
$count_stmt = mysqli_prepare($conn, $count_sql);
if (!empty($params)) {
    mysqli_stmt_bind_param($count_stmt, $types, ...$params);
}
mysqli_stmt_execute($count_stmt);
$count_result = mysqli_stmt_get_result($count_stmt);
$totalRecords = mysqli_fetch_assoc($count_result)['total'];
mysqli_stmt_close($count_stmt);

$pagination = getPaginationData($page, $totalRecords, $recordsPerPage);

// Get orders
$sql = "SELECT o.*, c.first_name, c.last_name, c.email FROM orders o 
        JOIN customers c ON o.customer_id = c.id 
        $whereClause 
        ORDER BY o.created_at DESC 
        LIMIT ? OFFSET ?";
$stmt = mysqli_prepare($conn, $sql);

// Combine all parameters into one array
$allParams = $params;
$allTypes = $types;

// Add pagination parameters
$allParams[] = $recordsPerPage;
$allParams[] = $pagination['offset'];
$allTypes .= "ii";

// Bind all parameters at once
mysqli_stmt_bind_param($stmt, $allTypes, ...$allParams);
mysqli_stmt_execute($stmt);
$orders = mysqli_stmt_get_result($stmt);
mysqli_stmt_close($stmt);

// Get customers for dropdown
$customers_stmt = mysqli_prepare($conn, "SELECT id, CONCAT(first_name, ' ', last_name) as name, email FROM customers WHERE is_active = 1 ORDER BY name");
mysqli_stmt_execute($customers_stmt);
$customers = mysqli_stmt_get_result($customers_stmt);
mysqli_stmt_close($customers_stmt);

// Get products for order items
$products_stmt = mysqli_prepare($conn, "SELECT id, name, price, stock_quantity FROM products WHERE is_active = 1 ORDER BY name");
mysqli_stmt_execute($products_stmt);
$products = mysqli_stmt_get_result($products_stmt);
mysqli_stmt_close($products_stmt);

mysqli_close($conn);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Orders - Business Management System</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .order-form {
            background: white;
            border-radius: 15px;
            padding: 30px;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
            margin-bottom: 30px;
        }
        
        .order-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 25px;
            border-radius: 15px 15px 0 0;
            margin: -30px -30px 30px -30px;
        }
        
        .order-title {
            font-size: 1.8rem;
            font-weight: 700;
            margin-bottom: 5px;
        }
        
        .order-subtitle {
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
        
        .items-section {
            background: #f8fafc;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 20px;
        }
        
        .items-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }
        
        .items-title {
            font-size: 1.2rem;
            font-weight: 600;
            color: #1a202c;
        }
        
        .add-item-btn {
            background: #667eea;
            color: white;
            border: none;
            padding: 8px 16px;
            border-radius: 6px;
            cursor: pointer;
            font-size: 14px;
            transition: all 0.3s ease;
        }
        
        .add-item-btn:hover {
            background: #5a67d8;
            transform: translateY(-1px);
        }
        
        .order-item {
            background: white;
            border-radius: 8px;
            padding: 15px;
            margin-bottom: 15px;
            border: 1px solid #e5e7eb;
            transition: all 0.3s ease;
        }
        
        .order-item:hover {
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
        }
        
        .item-row {
            display: grid;
            grid-template-columns: 2fr 1fr 1fr 1fr auto;
            gap: 15px;
            align-items: center;
        }
        
        .remove-item-btn {
            background: #ef4444;
            color: white;
            border: none;
            padding: 8px 12px;
            border-radius: 6px;
            cursor: pointer;
            font-size: 14px;
            transition: all 0.3s ease;
        }
        
        .remove-item-btn:hover {
            background: #dc2626;
        }
        
        .order-summary {
            background: linear-gradient(135deg, #f8fafc 0%, #e5e7eb 100%);
            border-radius: 10px;
            padding: 20px;
            margin-top: 20px;
        }
        
        .summary-row {
            display: flex;
            justify-content: space-between;
            margin-bottom: 10px;
            font-size: 16px;
        }
        
        .summary-total {
            font-weight: 700;
            font-size: 1.2rem;
            color: #667eea;
            padding-top: 10px;
            border-top: 2px solid #e5e7eb;
        }
        
        .status-badge {
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            text-transform: uppercase;
        }
        
        .status-pending {
            background: #fef3c7;
            color: #92400e;
        }
        
        .status-processing {
            background: #dbeafe;
            color: #1e40af;
        }
        
        .status-shipped {
            background: #e0e7ff;
            color: #4338ca;
        }
        
        .status-delivered {
            background: #d1fae5;
            color: #065f46;
        }
        
        .status-cancelled {
            background: #fee2e2;
            color: #991b1b;
        }
        
        .order-table {
            background: white;
            border-radius: 15px;
            overflow: hidden;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
        }
        
        .table-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 25px 30px;
        }
        
        .table-title {
            font-size: 1.5rem;
            font-weight: 700;
            margin-bottom: 15px;
        }
        
        .filter-form {
            display: flex;
            gap: 15px;
            align-items: center;
            flex-wrap: wrap;
        }
        
        .filter-input,
        .filter-select {
            background: rgba(255, 255, 255, 0.2);
            border: 1px solid rgba(255, 255, 255, 0.3);
            color: white;
            padding: 8px 12px;
            border-radius: 6px;
            font-size: 14px;
        }
        
        .filter-input::placeholder {
            color: rgba(255, 255, 255, 0.7);
        }
        
        .filter-btn {
            background: rgba(255, 255, 255, 0.3);
            color: white;
            border: 1px solid rgba(255, 255, 255, 0.3);
            padding: 8px 16px;
            border-radius: 6px;
            cursor: pointer;
            font-size: 14px;
            transition: all 0.3s ease;
        }
        
        .filter-btn:hover {
            background: rgba(255, 255, 255, 0.4);
        }
        
        .table-content {
            padding: 0;
        }
        
        .orders-table {
            width: 100%;
            border-collapse: collapse;
        }
        
        .orders-table th {
            background: #f8fafc;
            padding: 15px;
            text-align: left;
            font-weight: 600;
            color: #1a202c;
            border-bottom: 2px solid #e5e7eb;
        }
        
        .orders-table td {
            padding: 15px;
            border-bottom: 1px solid #f0f0f0;
        }
        
        .orders-table tr:hover {
            background: #f8fafc;
        }
        
        .order-number {
            font-weight: 700;
            color: #667eea;
        }
        
        .customer-info {
            font-weight: 600;
            color: #1a202c;
            margin-bottom: 2px;
        }
        
        .customer-email {
            font-size: 14px;
            color: #64748b;
        }
        
        .amount {
            font-weight: 700;
            color: #10b981;
            font-size: 16px;
        }
        
        .action-buttons {
            display: flex;
            gap: 8px;
        }
        
        .btn-sm {
            padding: 6px 12px;
            font-size: 13px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }
        
        .btn-view {
            background: #3b82f6;
            color: white;
        }
        
        .btn-view:hover {
            background: #2563eb;
            transform: translateY(-1px);
        }
        
        .btn-edit {
            background: #f59e0b;
            color: white;
        }
        
        .btn-edit:hover {
            background: #d97706;
            transform: translateY(-1px);
        }
        
        .btn-delete {
            background: #ef4444;
            color: white;
        }
        
        .btn-delete:hover {
            background: #dc2626;
            transform: translateY(-1px);
        }
        
        @media (max-width: 768px) {
            .form-row {
                grid-template-columns: 1fr;
            }
            
            .item-row {
                grid-template-columns: 1fr;
                gap: 10px;
            }
            
            .filter-form {
                flex-direction: column;
                align-items: stretch;
            }
            
            .orders-table {
                font-size: 14px;
            }
            
            .orders-table th,
            .orders-table td {
                padding: 10px;
            }
            
            .action-buttons {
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
                <li class="active">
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
                <h1>Orders Management</h1>
                <p>Manage customer orders and track shipment status</p>
            </header>
            
            <div class="content-area" style="padding: 30px;">
                <?php if ($message): ?>
                    <div class="alert alert-success"><?php echo $message; ?></div>
                <?php endif; ?>
                
                <?php if ($error): ?>
                    <div class="alert alert-danger"><?php echo $error; ?></div>
                <?php endif; ?>
                
                <!-- Order Form -->
                <div class="order-form">
                    <div class="order-header">
                        <h2 class="order-title">
                            <?php echo $editingOrder ? 'Edit Order #' . $editingOrder['order_number'] : 'Create New Order'; ?>
                        </h2>
                        <p class="order-subtitle">
                            <?php echo $editingOrder ? 'Update order details and items' : 'Fill in the details to create a new order'; ?>
                        </p>
                    </div>
                    
                    <form method="POST" action="" id="orderForm">
                        <input type="hidden" name="csrf_token" value="<?php echo Security::generateCSRFToken(); ?>">
                        <input type="hidden" name="action" value="<?php echo $editingOrder ? 'edit' : 'add'; ?>">
                        <?php if ($editingOrder): ?>
                            <input type="hidden" name="order_id" value="<?php echo $editingOrder['id']; ?>">
                        <?php endif; ?>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label for="customer_id" class="form-label">Customer *</label>
                                <select id="customer_id" name="customer_id" class="form-select" required>
                                    <option value="">Select Customer</option>
                                    <?php while ($customer = mysqli_fetch_assoc($customers)): ?>
                                        <option value="<?php echo $customer['id']; ?>" 
                                                <?php echo $editingOrder && $editingOrder['customer_id'] == $customer['id'] ? 'selected' : ''; ?>>
                                            <?php echo sanitizeOutput($customer['name'] . ' - ' . $customer['email']); ?>
                                        </option>
                                    <?php endwhile; ?>
                                </select>
                            </div>
                            
                            <?php if (!$editingOrder): ?>
                            <div class="form-group">
                                <label for="order_status" class="form-label">Order Status</label>
                                <select id="order_status" name="order_status" class="form-select">
                                    <option value="pending">Pending</option>
                                    <option value="processing">Processing</option>
                                    <option value="shipped">Shipped</option>
                                    <option value="delivered">Delivered</option>
                                </select>
                            </div>
                            <?php endif; ?>
                            
                            <div class="form-group">
                                <label for="payment_method" class="form-label">Payment Method</label>
                                <select id="payment_method" name="payment_method" class="form-select">
                                    <option value="cash">Cash</option>
                                    <option value="card">Credit Card</option>
                                    <option value="bank_transfer">Bank Transfer</option>
                                    <option value="paypal">PayPal</option>
                                </select>
                            </div>
                        </div>
                        
                        <div class="form-group">
                            <label for="shipping_address" class="form-label">Shipping Address</label>
                            <textarea id="shipping_address" name="shipping_address" class="form-textarea" 
                                      placeholder="Enter shipping address"><?php echo $editingOrder ? sanitizeOutput($editingOrder['shipping_address']) : ''; ?></textarea>
                        </div>
                        
                        <div class="form-group">
                            <label for="notes" class="form-label">Order Notes</label>
                            <textarea id="notes" name="notes" class="form-textarea" 
                                      placeholder="Enter any special instructions or notes"><?php echo $editingOrder ? sanitizeOutput($editingOrder['notes']) : ''; ?></textarea>
                        </div>
                        
                        <!-- Order Items -->
                        <div class="items-section">
                            <div class="items-header">
                                <h3 class="items-title">Order Items</h3>
                                <button type="button" class="add-item-btn" onclick="addOrderItem()">
                                    <i class="fas fa-plus"></i> Add Item
                                </button>
                            </div>
                            
                            <div id="orderItems">
                                <?php if ($editingOrder && !empty($editingOrder['items'])): ?>
                                    <?php foreach ($editingOrder['items'] as $index => $item): ?>
                                        <div class="order-item" data-item-index="<?php echo $index; ?>">
                                            <div class="item-row">
                                                <select name="product_id[]" class="form-select" required onchange="updatePrice(<?php echo $index; ?>)">
                                                    <option value="">Select Product</option>
                                                    <?php 
                                                    mysqli_data_seek($products, 0);
                                                    while ($product = mysqli_fetch_assoc($products)): ?>
                                                        <option value="<?php echo $product['id']; ?>" 
                                                                data-price="<?php echo $product['price']; ?>"
                                                                data-stock="<?php echo $product['stock_quantity']; ?>"
                                                                <?php echo $item['product_id'] == $product['id'] ? 'selected' : ''; ?>>
                                                            <?php echo sanitizeOutput($product['name']); ?> (Stock: <?php echo $product['stock_quantity']; ?>)
                                                        </option>
                                                    <?php endwhile; ?>
                                                </select>
                                                
                                                <input type="number" name="quantity[]" class="form-input" placeholder="Qty" 
                                                       min="1" value="<?php echo $item['quantity']; ?>" 
                                                       onchange="updateItemTotal(<?php echo $index; ?>)" required>
                                                
                                                <input type="number" name="unit_price[]" class="form-input" placeholder="Unit Price" 
                                                       step="0.01" min="0" value="<?php echo $item['unit_price']; ?>" 
                                                       onchange="updateItemTotal(<?php echo $index; ?>)" required>
                                                
                                                <input type="text" class="form-input" placeholder="Total" 
                                                       value="<?php echo formatCurrency($item['total_price']); ?>" readonly>
                                                
                                                <button type="button" class="remove-item-btn" onclick="removeOrderItem(<?php echo $index; ?>)">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                        
                        <!-- Order Summary -->
                        <div class="order-summary">
                            <div class="summary-row">
                                <span>Subtotal:</span>
                                <span id="subtotal">$0.00</span>
                            </div>
                            <div class="summary-row">
                                <span>Tax (10%):</span>
                                <span id="tax">$0.00</span>
                            </div>
                            <div class="summary-row">
                                <span>Shipping:</span>
                                <span id="shipping">$0.00</span>
                            </div>
                            <div class="summary-row summary-total">
                                <span>Total:</span>
                                <span id="totalAmount">$0.00</span>
                            </div>
                        </div>
                        
                        <div class="form-actions" style="margin-top: 30px;">
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-save"></i>
                                <?php echo $editingOrder ? 'Update Order' : 'Create Order'; ?>
                            </button>
                            <?php if ($editingOrder): ?>
                                <a href="orders.php" class="btn btn-secondary">Cancel</a>
                            <?php endif; ?>
                        </div>
                    </form>
                </div>
                
                <!-- Orders Table -->
                <div class="order-table">
                    <div class="table-header">
                        <h2 class="table-title">Orders List</h2>
                        <form method="GET" action="" class="filter-form">
                            <input type="text" name="search" class="filter-input" placeholder="Search orders..." 
                                   value="<?php echo sanitizeOutput($search); ?>">
                            
                            <select name="status" class="filter-select">
                                <option value="">All Status</option>
                                <option value="pending" <?php echo $status_filter === 'pending' ? 'selected' : ''; ?>>Pending</option>
                                <option value="processing" <?php echo $status_filter === 'processing' ? 'selected' : ''; ?>>Processing</option>
                                <option value="shipped" <?php echo $status_filter === 'shipped' ? 'selected' : ''; ?>>Shipped</option>
                                <option value="delivered" <?php echo $status_filter === 'delivered' ? 'selected' : ''; ?>>Delivered</option>
                                <option value="cancelled" <?php echo $status_filter === 'cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                            </select>
                            
                            <button type="submit" class="filter-btn">
                                <i class="fas fa-filter"></i> Filter
                            </button>
                            <?php if (!empty($search) || !empty($status_filter)): ?>
                                <a href="orders.php" class="filter-btn">
                                    <i class="fas fa-times"></i> Clear
                                </a>
                            <?php endif; ?>
                        </form>
                    </div>
                    
                    <div class="table-content">
                        <?php if ($orders->num_rows > 0): ?>
                            <table class="orders-table">
                                <thead>
                                    <tr>
                                        <th>Order #</th>
                                        <th>Customer</th>
                                        <th>Date</th>
                                        <th>Status</th>
                                        <th>Amount</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php while ($order = mysqli_fetch_assoc($orders)): ?>
                                        <tr>
                                            <td>
                                                <span class="order-number"><?php echo sanitizeOutput($order['order_number']); ?></span>
                                            </td>
                                            <td>
                                                <div class="customer-info"><?php echo sanitizeOutput($order['first_name'] . ' ' . $order['last_name']); ?></div>
                                                <div class="customer-email"><?php echo sanitizeOutput($order['email']); ?></div>
                                            </td>
                                            <td><?php echo formatDate($order['created_at']); ?></td>
                                            <td>
                                                <span class="status-badge status-<?php echo sanitizeOutput($order['order_status']); ?>">
                                                    <?php echo sanitizeOutput(ucfirst($order['order_status'])); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <span class="amount"><?php echo formatCurrency($order['total_amount']); ?></span>
                                            </td>
                                            <td>
                                                <div class="action-buttons">
                                                    <a href="orders.php?edit=<?php echo $order['id']; ?>" class="btn-sm btn-view">
                                                        <i class="fas fa-eye"></i> View
                                                    </a>
                                                    
                                                    <form method="POST" action="" style="display: inline-block;" 
                                                          onsubmit="return confirm('Are you sure you want to delete this order?');">
                                                        <input type="hidden" name="csrf_token" value="<?php echo Security::generateCSRFToken(); ?>">
                                                        <input type="hidden" name="action" value="delete">
                                                        <input type="hidden" name="order_id" value="<?php echo $order['id']; ?>">
                                                        <button type="submit" class="btn-sm btn-delete">
                                                            <i class="fas fa-trash"></i> Delete
                                                        </button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                            
                            <?php echo renderPagination($pagination, 'orders.php?search=' . urlencode($search) . '&status=' . urlencode($status_filter)); ?>
                        <?php else: ?>
                            <div style="text-align: center; padding: 60px 20px; color: #64748b;">
                                <i class="fas fa-shopping-bag" style="font-size: 3rem; margin-bottom: 20px; opacity: 0.5;"></i>
                                <h3 style="margin-bottom: 10px;">No orders found</h3>
                                <p>Start by creating your first order using the form above.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </main>
    </div>
    
    <script>
        let itemIndex = <?php echo $editingOrder && !empty($editingOrder['items']) ? count($editingOrder['items']) : 0; ?>;
        
        function addOrderItem() {
            const container = document.getElementById('orderItems');
            const itemDiv = document.createElement('div');
            itemDiv.className = 'order-item';
            itemDiv.setAttribute('data-item-index', itemIndex);
            
            itemDiv.innerHTML = `
                <div class="item-row">
                    <select name="product_id[]" class="form-select" required onchange="updatePrice(${itemIndex})">
                        <option value="">Select Product</option>
                        <?php 
                        mysqli_data_seek($products, 0);
                        while ($product = mysqli_fetch_assoc($products)): ?>
                            <option value="<?php echo $product['id']; ?>" 
                                    data-price="<?php echo $product['price']; ?>"
                                    data-stock="<?php echo $product['stock_quantity']; ?>">
                                <?php echo sanitizeOutput($product['name']); ?> (Stock: <?php echo $product['stock_quantity']; ?>)
                            </option>
                        <?php endwhile; ?>
                    </select>
                    
                    <input type="number" name="quantity[]" class="form-input" placeholder="Qty" 
                           min="1" value="1" onchange="updateItemTotal(${itemIndex})" required>
                    
                    <input type="number" name="unit_price[]" class="form-input" placeholder="Unit Price" 
                           step="0.01" min="0" onchange="updateItemTotal(${itemIndex})" readonly>
                    
                    <input type="text" class="form-input" placeholder="Total" readonly>
                    
                    <button type="button" class="remove-item-btn" onclick="removeOrderItem(${itemIndex})">
                        <i class="fas fa-trash"></i>
                    </button>
                </div>
            `;
            
            container.appendChild(itemDiv);
            itemIndex++;
        }
        
        function removeOrderItem(index) {
            const item = document.querySelector(`[data-item-index="${index}"]`);
            if (item) {
                item.remove();
                updateOrderSummary();
            }
        }
        
        function updatePrice(index) {
            const select = document.querySelector(`[data-item-index="${index}"] select[name="product_id[]"]`);
            const priceInput = document.querySelector(`[data-item-index="${index}"] input[name="unit_price[]"]`);
            const selectedOption = select.options[select.selectedIndex];
            
            if (selectedOption && selectedOption.value) {
                const price = selectedOption.getAttribute('data-price');
                const stock = selectedOption.getAttribute('data-stock');
                priceInput.value = price;
                
                // Check stock availability
                const quantityInput = document.querySelector(`[data-item-index="${index}"] input[name="quantity[]"]`);
                if (parseInt(quantityInput.value) > parseInt(stock)) {
                    quantityInput.value = stock;
                    alert('Only ' + stock + ' items available in stock.');
                }
            } else {
                priceInput.value = '';
            }
            
            updateItemTotal(index);
        }
        
        function updateItemTotal(index) {
            const quantityInput = document.querySelector(`[data-item-index="${index}"] input[name="quantity[]"]`);
            const priceInput = document.querySelector(`[data-item-index="${index}"] input[name="unit_price[]"]`);
            const totalInput = document.querySelector(`[data-item-index="${index}"] input[readonly]");
            
            const quantity = parseFloat(quantityInput.value) || 0;
            const price = parseFloat(priceInput.value) || 0;
            const total = quantity * price;
            
            totalInput.value = '$' + total.toFixed(2);
            updateOrderSummary();
        }
        
        function updateOrderSummary() {
            let subtotal = 0;
            const items = document.querySelectorAll('.order-item');
            
            items.forEach(item => {
                const totalText = item.querySelector('input[readonly]').value;
                const total = parseFloat(totalText.replace('$', '')) || 0;
                subtotal += total;
            });
            
            const tax = subtotal * 0.1;
            const shipping = subtotal > 0 ? 10 : 0;
            const total = subtotal + tax + shipping;
            
            document.getElementById('subtotal').textContent = '$' + subtotal.toFixed(2);
            document.getElementById('tax').textContent = '$' + tax.toFixed(2);
            document.getElementById('shipping').textContent = '$' + shipping.toFixed(2);
            document.getElementById('totalAmount').textContent = '$' + total.toFixed(2);
        }
        
        // Initialize calculations on page load
        document.addEventListener('DOMContentLoaded', function() {
            updateOrderSummary();
        });
    </script>
</body>
</html>
