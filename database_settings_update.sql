-- Settings table for system configuration
CREATE TABLE IF NOT EXISTS `settings` (
    `id` int(11) NOT NULL AUTO_INCREMENT,
    `setting_key` varchar(255) NOT NULL,
    `setting_value` text DEFAULT NULL,
    `updated_by` int(11) DEFAULT NULL,
    `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
    `updated_at` timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `unique_setting` (`setting_key`),
    KEY `fk_settings_updated_by` (`updated_by`),
    CONSTRAINT `fk_settings_updated_by` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Insert default settings
INSERT IGNORE INTO `settings` (`setting_key`, `setting_value`, `updated_by`) VALUES
('company_name', 'Your Business Name', NULL),
('company_email', 'contact@yourbusiness.com', NULL),
('company_phone', '+1-555-0123', NULL),
('company_address', '123 Business Street, City, State 12345', NULL),
('company_website', 'https://yourbusiness.com', NULL),
('tax_rate', '0.00', NULL),
('currency', 'USD', NULL),
('timezone', 'UTC', NULL),
('smtp_host', '', NULL),
('smtp_port', '587', NULL),
('smtp_username', '', NULL),
('smtp_password', '', NULL),
('smtp_encryption', 'tls', NULL),
('email_from_name', 'Your Business Name', NULL);
