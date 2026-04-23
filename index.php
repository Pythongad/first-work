<?php
/**
 * Main entry point for Business Management System
 * Redirects to login page or dashboard based on authentication status
 */

require_once 'config/database.php';

// Check if user is already logged in
if (isset($_SESSION['user_id'])) {
    header('Location: dashboard.php');
    exit();
} else {
    header('Location: login.php');
    exit();
}
?>
