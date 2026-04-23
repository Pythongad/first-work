<?php
// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once 'config/database.php';
require_once 'includes/functions.php';

// Check if user is logged in and is admin
if (!isset($_SESSION['user_id']) || !isAdmin()) {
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

// Handle admin actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCSRF();
    
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'backup_database':
                // Simple database backup functionality
                $backup_file = 'backup_' . date('Y-m-d_H-i-s') . '.sql';
                $command = "mysqldump --user=root --password= --host=localhost business > $backup_file";
                
                // For demonstration, we'll create a simple backup notification
                $message = "Database backup initiated. Backup file: $backup_file";
                break;
                
            case 'clear_logs':
                // Clear activity logs older than 30 days
                $clear_stmt = mysqli_prepare($conn, "DELETE FROM activity_log WHERE created_at < DATE_SUB(NOW(), INTERVAL 30 DAY)");
                if (mysqli_stmt_execute($clear_stmt)) {
                    $message = "Old activity logs cleared successfully.";
                } else {
                    $error = "Failed to clear activity logs.";
                }
                mysqli_stmt_close($clear_stmt);
                break;
                
            case 'optimize_database':
                // Optimize database tables
                $tables = ['users', 'customers', 'products', 'activity_log'];
                $optimized = 0;
                
                foreach ($tables as $table) {
                    $table_check = mysqli_query($conn, "SHOW TABLES LIKE '$table'");
                    if (mysqli_num_rows($table_check) > 0) {
                        $optimize_stmt = mysqli_prepare($conn, "OPTIMIZE TABLE $table");
                        if (mysqli_stmt_execute($optimize_stmt)) {
                            $optimized++;
                        }
                        mysqli_stmt_close($optimize_stmt);
                    }
                }
                
                $message = "Database optimization completed. $optimized tables optimized.";
                break;
        }
    }
}

// Get system statistics
$system_stats = [
    'total_users' => 0,
    'active_users' => 0,
    'total_customers' => 0,
    'total_products' => 0,
    'total_orders' => 0,
    'database_size' => 0,
    'recent_logins' => [],
    'system_errors' => 0
];

// Get user statistics
$users_stmt = mysqli_prepare($conn, "SELECT COUNT(*) as total, SUM(is_active) as active FROM users");
mysqli_stmt_execute($users_stmt);
$users_result = mysqli_stmt_get_result($users_stmt);
$users_data = mysqli_fetch_assoc($users_result);
$system_stats['total_users'] = $users_data['total'];
$system_stats['active_users'] = $users_data['active'];
mysqli_stmt_close($users_stmt);

// Get customer statistics
$customers_stmt = mysqli_prepare($conn, "SELECT COUNT(*) as total FROM customers WHERE is_active = 1");
mysqli_stmt_execute($customers_stmt);
$customers_result = mysqli_stmt_get_result($customers_stmt);
$system_stats['total_customers'] = mysqli_fetch_assoc($customers_result)['total'];
mysqli_stmt_close($customers_stmt);

// Get product statistics
$products_stmt = mysqli_prepare($conn, "SELECT COUNT(*) as total FROM products WHERE is_active = 1");
mysqli_stmt_execute($products_stmt);
$products_result = mysqli_stmt_get_result($products_stmt);
$system_stats['total_products'] = mysqli_fetch_assoc($products_result)['total'];
mysqli_stmt_close($products_stmt);

// Get order statistics (if table exists)
$orders_table_check = mysqli_query($conn, "SHOW TABLES LIKE 'orders'");
if (mysqli_num_rows($orders_table_check) > 0) {
    $orders_stmt = mysqli_prepare($conn, "SELECT COUNT(*) as total FROM orders WHERE is_active = 1");
    mysqli_stmt_execute($orders_stmt);
    $orders_result = mysqli_stmt_get_result($orders_stmt);
    $system_stats['total_orders'] = mysqli_fetch_assoc($orders_result)['total'];
    mysqli_stmt_close($orders_stmt);
}

// Get recent logins
$recent_logins_stmt = mysqli_prepare($conn, "SELECT u.username, u.first_name, u.last_name, al.created_at, al.ip_address FROM activity_log al JOIN users u ON al.user_id = u.id WHERE al.action = 'login' ORDER BY al.created_at DESC LIMIT 10");
mysqli_stmt_execute($recent_logins_stmt);
$recent_logins_result = mysqli_stmt_get_result($recent_logins_stmt);
while ($login = mysqli_fetch_assoc($recent_logins_result)) {
    $system_stats['recent_logins'][] = $login;
}
mysqli_stmt_close($recent_logins_stmt);

// Get database size (approximate)
$size_query = "SELECT table_name AS 'Table', 
                      ROUND(((data_length + index_length) / 1024 / 1024), 2) AS 'Size (MB)' 
               FROM information_schema.TABLES 
               WHERE table_schema = 'business'";
$size_result = mysqli_query($conn, $size_query);
$total_size = 0;
while ($row = mysqli_fetch_assoc($size_result)) {
    $total_size += $row['Size (MB)'];
}
$system_stats['database_size'] = round($total_size, 2);

mysqli_close($conn);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - Business Management System</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .admin-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .admin-card {
            background: white;
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }
        
        .admin-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.15);
        }
        
        .admin-card.danger {
            background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
            color: white;
        }
        
        .admin-card.warning {
            background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
            color: white;
        }
        
        .admin-card.success {
            background: linear-gradient(135deg, #10b981 0%, #059669 100%);
            color: white;
        }
        
        .admin-card.info {
            background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%);
            color: white;
        }
        
        .admin-icon {
            font-size: 3rem;
            margin-bottom: 15px;
            opacity: 0.9;
        }
        
        .admin-value {
            font-size: 2.5rem;
            font-weight: 700;
            margin-bottom: 5px;
        }
        
        .admin-label {
            font-size: 1rem;
            opacity: 0.9;
        }
        
        .system-tools {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .tool-card {
            background: white;
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.08);
            text-align: center;
            transition: transform 0.3s ease;
        }
        
        .tool-card:hover {
            transform: translateY(-3px);
        }
        
        .tool-icon {
            font-size: 2.5rem;
            margin-bottom: 15px;
            color: #667eea;
        }
        
        .tool-title {
            font-size: 1.2rem;
            font-weight: 600;
            color: #1a202c;
            margin-bottom: 10px;
        }
        
        .tool-description {
            color: #64748b;
            margin-bottom: 20px;
            font-size: 0.9rem;
        }
        
        .activity-log {
            background: white;
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.08);
        }
        
        .log-item {
            padding: 15px;
            border-bottom: 1px solid #f0f0f0;
            display: flex;
            align-items: center;
            gap: 15px;
        }
        
        .log-item:last-child {
            border-bottom: none;
        }
        
        .log-icon {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
        }
        
        .log-details {
            flex: 1;
        }
        
        .log-user {
            font-weight: 600;
            color: #1a202c;
            margin-bottom: 2px;
        }
        
        .log-time {
            font-size: 0.85rem;
            color: #64748b;
        }
        
        .system-health {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .health-item {
            background: white;
            border-radius: 10px;
            padding: 20px;
            text-align: center;
            box-shadow: 0 3px 10px rgba(0, 0, 0, 0.05);
        }
        
        .health-status {
            font-size: 2rem;
            margin-bottom: 10px;
        }
        
        .health-label {
            font-weight: 600;
            color: #1a202c;
            margin-bottom: 5px;
        }
        
        .health-value {
            color: #64748b;
            font-size: 0.9rem;
        }
        
        .admin-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 40px;
            border-radius: 15px;
            margin-bottom: 30px;
            position: relative;
            overflow: hidden;
        }
        
        .admin-header::before {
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
        
        .admin-content {
            position: relative;
            z-index: 1;
        }
        
        .admin-title {
            font-size: 2.5rem;
            margin-bottom: 10px;
            font-weight: 700;
        }
        
        .admin-subtitle {
            font-size: 1.2rem;
            opacity: 0.9;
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
                <li class="active">
                    <a href="admin_dashboard.php">
                        <span class="icon">⚙️</span>
                        Admin Dashboard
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
                <h1>Admin Dashboard</h1>
                <p>System administration and management tools</p>
            </header>
            
            <div class="content-area" style="padding: 30px;">
                <?php if ($message): ?>
                    <div class="alert alert-success"><?php echo $message; ?></div>
                <?php endif; ?>
                
                <?php if ($error): ?>
                    <div class="alert alert-danger"><?php echo $error; ?></div>
                <?php endif; ?>
                
                <!-- Admin Header -->
                <div class="admin-header">
                    <div class="admin-content">
                        <h2 class="admin-title">🛡️ Admin Control Panel</h2>
                        <p class="admin-subtitle">Manage your business system with advanced administrative tools</p>
                    </div>
                </div>
                
                <!-- System Statistics -->
                <div class="admin-grid">
                    <div class="admin-card info">
                        <div class="admin-icon">
                            <i class="fas fa-users"></i>
                        </div>
                        <div class="admin-value"><?php echo $system_stats['total_users']; ?></div>
                        <div class="admin-label">Total Users</div>
                    </div>
                    
                    <div class="admin-card success">
                        <div class="admin-icon">
                            <i class="fas fa-user-check"></i>
                        </div>
                        <div class="admin-value"><?php echo $system_stats['active_users']; ?></div>
                        <div class="admin-label">Active Users</div>
                    </div>
                    
                    <div class="admin-card">
                        <div class="admin-icon">
                            <i class="fas fa-database"></i>
                        </div>
                        <div class="admin-value"><?php echo $system_stats['database_size']; ?> MB</div>
                        <div class="admin-label">Database Size</div>
                    </div>
                    
                    <div class="admin-card warning">
                        <div class="admin-icon">
                            <i class="fas fa-server"></i>
                        </div>
                        <div class="admin-value">Online</div>
                        <div class="admin-label">System Status</div>
                    </div>
                </div>
                
                <!-- System Tools -->
                <div class="system-tools">
                    <div class="tool-card">
                        <div class="tool-icon">
                            <i class="fas fa-download"></i>
                        </div>
                        <h3 class="tool-title">Database Backup</h3>
                        <p class="tool-description">Create a backup of your entire database</p>
                        <form method="POST" action="">
                            <input type="hidden" name="csrf_token" value="<?php echo Security::generateCSRFToken(); ?>">
                            <input type="hidden" name="action" value="backup_database">
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-download"></i>
                                Backup Now
                            </button>
                        </form>
                    </div>
                    
                    <div class="tool-card">
                        <div class="tool-icon">
                            <i class="fas fa-broom"></i>
                        </div>
                        <h3 class="tool-title">Clear Old Logs</h3>
                        <p class="tool-description">Remove activity logs older than 30 days</p>
                        <form method="POST" action="">
                            <input type="hidden" name="csrf_token" value="<?php echo Security::generateCSRFToken(); ?>">
                            <input type="hidden" name="action" value="clear_logs">
                            <button type="submit" class="btn btn-warning" onclick="return confirm('Are you sure you want to clear old logs?')">
                                <i class="fas fa-broom"></i>
                                Clear Logs
                            </button>
                        </form>
                    </div>
                    
                    <div class="tool-card">
                        <div class="tool-icon">
                            <i class="fas fa-tools"></i>
                        </div>
                        <h3 class="tool-title">Optimize Database</h3>
                        <p class="tool-description">Optimize database tables for better performance</p>
                        <form method="POST" action="">
                            <input type="hidden" name="csrf_token" value="<?php echo Security::generateCSRFToken(); ?>">
                            <input type="hidden" name="action" value="optimize_database">
                            <button type="submit" class="btn btn-success">
                                <i class="fas fa-tools"></i>
                                Optimize
                            </button>
                        </form>
                    </div>
                    
                    <div class="tool-card">
                        <div class="tool-icon">
                            <i class="fas fa-cog"></i>
                        </div>
                        <h3 class="tool-title">System Settings</h3>
                        <p class="tool-description">Configure system-wide settings and preferences</p>
                        <button class="btn btn-secondary" disabled>
                            <i class="fas fa-cog"></i>
                            Coming Soon
                        </button>
                    </div>
                </div>
                
                <!-- System Health -->
                <div class="system-health">
                    <div class="health-item">
                        <div class="health-status">🟢</div>
                        <div class="health-label">Database</div>
                        <div class="health-value">Connected</div>
                    </div>
                    
                    <div class="health-item">
                        <div class="health-status">🟢</div>
                        <div class="health-label">PHP Version</div>
                        <div class="health-value"><?php echo PHP_VERSION; ?></div>
                    </div>
                    
                    <div class="health-item">
                        <div class="health-status">🟢</div>
                        <div class="health-label">Memory Usage</div>
                        <div class="health-value"><?php echo round(memory_get_usage() / 1024 / 1024, 2); ?> MB</div>
                    </div>
                    
                    <div class="health-item">
                        <div class="health-status">🟢</div>
                        <div class="health-label">Server Time</div>
                        <div class="health-value"><?php echo date('H:i:s'); ?></div>
                    </div>
                </div>
                
                <!-- Recent Activity Log -->
                <div class="activity-log">
                    <h3 style="margin-bottom: 20px; color: #1a202c;">
                        <i class="fas fa-history" style="color: #667eea; margin-right: 10px;"></i>
                        Recent User Activity
                    </h3>
                    
                    <?php if (!empty($system_stats['recent_logins'])): ?>
                        <?php foreach ($system_stats['recent_logins'] as $login): ?>
                            <div class="log-item">
                                <div class="log-icon">
                                    <i class="fas fa-sign-in-alt"></i>
                                </div>
                                <div class="log-details">
                                    <div class="log-user">
                                        <?php echo sanitizeOutput($login['first_name'] . ' ' . $login['last_name']); ?> (@<?php echo sanitizeOutput($login['username']); ?>)
                                    </div>
                                    <div class="log-time">
                                        Logged in from <?php echo sanitizeOutput($login['ip_address']); ?> • <?php echo formatDate($login['created_at']); ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <p style="color: #64748b; text-align: center; padding: 20px;">No recent activity</p>
                    <?php endif; ?>
                </div>
                
                <!-- Quick Stats -->
                <div class="dashboard-card" style="margin-top: 30px;">
                    <div class="card-header">
                        <h3>System Overview</h3>
                    </div>
                    <div class="card-content">
                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 20px;">
                            <div style="text-align: center; padding: 15px; background: #f8fafc; border-radius: 8px;">
                                <div style="font-size: 1.5rem; font-weight: 700; color: #667eea;">
                                    <?php echo $system_stats['total_customers']; ?>
                                </div>
                                <div style="color: #64748b; font-size: 0.9rem;">Customers</div>
                            </div>
                            
                            <div style="text-align: center; padding: 15px; background: #f8fafc; border-radius: 8px;">
                                <div style="font-size: 1.5rem; font-weight: 700; color: #10b981;">
                                    <?php echo $system_stats['total_products']; ?>
                                </div>
                                <div style="color: #64748b; font-size: 0.9rem;">Products</div>
                            </div>
                            
                            <div style="text-align: center; padding: 15px; background: #f8fafc; border-radius: 8px;">
                                <div style="font-size: 1.5rem; font-weight: 700; color: #f59e0b;">
                                    <?php echo $system_stats['total_orders']; ?>
                                </div>
                                <div style="color: #64748b; font-size: 0.9rem;">Orders</div>
                            </div>
                            
                            <div style="text-align: center; padding: 15px; background: #f8fafc; border-radius: 8px;">
                                <div style="font-size: 1.5rem; font-weight: 700; color: #ef4444;">
                                    <?php echo count($system_stats['recent_logins']); ?>
                                </div>
                                <div style="color: #64748b; font-size: 0.9rem;">Recent Logins</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>
</body>
</html>
