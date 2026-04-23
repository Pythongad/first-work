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

// Get report parameters
$report_type = isset($_GET['type']) ? Security::sanitizeInput($_GET['type']) : 'overview';
$date_range = isset($_GET['date_range']) ? Security::sanitizeInput($_GET['date_range']) : '30';
$start_date = '';
$end_date = '';

// Calculate date range
switch ($date_range) {
    case '7':
        $start_date = date('Y-m-d', strtotime('-7 days'));
        break;
    case '30':
        $start_date = date('Y-m-d', strtotime('-30 days'));
        break;
    case '90':
        $start_date = date('Y-m-d', strtotime('-90 days'));
        break;
    case '365':
        $start_date = date('Y-m-d', strtotime('-1 year'));
        break;
    default:
        $start_date = date('Y-m-d', strtotime('-30 days'));
}
$end_date = date('Y-m-d');

// Initialize report data
$report_data = [
    'customers' => [
        'total' => 0,
        'new_this_period' => 0,
        'growth_rate' => 0,
        'by_month' => []
    ],
    'products' => [
        'total' => 0,
        'low_stock' => 0,
        'out_of_stock' => 0,
        'top_selling' => []
    ],
    'orders' => [
        'total' => 0,
        'total_revenue' => 0,
        'average_order_value' => 0,
        'by_status' => [],
        'by_month' => []
    ],
    'revenue' => [
        'total' => 0,
        'this_period' => 0,
        'previous_period' => 0,
        'growth_rate' => 0,
        'by_month' => []
    ]
];

// Get customers data
$customers_stmt = mysqli_prepare($conn, "SELECT COUNT(*) as total FROM customers WHERE is_active = 1");
if ($customers_stmt) {
    if (mysqli_stmt_execute($customers_stmt)) {
        $customers_result = mysqli_stmt_get_result($customers_stmt);
        $report_data['customers']['total'] = mysqli_fetch_assoc($customers_result)['total'];
    } else {
        $report_data['customers']['total'] = 0;
    }
    mysqli_stmt_close($customers_stmt);
} else {
    $report_data['customers']['total'] = 0;
}

// Get new customers this period
$new_customers_stmt = mysqli_prepare($conn, "SELECT COUNT(*) as total FROM customers WHERE is_active = 1 AND created_at >= ? AND created_at <= ?");
if ($new_customers_stmt) {
    mysqli_stmt_bind_param($new_customers_stmt, "ss", $start_date, $end_date);
    if (mysqli_stmt_execute($new_customers_stmt)) {
        $new_customers_result = mysqli_stmt_get_result($new_customers_stmt);
        $report_data['customers']['new_this_period'] = mysqli_fetch_assoc($new_customers_result)['total'];
    } else {
        $report_data['customers']['new_this_period'] = 0;
    }
    mysqli_stmt_close($new_customers_stmt);
} else {
    $report_data['customers']['new_this_period'] = 0;
}

// Get customers by month
$customers_month_stmt = mysqli_prepare($conn, "
    SELECT DATE_FORMAT(created_at, '%Y-%m') as month, COUNT(*) as count 
    FROM customers 
    WHERE is_active = 1 AND created_at >= ? 
    GROUP BY DATE_FORMAT(created_at, '%Y-%m') 
    ORDER BY month
");
if ($customers_month_stmt) {
    mysqli_stmt_bind_param($customers_month_stmt, "s", $start_date);
    if (mysqli_stmt_execute($customers_month_stmt)) {
        $customers_month_result = mysqli_stmt_get_result($customers_month_stmt);
        while ($row = mysqli_fetch_assoc($customers_month_result)) {
            $report_data['customers']['by_month'][] = $row;
        }
    }
    mysqli_stmt_close($customers_month_stmt);
}

// Get products data
$products_stmt = mysqli_prepare($conn, "SELECT COUNT(*) as total FROM products WHERE is_active = 1");
if ($products_stmt) {
    if (mysqli_stmt_execute($products_stmt)) {
        $products_result = mysqli_stmt_get_result($products_stmt);
        $report_data['products']['total'] = mysqli_fetch_assoc($products_result)['total'];
    } else {
        $report_data['products']['total'] = 0;
    }
    mysqli_stmt_close($products_stmt);
} else {
    $report_data['products']['total'] = 0;
}

// Get low stock products
$low_stock_stmt = mysqli_prepare($conn, "SELECT COUNT(*) as total FROM products WHERE is_active = 1 AND stock_quantity <= min_stock_level AND stock_quantity > 0");
if ($low_stock_stmt) {
    if (mysqli_stmt_execute($low_stock_stmt)) {
        $low_stock_result = mysqli_stmt_get_result($low_stock_stmt);
        $report_data['products']['low_stock'] = mysqli_fetch_assoc($low_stock_result)['total'];
    } else {
        $report_data['products']['low_stock'] = 0;
    }
    mysqli_stmt_close($low_stock_stmt);
} else {
    $report_data['products']['low_stock'] = 0;
}

// Get out of stock products
$out_of_stock_stmt = mysqli_prepare($conn, "SELECT COUNT(*) as total FROM products WHERE is_active = 1 AND stock_quantity = 0");
if ($out_of_stock_stmt) {
    if (mysqli_stmt_execute($out_of_stock_stmt)) {
        $out_of_stock_result = mysqli_stmt_get_result($out_of_stock_stmt);
        $report_data['products']['out_of_stock'] = mysqli_fetch_assoc($out_of_stock_result)['total'];
    } else {
        $report_data['products']['out_of_stock'] = 0;
    }
    mysqli_stmt_close($out_of_stock_stmt);
} else {
    $report_data['products']['out_of_stock'] = 0;
}

// Get orders data (if orders table exists)
$orders_table_check = mysqli_query($conn, "SHOW TABLES LIKE 'orders'");
if (mysqli_num_rows($orders_table_check) > 0) {
    // Get total orders
    $orders_stmt = mysqli_prepare($conn, "SELECT COUNT(*) as total FROM orders WHERE is_active = 1");
    if ($orders_stmt) {
        if (mysqli_stmt_execute($orders_stmt)) {
            $orders_result = mysqli_stmt_get_result($orders_stmt);
            $report_data['orders']['total'] = mysqli_fetch_assoc($orders_result)['total'];
        } else {
            $report_data['orders']['total'] = 0;
        }
        mysqli_stmt_close($orders_stmt);
    } else {
        $report_data['orders']['total'] = 0;
    }
    
    // Get orders this period
    $period_orders_stmt = mysqli_prepare($conn, "SELECT COUNT(*) as total, SUM(total_amount) as revenue FROM orders WHERE is_active = 1 AND created_at >= ? AND created_at <= ?");
    if ($period_orders_stmt) {
        mysqli_stmt_bind_param($period_orders_stmt, "ss", $start_date, $end_date);
        if (mysqli_stmt_execute($period_orders_stmt)) {
            $period_orders_result = mysqli_stmt_get_result($period_orders_stmt);
            $period_orders_data = mysqli_fetch_assoc($period_orders_result);
            $report_data['orders']['total'] = $period_orders_data['total'];
            $report_data['revenue']['this_period'] = $period_orders_data['revenue'] ?: 0;
        } else {
            $report_data['orders']['total'] = 0;
            $report_data['revenue']['this_period'] = 0;
        }
        mysqli_stmt_close($period_orders_stmt);
    } else {
        $report_data['orders']['total'] = 0;
        $report_data['revenue']['this_period'] = 0;
    }
    
    // Get average order value
    if ($report_data['orders']['total'] > 0) {
        $aov_stmt = mysqli_prepare($conn, "SELECT AVG(total_amount) as avg FROM orders WHERE is_active = 1");
        if ($aov_stmt) {
            if (mysqli_stmt_execute($aov_stmt)) {
                $aov_result = mysqli_stmt_get_result($aov_stmt);
                $report_data['orders']['average_order_value'] = mysqli_fetch_assoc($aov_result)['avg'];
            } else {
                $report_data['orders']['average_order_value'] = 0;
            }
            mysqli_stmt_close($aov_stmt);
        } else {
            $report_data['orders']['average_order_value'] = 0;
        }
    }
    
    // Get orders by month
    $orders_month_stmt = mysqli_prepare($conn, "
        SELECT DATE_FORMAT(created_at, '%Y-%m') as month, COUNT(*) as count, SUM(total_amount) as revenue 
        FROM orders 
        WHERE is_active = 1 AND created_at >= ? 
        GROUP BY DATE_FORMAT(created_at, '%Y-%m') 
        ORDER BY month
    ");
    if ($orders_month_stmt) {
        mysqli_stmt_bind_param($orders_month_stmt, "s", $start_date);
        if (mysqli_stmt_execute($orders_month_stmt)) {
            $orders_month_result = mysqli_stmt_get_result($orders_month_stmt);
            while ($row = mysqli_fetch_assoc($orders_month_result)) {
                $report_data['orders']['by_month'][] = $row;
                $report_data['revenue']['by_month'][] = $row;
            }
        }
        mysqli_stmt_close($orders_month_stmt);
    }
}

mysqli_close($conn);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reports - Business Management System</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        .reports-container {
            padding: 30px;
        }
        
        .report-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 40px;
            border-radius: 15px;
            margin-bottom: 30px;
            position: relative;
            overflow: hidden;
        }
        
        .report-header::before {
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
        
        .report-content {
            position: relative;
            z-index: 1;
        }
        
        .report-title {
            font-size: 2.5rem;
            margin-bottom: 10px;
            font-weight: 700;
        }
        
        .report-subtitle {
            font-size: 1.2rem;
            opacity: 0.9;
        }
        
        .date-filter {
            background: rgba(255, 255, 255, 0.2);
            padding: 20px;
            border-radius: 10px;
            margin-top: 20px;
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.3);
        }
        
        .date-filter form {
            display: flex;
            gap: 15px;
            align-items: center;
            flex-wrap: wrap;
        }
        
        .date-filter select,
        .date-filter button {
            padding: 10px 15px;
            border: none;
            border-radius: 8px;
            font-size: 14px;
        }
        
        .date-filter select {
            background: rgba(255, 255, 255, 0.9);
            color: #1a202c;
        }
        
        .date-filter button {
            background: rgba(255, 255, 255, 0.3);
            color: white;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        
        .date-filter button:hover {
            background: rgba(255, 255, 255, 0.4);
        }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .stat-card {
            background: white;
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.15);
        }
        
        .stat-card.customers {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }
        
        .stat-card.products {
            background: linear-gradient(135deg, #10b981 0%, #059669 100%);
            color: white;
        }
        
        .stat-card.orders {
            background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
            color: white;
        }
        
        .stat-card.revenue {
            background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
            color: white;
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
        }
        
        .stat-label {
            font-size: 1rem;
            opacity: 0.9;
            margin-bottom: 10px;
        }
        
        .stat-change {
            font-size: 0.9rem;
            opacity: 0.8;
        }
        
        .stat-change.positive {
            color: #10f981;
        }
        
        .stat-change.negative {
            color: #ef4444;
        }
        
        .charts-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(400px, 1fr));
            gap: 30px;
            margin-bottom: 30px;
        }
        
        .chart-card {
            background: white;
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
        }
        
        .chart-title {
            font-size: 1.3rem;
            font-weight: 600;
            color: #1a202c;
            margin-bottom: 20px;
        }
        
        .chart-container {
            position: relative;
            height: 300px;
        }
        
        .table-card {
            background: white;
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
            margin-bottom: 30px;
        }
        
        .table-title {
            font-size: 1.3rem;
            font-weight: 600;
            color: #1a202c;
            margin-bottom: 20px;
        }
        
        .responsive-table {
            width: 100%;
            border-collapse: collapse;
        }
        
        .responsive-table th,
        .responsive-table td {
            padding: 12px;
            text-align: left;
            border-bottom: 1px solid #f0f0f0;
        }
        
        .responsive-table th {
            background: #f8fafc;
            font-weight: 600;
            color: #1a202c;
        }
        
        .responsive-table tr:hover {
            background: #f8fafc;
        }
        
        .badge {
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 0.85rem;
            font-weight: 600;
        }
        
        .badge.success {
            background: #10b981;
            color: white;
        }
        
        .badge.warning {
            background: #f59e0b;
            color: white;
        }
        
        .badge.danger {
            background: #ef4444;
            color: white;
        }
        
        @media (max-width: 768px) {
            .charts-grid {
                grid-template-columns: 1fr;
            }
            
            .date-filter form {
                flex-direction: column;
                align-items: stretch;
            }
            
            .date-filter select,
            .date-filter button {
                width: 100%;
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
                <li class="active">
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
                <h1>Business Reports</h1>
                <p>Comprehensive analytics and insights for your business</p>
            </header>
            
            <div class="reports-container">
                <!-- Report Header with Date Filter -->
                <div class="report-header">
                    <div class="report-content">
                        <h2 class="report-title">📊 Business Analytics</h2>
                        <p class="report-subtitle">Track your business performance and make data-driven decisions</p>
                        
                        <div class="date-filter">
                            <form method="GET" action="">
                                <label for="date_range" style="color: white;">Date Range:</label>
                                <select name="date_range" id="date_range">
                                    <option value="7" <?php echo $date_range == '7' ? 'selected' : ''; ?>>Last 7 Days</option>
                                    <option value="30" <?php echo $date_range == '30' ? 'selected' : ''; ?>>Last 30 Days</option>
                                    <option value="90" <?php echo $date_range == '90' ? 'selected' : ''; ?>>Last 90 Days</option>
                                    <option value="365" <?php echo $date_range == '365' ? 'selected' : ''; ?>>Last Year</option>
                                </select>
                                <button type="submit">
                                    <i class="fas fa-filter"></i>
                                    Apply Filter
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
                
                <!-- Key Metrics -->
                <div class="stats-grid">
                    <div class="stat-card customers">
                        <div class="stat-icon">
                            <i class="fas fa-users"></i>
                        </div>
                        <div class="stat-value"><?php echo number_format($report_data['customers']['total']); ?></div>
                        <div class="stat-label">Total Customers</div>
                        <div class="stat-change">
                            <i class="fas fa-arrow-up"></i> +<?php echo $report_data['customers']['new_this_period']; ?> this period
                        </div>
                    </div>
                    
                    <div class="stat-card products">
                        <div class="stat-icon">
                            <i class="fas fa-box"></i>
                        </div>
                        <div class="stat-value"><?php echo number_format($report_data['products']['total']); ?></div>
                        <div class="stat-label">Total Products</div>
                        <div class="stat-change">
                            <?php if ($report_data['products']['low_stock'] > 0): ?>
                                <i class="fas fa-exclamation-triangle"></i> <?php echo $report_data['products']['low_stock']; ?> low stock
                            <?php else: ?>
                                <i class="fas fa-check"></i> All good
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <div class="stat-card orders">
                        <div class="stat-icon">
                            <i class="fas fa-shopping-bag"></i>
                        </div>
                        <div class="stat-value"><?php echo number_format($report_data['orders']['total']); ?></div>
                        <div class="stat-label">Total Orders</div>
                        <div class="stat-change">
                            Avg: <?php echo formatCurrency($report_data['orders']['average_order_value']); ?>
                        </div>
                    </div>
                    
                    <div class="stat-card revenue">
                        <div class="stat-icon">
                            <i class="fas fa-dollar-sign"></i>
                        </div>
                        <div class="stat-value"><?php echo formatCurrency($report_data['revenue']['this_period']); ?></div>
                        <div class="stat-label">Revenue (Period)</div>
                        <div class="stat-change">
                            <i class="fas fa-chart-line"></i> This period
                        </div>
                    </div>
                </div>
                
                <!-- Charts -->
                <div class="charts-grid">
                    <div class="chart-card">
                        <h3 class="chart-title">Customer Growth</h3>
                        <div class="chart-container">
                            <canvas id="customerChart"></canvas>
                        </div>
                    </div>
                    
                    <div class="chart-card">
                        <h3 class="chart-title">Revenue Trend</h3>
                        <div class="chart-container">
                            <canvas id="revenueChart"></canvas>
                        </div>
                    </div>
                </div>
                
                <!-- Inventory Status -->
                <div class="table-card">
                    <h3 class="table-title">Inventory Status</h3>
                    <table class="responsive-table">
                        <thead>
                            <tr>
                                <th>Metric</th>
                                <th>Count</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td>Total Products</td>
                                <td><?php echo number_format($report_data['products']['total']); ?></td>
                                <td><span class="badge success">Active</span></td>
                                <td><a href="products.php" class="btn btn-sm">Manage</a></td>
                            </tr>
                            <tr>
                                <td>Low Stock Items</td>
                                <td><?php echo number_format($report_data['products']['low_stock']); ?></td>
                                <td>
                                    <?php if ($report_data['products']['low_stock'] > 0): ?>
                                        <span class="badge warning">Warning</span>
                                    <?php else: ?>
                                        <span class="badge success">Good</span>
                                    <?php endif; ?>
                                </td>
                                <td><a href="products.php" class="btn btn-sm">Review</a></td>
                            </tr>
                            <tr>
                                <td>Out of Stock</td>
                                <td><?php echo number_format($report_data['products']['out_of_stock']); ?></td>
                                <td>
                                    <?php if ($report_data['products']['out_of_stock'] > 0): ?>
                                        <span class="badge danger">Critical</span>
                                    <?php else: ?>
                                        <span class="badge success">Good</span>
                                    <?php endif; ?>
                                </td>
                                <td><a href="products.php" class="btn btn-sm">Restock</a></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                
                <!-- Customer Analytics -->
                <div class="table-card">
                    <h3 class="table-title">Customer Analytics</h3>
                    <table class="responsive-table">
                        <thead>
                            <tr>
                                <th>Metric</th>
                                <th>Value</th>
                                <th>Trend</th>
                                <th>Insights</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td>Total Customers</td>
                                <td><?php echo number_format($report_data['customers']['total']); ?></td>
                                <td><i class="fas fa-arrow-up" style="color: #10b981;"></i></td>
                                <td>Steady growth</td>
                            </tr>
                            <tr>
                                <td>New Customers (Period)</td>
                                <td><?php echo number_format($report_data['customers']['new_this_period']); ?></td>
                                <td><i class="fas fa-arrow-up" style="color: #10b981;"></i></td>
                                <td>Good acquisition</td>
                            </tr>
                            <tr>
                                <td>Average Order Value</td>
                                <td><?php echo formatCurrency($report_data['orders']['average_order_value']); ?></td>
                                <td><i class="fas fa-minus" style="color: #f59e0b;"></i></td>
                                <td>Stable performance</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </main>
    </div>
    
    <script>
        // Customer Growth Chart
        const customerCtx = document.getElementById('customerChart').getContext('2d');
        const customerChart = new Chart(customerCtx, {
            type: 'line',
            data: {
                labels: <?php echo json_encode(array_column($report_data['customers']['by_month'], 'month')); ?>,
                datasets: [{
                    label: 'New Customers',
                    data: <?php echo json_encode(array_column($report_data['customers']['by_month'], 'count')); ?>,
                    borderColor: '#667eea',
                    backgroundColor: 'rgba(102, 126, 234, 0.1)',
                    borderWidth: 2,
                    tension: 0.4,
                    fill: true
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: false
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true
                    }
                }
            }
        });
        
        // Revenue Chart
        const revenueCtx = document.getElementById('revenueChart').getContext('2d');
        const revenueChart = new Chart(revenueCtx, {
            type: 'bar',
            data: {
                labels: <?php echo json_encode(array_column($report_data['revenue']['by_month'], 'month')); ?>,
                datasets: [{
                    label: 'Revenue',
                    data: <?php echo json_encode(array_column($report_data['revenue']['by_month'], 'revenue')); ?>,
                    backgroundColor: '#10b981',
                    borderColor: '#059669',
                    borderWidth: 1
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: false
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            callback: function(value) {
                                return '$' + value.toLocaleString();
                            }
                        }
                    }
                }
            }
        });
    </script>
</body>
</html>
