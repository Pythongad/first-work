# Business Management System

A comprehensive, secure, and professional Business Management System built with PHP, MySQL, HTML, and CSS. This system provides complete functionality for managing customers, products, orders, and users with advanced security features.

## 🚀 Features

### Core Functionality
- **User Authentication**: Secure login/logout with session management
- **User Registration**: Multi-role user system (Admin, Manager, Employee)
- **Customer Management**: Add, edit, delete, and search customers
- **Product Management**: Inventory tracking with low-stock alerts
- **Order Management**: Complete order lifecycle with status tracking
- **Dashboard**: Real-time statistics and activity monitoring

### Security Features
- **CSRF Protection**: Cross-site request forgery prevention
- **SQL Injection Prevention**: Prepared statements throughout
- **Password Security**: Argon2ID hashing for passwords
- **Session Security**: Secure session configuration
- **Input Validation**: Comprehensive data validation
- **Activity Logging**: Complete audit trail
- **Rate Limiting**: Basic rate limiting implementation
- **File Upload Security**: Secure file handling

### User Interface
- **Responsive Design**: Works on all devices
- **Modern UI**: Professional gradient-based design
- **Interactive Elements**: Dynamic forms and real-time updates
- **Accessibility**: Semantic HTML and ARIA compliance

## 📋 System Requirements

- PHP 7.4+ (8.0+ recommended)
- MySQL 5.7+ / MariaDB 10.2+
- Apache/Nginx web server
- XAMPP/WAMP/MAMP (for local development)

## 🛠️ Installation

### 1. Database Setup

1. Create a MySQL database named `business`
2. Import the provided SQL file:

```sql
mysql -u root -p business < database.sql
```

Or use phpMyAdmin to import `database.sql`

### 2. Configuration

1. Copy the files to your web server directory (e.g., `htdocs/future/`)
2. Update database configuration in `config/database.php` if needed:

```php
private $host = 'localhost';
private $username = 'root';
private $password = '';
private $database = 'business';
```

### 3. Permissions

Ensure the following directories are writable by the web server:
- `uploads/` (if you implement file uploads)

### 4. Access the System

1. Open your web browser
2. Navigate to `http://localhost/future/`
3. You'll be redirected to the login page

## 👤 Default Login

- **Username**: `admin`
- **Password**: `admin123`
- **Role**: Administrator

⚠️ **Important**: Change the default admin password immediately after first login!

## 📁 File Structure

```
future/
├── config/
│   └── database.php          # Database configuration and security classes
├── includes/
│   └── functions.php         # Utility functions and security helpers
├── assets/
│   └── css/
│       └── style.css         # Professional styling
├── customers.php              # Customer management
├── products.php              # Product management
├── orders.php                # Order management
├── dashboard.php             # Main dashboard
├── login.php                 # Login page
├── register.php              # User registration
├── logout.php                # Logout handler
├── index.php                 # Entry point
├── database.sql              # Database schema and sample data
└── README.md                # This file
```

## 🎯 User Roles

### Administrator
- Full system access
- User management
- All CRUD operations
- System configuration

### Manager
- Customer, product, and order management
- View reports
- Limited user access

### Employee
- Basic order management
- Customer service functions
- Limited data access

## 🔧 Security Implementation

### Password Security
- Uses Argon2ID hashing algorithm
- Minimum 6-character password requirement
- Password strength validation

### Session Management
- Secure session configuration
- Session regeneration on login
- Remember me functionality with secure tokens

### CSRF Protection
- Token-based CSRF protection on all forms
- Automatic token generation and validation

### Input Validation
- Server-side validation for all inputs
- Email and phone number validation
- SQL injection prevention with prepared statements

### Activity Logging
- Complete audit trail of all user actions
- IP address and user agent logging
- Change tracking with old/new values

## 📊 Database Schema

### Tables
- `users` - User accounts and authentication
- `customers` - Customer information
- `products` - Product inventory
- `orders` - Order management
- `order_items` - Order line items
- `user_sessions` - Session management
- `activity_log` - Audit trail

## 🚀 Getting Started

1. **Setup Database**: Import `database.sql` into your MySQL server
2. **Configure**: Update database credentials if needed
3. **Login**: Use default admin credentials
4. **Explore**: Navigate through the dashboard and modules
5. **Customize**: Modify styling and functionality as needed

## 🎨 Customization

### Styling
- Main stylesheet: `assets/css/style.css`
- CSS variables for easy theming
- Responsive grid system

### Database
- Modify `database.sql` for custom fields
- Update PHP files accordingly
- Maintain foreign key relationships

### Features
- Add new modules following existing patterns
- Implement additional security measures
- Extend user roles and permissions

## 🔍 Troubleshooting

### Common Issues

**Database Connection Error**
- Check MySQL server is running
- Verify database credentials
- Ensure database exists

**Login Issues**
- Verify user exists in database
- Check password hashing
- Clear browser cookies

**Permission Errors**
- Check file permissions
- Verify web server user access
- Ensure proper ownership

### Debug Mode
To enable error reporting for development:

```php
ini_set('display_errors', 1);
error_reporting(E_ALL);
```

## 📝 Development Notes

### Code Standards
- PSR-4 autoloading compatible
- Consistent naming conventions
- Comprehensive error handling
- Security-first approach

### Performance
- Optimized database queries
- Efficient pagination
- Minimal external dependencies
- Fast loading times

### Scalability
- Modular architecture
- Easy to extend
- Database-driven configuration
- Caching-ready structure

## 🛡️ Security Recommendations

1. **Change Default Passwords**: Immediately update admin credentials
2. **HTTPS**: Use SSL certificates in production
3. **Regular Updates**: Keep PHP and MySQL updated
4. **Backup**: Regular database backups
5. **Monitoring**: Monitor activity logs
6. **Firewall**: Configure web application firewall

## 📞 Support

For issues and questions:
1. Check the troubleshooting section
2. Review error logs
3. Verify database configuration
4. Test with sample data

## 📄 License

This project is provided as-is for educational and commercial use. Please review and modify according to your specific requirements.

---

**Built with ❤️ using PHP, MySQL, HTML, and CSS**
**Version 1.0 - Professional Business Management System**
