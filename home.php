<?php
// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once 'config/database.php';
require_once 'includes/functions.php';

// Check if user is logged in, if not redirect to login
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

// Get dashboard statistics
$total_customers = 0;
$total_products = 0;
$total_orders = 0;
$low_stock_products = 0;
$recent_orders = [];
$recent_customers = [];

// Get total customers
$customers_stmt = mysqli_prepare($conn, "SELECT COUNT(*) as total FROM customers WHERE is_active = 1");
if ($customers_stmt) {
    if (mysqli_stmt_execute($customers_stmt)) {
        $customers_result = mysqli_stmt_get_result($customers_stmt);
        $total_customers = mysqli_fetch_assoc($customers_result)['total'];
    }
    mysqli_stmt_close($customers_stmt);
}

// Get total products
$products_stmt = mysqli_prepare($conn, "SELECT COUNT(*) as total FROM products WHERE is_active = 1");
if ($products_stmt) {
    if (mysqli_stmt_execute($products_stmt)) {
        $products_result = mysqli_stmt_get_result($products_stmt);
        $total_products = mysqli_fetch_assoc($products_result)['total'];
    }
    mysqli_stmt_close($products_stmt);
}

// Get total orders (if orders table exists)
$orders_table_check = mysqli_query($conn, "SHOW TABLES LIKE 'orders'");
if (mysqli_num_rows($orders_table_check) > 0) {
    $orders_stmt = mysqli_prepare($conn, "SELECT COUNT(*) as total FROM orders WHERE is_active = 1");
    if ($orders_stmt) {
        if (mysqli_stmt_execute($orders_stmt)) {
            $orders_result = mysqli_stmt_get_result($orders_stmt);
            $total_orders = mysqli_fetch_assoc($orders_result)['total'];
        }
        mysqli_stmt_close($orders_stmt);
    }
    
    // Get recent orders
    $recent_orders_stmt = mysqli_prepare($conn, "SELECT o.*, c.first_name, c.last_name FROM orders o JOIN customers c ON o.customer_id = c.id WHERE o.is_active = 1 ORDER BY o.created_at DESC LIMIT 5");
    if ($recent_orders_stmt) {
        if (mysqli_stmt_execute($recent_orders_stmt)) {
            $recent_orders_result = mysqli_stmt_get_result($recent_orders_stmt);
            while ($order = mysqli_fetch_assoc($recent_orders_result)) {
                $recent_orders[] = $order;
            }
        }
        mysqli_stmt_close($recent_orders_stmt);
    }
}

// Get low stock products
$low_stock_stmt = mysqli_prepare($conn, "SELECT COUNT(*) as total FROM products WHERE is_active = 1 AND stock_quantity <= min_stock_level");
if ($low_stock_stmt) {
    if (mysqli_stmt_execute($low_stock_stmt)) {
        $low_stock_result = mysqli_stmt_get_result($low_stock_stmt);
        $low_stock_products = mysqli_fetch_assoc($low_stock_result)['total'];
    }
    mysqli_stmt_close($low_stock_stmt);
}

// Get recent customers
$recent_customers_stmt = mysqli_prepare($conn, "SELECT * FROM customers WHERE is_active = 1 ORDER BY created_at DESC LIMIT 5");
if ($recent_customers_stmt) {
    if (mysqli_stmt_execute($recent_customers_stmt)) {
        $recent_customers_result = mysqli_stmt_get_result($recent_customers_stmt);
        while ($customer = mysqli_fetch_assoc($recent_customers_result)) {
            $recent_customers[] = $customer;
        }
    }
    mysqli_stmt_close($recent_customers_stmt);
}

mysqli_close($conn);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Home - Business Management System</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .home-container {
            padding: 30px;
            background: linear-gradient(135deg, #f8fafc 0%, #e5e7eb 100%);
            min-height: 100vh;
        }
        
        .welcome-header {
            background: white;
            border-radius: 20px;
            padding: 40px;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.1);
            margin-bottom: 30px;
            text-align: center;
            position: relative;
            overflow: hidden;
        }
        
        .welcome-header::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 5px;
            background: linear-gradient(90deg, #667eea 0%, #764ba2 100%);
        }
        
        .logo-container {
            margin-bottom: 20px;
        }
        
        .logo {
            width: 200px;
            height: auto;
            margin: 0 auto;
        }
        
        .welcome-title {
            font-size: 2.5rem;
            font-weight: 800;
            color: #1a202c;
            margin-bottom: 10px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }
        
        .welcome-subtitle {
            font-size: 1.2rem;
            color: #64748b;
            margin-bottom: 20px;
        }
        
        .user-info {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 15px;
            background: #f8fafc;
            padding: 15px 30px;
            border-radius: 50px;
            display: inline-flex;
        }
        
        .user-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 700;
            font-size: 1.2rem;
        }
        
        .user-details {
            text-align: left;
        }
        
        .user-name {
            font-weight: 700;
            color: #1a202c;
            margin-bottom: 2px;
        }
        
        .user-role {
            font-size: 0.9rem;
            color: #64748b;
        }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 25px;
            margin-bottom: 30px;
        }
        
        .stat-card {
            background: white;
            border-radius: 15px;
            padding: 30px;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
            transition: transform 0.3s ease, box-shadow 0.3s ease;
            position: relative;
            overflow: hidden;
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.15);
        }
        
        .stat-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(90deg, #667eea 0%, #764ba2 100%);
        }
        
        .stat-icon {
            width: 60px;
            height: 60px;
            border-radius: 50%;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1.5rem;
            margin-bottom: 20px;
        }
        
        .stat-number {
            font-size: 2.5rem;
            font-weight: 800;
            color: #1a202c;
            margin-bottom: 5px;
        }
        
        .stat-label {
            font-size: 1rem;
            color: #64748b;
            font-weight: 600;
        }
        
        .stat-change {
            display: inline-block;
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 0.8rem;
            font-weight: 600;
            margin-top: 10px;
        }
        
        .stat-change.positive {
            background: #d1fae5;
            color: #065f46;
        }
        
        .stat-change.negative {
            background: #fee2e2;
            color: #991b1b;
        }
        
        .content-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 25px;
            margin-bottom: 30px;
        }
        
        .content-card {
            background: white;
            border-radius: 15px;
            padding: 30px;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
        }
        
        .card-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 25px;
            padding-bottom: 15px;
            border-bottom: 2px solid #e5e7eb;
        }
        
        .card-title {
            font-size: 1.5rem;
            font-weight: 700;
            color: #1a202c;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .card-icon {
            width: 35px;
            height: 35px;
            border-radius: 50%;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1rem;
        }
        
        .card-action {
            color: #667eea;
            text-decoration: none;
            font-weight: 600;
            transition: color 0.3s ease;
        }
        
        .card-action:hover {
            color: #5a67d8;
        }
        
        .list-item {
            display: flex;
            align-items: center;
            padding: 15px 0;
            border-bottom: 1px solid #f3f4f6;
            transition: background-color 0.3s ease;
        }
        
        .list-item:hover {
            background-color: #f8fafc;
            margin: 0 -15px;
            padding: 15px;
            border-radius: 8px;
        }
        
        .list-item:last-child {
            border-bottom: none;
        }
        
        .list-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 700;
            margin-right: 15px;
            flex-shrink: 0;
        }
        
        .list-content {
            flex: 1;
        }
        
        .list-title {
            font-weight: 600;
            color: #1a202c;
            margin-bottom: 2px;
        }
        
        .list-subtitle {
            font-size: 0.9rem;
            color: #64748b;
        }
        
        .list-meta {
            text-align: right;
            font-size: 0.85rem;
            color: #64748b;
        }
        
        .quick-actions {
            background: white;
            border-radius: 15px;
            padding: 30px;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
        }
        
        .actions-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
        }
        
        .action-btn {
            display: flex;
            align-items: center;
            gap: 15px;
            padding: 20px;
            background: #f8fafc;
            border: 2px solid #e5e7eb;
            border-radius: 12px;
            text-decoration: none;
            color: #1a202c;
            font-weight: 600;
            transition: all 0.3s ease;
        }
        
        .action-btn:hover {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-color: transparent;
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(102, 126, 234, 0.3);
        }
        
        .action-icon {
            width: 45px;
            height: 45px;
            border-radius: 50%;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1.2rem;
            transition: all 0.3s ease;
        }
        
        .action-btn:hover .action-icon {
            background: white;
            color: #667eea;
        }
        
        .action-content {
            flex: 1;
        }
        
        .action-title {
            margin-bottom: 2px;
        }
        
        .action-desc {
            font-size: 0.85rem;
            opacity: 0.8;
        }
        
        .empty-state {
            text-align: center;
            padding: 40px 20px;
            color: #64748b;
        }
        
        .empty-state i {
            font-size: 3rem;
            margin-bottom: 15px;
            opacity: 0.5;
        }
        
        @media (max-width: 768px) {
            .welcome-header {
                padding: 30px 20px;
            }
            
            .welcome-title {
                font-size: 2rem;
            }
            
            .stats-grid {
                grid-template-columns: 1fr;
            }
            
            .content-grid {
                grid-template-columns: 1fr;
            }
            
            .actions-grid {
                grid-template-columns: 1fr;
            }
            
            .user-info {
                flex-direction: column;
                text-align: center;
            }
        }
    </style>
</head>
<body>
    <div class="app-container">
        <!-- Sidebar Navigation -->
        <nav class="sidebar">
            <div class="sidebar-header">
                <img src="assets/images/logo.svg" alt="Business Pro" class="logo" style="width: 150px; height: auto; margin-bottom: 15px;">
                <p>Welcome, <?php echo sanitizeOutput($_SESSION['first_name']); ?></p>
            </div>
            
            <ul class="sidebar-menu">
                <li class="active">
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
            <div class="home-container">
                <!-- Welcome Header -->
                <div class="welcome-header">
                    <div class="logo-container">
                        <img src="assets/images/logo.svg" alt="Business Management System" class="logo">
                    </div>
                    <h1 class="welcome-title">Welcome to Business Pro</h1>
                    <p class="welcome-subtitle">Your Complete Business Management Solution</p>
                    <div class="user-info">
                        <div class="user-avatar">
                            <?php echo strtoupper(substr($_SESSION['first_name'], 0, 1) . substr($_SESSION['last_name'], 0, 1)); ?>
                        </div>
                        <div class="user-details">
                            <div class="user-name"><?php echo sanitizeOutput($_SESSION['first_name'] . ' ' . $_SESSION['last_name']); ?></div>
                            <div class="user-role"><?php echo isAdmin() ? 'Administrator' : 'User'; ?></div>
                        </div>
                    </div>
                </div>
                
                <!-- Statistics Cards -->
                <div class="stats-grid">
                    <div class="stat-card">
                        <div class="stat-icon">
                            <i class="fas fa-users"></i>
                        </div>
                        <div class="stat-number"><?php echo number_format($total_customers); ?></div>
                        <div class="stat-label">Total Customers</div>
                        <span class="stat-change positive">
                            <i class="fas fa-arrow-up"></i> Active
                        </span>
                    </div>
                    
                    <div class="stat-card">
                        <div class="stat-icon">
                            <i class="fas fa-box"></i>
                        </div>
                        <div class="stat-number"><?php echo number_format($total_products); ?></div>
                        <div class="stat-label">Total Products</div>
                        <span class="stat-change positive">
                            <i class="fas fa-check"></i> Available
                        </span>
                    </div>
                    
                    <div class="stat-card">
                        <div class="stat-icon">
                            <i class="fas fa-shopping-cart"></i>
                        </div>
                        <div class="stat-number"><?php echo number_format($total_orders); ?></div>
                        <div class="stat-label">Total Orders</div>
                        <span class="stat-change positive">
                            <i class="fas fa-chart-line"></i> Processed
                        </span>
                    </div>
                    
                    <div class="stat-card">
                        <div class="stat-icon">
                            <i class="fas fa-exclamation-triangle"></i>
                        </div>
                        <div class="stat-number"><?php echo number_format($low_stock_products); ?></div>
                        <div class="stat-label">Low Stock Items</div>
                        <span class="stat-change <?php echo $low_stock_products > 0 ? 'negative' : 'positive'; ?>">
                            <?php echo $low_stock_products > 0 ? '<i class="fas fa-arrow-up"></i> Attention' : '<i class="fas fa-check"></i> Good'; ?>
                        </span>
                    </div>
                </div>
                
                <!-- Content Grid -->
                <div class="content-grid">
                    <!-- Recent Orders -->
                    <div class="content-card">
                        <div class="card-header">
                            <h3 class="card-title">
                                <div class="card-icon">
                                    <i class="fas fa-shopping-cart"></i>
                                </div>
                                Recent Orders
                            </h3>
                            <a href="orders.php" class="card-action">View All</a>
                        </div>
                        
                        <?php if (!empty($recent_orders)): ?>
                            <?php foreach ($recent_orders as $order): ?>
                                <div class="list-item">
                                    <div class="list-avatar">
                                        <?php echo strtoupper(substr($order['first_name'], 0, 1) . substr($order['last_name'], 0, 1)); ?>
                                    </div>
                                    <div class="list-content">
                                        <div class="list-title">
                                            Order #<?php echo $order['id']; ?>
                                        </div>
                                        <div class="list-subtitle">
                                            <?php echo sanitizeOutput($order['first_name'] . ' ' . $order['last_name']); ?>
                                        </div>
                                    </div>
                                    <div class="list-meta">
                                        <?php echo formatDate($order['created_at']); ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="empty-state">
                                <i class="fas fa-shopping-cart"></i>
                                <p>No recent orders</p>
                            </div>
                        <?php endif; ?>
                    </div>
                    
                    <!-- Recent Customers -->
                    <div class="content-card">
                        <div class="card-header">
                            <h3 class="card-title">
                                <div class="card-icon">
                                    <i class="fas fa-users"></i>
                                </div>
                                Recent Customers
                            </h3>
                            <a href="customers.php" class="card-action">View All</a>
                        </div>
                        
                        <?php if (!empty($recent_customers)): ?>
                            <?php foreach ($recent_customers as $customer): ?>
                                <div class="list-item">
                                    <div class="list-avatar">
                                        <?php echo strtoupper(substr($customer['first_name'], 0, 1) . substr($customer['last_name'], 0, 1)); ?>
                                    </div>
                                    <div class="list-content">
                                        <div class="list-title">
                                            <?php echo sanitizeOutput($customer['first_name'] . ' ' . $customer['last_name']); ?>
                                        </div>
                                        <div class="list-subtitle">
                                            <?php echo sanitizeOutput($customer['email']); ?>
                                        </div>
                                    </div>
                                    <div class="list-meta">
                                        <?php echo formatDate($customer['created_at']); ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="empty-state">
                                <i class="fas fa-users"></i>
                                <p>No recent customers</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <!-- Quick Actions -->
                <div class="quick-actions">
                    <div class="card-header">
                        <h3 class="card-title">
                            <div class="card-icon">
                                <i class="fas fa-bolt"></i>
                            </div>
                            Quick Actions
                        </h3>
                    </div>
                    
                    <div class="actions-grid">
                        <a href="customers.php" class="action-btn">
                            <div class="action-icon">
                                <i class="fas fa-user-plus"></i>
                            </div>
                            <div class="action-content">
                                <div class="action-title">Add Customer</div>
                                <div class="action-desc">Create new customer profile</div>
                            </div>
                        </a>
                        
                        <a href="products.php" class="action-btn">
                            <div class="action-icon">
                                <i class="fas fa-plus-circle"></i>
                            </div>
                            <div class="action-content">
                                <div class="action-title">Add Product</div>
                                <div class="action-desc">Add new product to inventory</div>
                            </div>
                        </a>
                        
                        <a href="orders.php" class="action-btn">
                            <div class="action-icon">
                                <i class="fas fa-shopping-cart"></i>
                            </div>
                            <div class="action-content">
                                <div class="action-title">New Order</div>
                                <div class="action-desc">Create customer order</div>
                            </div>
                        </a>
                        
                        <a href="reports.php" class="action-btn">
                            <div class="action-icon">
                                <i class="fas fa-chart-bar"></i>
                            </div>
                            <div class="action-content">
                                <div class="action-title">View Reports</div>
                                <div class="action-desc">Business analytics</div>
                            </div>
                        </a>
                    </div>
                </div>
            </div>
        </main>
    </div>
</body>
</html>
