<?php
require_once 'config/database.php';
require_once 'includes/functions.php';

requireLogin();

$db = new Database();
$conn = $db->getConnection();

$message = '';
$error = '';
$editingOrder = null;

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCSRF();
    
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'add':
                $errors = validateRequired($_POST, ['customer_id', 'items']);
                
                if (!empty($errors)) {
                    $error = implode(', ', $errors);
                } else {
                    try {
                        $conn->begin_transaction();
                        
                        $customer_id = (int) $_POST['customer_id'];
                        $shipping_address = Security::sanitizeInput($_POST['shipping_address'] ?? '');
                        $notes = Security::sanitizeInput($_POST['notes'] ?? '');
                        
                        // Generate unique order number
                        $order_number = 'ORD-' . date('Y') . '-' . str_pad(mt_rand(1, 99999), 5, '0', STR_PAD_LEFT);
                        
                        // Calculate total amount
                        $total_amount = 0;
                        $items = json_decode($_POST['items'], true);
                        
                        foreach ($items as $item) {
                            $total_amount += $item['quantity'] * $item['unit_price'];
                        }
                        
                        // Insert order
                        $insert_order_stmt = $conn->prepare("
                            INSERT INTO orders (order_number, customer_id, total_amount, shipping_address, notes, created_by) 
                            VALUES (?, ?, ?, ?, ?, ?)
                        ");
                        $insert_order_stmt->bind_param("sidssi", $order_number, $customer_id, $total_amount, $shipping_address, $notes, $_SESSION['user_id']);
                        $insert_order_stmt->execute();
                        $order_id = $conn->insert_id;
                        
                        // Insert order items
                        $insert_item_stmt = $conn->prepare("
                            INSERT INTO order_items (order_id, product_id, quantity, unit_price, total_price) 
                            VALUES (?, ?, ?, ?, ?)
                        ");
                        
                        foreach ($items as $item) {
                            $item_total = $item['quantity'] * $item['unit_price'];
                            $insert_item_stmt->bind_param("iiidd", $order_id, $item['product_id'], $item['quantity'], $item['unit_price'], $item_total);
                            $insert_item_stmt->execute();
                            
                            // Update product stock
                            $update_stock_stmt = $conn->prepare("
                                UPDATE products SET stock_quantity = stock_quantity - ? WHERE id = ?
                            ");
                            $update_stock_stmt->bind_param("ii", $item['quantity'], $item['product_id']);
                            $update_stock_stmt->execute();
                            $update_stock_stmt->close();
                        }
                        
                        $conn->commit();
                        logActivity('create', 'orders', $order_id, null, $_POST);
                        $message = 'Order created successfully!';
                        
                        $insert_order_stmt->close();
                        $insert_item_stmt->close();
                        
                    } catch (Exception $e) {
                        $conn->rollback();
                        $error = 'Failed to create order: ' . $e->getMessage();
                    }
                }
                break;
                
            case 'update_status':
                $order_id = (int) $_POST['order_id'];
                $new_status = Security::sanitizeInput($_POST['status']);
                
                if (!in_array($new_status, ['pending', 'confirmed', 'processing', 'shipped', 'delivered', 'cancelled'])) {
                    $error = 'Invalid status.';
                } else {
                    // Get old data for logging
                    $old_stmt = $conn->prepare("SELECT * FROM orders WHERE id = ?");
                    $old_stmt->bind_param("i", $order_id);
                    $old_stmt->execute();
                    $old_data = $old_stmt->get_result()->fetch_assoc();
                    
                    $update_stmt = $conn->prepare("UPDATE orders SET status = ? WHERE id = ?");
                    $update_stmt->bind_param("si", $new_status, $order_id);
                    
                    if ($update_stmt->execute()) {
                        logActivity('update_status', 'orders', $order_id, $old_data, ['status' => $new_status]);
                        $message = 'Order status updated successfully!';
                    } else {
                        $error = 'Failed to update order status.';
                    }
                    $update_stmt->close();
                    $old_stmt->close();
                }
                break;
                
            case 'delete':
                $order_id = (int) $_POST['order_id'];
                
                // Get old data for logging
                $old_stmt = $conn->prepare("SELECT * FROM orders WHERE id = ?");
                $old_stmt->bind_param("i", $order_id);
                $old_stmt->execute();
                $old_data = $old_stmt->get_result()->fetch_assoc();
                
                // Soft delete by setting status to cancelled
                $delete_stmt = $conn->prepare("UPDATE orders SET status = 'cancelled' WHERE id = ?");
                $delete_stmt->bind_param("i", $order_id);
                
                if ($delete_stmt->execute()) {
                    logActivity('delete', 'orders', $order_id, $old_data, null);
                    $message = 'Order cancelled successfully!';
                } else {
                    $error = 'Failed to cancel order.';
                }
                $delete_stmt->close();
                $old_stmt->close();
                break;
        }
    }
}

// Get orders with pagination
$page = isset($_GET['page']) ? (int) $_GET['page'] : 1;
$recordsPerPage = 10;
$search = isset($_GET['search']) ? Security::sanitizeInput($_GET['search']) : '';
$status_filter = isset($_GET['status']) ? Security::sanitizeInput($_GET['status']) : '';

$whereClause = "WHERE 1=1";
$params = [];
$types = '';

if (!empty($search)) {
    $whereClause .= " AND (o.order_number LIKE ? OR CONCAT(c.first_name, ' ', c.last_name) LIKE ? OR c.email LIKE ?)";
    $searchParam = "%$search%";
    $params = array_merge($params, [$searchParam, $searchParam, $searchParam]);
    $types .= "sss";
}

if (!empty($status_filter)) {
    $whereClause .= " AND o.status = ?";
    $params[] = $status_filter;
    $types .= "s";
}

// Get total records
$count_sql = "SELECT COUNT(*) as total FROM orders o JOIN customers c ON o.customer_id = c.id $whereClause";
$count_stmt = $conn->prepare($count_sql);
if (!empty($params)) {
    $count_stmt->bind_param($types, ...$params);
}
$count_stmt->execute();
$totalRecords = $count_stmt->get_result()->fetch_assoc()['total'];
$count_stmt->close();

$pagination = getPaginationData($page, $totalRecords, $recordsPerPage);

// Get orders
$sql = "
    SELECT o.*, CONCAT(c.first_name, ' ', c.last_name) as customer_name, c.email as customer_email
    FROM orders o 
    JOIN customers c ON o.customer_id = c.id 
    $whereClause 
    ORDER BY o.order_date DESC 
    LIMIT ? OFFSET ?
";
$stmt = $conn->prepare($sql);
if (!empty($params)) {
    $stmt->bind_param($types . "ii", ...$params, $recordsPerPage, $pagination['offset']);
} else {
    $stmt->bind_param("ii", $recordsPerPage, $pagination['offset']);
}
$stmt->execute();
$orders = $stmt->get_result();
$stmt->close();

// Get customers for dropdown
$customers_stmt = $conn->prepare("SELECT id, CONCAT(first_name, ' ', last_name) as name, email FROM customers WHERE is_active = 1 ORDER BY name");
$customers_stmt->execute();
$customers = $customers_stmt->get_result();
$customers_stmt->close();

// Get products for order items
$products_stmt = $conn->prepare("SELECT id, name, sku, price, stock_quantity FROM products WHERE is_active = 1 ORDER BY name");
$products_stmt->execute();
$products = $products_stmt->get_result();
$products_stmt->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Orders - Business Management System</title>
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
                    <h1>Orders</h1>
                    <p>Manage customer orders and fulfillment</p>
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
                
                <!-- Add Order Form -->
                <section class="dashboard-card mb-20">
                    <div class="card-header">
                        <h3>Create New Order</h3>
                    </div>
                    <div class="card-content">
                        <form method="POST" action="" id="orderForm">
                            <input type="hidden" name="csrf_token" value="<?php echo Security::generateCSRFToken(); ?>">
                            <input type="hidden" name="action" value="add">
                            <input type="hidden" name="items" id="itemsData" value="">
                            
                            <div class="form-row">
                                <div class="form-group">
                                    <label for="customer_id">Customer *</label>
                                    <select id="customer_id" name="customer_id" required>
                                        <option value="">Select a customer</option>
                                        <?php while ($customer = $customers->fetch_assoc()): ?>
                                            <option value="<?php echo $customer['id']; ?>">
                                                <?php echo sanitizeOutput($customer['name'] . ' (' . $customer['email'] . ')'); ?>
                                            </option>
                                        <?php endwhile; ?>
                                    </select>
                                </div>
                                
                                <div class="form-group">
                                    <label for="shipping_address">Shipping Address</label>
                                    <textarea id="shipping_address" name="shipping_address" rows="2" placeholder="Enter shipping address"></textarea>
                                </div>
                            </div>
                            
                            <div class="form-group">
                                <label>Order Items</label>
                                <div id="orderItems">
                                    <div class="order-item">
                                        <select name="product_id[]" class="product-select" required>
                                            <option value="">Select product</option>
                                            <?php 
                                            // Reset products result pointer
                                            $products->data_seek(0);
                                            while ($product = $products->fetch_assoc()): 
                                            ?>
                                                <option value="<?php echo $product['id']; ?>" 
                                                        data-price="<?php echo $product['price']; ?>"
                                                        data-stock="<?php echo $product['stock_quantity']; ?>">
                                                    <?php echo sanitizeOutput($product['name'] . ' (' . $product['sku'] . ') - $' . number_format($product['price'], 2)); ?>
                                                </option>
                                            <?php endwhile; ?>
                                        </select>
                                        <input type="number" name="quantity[]" placeholder="Qty" min="1" required class="quantity-input">
                                        <span class="item-total">$0.00</span>
                                        <button type="button" onclick="removeItem(this)" class="btn btn-sm" style="background: #dc3545; color: white;">Remove</button>
                                    </div>
                                </div>
                                <button type="button" onclick="addItem()" class="btn btn-sm">Add Item</button>
                            </div>
                            
                            <div class="form-group">
                                <label for="notes">Notes</label>
                                <textarea id="notes" name="notes" rows="2" placeholder="Order notes (optional)"></textarea>
                            </div>
                            
                            <div class="form-group">
                                <strong>Total Amount: <span id="totalAmount">$0.00</span></strong>
                            </div>
                            
                            <div class="form-actions">
                                <button type="submit" class="btn btn-primary">Create Order</button>
                            </div>
                        </form>
                    </div>
                </section>
                
                <!-- Search and Orders List -->
                <section class="dashboard-card">
                    <div class="card-header">
                        <h3>Orders List</h3>
                        <form method="GET" action="" style="display: flex; gap: 10px; align-items: center;">
                            <input type="text" name="search" placeholder="Search orders..." 
                                   value="<?php echo sanitizeOutput($search); ?>" style="padding: 6px 12px; border: 1px solid #ddd; border-radius: 4px;">
                            
                            <select name="status" style="padding: 6px 12px; border: 1px solid #ddd; border-radius: 4px;">
                                <option value="">All Status</option>
                                <option value="pending" <?php echo $status_filter === 'pending' ? 'selected' : ''; ?>>Pending</option>
                                <option value="confirmed" <?php echo $status_filter === 'confirmed' ? 'selected' : ''; ?>>Confirmed</option>
                                <option value="processing" <?php echo $status_filter === 'processing' ? 'selected' : ''; ?>>Processing</option>
                                <option value="shipped" <?php echo $status_filter === 'shipped' ? 'selected' : ''; ?>>Shipped</option>
                                <option value="delivered" <?php echo $status_filter === 'delivered' ? 'selected' : ''; ?>>Delivered</option>
                                <option value="cancelled" <?php echo $status_filter === 'cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                            </select>
                            
                            <button type="submit" class="btn btn-sm">Filter</button>
                            <?php if (!empty($search) || !empty($status_filter)): ?>
                                <a href="orders.php" class="btn btn-sm">Clear</a>
                            <?php endif; ?>
                        </form>
                    </div>
                    <div class="card-content">
                        <?php if ($orders->num_rows > 0): ?>
                            <div class="table-responsive">
                                <table class="table">
                                    <thead>
                                        <tr>
                                            <th>Order #</th>
                                            <th>Customer</th>
                                            <th>Date</th>
                                            <th>Amount</th>
                                            <th>Status</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php while ($order = $orders->fetch_assoc()): ?>
                                            <tr>
                                                <td><strong><?php echo sanitizeOutput($order['order_number']); ?></strong></td>
                                                <td>
                                                    <?php echo sanitizeOutput($order['customer_name']); ?>
                                                    <br><small><?php echo sanitizeOutput($order['customer_email']); ?></small>
                                                </td>
                                                <td><?php echo formatDateTime($order['order_date']); ?></td>
                                                <td><strong><?php echo formatCurrency($order['total_amount']); ?></strong></td>
                                                <td>
                                                    <span class="status status-<?php echo $order['status']; ?>">
                                                        <?php echo ucfirst($order['status']); ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <?php if ($order['status'] !== 'cancelled' && $order['status'] !== 'delivered'): ?>
                                                        <form method="POST" action="" style="display: inline-block;">
                                                            <input type="hidden" name="csrf_token" value="<?php echo Security::generateCSRFToken(); ?>">
                                                            <input type="hidden" name="action" value="update_status">
                                                            <input type="hidden" name="order_id" value="<?php echo $order['id']; ?>">
                                                            <select name="status" onchange="this.form.submit()" class="btn btn-sm">
                                                                <option value="">Change Status</option>
                                                                <?php 
                                                                $statuses = ['pending', 'confirmed', 'processing', 'shipped', 'delivered', 'cancelled'];
                                                                foreach ($statuses as $status):
                                                                    if ($status !== $order['status']):
                                                                ?>
                                                                    <option value="<?php echo $status; ?>"><?php echo ucfirst($status); ?></option>
                                                                <?php 
                                                                    endif;
                                                                endforeach; 
                                                                ?>
                                                            </select>
                                                        </form>
                                                    <?php endif; ?>
                                                    
                                                    <?php if ($order['status'] !== 'cancelled'): ?>
                                                        <form method="POST" action="" style="display: inline-block;" 
                                                              onsubmit="return confirm('Are you sure you want to cancel this order?');">
                                                            <input type="hidden" name="csrf_token" value="<?php echo Security::generateCSRFToken(); ?>">
                                                            <input type="hidden" name="action" value="delete">
                                                            <input type="hidden" name="order_id" value="<?php echo $order['id']; ?>">
                                                            <button type="submit" class="btn btn-sm" style="background: #dc3545; color: white;">Cancel</button>
                                                        </form>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endwhile; ?>
                                    </tbody>
                                </table>
                            </div>
                            
                            <?php echo renderPagination($pagination, 'orders.php?search=' . urlencode($search) . '&status=' . urlencode($status_filter)); ?>
                        <?php else: ?>
                            <p class="no-data">No orders found.</p>
                        <?php endif; ?>
                    </div>
                </section>
            </div>
        </main>
    </div>
    
    <script>
        let itemCount = 1;
        
        function addItem() {
            const container = document.getElementById('orderItems');
            const newItem = document.createElement('div');
            newItem.className = 'order-item';
            newItem.innerHTML = `
                <select name="product_id[]" class="product-select" required>
                    <option value="">Select product</option>
                    <?php 
                    $products->data_seek(0);
                    while ($product = $products->fetch_assoc()): 
                    ?>
                        <option value="<?php echo $product['id']; ?>" 
                                data-price="<?php echo $product['price']; ?>"
                                data-stock="<?php echo $product['stock_quantity']; ?>">
                            <?php echo sanitizeOutput($product['name'] . ' (' . $product['sku'] . ') - $' . number_format($product['price'], 2)); ?>
                        </option>
                    <?php endwhile; ?>
                </select>
                <input type="number" name="quantity[]" placeholder="Qty" min="1" required class="quantity-input">
                <span class="item-total">$0.00</span>
                <button type="button" onclick="removeItem(this)" class="btn btn-sm" style="background: #dc3545; color: white;">Remove</button>
            `;
            container.appendChild(newItem);
            attachEventListeners();
        }
        
        function removeItem(button) {
            const items = document.querySelectorAll('.order-item');
            if (items.length > 1) {
                button.parentElement.remove();
                calculateTotal();
            }
        }
        
        function attachEventListeners() {
            document.querySelectorAll('.product-select').forEach(select => {
                select.removeEventListener('change', handleProductChange);
                select.addEventListener('change', handleProductChange);
            });
            
            document.querySelectorAll('.quantity-input').forEach(input => {
                input.removeEventListener('input', calculateTotal);
                input.addEventListener('input', calculateTotal);
            });
        }
        
        function handleProductChange(e) {
            const select = e.target;
            const quantityInput = select.parentElement.querySelector('.quantity-input');
            const maxStock = select.options[select.selectedIndex].getAttribute('data-stock');
            
            if (maxStock) {
                quantityInput.max = maxStock;
                quantityInput.placeholder = `Max: ${maxStock}`;
            }
            
            calculateTotal();
        }
        
        function calculateTotal() {
            let total = 0;
            const items = [];
            
            document.querySelectorAll('.order-item').forEach(item => {
                const select = item.querySelector('.product-select');
                const quantityInput = item.querySelector('.quantity-input');
                const totalSpan = item.querySelector('.item-total');
                
                if (select.value && quantityInput.value) {
                    const price = parseFloat(select.options[select.selectedIndex].getAttribute('data-price'));
                    const quantity = parseInt(quantityInput.value);
                    const itemTotal = price * quantity;
                    
                    total += itemTotal;
                    totalSpan.textContent = '$' + itemTotal.toFixed(2);
                    
                    items.push({
                        product_id: parseInt(select.value),
                        quantity: quantity,
                        unit_price: price
                    });
                } else {
                    totalSpan.textContent = '$0.00';
                }
            });
            
            document.getElementById('totalAmount').textContent = '$' + total.toFixed(2);
            document.getElementById('itemsData').value = JSON.stringify(items);
        }
        
        // Form submission
        document.getElementById('orderForm').addEventListener('submit', function(e) {
            calculateTotal();
            const itemsData = document.getElementById('itemsData').value;
            if (!itemsData || JSON.parse(itemsData).length === 0) {
                e.preventDefault();
                alert('Please add at least one item to the order.');
            }
        });
        
        // Initialize event listeners
        attachEventListeners();
    </script>
    
    <style>
        .order-item {
            display: flex;
            gap: 10px;
            align-items: center;
            margin-bottom: 10px;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 4px;
        }
        
        .order-item select,
        .order-item input {
            padding: 6px 12px;
            border: 1px solid #ddd;
            border-radius: 4px;
        }
        
        .order-item select {
            flex: 2;
        }
        
        .order-item input {
            width: 80px;
        }
        
        .item-total {
            font-weight: bold;
            min-width: 80px;
            text-align: right;
        }
        
        .form-actions {
            margin-top: 20px;
        }
        
        .btn-secondary {
            background: #6c757d;
            color: white;
            padding: 12px 24px;
            border: none;
            border-radius: 6px;
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
            text-decoration: none;
            display: inline-block;
            text-align: center;
        }
        
        .btn-secondary:hover {
            background: #5a6268;
        }
    </style>
</body>
</html>
