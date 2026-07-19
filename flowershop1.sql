-- ============================================================
-- Bloom Shop Database Schema
-- Database: flower_shop1 (matches config.php)
-- ============================================================

CREATE DATABASE IF NOT EXISTS flowershop1 CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE flowershop1;

-- Users table
CREATE TABLE IF NOT EXISTS users (
    id INT PRIMARY KEY AUTO_INCREMENT,
    username VARCHAR(50) UNIQUE NOT NULL,
    email VARCHAR(100) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    full_name VARCHAR(100) NOT NULL,
    phone VARCHAR(20),
    address TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Admin table
CREATE TABLE IF NOT EXISTS admins (
    id INT PRIMARY KEY AUTO_INCREMENT,
    username VARCHAR(50) UNIQUE NOT NULL,
    email VARCHAR(100) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    full_name VARCHAR(100) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- ================================================================
-- Run this in phpMyAdmin → flowershop1 → SQL tab
-- This resets your admin password to:  admin123
-- ================================================================

UPDATE `admins`
SET `password` = '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi'
WHERE `email` = 'admin@bloomshop.com' OR `username` = 'admin';

-- After running this, log in with:
--   Email/Username : admin  (or admin@bloomshop.com)
--   Password       : admin123

-- Verify it updated:
SELECT id, username, email, LEFT(password,20) AS pw_preview FROM `admins`;
-- Categories table
CREATE TABLE IF NOT EXISTS categories (
    id INT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(100) NOT NULL,
    description TEXT,
    image VARCHAR(255),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Products table
CREATE TABLE IF NOT EXISTS products (
    id INT PRIMARY KEY AUTO_INCREMENT,
    category_id INT,
    name VARCHAR(200) NOT NULL,
    description TEXT,
    price DECIMAL(10,2) NOT NULL,
    stock INT DEFAULT 0,
    image VARCHAR(255),
    featured TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL
);

-- Cart table
CREATE TABLE IF NOT EXISTS cart (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    product_id INT NOT NULL,
    quantity INT NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
    UNIQUE KEY unique_cart_item (user_id, product_id)
);

-- Orders table
CREATE TABLE IF NOT EXISTS orders (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT,
    total_amount DECIMAL(10,2) NOT NULL,
    status ENUM('pending','processing','shipped','delivered','cancelled') DEFAULT 'pending',
    shipping_address TEXT,
    payment_method ENUM('gcash','cod') DEFAULT 'cod',
    payment_status ENUM('pending','paid','failed') DEFAULT 'pending',
    gcash_ref VARCHAR(100),
    notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
);

-- Order items table
CREATE TABLE IF NOT EXISTS order_items (
    id INT PRIMARY KEY AUTO_INCREMENT,
    order_id INT,
    product_id INT,
    quantity INT NOT NULL,
    price DECIMAL(10,2) NOT NULL,
    FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE SET NULL
);

-- Contact messages table
CREATE TABLE IF NOT EXISTS contact_messages (
    id INT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(100) NOT NULL,
    subject VARCHAR(100) NOT NULL,
    message TEXT NOT NULL,
    is_read TINYINT(1) DEFAULT 0,
    replied_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- ============================================================
-- DEFAULT DATA
-- ============================================================

-- Insert default admin (password: admin123)
INSERT INTO admins (username, email, password, full_name) VALUES
('admin', 'admin@bloomshop.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Admin User')
ON DUPLICATE KEY UPDATE username = username;

-- Insert sample categories
INSERT INTO categories (name, description, image) VALUES
('Roses',     'Beautiful roses for every occasion',   'roses.jpg'),
('Tulips',    'Elegant tulips in various colors',     'tulips.jpg'),
('Orchids',   'Exotic orchids for special moments',   'orchids.jpg'),
('Bouquets',  'Pre-arranged beautiful bouquets',      'bouquets.jpg'),
('Gift Sets', 'Complete gift sets with flowers',      'giftsets.jpg')
ON DUPLICATE KEY UPDATE name = name;

-- Insert sample products
INSERT INTO products (category_id, name, description, price, stock, image, featured) VALUES
(1, 'Red Rose Bouquet',       'Classic dozen red roses, hand-tied with premium ribbon',            299.00, 50, 'red-roses.jpg',    1),
(1, 'Pink Rose Arrangement',  'Delicate pink roses elegantly arranged in a glass vase',            349.00, 30, 'pink-roses.jpg',   0),
(2, 'Mixed Tulips',           'Vibrant rainbow tulip arrangement, a springtime favorite',          249.00, 40, 'mixed-tulips.jpg', 1),
(3, 'White Orchid',           'Elegant white phalaenopsis orchid in a ceramic pot',                499.00, 20, 'white-orchid.jpg', 1),
(4, 'Spring Bouquet',         'Seasonal medley of fresh spring blooms, ready to gift',             399.00, 35, 'spring-bouquet.jpg',0),
(5, 'Romance Gift Set',       'Premium red roses paired with artisan chocolates and a card',       599.00, 25, 'romance-gift.jpg', 1),
(4, 'Sunflower Sunshine',     'Cheerful sunflowers that brighten any room instantly',              229.00, 45, 'sunflowers.jpg',   0),
(3, 'Purple Orchid Cascade',  'Cascading purple orchids in a modern white ceramic pot',            549.00, 15, 'purple-orchid.jpg',0)
ON DUPLICATE KEY UPDATE name = name;

-- ============================================================
-- Bloom Shop: Add product_type column to products table
-- Run this once in your MySQL database (phpMyAdmin / terminal)
-- ============================================================

-- 1. Add the column (defaults to 'Individual' for existing products)
ALTER TABLE products
    ADD COLUMN product_type VARCHAR(50) NOT NULL DEFAULT 'Individual'
    AFTER category_id;

-- 2. Optional: Add an index for faster filtering
ALTER TABLE products
    ADD INDEX idx_product_type (product_type);

-- ============================================================
-- 3. Update your existing products to assign types.
--    Example: mark bouquets that have "bouquet" in the name
-- ============================================================

UPDATE products SET product_type = 'Bouquet'
WHERE LOWER(name) LIKE '%bouquet%'
   OR LOWER(name) LIKE '%bunch%'
   OR LOWER(name) LIKE '%wrap%';

UPDATE products SET product_type = 'Gift Set'
WHERE LOWER(name) LIKE '%gift%'
   OR LOWER(name) LIKE '%set%'
   OR LOWER(name) LIKE '%box%'
   OR LOWER(name) LIKE '%hamper%';

UPDATE products SET product_type = 'Arrangement'
WHERE LOWER(name) LIKE '%arrangement%'
   OR LOWER(name) LIKE '%vase%'
   OR LOWER(name) LIKE '%centerpiece%';

UPDATE products SET product_type = 'Basket'
WHERE LOWER(name) LIKE '%basket%';

-- Everything else stays as 'Individual' (single stems, loose flowers)

-- ============================================================
-- 4. Valid product_type values used in products.php:
--      'Bouquet'      - Hand-tied bundles
--      'Gift Set'     - Curated boxes with flowers & extras
--      'Arrangement'  - Artful vase/foam arrangements
--      'Basket'       - Flower-filled baskets
--      'Individual'   - Single stems & loose flowers
-- ============================================================

-- ═══════════════════════════════════════════════════
-- Bloom Shop — Database Setup
-- Run this once in your MySQL/phpMyAdmin SQL tab
-- ═══════════════════════════════════════════════════

-- Users table
CREATE TABLE IF NOT EXISTS `users` (
    `id`         INT AUTO_INCREMENT PRIMARY KEY,
    `full_name`  VARCHAR(100) NOT NULL,
    `email`      VARCHAR(150) NOT NULL UNIQUE,
    `phone`      VARCHAR(25)  NOT NULL DEFAULT '',
    `password`   VARCHAR(255) NOT NULL,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- If users table already exists, add phone column (run only if upgrading):
-- ALTER TABLE `users` ADD COLUMN `phone` VARCHAR(25) NOT NULL DEFAULT '' AFTER `email`;

-- Admins table
CREATE TABLE IF NOT EXISTS `admins` (
    `id`        INT AUTO_INCREMENT PRIMARY KEY,
    `username`  VARCHAR(80)  NOT NULL UNIQUE,
    `full_name` VARCHAR(100) NOT NULL,
    `email`     VARCHAR(150) NOT NULL UNIQUE,
    `password`  VARCHAR(255) NOT NULL,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ═══════════════════════════════════════════════════
-- Create a default admin account
-- Password: Admin@1234  (change this immediately!)
-- ═══════════════════════════════════════════════════
INSERT INTO `admins` (`username`, `full_name`, `email`, `password`)
VALUES (
    'admin',
    'Shop Administrator',
    'admin@bloomshop.com',
    '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi'  -- Admin@1234
)
ON DUPLICATE KEY UPDATE `id` = `id`;

-- ============================================================
-- BLOOM SHOP LOYALTY CARD SYSTEM — Database Schema
-- Run this in your flowershop1 database
-- ============================================================

-- Loyalty tiers configuration
CREATE TABLE IF NOT EXISTS loyalty_tiers (
    id          INT PRIMARY KEY AUTO_INCREMENT,
    name        VARCHAR(50)  NOT NULL,
    slug        VARCHAR(30)  NOT NULL UNIQUE,
    min_points  INT          NOT NULL DEFAULT 0,
    discount_pct DECIMAL(5,2) NOT NULL DEFAULT 0,
    color       VARCHAR(20)  NOT NULL DEFAULT '#8a609b',
    icon        VARCHAR(10)  NOT NULL DEFAULT '🌱',
    perks       TEXT,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Default tiers
INSERT IGNORE INTO loyalty_tiers (name, slug, min_points, discount_pct, color, icon, perks) VALUES
('Seedling',  'seedling',  0,    0,   '#7a9e7e', '🌱', 'Welcome gift on first order, Birthday discount 5%'),
('Blossom',   'blossom',   500,  5,   '#c8527a', '🌸', '5% discount on all orders, Early access to new arrivals, Birthday discount 10%'),
('Bloom',     'bloom',     1500, 10,  '#8a609b', '🌺', '10% discount on all orders, Free shipping on every order, Priority customer support, Birthday discount 15%'),
('Flourish',  'flourish',  3500, 15,  '#d4af37', '🌟', '15% discount on all orders, Free shipping always, Exclusive seasonal arrangements, Dedicated support line, Birthday discount 20%');

-- Customer loyalty cards
CREATE TABLE IF NOT EXISTS loyalty_cards (
    id              INT PRIMARY KEY AUTO_INCREMENT,
    user_id         INT          NOT NULL UNIQUE,
    card_number     VARCHAR(20)  NOT NULL UNIQUE,
    tier_id         INT          NOT NULL DEFAULT 1,
    points_balance  INT          NOT NULL DEFAULT 0,
    points_lifetime INT          NOT NULL DEFAULT 0,
    is_active       TINYINT(1)   NOT NULL DEFAULT 1,
    issued_at       TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP    DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id)  REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (tier_id)  REFERENCES loyalty_tiers(id)
);

-- Points transaction log
CREATE TABLE IF NOT EXISTS loyalty_transactions (
    id              INT PRIMARY KEY AUTO_INCREMENT,
    card_id         INT          NOT NULL,
    user_id         INT          NOT NULL,
    order_id        INT          NULL,
    type            ENUM('earn','redeem','adjust','bonus','expire') NOT NULL,
    points          INT          NOT NULL,
    balance_after   INT          NOT NULL,
    description     VARCHAR(255) NOT NULL,
    created_by      VARCHAR(50)  NOT NULL DEFAULT 'system',
    created_at      TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (card_id)  REFERENCES loyalty_cards(id) ON DELETE CASCADE,
    FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE SET NULL
);

-- Points redemption on orders (track discount applied)
ALTER TABLE orders ADD COLUMN IF NOT EXISTS points_redeemed  INT          NOT NULL DEFAULT 0;
ALTER TABLE orders ADD COLUMN IF NOT EXISTS points_earned    INT          NOT NULL DEFAULT 0;
ALTER TABLE orders ADD COLUMN IF NOT EXISTS loyalty_discount DECIMAL(10,2) NOT NULL DEFAULT 0;

-- ============================================================
-- Helper: auto-assign card number on insert
-- ============================================================
DELIMITER $$
DROP TRIGGER IF EXISTS trg_loyalty_card_number$$
CREATE TRIGGER trg_loyalty_card_number
BEFORE INSERT ON loyalty_cards
FOR EACH ROW
BEGIN
    IF NEW.card_number = '' OR NEW.card_number IS NULL THEN
        SET NEW.card_number = CONCAT('BLM-', LPAD(NEW.user_id, 6, '0'), '-', LPAD(FLOOR(RAND()*9999), 4, '0'));
    END IF;
END$$
DELIMITER ;

-- =====================================================
-- loyalty_schema_additions.sql
-- Run once against your flowershop1 database
-- =====================================================

-- 1. Vouchers table
CREATE TABLE IF NOT EXISTS loyalty_vouchers (
    id                  INT AUTO_INCREMENT PRIMARY KEY,
    code                VARCHAR(32)  NOT NULL UNIQUE,
    label               VARCHAR(120) DEFAULT '',
    discount_type       ENUM('flat','percent') NOT NULL DEFAULT 'flat',
    discount_value      DECIMAL(10,2) NOT NULL DEFAULT 0,
    min_points_required INT          NOT NULL DEFAULT 0,
    min_order_amount    DECIMAL(10,2) NOT NULL DEFAULT 0,
    max_uses            INT          NOT NULL DEFAULT 0,   -- 0 = unlimited
    used_count          INT          NOT NULL DEFAULT 0,
    is_active           TINYINT(1)   NOT NULL DEFAULT 1,
    expires_at          DATE         NULL,
    created_at          DATETIME     DEFAULT NOW()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 2. Add voucher columns to orders table (safe, skips if already exist)
ALTER TABLE orders
    ADD COLUMN IF NOT EXISTS points_earned    INT          NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS points_redeemed  INT          NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS loyalty_discount DECIMAL(10,2) NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS voucher_code     VARCHAR(32)  DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS voucher_discount DECIMAL(10,2) NOT NULL DEFAULT 0;

-- 3. Seed sample vouchers (optional — delete if you don't want them)
INSERT IGNORE INTO loyalty_vouchers (code, label, discount_type, discount_value, min_points_required, min_order_amount, max_uses, is_active) VALUES
('BLOOM50',   'Welcome discount — ₱50 off',       'flat',    50.00, 0,   300.00, 0, 1),
('PETAL100',  '₱100 off for Silver members',       'flat',   100.00, 500, 500.00, 0, 1),
('GOLD10PCT', '10% off for Gold members',          'percent', 10.00, 1500,  0.00, 0, 1),
('FLOURISH15','15% off — Flourish exclusive',      'percent', 15.00, 5000,  0.00, 0, 1);


-- ══════════════════════════════════════════════════════════════
-- BLOOM SHOP — Loyalty System Database Schema
-- Run this in your flowershop1 database
-- ══════════════════════════════════════════════════════════════

SET FOREIGN_KEY_CHECKS = 0;

-- ── 1. Loyalty Tiers ──────────────────────────────────────────
CREATE TABLE IF NOT EXISTS loyalty_tiers (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name         VARCHAR(50)  NOT NULL,
    slug         VARCHAR(50)  NOT NULL UNIQUE,
    min_points   INT UNSIGNED NOT NULL DEFAULT 0,
    discount_pct TINYINT      NOT NULL DEFAULT 0,  -- % off orders
    color        VARCHAR(20)  NOT NULL DEFAULT '#7648b8',
    icon         VARCHAR(10)  NOT NULL DEFAULT '🌸',
    perks        TEXT         NULL,                -- comma-separated list
    created_at   TIMESTAMP    DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Default tiers (run once)
INSERT IGNORE INTO loyalty_tiers (id, name, slug, min_points, discount_pct, color, icon, perks) VALUES
(1, 'Seedling',  'seedling',  0,    0,  '#7c5cbf', '🌱', 'Early access to sales,Birthday bonus points'),
(2, 'Bloom',     'bloom',     500,  3,  '#e67e22', '🌸', 'Early access to sales,Birthday bonus points,3% order discount'),
(3, 'Garden',    'garden',    2000, 5,  '#27ae60', '🌿', 'Early access to sales,Birthday bonus points,5% order discount,Free delivery on orders over ₱1000'),
(4, 'Blossom',   'blossom',   5000, 8,  '#e91e8c', '💐', 'All Garden perks,8% order discount,Free delivery on all orders,Priority support'),
(5, 'Diamond',   'diamond',   15000,12, '#00bcd4', '💎', 'All Blossom perks,12% order discount,Free delivery,VIP support,Monthly mystery gift');

-- ── 2. Loyalty Cards ──────────────────────────────────────────
CREATE TABLE IF NOT EXISTS loyalty_cards (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id          INT UNSIGNED NOT NULL UNIQUE,
    card_number      VARCHAR(30)  NOT NULL UNIQUE,
    tier_id          INT UNSIGNED NOT NULL DEFAULT 1,
    points_balance   INT          NOT NULL DEFAULT 0,
    points_lifetime  INT          NOT NULL DEFAULT 0,
    is_active        TINYINT(1)   NOT NULL DEFAULT 1,
    created_at       TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    updated_at       TIMESTAMP    DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_lc_user FOREIGN KEY (user_id)  REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_lc_tier FOREIGN KEY (tier_id) REFERENCES loyalty_tiers(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ── 3. Loyalty Transactions ───────────────────────────────────
CREATE TABLE IF NOT EXISTS loyalty_transactions (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    card_id       INT UNSIGNED NOT NULL,
    user_id       INT UNSIGNED NOT NULL,
    order_id      INT UNSIGNED NULL,
    type          ENUM('earn','redeem','adjust','bonus','expire','voucher') NOT NULL,
    points        INT          NOT NULL,           -- negative for deductions
    balance_after INT          NOT NULL,
    description   VARCHAR(255) NOT NULL DEFAULT '',
    created_by    VARCHAR(60)  NOT NULL DEFAULT 'system',
    created_at    TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_lt_user (user_id),
    INDEX idx_lt_card (card_id),
    CONSTRAINT fk_lt_card FOREIGN KEY (card_id) REFERENCES loyalty_cards(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ── 4. Add points columns to orders ──────────────────────────
-- Run only if columns don't exist yet
ALTER TABLE orders
    ADD COLUMN IF NOT EXISTS points_earned   INT     NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS points_redeemed INT     NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS loyalty_discount DECIMAL(10,2) NOT NULL DEFAULT 0;

-- ── 5. Loyalty Vouchers ───────────────────────────────────────
CREATE TABLE IF NOT EXISTS loyalty_vouchers (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code        VARCHAR(30)           NOT NULL UNIQUE,
    title       VARCHAR(100)          NOT NULL DEFAULT '',
    description VARCHAR(255)          NULL,
    type        ENUM('fixed','percent','free_ship') NOT NULL DEFAULT 'fixed',
    value       DECIMAL(10,2)         NOT NULL DEFAULT 0,  -- ₱ amount or %
    points_cost INT UNSIGNED          NOT NULL DEFAULT 0,  -- pts required to redeem (0 = free)
    min_order   DECIMAL(10,2)         NOT NULL DEFAULT 0,
    max_uses    INT UNSIGNED          NULL,                -- NULL = unlimited
    used_count  INT UNSIGNED          NOT NULL DEFAULT 0,
    is_active   TINYINT(1)            NOT NULL DEFAULT 1,
    expires_at  DATE                  NULL,
    created_at  TIMESTAMP             DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_lv_code (code),
    INDEX idx_lv_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Sample vouchers
INSERT IGNORE INTO loyalty_vouchers (code, title, description, type, value, points_cost, min_order, max_uses, is_active) VALUES
('WELCOME10',  'Welcome Discount',       '10% off your next order — no points needed!',             'percent',   10,  0,    0,     100,  1),
('BLOOM50',    'Bloom Reward',           '₱50 off — spend 500 points to unlock',                   'fixed',     50,  500,  300,   NULL, 1),
('FREESHIP',   'Free Shipping Pass',     'Free delivery on your order',                             'free_ship', 99,  200,  0,     50,   1),
('GARDEN100',  'Garden Member Reward',   '₱100 off orders over ₱800 for 2000+ pts members',        'fixed',     100, 2000, 800,   NULL, 1),
('VIP25',      'VIP 25% Off',            '25% off for Diamond members — costs 5000 pts',            'percent',   25,  5000, 500,   NULL, 1);

SET FOREIGN_KEY_CHECKS = 1;

("CREATE TABLE IF NOT EXISTS vouchers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(32) NOT NULL UNIQUE,
    title VARCHAR(120) NOT NULL,
    description TEXT,
    points_required INT NOT NULL DEFAULT 100,
    discount_type ENUM('percent','fixed') NOT NULL DEFAULT 'percent',
    discount_value DECIMAL(10,2) NOT NULL DEFAULT 10.00,
    min_order_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
    max_uses INT DEFAULT NULL,
    uses_count INT NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    expires_at DATE DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");