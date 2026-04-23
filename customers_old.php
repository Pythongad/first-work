<?php
require_once 'config/database.php';
require_once 'includes/functions.php';

requireLogin();

$db = new Database();
$conn = $db->getConnection();

$message = '';
$error = '';
$editingCustomer = null;

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCSRF();
    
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
                    $address = Security::sanitizeInput($_POST['address'] ?? '');
                    $company = Security::sanitizeInput($_POST['company'] ?? '');
                    
                    // Check if email already exists
                    $check_stmt = $conn->prepare("SELECT id FROM customers WHERE email = ?");
                    $check_stmt->bind_param("s", $email);
                    $check_stmt->execute();
                    $check_result = $check_stmt->get_result();
                    
                    if ($check_result->num_rows > 0) {
                        $error = 'Email already exists.';
                    } else {
                        $insert_stmt = $conn->prepare("
                            INSERT INTO customers (first_name, last_name, email, phone, address, company, created_by) 
                            VALUES (?, ?, ?, ?, ?, ?, ?)
                        ");
                        $insert_stmt->bind_param("ssssssi", $first_name, $last_name, $email, $phone, $address, $company, $_SESSION['user_id']);
                        
                        if ($insert_stmt->execute()) {
                            logActivity('create', 'customers', $conn->insert_id, null, $_POST);
                            $message = 'Customer added successfully!';
                        } else {
                            $error = 'Failed to add customer.';
                        }
                        $insert_stmt->close();
                    }
                    $check_stmt->close();
                }
                break;
                
            case 'edit':
                $customer_id = (int) $_POST['customer_id'];
                $errors = validateRequired($_POST, ['first_name', 'last_name', 'email']);
                
                if (!empty($errors)) {
                    $error = implode(', ', $errors);
                } elseif (!validateEmail($_POST['email'])) {
                    $error = 'Please enter a valid email address.';
                } else {
                    // Get old data for logging
                    $old_stmt = $conn->prepare("SELECT * FROM customers WHERE id = ?");
                    $old_stmt->bind_param("i", $customer_id);
                    $old_stmt->execute();
                    $old_data = $old_stmt->get_result()->fetch_assoc();
                    
                    $first_name = Security::sanitizeInput($_POST['first_name']);
                    $last_name = Security::sanitizeInput($_POST['last_name']);
                    $email = Security::sanitizeInput($_POST['email']);
                    $phone = Security::sanitizeInput($_POST['phone'] ?? '');
                    $address = Security::sanitizeInput($_POST['address'] ?? '');
                    $company = Security::sanitizeInput($_POST['company'] ?? '');
                    
                    // Check if email already exists (excluding current customer)
                    $check_stmt = $conn->prepare("SELECT id FROM customers WHERE email = ? AND id != ?");
                    $check_stmt->bind_param("si", $email, $customer_id);
                    $check_stmt->execute();
                    $check_result = $check_stmt->get_result();
                    
                    if ($check_result->num_rows > 0) {
                        $error = 'Email already exists.';
                    } else {
                        $update_stmt = $conn->prepare("
                            UPDATE customers SET first_name = ?, last_name = ?, email = ?, phone = ?, address = ?, company = ? 
                            WHERE id = ?
                        ");
                        $update_stmt->bind_param("ssssssi", $first_name, $last_name, $email, $phone, $address, $company, $customer_id);
                        
                        if ($update_stmt->execute()) {
                            logActivity('update', 'customers', $customer_id, $old_data, $_POST);
                            $message = 'Customer updated successfully!';
                        } else {
                            $error = 'Failed to update customer.';
                        }
                        $update_stmt->close();
                    }
                    $check_stmt->close();
                    $old_stmt->close();
                }
                break;
                
            case 'delete':
                $customer_id = (int) $_POST['customer_id'];
                
                // Get old data for logging
                $old_stmt = $conn->prepare("SELECT * FROM customers WHERE id = ?");
                $old_stmt->bind_param("i", $customer_id);
                $old_stmt->execute();
                $old_data = $old_stmt->get_result()->fetch_assoc();
                
                // Soft delete by setting is_active = false
                $delete_stmt = $conn->prepare("UPDATE customers SET is_active = 0 WHERE id = ?");
                $delete_stmt->bind_param("i", $customer_id);
                
                if ($delete_stmt->execute()) {
                    logActivity('delete', 'customers', $customer_id, $old_data, null);
                    $message = 'Customer deleted successfully!';
                } else {
                    $error = 'Failed to delete customer.';
                }
                $delete_stmt->close();
                $old_stmt->close();
                break;
        }
    }
}

// Handle edit request
if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    $customer_id = (int) $_GET['edit'];
    $edit_stmt = $conn->prepare("SELECT * FROM customers WHERE id = ? AND is_active = 1");
    $edit_stmt->bind_param("i", $customer_id);
    $edit_stmt->execute();
    $editingCustomer = $edit_stmt->get_result()->fetch_assoc();
    $edit_stmt->close();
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
    $params = [$searchParam, $searchParam, $searchParam, $searchParam];
    $types = "ssss";
}

// Get total records
$count_sql = "SELECT COUNT(*) as total FROM customers $whereClause";
$count_stmt = $conn->prepare($count_sql);
if (!empty($params)) {
    $count_stmt->bind_param($types, ...$params);
}
$count_stmt->execute();
$totalRecords = $count_stmt->get_result()->fetch_assoc()['total'];
$count_stmt->close();

$pagination = getPaginationData($page, $totalRecords, $recordsPerPage);

// Get customers
$sql = "SELECT * FROM customers $whereClause ORDER BY created_at DESC LIMIT ? OFFSET ?";
$stmt = $conn->prepare($sql);

// Combine all parameters into one array
$allParams = $params;
$allTypes = $types;

// Add pagination parameters
$allParams[] = $recordsPerPage;
$allParams[] = $pagination['offset'];
$allTypes .= "ii";

// Bind all parameters at once
$stmt->bind_param($allTypes, ...$allParams);
$stmt->execute();
$customers = $stmt->get_result();
$stmt->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Customers - Business Management System</title>
    <link rel="stylesheet" href="assets/css/style.css">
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
                    <h1>Customers</h1>
                    <p>Manage your customer database</p>
                </div>
                <div class="header-right">
                    <div class="user-info">
                        <span class="user-name"><?php echo sanitizeOutput($_SESSION['first_name'] . ' ' . $_SESSION['last_name']); ?></span>
                        <span class="user-role"><?php echo sanitizeOutput($_SESSION['role']); ?></span>
                    </div>
                </div>
            </header>
            
            <div class="content-area" style="padding: 30px;">
                <?php if ($message): ?>
                    <div class="alert alert-success"><?php echo $message; ?></div>
                <?php endif; ?>
                
                <?php if ($error): ?>
                    <div class="alert alert-danger"><?php echo $error; ?></div>
                <?php endif; ?>
                
                <!-- Add/Edit Customer Form -->
                <section class="dashboard-card mb-20">
                    <div class="card-header">
                        <h3><?php echo $editingCustomer ? 'Edit Customer' : 'Add New Customer'; ?></h3>
                    </div>
                    <div class="card-content">
                        <form method="POST" action="">
                            <input type="hidden" name="csrf_token" value="<?php echo Security::generateCSRFToken(); ?>">
                            <input type="hidden" name="action" value="<?php echo $editingCustomer ? 'edit' : 'add'; ?>">
                            <?php if ($editingCustomer): ?>
                                <input type="hidden" name="customer_id" value="<?php echo $editingCustomer['id']; ?>">
                            <?php endif; ?>
                            
                            <div class="form-row">
                                <div class="form-group">
                                    <label for="first_name">First Name *</label>
                                    <input type="text" id="first_name" name="first_name" required 
                                           value="<?php echo $editingCustomer ? sanitizeOutput($editingCustomer['first_name']) : ''; ?>">
                                </div>
                                
                                <div class="form-group">
                                    <label for="last_name">Last Name *</label>
                                    <input type="text" id="last_name" name="last_name" required 
                                           value="<?php echo $editingCustomer ? sanitizeOutput($editingCustomer['last_name']) : ''; ?>">
                                </div>
                            </div>
                            
                            <div class="form-group">
                                <label for="email">Email Address *</label>
                                <input type="email" id="email" name="email" required 
                                       value="<?php echo $editingCustomer ? sanitizeOutput($editingCustomer['email']) : ''; ?>">
                            </div>
                            
                            <div class="form-group">
                                <label for="phone">Phone Number</label>
                                <input type="tel" id="phone" name="phone" 
                                       value="<?php echo $editingCustomer ? sanitizeOutput($editingCustomer['phone']) : ''; ?>">
                            </div>
                            
                            <div class="form-group">
                                <label for="company">Company</label>
                                <input type="text" id="company" name="company" 
                                       value="<?php echo $editingCustomer ? sanitizeOutput($editingCustomer['company']) : ''; ?>">
                            </div>
                            
                            <div class="form-group">
                                <label for="address">Address</label>
                                <textarea id="address" name="address" rows="3"><?php echo $editingCustomer ? sanitizeOutput($editingCustomer['address']) : ''; ?></textarea>
                            </div>
                            
                            <div class="form-actions">
                                <button type="submit" class="btn btn-primary">
                                    <?php echo $editingCustomer ? 'Update Customer' : 'Add Customer'; ?>
                                </button>
                                <?php if ($editingCustomer): ?>
                                    <a href="customers.php" class="btn btn-secondary">Cancel</a>
                                <?php endif; ?>
                            </div>
                        </form>
                    </div>
                </section>
                
                <!-- Search and Customers List -->
                <section class="dashboard-card">
                    <div class="card-header">
                        <h3>Customers List</h3>
                        <form method="GET" action="" style="display: flex; gap: 10px;">
                            <input type="text" name="search" placeholder="Search customers..." 
                                   value="<?php echo sanitizeOutput($search); ?>" style="padding: 6px 12px; border: 1px solid #ddd; border-radius: 4px;">
                            <button type="submit" class="btn btn-sm">Search</button>
                            <?php if (!empty($search)): ?>
                                <a href="customers.php" class="btn btn-sm">Clear</a>
                            <?php endif; ?>
                        </form>
                    </div>
                    <div class="card-content">
                        <?php if ($customers->num_rows > 0): ?>
                            <div class="table-responsive">
                                <table class="table">
                                    <thead>
                                        <tr>
                                            <th>Name</th>
                                            <th>Email</th>
                                            <th>Phone</th>
                                            <th>Company</th>
                                            <th>Created</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php while ($customer = $customers->fetch_assoc()): ?>
                                            <tr>
                                                <td>
                                                    <strong><?php echo sanitizeOutput($customer['first_name'] . ' ' . $customer['last_name']); ?></strong>
                                                </td>
                                                <td><?php echo sanitizeOutput($customer['email']); ?></td>
                                                <td><?php echo sanitizeOutput($customer['phone'] ?: 'N/A'); ?></td>
                                                <td><?php echo sanitizeOutput($customer['company'] ?: 'N/A'); ?></td>
                                                <td><?php echo formatDate($customer['created_at']); ?></td>
                                                <td>
                                                    <a href="customers.php?edit=<?php echo $customer['id']; ?>" class="btn btn-sm">Edit</a>
                                                    
                                                    <form method="POST" action="" style="display: inline-block;" 
                                                          onsubmit="return confirm('Are you sure you want to delete this customer?');">
                                                        <input type="hidden" name="csrf_token" value="<?php echo Security::generateCSRFToken(); ?>">
                                                        <input type="hidden" name="action" value="delete">
                                                        <input type="hidden" name="customer_id" value="<?php echo $customer['id']; ?>">
                                                        <button type="submit" class="btn btn-sm" style="background: #dc3545; color: white;">Delete</button>
                                                    </form>
                                                </td>
                                            </tr>
                                        <?php endwhile; ?>
                                    </tbody>
                                </table>
                            </div>
                            
                            <?php echo renderPagination($pagination, 'customers.php?search=' . urlencode($search)); ?>
                        <?php else: ?>
                            <p class="no-data">No customers found.</p>
                        <?php endif; ?>
                    </div>
                </section>
            </div>
        </main>
    </div>
</body>
</html>
