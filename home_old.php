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
mysqli_stmt_execute($customers_stmt);
$customers_result = mysqli_stmt_get_result($customers_stmt);
$total_customers = mysqli_fetch_assoc($customers_result)['total'];
mysqli_stmt_close($customers_stmt);

// Get total products
$products_stmt = mysqli_prepare($conn, "SELECT COUNT(*) as total FROM products WHERE is_active = 1");
mysqli_stmt_execute($products_stmt);
$products_result = mysqli_stmt_get_result($products_stmt);
$total_products = mysqli_fetch_assoc($products_result)['total'];
mysqli_stmt_close($products_stmt);

// Get total orders (if orders table exists)
$orders_table_check = mysqli_query($conn, "SHOW TABLES LIKE 'orders'");
if (mysqli_num_rows($orders_table_check) > 0) {
    $orders_stmt = mysqli_prepare($conn, "SELECT COUNT(*) as total FROM orders WHERE is_active = 1");
    mysqli_stmt_execute($orders_stmt);
    $orders_result = mysqli_stmt_get_result($orders_stmt);
    $total_orders = mysqli_fetch_assoc($orders_result)['total'];
    mysqli_stmt_close($orders_stmt);
    
    // Get recent orders
    $recent_orders_stmt = mysqli_prepare($conn, "SELECT o.*, c.first_name, c.last_name FROM orders o JOIN customers c ON o.customer_id = c.id WHERE o.is_active = 1 ORDER BY o.created_at DESC LIMIT 5");
    mysqli_stmt_execute($recent_orders_stmt);
    $recent_orders_result = mysqli_stmt_get_result($recent_orders_stmt);
    while ($order = mysqli_fetch_assoc($recent_orders_result)) {
        $recent_orders[] = $order;
    }
    mysqli_stmt_close($recent_orders_stmt);
}

// Get low stock products
$low_stock_stmt = mysqli_prepare($conn, "SELECT COUNT(*) as total FROM products WHERE is_active = 1 AND stock_quantity <= min_stock_level");
mysqli_stmt_execute($low_stock_stmt);
$low_stock_result = mysqli_stmt_get_result($low_stock_stmt);
$low_stock_products = mysqli_fetch_assoc($low_stock_result)['total'];
mysqli_stmt_close($low_stock_stmt);

// Get recent customers
$recent_customers_stmt = mysqli_prepare($conn, "SELECT * FROM customers WHERE is_active = 1 ORDER BY created_at DESC LIMIT 5");
mysqli_stmt_execute($recent_customers_stmt);
$recent_customers_result = mysqli_stmt_get_result($recent_customers_stmt);
while ($customer = mysqli_fetch_assoc($recent_customers_result)) {
    $recent_customers[] = $customer;
}
mysqli_stmt_close($recent_customers_stmt);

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
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .stat-card {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
            transition: transform 0.3s ease, box-shadow 0.3s ease;
            position: relative;
            overflow: hidden;
        }
        
        .stat-card::before {
            content: '';
            position: absolute;
            top: -50%;
            right: -50%;
            width: 200%;
            height: 200%;
            background: radial-gradient(circle, rgba(255, 255, 255, 0.1) 0%, transparent 70%);
            animation: shimmer 3s ease-in-out infinite;
        }
        
        @keyframes shimmer {
            0%, 100% { transform: translate(-50%, -50%) rotate(0deg); }
            50% { transform: translate(-30%, -30%) rotate(180deg); }
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.2);
        }
        
        .stat-card.warning {
            background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
        }
        
        .stat-card.success {
            background: linear-gradient(135deg, #10b981 0%, #059669 100%);
        }
        
        .stat-card.info {
            background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%);
        }
        
        .stat-icon {
            font-size: 2.5rem;
            margin-bottom: 15px;
            opacity: 0.9;
        }
        
        .stat-value {
            font-size: 2.5rem;
            font-weight: 700;
            margin-bottom: 5px;
            position: relative;
            z-index: 1;
        }
        
        .stat-label {
            font-size: 1rem;
            opacity: 0.9;
            position: relative;
            z-index: 1;
        }
        
        .recent-activity {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
        }
        
        @media (max-width: 768px) {
            .recent-activity {
                grid-template-columns: 1fr;
            }
        }
        
        .activity-list {
            background: white;
            border-radius: 10px;
            padding: 20px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.08);
        }
        
        .activity-item {
            padding: 15px 0;
            border-bottom: 1px solid #f0f0f0;
            display: flex;
            align-items: center;
            gap: 15px;
        }
        
        .activity-item:last-child {
            border-bottom: none;
        }
        
        .activity-icon {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.2rem;
            color: white;
        }
        
        .activity-icon.customer {
            background: linear-gradient(135deg, #667eea, #764ba2);
        }
        
        .activity-icon.order {
            background: linear-gradient(135deg, #10b981, #059669);
        }
        
        .activity-details {
            flex: 1;
        }
        
        .activity-title {
            font-weight: 600;
            color: #1a202c;
            margin-bottom: 2px;
        }
        
        .activity-time {
            font-size: 0.85rem;
            color: #64748b;
        }
        
        .welcome-section {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 40px;
            border-radius: 15px;
            margin-bottom: 30px;
            position: relative;
            overflow: hidden;
        }
        
        .welcome-section::before {
            content: '';
            position: absolute;
            top: -50%;
            right: -50%;
            width: 200%;
            height: 200%;
            background: radial-gradient(circle, rgba(255, 255, 255, 0.1) 0%, transparent 70%);
            animation: shimmer 3s ease-in-out infinite;
        }
        
        .welcome-content {
            position: relative;
            z-index: 1;
        }
        
        .welcome-title {
            font-size: 2rem;
            margin-bottom: 10px;
            font-weight: 700;
        }
        
        .welcome-subtitle {
            font-size: 1.1rem;
            opacity: 0.9;
        }
        
        .quick-actions {
            display: flex;
            gap: 15px;
            margin-top: 30px;
            flex-wrap: wrap;
        }
        
        .quick-action-btn {
            background: rgba(255, 255, 255, 0.2);
            color: white;
            padding: 12px 20px;
            border-radius: 8px;
            text-decoration: none;
            display: flex;
            align-items: center;
            gap: 8px;
            transition: all 0.3s ease;
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.3);
        }
        
        .quick-action-btn:hover {
            background: rgba(255, 255, 255, 0.3);
            transform: translateY(-2px);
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
                <h1>Home Dashboard</h1>
                <p>Welcome back! Here's your business overview</p>
            </header>
            
            <div class="content-area" style="padding: 30px;">
                <!-- Welcome Section -->
                <div class="welcome-section">
                    <div class="welcome-content">
                        <h2 class="welcome-title">Welcome back, <?php echo sanitizeOutput($_SESSION['first_name']); ?>! 👋</h2>
                        <p class="welcome-subtitle">Your business is running smoothly. Here's what's happening today.</p>
                        
                        <div class="quick-actions">
                            <a href="customers.php" class="quick-action-btn">
                                <i class="fas fa-user-plus"></i>
                                Add Customer
                            </a>
                            <a href="products.php" class="quick-action-btn">
                                <i class="fas fa-plus"></i>
                                Add Product
                            </a>
                            <?php if (file_exists('orders.php')): ?>
                            <a href="orders.php" class="quick-action-btn">
                                <i class="fas fa-shopping-cart"></i>
                                New Order
                            </a>
                            <?php endif; ?>
                            <a href="reports.php" class="quick-action-btn">
                                <i class="fas fa-chart-line"></i>
                                View Reports
                            </a>
                        </div>
                    </div>
                </div>
                
                <!-- Statistics Grid -->
                <div class="stats-grid">
                    <div class="stat-card info">
                        <div class="stat-icon">
                            <i class="fas fa-users"></i>
                        </div>
                        <div class="stat-value"><?php echo number_format($total_customers); ?></div>
                        <div class="stat-label">Total Customers</div>
                    </div>
                    
                    <div class="stat-card success">
                        <div class="stat-icon">
                            <i class="fas fa-box"></i>
                        </div>
                        <div class="stat-value"><?php echo number_format($total_products); ?></div>
                        <div class="stat-label">Total Products</div>
                    </div>
                    
                    <div class="stat-card">
                        <div class="stat-icon">
                            <i class="fas fa-shopping-bag"></i>
                        </div>
                        <div class="stat-value"><?php echo number_format($total_orders); ?></div>
                        <div class="stat-label">Total Orders</div>
                    </div>
                    
                    <div class="stat-card warning">
                        <div class="stat-icon">
                            <i class="fas fa-exclamation-triangle"></i>
                        </div>
                        <div class="stat-value"><?php echo number_format($low_stock_products); ?></div>
                        <div class="stat-label">Low Stock Items</div>
                    </div>
                </div>
                
                <!-- Recent Activity -->
                <div class="recent-activity">
                    <!-- Recent Customers -->
                    <div class="activity-list">
                        <h3 style="margin-bottom: 20px; color: #1a202c;">
                            <i class="fas fa-users" style="color: #667eea; margin-right: 10px;"></i>
                            Recent Customers
                        </h3>
                        
                        <?php if (!empty($recent_customers)): ?>
                            <?php foreach ($recent_customers as $customer): ?>
                                <div class="activity-item">
                                    <div class="activity-icon customer">
                                        <i class="fas fa-user"></i>
                                    </div>
                                    <div class="activity-details">
                                        <div class="activity-title">
                                            <?php echo sanitizeOutput($customer['first_name'] . ' ' . $customer['last_name']); ?>
                                        </div>
                                        <div class="activity-time">
                                            Joined <?php echo formatDate($customer['created_at']); ?>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <p style="color: #64748b; text-align: center; padding: 20px;">No recent customers</p>
                        <?php endif; ?>
                    </div>
                    
                    <!-- Recent Orders -->
                    <div class="activity-list">
                        <h3 style="margin-bottom: 20px; color: #1a202c;">
                            <i class="fas fa-shopping-bag" style="color: #10b981; margin-right: 10px;"></i>
                            Recent Orders
                        </h3>
                        
                        <?php if (!empty($recent_orders)): ?>
                            <?php foreach ($recent_orders as $order): ?>
                                <div class="activity-item">
                                    <div class="activity-icon order">
                                        <i class="fas fa-receipt"></i>
                                    </div>
                                    <div class="activity-details">
                                        <div class="activity-title">
                                            Order #<?php echo $order['id']; ?> - <?php echo sanitizeOutput($order['first_name'] . ' ' . $order['last_name']); ?>
                                        </div>
                                        <div class="activity-time">
                                            <?php echo formatDate($order['created_at']); ?>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <p style="color: #64748b; text-align: center; padding: 20px;">No recent orders</p>
                        <?php endif; ?>
                    </div>
                </div>
                
                <!-- Quick Stats Summary -->
                <div class="dashboard-card" style="margin-top: 30px;">
                    <div class="card-header">
                        <h3>Business Summary</h3>
                    </div>
                    <div class="card-content">
                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px;">
                            <div style="text-align: center; padding: 20px; background: #f8fafc; border-radius: 8px;">
                                <div style="font-size: 2rem; font-weight: 700; color: #667eea;">
                                    <?php echo number_format($total_customers + $total_products + $total_orders); ?>
                                </div>
                                <div style="color: #64748b; margin-top: 5px;">Total Records</div>
                            </div>
                            
                            <div style="text-align: center; padding: 20px; background: #f8fafc; border-radius: 8px;">
                                <div style="font-size: 2rem; font-weight: 700; color: #10b981;">
                                    <?php echo date('M j'); ?>
                                </div>
                                <div style="color: #64748b; margin-top: 5px;">Today</div>
                            </div>
                            
                            <div style="text-align: center; padding: 20px; background: #f8fafc; border-radius: 8px;">
                                <div style="font-size: 2rem; font-weight: 700; color: #f59e0b;">
                                    <?php echo $low_stock_products > 0 ? '⚠️' : '✅'; ?>
                                </div>
                                <div style="color: #64748b; margin-top: 5px;">Stock Status</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>
</body>
</html>
