-- Migration for the LIVE InfinityFree database (if0_42850000_clinic_db, MariaDB 11.8).
-- Keeps every existing row. Take a full Export backup in phpMyAdmin before running it.
--
-- The live DB already has an old `sales` table (from the old samples/assignments feature:
-- assignment_id, quantity, reason) that clashes with the new invoices table of the same name.
-- It is RENAMED to legacy_sales (data kept, nothing deleted). `assignments` is left untouched.

RENAME TABLE `sales` TO `legacy_sales`;

-- Sales system migration: run once on an existing clinic_db
-- mysql -u root -p clinic_db < migration_sales.sql

ALTER TABLE medicines
  ADD COLUMN price DECIMAL(12,2) NOT NULL DEFAULT 0,
  ADD COLUMN expiry_date DATE NULL,
  ADD COLUMN batch_no VARCHAR(50) NULL,
  ADD COLUMN discount_pct DECIMAL(5,2) NOT NULL DEFAULT 0;  -- default discount given on this item

-- Customer warehouses (the warehouses we sell to). Every one has a running debt balance.
CREATE TABLE IF NOT EXISTS customers (
  id INT AUTO_INCREMENT PRIMARY KEY,
  group_id INT NOT NULL,
  name VARCHAR(200) NOT NULL,
  phone VARCHAR(30) NULL,
  balance DECIMAL(14,2) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_customer_name (group_id, name),
  FOREIGN KEY (group_id) REFERENCES `groups`(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sales (
  id INT AUTO_INCREMENT PRIMARY KEY,
  group_id INT NOT NULL,
  customer_id INT NOT NULL,
  seller_id INT NOT NULL,          -- who the sale is counted for
  created_by INT NOT NULL,         -- who actually entered it (admin may enter for a seller)
  subtotal DECIMAL(14,2) NOT NULL,
  discount_total DECIMAL(14,2) NOT NULL,
  total DECIMAL(14,2) NOT NULL,
  prev_balance DECIMAL(14,2) NOT NULL,   -- customer balance before this invoice
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_sales_group_date (group_id, created_at),
  FOREIGN KEY (group_id) REFERENCES `groups`(id) ON DELETE CASCADE,
  FOREIGN KEY (customer_id) REFERENCES customers(id),
  FOREIGN KEY (seller_id) REFERENCES users(id),
  FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Items are snapshotted (name/price/expiry/batch) so old invoices never change.
CREATE TABLE IF NOT EXISTS sale_items (
  id INT AUTO_INCREMENT PRIMARY KEY,
  sale_id INT NOT NULL,
  medicine_id INT NULL,
  name VARCHAR(200) NOT NULL,
  expiry_date DATE NULL,
  batch_no VARCHAR(50) NULL,
  qty INT NOT NULL,
  price DECIMAL(12,2) NOT NULL,
  discount_pct DECIMAL(5,2) NOT NULL DEFAULT 0,
  discount_amount DECIMAL(14,2) NOT NULL,
  line_total DECIMAL(14,2) NOT NULL,
  FOREIGN KEY (sale_id) REFERENCES sales(id) ON DELETE CASCADE,
  FOREIGN KEY (medicine_id) REFERENCES medicines(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Profile fields for users. Additive only: safe to run on the live database.
-- mysql -u USER -p DB_NAME < migration_profile.sql
ALTER TABLE users
  ADD COLUMN full_name VARCHAR(150) NULL AFTER username,
  ADD COLUMN phone VARCHAR(30) NULL AFTER full_name;

-- Invoice cancellation + customer payments. Additive only: safe on the live database.
ALTER TABLE sales
  ADD COLUMN status ENUM('active','cancelled') NOT NULL DEFAULT 'active',
  ADD COLUMN cancelled_at DATETIME NULL,
  ADD COLUMN cancelled_by INT NULL,
  ADD COLUMN cancel_reason VARCHAR(255) NULL;

CREATE TABLE IF NOT EXISTS customer_payments (
  id INT AUTO_INCREMENT PRIMARY KEY,
  group_id INT NOT NULL,
  customer_id INT NOT NULL,
  amount DECIMAL(14,2) NOT NULL,
  note VARCHAR(255) NULL,
  created_by INT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_pay_customer (customer_id, created_at),
  FOREIGN KEY (group_id) REFERENCES `groups`(id) ON DELETE CASCADE,
  FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
  FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
