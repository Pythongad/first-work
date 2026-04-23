-- Add profile_image column to customers table
ALTER TABLE `customers` 
ADD COLUMN `profile_image` VARCHAR(255) DEFAULT NULL AFTER `notes`;

-- Update existing customers to have default profile images (optional)
-- This would be handled by the application logic
