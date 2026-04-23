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
                                INSERT INTO products (name, description, sku, price, cost, stock_quantity, min_stock_level, category, created_by) 
                                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                            ");
                            if ($insert_stmt) {
                                mysqli_stmt_bind_param($insert_stmt, "sssddiisi", $name, $description, $sku, $price, $cost, $stock_quantity, $min_stock_level, $category, $_SESSION['user_id']);
                                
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
                            mysqli_stmt_close($insert_stmt);
                        }
                        mysqli_stmt_close($check_stmt);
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
                                        stock_quantity = ?, min_stock_level = ?, category = ? WHERE id = ?
                                    ");
                                    if ($update_stmt) {
                                        mysqli_stmt_bind_param($update_stmt, "sssddiiisi", $name, $description, $sku, $price, $cost, $stock_quantity, $min_stock_level, $category, $product_id);
                                        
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
                        mysqli_stmt_close($check_stmt);
                        mysqli_stmt_close($old_stmt);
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
                    mysqli_stmt_close($old_stmt);
                    break;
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
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Products - Business Management System</title>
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
                    <h1>Products</h1>
                    <p>Manage your product inventory</p>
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
                
                <!-- Add/Edit Product Form -->
                <section class="dashboard-card mb-20">
                    <div class="card-header">
                        <h3><?php echo $editingProduct ? 'Edit Product' : 'Add New Product'; ?></h3>
                    </div>
                    <div class="card-content">
                        <form method="POST" action="">
                            <input type="hidden" name="csrf_token" value="<?php echo Security::generateCSRFToken(); ?>">
                            <input type="hidden" name="action" value="<?php echo $editingProduct ? 'edit' : 'add'; ?>">
                            <?php if ($editingProduct): ?>
                                <input type="hidden" name="product_id" value="<?php echo $editingProduct['id']; ?>">
                            <?php endif; ?>
                            
                            <div class="form-row">
                                <div class="form-group">
                                    <label for="name">Product Name *</label>
                                    <input type="text" id="name" name="name" required 
                                           value="<?php echo $editingProduct ? sanitizeOutput($editingProduct['name']) : ''; ?>">
                                </div>
                                
                                <div class="form-group">
                                    <label for="sku">SKU *</label>
                                    <input type="text" id="sku" name="sku" required 
                                           value="<?php echo $editingProduct ? sanitizeOutput($editingProduct['sku']) : ''; ?>">
                                </div>
                            </div>
                            
                            <div class="form-group">
                                <label for="description">Description</label>
                                <textarea id="description" name="description" rows="3"><?php echo $editingProduct ? sanitizeOutput($editingProduct['description']) : ''; ?></textarea>
                            </div>
                            
                            <div class="form-row">
                                <div class="form-group">
                                    <label for="price">Price ($) *</label>
                                    <input type="number" id="price" name="price" step="0.01" min="0.01" required 
                                           value="<?php echo $editingProduct ? number_format($editingProduct['price'], 2) : ''; ?>">
                                </div>
                                
                                <div class="form-group">
                                    <label for="cost">Cost ($)</label>
                                    <input type="number" id="cost" name="cost" step="0.01" min="0" 
                                           value="<?php echo $editingProduct ? number_format($editingProduct['cost'], 2) : ''; ?>">
                                </div>
                            </div>
                            
                            <div class="form-row">
                                <div class="form-group">
                                    <label for="stock_quantity">Stock Quantity</label>
                                    <input type="number" id="stock_quantity" name="stock_quantity" min="0" 
                                           value="<?php echo $editingProduct ? $editingProduct['stock_quantity'] : '0'; ?>">
                                </div>
                                
                                <div class="form-group">
                                    <label for="min_stock_level">Min Stock Level</label>
                                    <input type="number" id="min_stock_level" name="min_stock_level" min="0" 
                                           value="<?php echo $editingProduct ? $editingProduct['min_stock_level'] : '10'; ?>">
                                </div>
                            </div>
                            
                            <div class="form-group">
                                <label for="category">Category</label>
                                <input type="text" id="category" name="category" 
                                       value="<?php echo $editingProduct ? sanitizeOutput($editingProduct['category']) : ''; ?>"
                                       placeholder="e.g., Electronics, Furniture, Office Supplies">
                            </div>
                            
                            <div class="form-actions">
                                <button type="submit" class="btn btn-primary">
                                    <?php echo $editingProduct ? 'Update Product' : 'Add Product'; ?>
                                </button>
                                <?php if ($editingProduct): ?>
                                    <a href="products.php" class="btn btn-secondary">Cancel</a>
                                <?php endif; ?>
                            </div>
                        </form>
                    </div>
                </section>
                
                <!-- Search and Products List -->
                <section class="dashboard-card">
                    <div class="card-header">
                        <h3>Products List</h3>
                        <form method="GET" action="" style="display: flex; gap: 10px; align-items: center;">
                            <input type="text" name="search" placeholder="Search products..." 
                                   value="<?php echo sanitizeOutput($search); ?>" style="padding: 6px 12px; border: 1px solid #ddd; border-radius: 4px;">
                            
                            <select name="category" style="padding: 6px 12px; border: 1px solid #ddd; border-radius: 4px;">
                                <option value="">All Categories</option>
                                <?php while ($cat = $categories->fetch_assoc()): ?>
                                    <option value="<?php echo sanitizeOutput($cat['category']); ?>" 
                                            <?php echo $category_filter === $cat['category'] ? 'selected' : ''; ?>>
                                        <?php echo sanitizeOutput($cat['category']); ?>
                                    </option>
                                <?php endwhile; ?>
                            </select>
                            
                            <button type="submit" class="btn btn-sm">Filter</button>
                            <?php if (!empty($search) || !empty($category_filter)): ?>
                                <a href="products.php" class="btn btn-sm">Clear</a>
                            <?php endif; ?>
                        </form>
                    </div>
                    <div class="card-content">
                        <?php if ($products->num_rows > 0): ?>
                            <div class="table-responsive">
                                <table class="table">
                                    <thead>
                                        <tr>
                                            <th>Name</th>
                                            <th>SKU</th>
                                            <th>Price</th>
                                            <th>Stock</th>
                                            <th>Min Level</th>
                                            <th>Category</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php while ($product = $products->fetch_assoc()): ?>
                                            <tr class="<?php echo $product['stock_quantity'] <= $product['min_stock_level'] ? 'warning-row' : ''; ?>">
                                                <td>
                                                    <strong><?php echo sanitizeOutput($product['name']); ?></strong>
                                                    <?php if ($product['description']): ?>
                                                        <br><small><?php echo sanitizeOutput(substr($product['description'], 0, 50)) . '...'; ?></small>
                                                    <?php endif; ?>
                                                </td>
                                                <td><?php echo sanitizeOutput($product['sku']); ?></td>
                                                <td><?php echo formatCurrency($product['price']); ?></td>
                                                <td>
                                                    <strong><?php echo $product['stock_quantity']; ?></strong>
                                                    <?php if ($product['stock_quantity'] <= $product['min_stock_level']): ?>
                                                        <br><small style="color: #856404;">⚠️ Low Stock</small>
                                                    <?php endif; ?>
                                                </td>
                                                <td><?php echo $product['min_stock_level']; ?></td>
                                                <td><?php echo sanitizeOutput($product['category'] ?: 'N/A'); ?></td>
                                                <td>
                                                    <a href="products.php?edit=<?php echo $product['id']; ?>" class="btn btn-sm">Edit</a>
                                                    
                                                    <form method="POST" action="" style="display: inline-block;" 
                                                          onsubmit="return confirm('Are you sure you want to delete this product?');">
                                                        <input type="hidden" name="csrf_token" value="<?php echo Security::generateCSRFToken(); ?>">
                                                        <input type="hidden" name="action" value="delete">
                                                        <input type="hidden" name="product_id" value="<?php echo $product['id']; ?>">
                                                        <button type="submit" class="btn btn-sm" style="background: #dc3545; color: white;">Delete</button>
                                                    </form>
                                                </td>
                                            </tr>
                                        <?php endwhile; ?>
                                    </tbody>
                                </table>
                            </div>
                            
                            <?php echo renderPagination($pagination, 'products.php?search=' . urlencode($search) . '&category=' . urlencode($category_filter)); ?>
                        <?php else: ?>
                            <p class="no-data">No products found.</p>
                        <?php endif; ?>
                    </div>
                </section>
            </div>
        </main>
    </div>
</body>
</html>
