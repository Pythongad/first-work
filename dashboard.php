<?php
require_once 'config/database.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}

$db = new Database();
$conn = $db->getConnection();

// Get dashboard statistics
$stats = [];

// Total customers
$customers_result = $conn->query("SELECT COUNT(*) as total FROM customers WHERE is_active = 1");
$stats['customers'] = $customers_result->fetch_assoc()['total'];

// Total products
$products_result = $conn->query("SELECT COUNT(*) as total FROM products WHERE is_active = 1");
$stats['products'] = $products_result->fetch_assoc()['total'];

// Total orders
$orders_result = $conn->query("SELECT COUNT(*) as total FROM orders");
$stats['orders'] = $orders_result->fetch_assoc()['total'];

// Total revenue
$revenue_result = $conn->query("SELECT SUM(total_amount) as total FROM orders WHERE status != 'cancelled'");
$stats['revenue'] = $revenue_result->fetch_assoc()['total'] ?? 0;

// Recent orders
$recent_orders_query = "
    SELECT o.id, o.order_number, o.total_amount, o.status, o.order_date,
           CONCAT(c.first_name, ' ', c.last_name) as customer_name
    FROM orders o
    JOIN customers c ON o.customer_id = c.id
    ORDER BY o.order_date DESC
    LIMIT 5
";
$recent_orders = $conn->query($recent_orders_query);

// Low stock products
$low_stock_query = "
    SELECT id, name, sku, stock_quantity, min_stock_level
    FROM products
    WHERE stock_quantity <= min_stock_level AND is_active = 1
    ORDER BY stock_quantity ASC
    LIMIT 5
";
$low_stock_products = $conn->query($low_stock_query);

// Recent activity
$activity_query = "
    SELECT al.action, al.table_name, al.created_at,
           CONCAT(u.first_name, ' ', u.last_name) as user_name
    FROM activity_log al
    LEFT JOIN users u ON al.user_id = u.id
    ORDER BY al.created_at DESC
    LIMIT 5
";
$recent_activity = $conn->query($activity_query);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - Business Management System</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
    <div class="app-container">
        <!-- Sidebar Navigation -->
        <nav class="sidebar">
            <div class="sidebar-header">
                <h2>Business Pro</h2>
                <p>Welcome, <?php echo htmlspecialchars($_SESSION['first_name']); ?></p>
            </div>
            
            <ul class="sidebar-menu">
                <li class="active">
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
                <?php if ($_SESSION['role'] === 'admin'): ?>
                <li>
                    <a href="users.php">
                        <span class="icon">👤</span>
                        Users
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
                    <a href="settings.php">
                        <span class="icon">⚙️</span>
                        Settings
                    </a>
                </li>
            </ul>
            
            <div class="sidebar-footer">
                <a href="logout.php" class="btn btn-logout">
                    <span class="icon">🚪</span>
                    Logout
                </a>
            </div>
        </nav>
        
        <!-- Main Content -->
        <main class="main-content">
            <header class="top-header">
                <div class="header-left">
                    <h1>Dashboard</h1>
                    <p>Business overview and quick insights</p>
                </div>
                <div class="header-right">
                    <div class="user-info">
                        <span class="user-name"><?php echo htmlspecialchars($_SESSION['first_name'] . ' ' . $_SESSION['last_name']); ?></span>
                        <span class="user-role"><?php echo htmlspecialchars($_SESSION['role']); ?></span>
                    </div>
                </div>
            </header>
            
            <!-- Statistics Cards -->
            <section class="stats-grid">
                <div class="stat-card">
                    <div class="stat-icon customers">
                        <span>👥</span>
                    </div>
                    <div class="stat-content">
                        <h3><?php echo number_format($stats['customers']); ?></h3>
                        <p>Total Customers</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon products">
                        <span>📦</span>
                    </div>
                    <div class="stat-content">
                        <h3><?php echo number_format($stats['products']); ?></h3>
                        <p>Products</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon orders">
                        <span>🛒</span>
                    </div>
                    <div class="stat-content">
                        <h3><?php echo number_format($stats['orders']); ?></h3>
                        <p>Total Orders</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon revenue">
                        <span>💰</span>
                    </div>
                    <div class="stat-content">
                        <h3>$<?php echo number_format($stats['revenue'], 2); ?></h3>
                        <p>Total Revenue</p>
                    </div>
                </div>
            </section>
            
            <!-- Dashboard Content Grid -->
            <div class="dashboard-grid">
                <!-- Recent Orders -->
                <section class="dashboard-card">
                    <div class="card-header">
                        <h3>Recent Orders</h3>
                        <a href="orders.php" class="btn btn-sm">View All</a>
                    </div>
                    <div class="card-content">
                        <?php if ($recent_orders->num_rows > 0): ?>
                            <div class="table-responsive">
                                <table class="table">
                                    <thead>
                                        <tr>
                                            <th>Order #</th>
                                            <th>Customer</th>
                                            <th>Amount</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php while ($order = $recent_orders->fetch_assoc()): ?>
                                            <tr>
                                                <td><?php echo htmlspecialchars($order['order_number']); ?></td>
                                                <td><?php echo htmlspecialchars($order['customer_name']); ?></td>
                                                <td>$<?php echo number_format($order['total_amount'], 2); ?></td>
                                                <td><span class="status status-<?php echo $order['status']; ?>"><?php echo ucfirst($order['status']); ?></span></td>
                                            </tr>
                                        <?php endwhile; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php else: ?>
                            <p class="no-data">No orders found.</p>
                        <?php endif; ?>
                    </div>
                </section>
                
                <!-- Low Stock Alert -->
                <section class="dashboard-card">
                    <div class="card-header">
                        <h3>Low Stock Alert</h3>
                        <a href="products.php" class="btn btn-sm">Manage Products</a>
                    </div>
                    <div class="card-content">
                        <?php if ($low_stock_products->num_rows > 0): ?>
                            <div class="table-responsive">
                                <table class="table">
                                    <thead>
                                        <tr>
                                            <th>Product</th>
                                            <th>SKU</th>
                                            <th>Stock</th>
                                            <th>Min Level</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php while ($product = $low_stock_products->fetch_assoc()): ?>
                                            <tr class="warning-row">
                                                <td><?php echo htmlspecialchars($product['name']); ?></td>
                                                <td><?php echo htmlspecialchars($product['sku']); ?></td>
                                                <td><strong><?php echo $product['stock_quantity']; ?></strong></td>
                                                <td><?php echo $product['min_stock_level']; ?></td>
                                            </tr>
                                        <?php endwhile; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php else: ?>
                            <p class="no-data">All products are well stocked.</p>
                        <?php endif; ?>
                    </div>
                </section>
                
                <!-- Recent Activity -->
                <section class="dashboard-card">
                    <div class="card-header">
                        <h3>Recent Activity</h3>
                    </div>
                    <div class="card-content">
                        <?php if ($recent_activity->num_rows > 0): ?>
                            <div class="activity-list">
                                <?php while ($activity = $recent_activity->fetch_assoc()): ?>
                                    <div class="activity-item">
                                        <div class="activity-details">
                                            <strong><?php echo htmlspecialchars($activity['user_name'] ?? 'System'); ?></strong>
                                            <span class="activity-action"><?php echo htmlspecialchars($activity['action']); ?></span>
                                            <?php if ($activity['table_name']): ?>
                                                <span class="activity-table">in <?php echo htmlspecialchars($activity['table_name']); ?></span>
                                            <?php endif; ?>
                                        </div>
                                        <div class="activity-time">
                                            <?php echo date('M j, Y H:i', strtotime($activity['created_at'])); ?>
                                        </div>
                                    </div>
                                <?php endwhile; ?>
                            </div>
                        <?php else: ?>
                            <p class="no-data">No recent activity.</p>
                        <?php endif; ?>
                    </div>
                </section>
            </div>
        </main>
    </div>
</body>
</html>
