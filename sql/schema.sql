-- Digital Product Passport (DPP) Platform
-- MySQL / MariaDB Relational Schema (InnoDB, utf8mb4)

CREATE DATABASE IF NOT EXISTS dpp_platform
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE dpp_platform;

-- 1. Users table
CREATE TABLE IF NOT EXISTS users (
    user_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    username VARCHAR(60) NOT NULL,
    email VARCHAR(190) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role VARCHAR(32) NOT NULL DEFAULT 'CONSUMER',
    organization VARCHAR(150) NULL,
    api_token VARCHAR(128) NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_users_username (username),
    UNIQUE KEY uq_users_email (email),
    UNIQUE KEY uq_users_api_token (api_token),
    INDEX idx_users_role (role)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. User Roles (supports multiple authorized roles per user per SRS FR-1.2)
CREATE TABLE IF NOT EXISTS user_roles (
    user_id INT UNSIGNED NOT NULL,
    role VARCHAR(32) NOT NULL,
    assigned_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, role),
    CONSTRAINT fk_user_roles_user
        FOREIGN KEY (user_id) REFERENCES users (user_id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Manufacturing Batches (SRS FR-2.2)
CREATE TABLE IF NOT EXISTS batches (
    batch_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    manufacturer_id INT UNSIGNED NOT NULL,
    batch_code VARCHAR(80) NOT NULL,
    facility VARCHAR(150) NULL,
    production_date DATE NULL,
    notes TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_batches_code_mfg (manufacturer_id, batch_code),
    CONSTRAINT fk_batches_manufacturer
        FOREIGN KEY (manufacturer_id) REFERENCES users (user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Products table (SRS FR-2, Architecture §2.6)
CREATE TABLE IF NOT EXISTS products (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    product_id VARCHAR(64) NOT NULL,
    manufacturer_id INT UNSIGNED NOT NULL,
    current_owner_id INT UNSIGNED NULL,
    batch_id INT UNSIGNED NULL,
    name VARCHAR(180) NOT NULL,
    category VARCHAR(100) NOT NULL,
    brand VARCHAR(140) NOT NULL,
    manufacture_date DATE NOT NULL,
    origin VARCHAR(150) NOT NULL,
    status VARCHAR(40) NOT NULL DEFAULT 'MANUFACTURED',
    condition_status VARCHAR(60) NOT NULL DEFAULT 'NEW',
    sustainability_notes TEXT NULL,
    internal_notes TEXT NULL,
    qr_payload VARCHAR(512) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_products_product_id (product_id),
    INDEX idx_products_manufacturer (manufacturer_id),
    INDEX idx_products_owner (current_owner_id),
    INDEX idx_products_status (status),
    CONSTRAINT fk_products_manufacturer
        FOREIGN KEY (manufacturer_id) REFERENCES users (user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_products_owner
        FOREIGN KEY (current_owner_id) REFERENCES users (user_id)
        ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_products_batch
        FOREIGN KEY (batch_id) REFERENCES batches (batch_id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Materials table (SRS FR-2.3, Architecture §2.6)
CREATE TABLE IF NOT EXISTS materials (
    material_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    product_id VARCHAR(64) NOT NULL,
    material_type VARCHAR(120) NOT NULL,
    percentage DECIMAL(5,2) NOT NULL,
    source VARCHAR(180) NOT NULL,
    is_recycled TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_materials_product (product_id),
    CONSTRAINT fk_materials_product
        FOREIGN KEY (product_id) REFERENCES products (product_id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Product Documents / Certificates & Images (SRS §3.5)
CREATE TABLE IF NOT EXISTS product_documents (
    document_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    product_id VARCHAR(64) NOT NULL,
    uploaded_by INT UNSIGNED NOT NULL,
    doc_type VARCHAR(40) NOT NULL DEFAULT 'CERTIFICATE',
    original_name VARCHAR(255) NOT NULL,
    stored_path VARCHAR(255) NOT NULL,
    mime_type VARCHAR(100) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_docs_product (product_id),
    CONSTRAINT fk_docs_product
        FOREIGN KEY (product_id) REFERENCES products (product_id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_docs_user
        FOREIGN KEY (uploaded_by) REFERENCES users (user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Lifecycle Events (Append-oriented, tamper-evident hash chain - SRS FR-5)
CREATE TABLE IF NOT EXISTS lifecycle_events (
    event_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    product_id VARCHAR(64) NOT NULL,
    actor_id INT UNSIGNED NOT NULL,
    event_type VARCHAR(40) NOT NULL,
    event_data TEXT NOT NULL,
    event_timestamp DATETIME NOT NULL,
    previous_hash CHAR(64) NOT NULL,
    event_hash CHAR(64) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_events_product_time (product_id, event_timestamp, event_id),
    CONSTRAINT fk_events_product
        FOREIGN KEY (product_id) REFERENCES products (product_id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_events_actor
        FOREIGN KEY (actor_id) REFERENCES users (user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. Ownership Transfers (SRS FR-6, Architecture §2.6)
CREATE TABLE IF NOT EXISTS ownership_transfers (
    transfer_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    product_id VARCHAR(64) NOT NULL,
    from_owner_id INT UNSIGNED NULL,
    to_owner_id INT UNSIGNED NOT NULL,
    initiated_by INT UNSIGNED NOT NULL,
    transfer_date DATETIME NOT NULL,
    notes VARCHAR(255) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_transfers_product (product_id, transfer_date),
    CONSTRAINT fk_transfers_product
        FOREIGN KEY (product_id) REFERENCES products (product_id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_transfers_from_owner
        FOREIGN KEY (from_owner_id) REFERENCES users (user_id)
        ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_transfers_to_owner
        FOREIGN KEY (to_owner_id) REFERENCES users (user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_transfers_initiator
        FOREIGN KEY (initiated_by) REFERENCES users (user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. Repairs and Service Records (SRS FR-7, Architecture §2.6)
CREATE TABLE IF NOT EXISTS repairs (
    repair_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    product_id VARCHAR(64) NOT NULL,
    repairer_id INT UNSIGNED NOT NULL,
    repair_date DATE NOT NULL,
    description TEXT NOT NULL,
    parts_replaced VARCHAR(255) NULL,
    condition_after VARCHAR(80) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_repairs_product (product_id, repair_date),
    CONSTRAINT fk_repairs_product
        FOREIGN KEY (product_id) REFERENCES products (product_id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_repairs_repairer
        FOREIGN KEY (repairer_id) REFERENCES users (user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 10. Recycling / End-of-Life Records (SRS FR-8, Architecture §2.6)
CREATE TABLE IF NOT EXISTS recycling_records (
    recycling_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    product_id VARCHAR(64) NOT NULL,
    recycler_id INT UNSIGNED NOT NULL,
    recycling_date DATE NOT NULL,
    method VARCHAR(150) NOT NULL,
    recovery_percentage DECIMAL(5,2) NULL,
    notes TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_recycling_product (product_id),
    CONSTRAINT fk_recycling_product
        FOREIGN KEY (product_id) REFERENCES products (product_id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_recycling_recycler
        FOREIGN KEY (recycler_id) REFERENCES users (user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 11. QR Scan Logs for Authenticity & Anomaly Detection (SRS FR-9.4)
CREATE TABLE IF NOT EXISTS qr_scans (
    scan_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    product_id VARCHAR(64) NOT NULL,
    viewer_id INT UNSIGNED NULL,
    ip_address VARCHAR(45) NULL,
    user_agent VARCHAR(255) NULL,
    scan_source VARCHAR(30) NOT NULL DEFAULT 'WEB',
    scanned_at DATETIME NOT NULL,
    INDEX idx_scans_product_time (product_id, scanned_at),
    CONSTRAINT fk_scans_product
        FOREIGN KEY (product_id) REFERENCES products (product_id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
