<?php
/**
 * Database Setup Script for Business Management System
 * This script will create the database and import the schema
 */

// Database configuration for setup
$host = 'localhost';
$username = 'root';
$password = '';
$database = 'business';

echo "<h2>Business Management System - Database Setup</h2>";
echo "<style>
    body { font-family: Arial, sans-serif; max-width: 800px; margin: 50px auto; padding: 20px; }
    .success { color: #16a34a; background: #f0fdf4; padding: 15px; border-radius: 8px; margin: 10px 0; }
    .error { color: #dc2626; background: #fef2f2; padding: 15px; border-radius: 8px; margin: 10px 0; }
    .info { color: #0ea5e9; background: #f0f9ff; padding: 15px; border-radius: 8px; margin: 10px 0; }
    .btn { background: #667eea; color: white; padding: 10px 20px; border: none; border-radius: 6px; cursor: pointer; text-decoration: none; display: inline-block; margin: 10px 5px; }
    .btn:hover { background: #5a67d8; }
    code { background: #f3f4f6; padding: 2px 6px; border-radius: 4px; }
</style>";

try {
    // Step 1: Connect to MySQL without database
    echo "<div class='info'>🔄 Connecting to MySQL server...</div>";
    $conn = new mysqli($host, $username, $password);
    
    if ($conn->connect_error) {
        throw new Exception("Failed to connect to MySQL: " . $conn->connect_error);
    }
    
    echo "<div class='success'>✅ Connected to MySQL server successfully</div>";
    
    // Step 2: Create database if it doesn't exist
    echo "<div class='info'>🔄 Creating database '$database'...</div>";
    
    $create_db_sql = "CREATE DATABASE IF NOT EXISTS `$database` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci";
    if (!$conn->query($create_db_sql)) {
        throw new Exception("Failed to create database: " . $conn->error);
    }
    
    echo "<div class='success'>✅ Database '$database' created or already exists</div>";
    
    // Step 3: Connect to the new database
    $conn->select_db($database);
    echo "<div class='success'>✅ Connected to database '$database'</div>";
    
    // Step 4: Read and execute the SQL file
    echo "<div class='info'>🔄 Reading database schema file...</div>";
    
    $sql_file = __DIR__ . '/database.sql';
    if (!file_exists($sql_file)) {
        throw new Exception("Database schema file not found: $sql_file");
    }
    
    $sql_content = file_get_contents($sql_file);
    if ($sql_content === false) {
        throw new Exception("Failed to read database schema file");
    }
    
    echo "<div class='success'>✅ Database schema file loaded</div>";
    
    // Step 5: Execute SQL statements
    echo "<div class='info'>🔄 Creating tables and inserting data...</div>";
    
    // Remove comments and split by semicolons
    $sql_content = preg_replace('/--.*$/m', '', $sql_content);
    $statements = array_filter(array_map('trim', explode(';', $sql_content)));
    
    $success_count = 0;
    $error_count = 0;
    
    foreach ($statements as $statement) {
        if (!empty($statement)) {
            if ($conn->query($statement)) {
                $success_count++;
            } else {
                $error_count++;
                echo "<div class='error'>⚠️ SQL Error: " . $conn->error . "</div>";
                echo "<div class='error'>Statement: " . substr($statement, 0, 100) . "...</div>";
            }
        }
    }
    
    echo "<div class='success'>✅ Database setup completed!</div>";
    echo "<div class='info'>📊 Executed $success_count statements successfully";
    if ($error_count > 0) {
        echo " with $error_count errors";
    }
    echo "</div>";
    
    // Step 6: Verify database structure
    echo "<div class='info'>🔄 Verifying database structure...</div>";
    
    $tables = ['users', 'customers', 'products', 'orders', 'order_items', 'user_sessions', 'activity_log'];
    $existing_tables = [];
    
    foreach ($tables as $table) {
        $result = $conn->query("SHOW TABLES LIKE '$table'");
        if ($result && $result->num_rows > 0) {
            $existing_tables[] = $table;
        }
    }
    
    if (count($existing_tables) === count($tables)) {
        echo "<div class='success'>✅ All required tables created successfully</div>";
        echo "<div class='info'>📋 Tables: " . implode(', ', $existing_tables) . "</div>";
    } else {
        echo "<div class='error'>⚠️ Some tables are missing</div>";
        echo "<div class='info'>Created: " . implode(', ', $existing_tables) . "</div>";
    }
    
    // Step 7: Test default admin user
    echo "<div class='info'>🔄 Checking default admin user...</div>";
    
    $result = $conn->query("SELECT username, email FROM users WHERE username = 'admin'");
    if ($result && $result->num_rows > 0) {
        $admin = $result->fetch_assoc();
        echo "<div class='success'>✅ Default admin user found</div>";
        echo "<div class='info'>👤 Username: " . htmlspecialchars($admin['username']) . "</div>";
        echo "<div class='info'>📧 Email: " . htmlspecialchars($admin['email']) . "</div>";
        echo "<div class='info'>🔑 Password: <code>admin123</code></div>";
    } else {
        echo "<div class='error'>⚠️ Default admin user not found</div>";
    }
    
    $conn->close();
    
    echo "<div class='success'>";
    echo "<h3>🎉 Setup Complete!</h3>";
    echo "<p>Your Business Management System database is now ready.</p>";
    echo "<p><strong>Next Steps:</strong></p>";
    echo "<ol>";
    echo "<li><a href='login.php' class='btn'>🚀 Go to Login Page</a></li>";
    echo "<li>Use username: <code>admin</code> and password: <code>admin123</code></li>";
    echo "<li>Change the default password after first login</li>";
    echo "</ol>";
    echo "</div>";
    
} catch (Exception $e) {
    echo "<div class='error'>❌ Setup Error: " . $e->getMessage() . "</div>";
    echo "<div class='info'>";
    echo "<h3>🔧 Troubleshooting:</h3>";
    echo "<ul>";
    echo "<li>Make sure XAMPP/WAMP/MAMP is running</li>";
    echo "<li>Check that MySQL service is active</li>";
    echo "<li>Verify database credentials in config/database.php</li>";
    echo "<li>Ensure the database.sql file exists in the same directory</li>";
    echo "</ul>";
    echo "<p><a href='setup.php' class='btn'>🔄 Retry Setup</a></p>";
    echo "</div>";
}
?>
