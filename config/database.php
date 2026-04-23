<?php
/**
 * Database Configuration for Business Management System
 * Secure MySQL connection with error handling
 */

class Database {
    private $host = 'localhost';
    private $username = 'root';
    private $password = '';
    private $database = 'business';
    private $conn;
    
    public function __construct() {
        $this->connect();
    }
    
    private function connect() {
        try {
            // First try to connect to MySQL server
            $this->conn = new mysqli($this->host, $this->username, $this->password);
            
            if ($this->conn->connect_error) {
                throw new Exception("MySQL connection failed: " . $this->conn->connect_error);
            }
            
            // Check if database exists
            $result = $this->conn->query("SHOW DATABASES LIKE '$this->database'");
            if ($result->num_rows === 0) {
                // Database doesn't exist, provide helpful error
                $this->showSetupError();
                exit();
            }
            
            // Select the database
            if (!$this->conn->select_db($this->database)) {
                throw new Exception("Failed to select database: " . $this->conn->error);
            }
            
            // Set charset to prevent SQL injection
            $this->conn->set_charset("utf8mb4");
            
        } catch (Exception $e) {
            $this->showConnectionError($e->getMessage());
            exit();
        }
    }
    
    private function showSetupError() {
        echo "<!DOCTYPE html>
<html lang='en'>
<head>
    <meta charset='UTF-8'>
    <meta name='viewport' content='width=device-width, initial-scale=1.0'>
    <title>Database Setup Required</title>
    <style>
        body { font-family: Arial, sans-serif; max-width: 600px; margin: 100px auto; padding: 20px; text-align: center; }
        .error-box { background: #fef2f2; border: 1px solid #fecaca; border-radius: 12px; padding: 30px; }
        .error-icon { font-size: 48px; color: #dc2626; margin-bottom: 20px; }
        h1 { color: #dc2626; margin-bottom: 20px; }
        .btn { background: #667eea; color: white; padding: 12px 24px; border: none; border-radius: 8px; cursor: pointer; text-decoration: none; display: inline-block; margin: 10px 5px; font-size: 16px; }
        .btn:hover { background: #5a67d8; }
        .steps { text-align: left; background: #f9fafb; padding: 20px; border-radius: 8px; margin: 20px 0; }
        .steps li { margin: 10px 0; }
        code { background: #f3f4f6; padding: 2px 6px; border-radius: 4px; }
    </style>
</head>
<body>
    <div class='error-box'>
        <div class='error-icon'>🗄️</div>
        <h1>Database Setup Required</h1>
        <p>The 'business' database doesn't exist yet. Let's set it up automatically!</p>
        
        <div class='steps'>
            <h3>🚀 Quick Setup Steps:</h3>
            <ol>
                <li>Make sure XAMPP/WAMP/MAMP is running</li>
                <li>Ensure Apache and MySQL services are active</li>
                <li>Click the button below to auto-setup</li>
            </ol>
        </div>
        
        <a href='setup.php' class='btn'>🔧 Auto-Setup Database</a>
        <a href='javascript:history.back()' class='btn' style='background: #6b7280;'>⬅️ Go Back</a>
        
        <p style='margin-top: 30px; font-size: 14px; color: #6b7280;'>
            This will create the database and all required tables with sample data.
        </p>
    </div>
</body>
</html>";
    }
    
    private function showConnectionError($errorMessage) {
        echo "<!DOCTYPE html>
<html lang='en'>
<head>
    <meta charset='UTF-8'>
    <meta name='viewport' content='width=device-width, initial-scale=1.0'>
    <title>Database Connection Error</title>
    <style>
        body { font-family: Arial, sans-serif; max-width: 600px; margin: 100px auto; padding: 20px; text-align: center; }
        .error-box { background: #fef2f2; border: 1px solid #fecaca; border-radius: 12px; padding: 30px; }
        .error-icon { font-size: 48px; color: #dc2626; margin-bottom: 20px; }
        h1 { color: #dc2626; margin-bottom: 20px; }
        .btn { background: #667eea; color: white; padding: 12px 24px; border: none; border-radius: 8px; cursor: pointer; text-decoration: none; display: inline-block; margin: 10px 5px; font-size: 16px; }
        .btn:hover { background: #5a67d8; }
        .troubleshoot { text-align: left; background: #f9fafb; padding: 20px; border-radius: 8px; margin: 20px 0; }
        .troubleshoot li { margin: 10px 0; }
        .error-details { background: #fff; border: 1px solid #e5e7eb; padding: 15px; border-radius: 8px; margin: 20px 0; font-family: monospace; font-size: 14px; }
    </style>
</head>
<body>
    <div class='error-box'>
        <div class='error-icon'>⚠️</div>
        <h1>Database Connection Error</h1>
        <p>Unable to connect to the database. Let's fix this!</p>
        
        <div class='troubleshoot'>
            <h3>🔧 Troubleshooting Steps:</h3>
            <ul>
                <li>Check if XAMPP/WAMP/MAMP is running</li>
                <li>Verify MySQL service is active</li>
                <li>Confirm database credentials are correct</li>
                <li>Try running the setup script first</li>
            </ul>
        </div>
        
        <div class='error-details'>
            <strong>Error Details:</strong><br>
            " . htmlspecialchars($errorMessage) . "
        </div>
        
        <a href='setup.php' class='btn'>🔧 Run Database Setup</a>
        <a href='javascript:location.reload()' class='btn' style='background: #059669;'>🔄 Retry Connection</a>
        <a href='javascript:history.back()' class='btn' style='background: #6b7280;'>⬅️ Go Back</a>
    </div>
</body>
</html>";
    }
    
    public function getConnection() {
        return $this->conn;
    }
    
    public function query($sql) {
        return $this->conn->query($sql);
    }
    
    public function prepare($sql) {
        return $this->conn->prepare($sql);
    }
    
    public function escape($string) {
        return $this->conn->real_escape_string($string);
    }
    
    public function getLastInsertId() {
        return $this->conn->insert_id;
    }
    
    public function close() {
        if ($this->conn) {
            $this->conn->close();
        }
    }
    
    public function __destruct() {
        $this->close();
    }
}

// Security functions
class Security {
    public static function sanitizeInput($data) {
        $data = trim($data);
        $data = stripslashes($data);
        $data = htmlspecialchars($data, ENT_QUOTES, 'UTF-8');
        return $data;
    }
    
    public static function generateCSRFToken() {
        if (!isset($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }
    
    public static function verifyCSRFToken($token) {
        return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
    }
    
    public static function hashPassword($password) {
        return password_hash($password, PASSWORD_ARGON2ID);
    }
    
    public static function verifyPassword($password, $hash) {
        return password_verify($password, $hash);
    }
    
    public static function validateEmail($email) {
        return filter_var($email, FILTER_VALIDATE_EMAIL);
    }
    
    public static function generateSecureToken($length = 32) {
        return bin2hex(random_bytes($length));
    }
}

// Initialize session with secure settings
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_httponly', 1);
    ini_set('session.cookie_secure', 0); // Set to 1 if using HTTPS
    ini_set('session.use_only_cookies', 1);
    ini_set('session.cookie_samesite', 'Strict');
    session_start();
}
?>
