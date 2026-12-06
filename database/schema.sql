-- UrbanPace. MySQL 8.0+, InnoDB, UTF-8 (utf8mb4).
-- Execute against an empty database or an existing UrbanPace database.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS demo_catalog_migrations (
    version VARCHAR(40) NOT NULL PRIMARY KEY,
    applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(190) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    phone VARCHAR(32) NOT NULL DEFAULT '',
    role ENUM('buyer','order_manager','content_manager','admin') NOT NULL DEFAULT 'buyer',
    active BOOLEAN NOT NULL DEFAULT TRUE,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX ix_users_role (role, active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS categories (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    slug VARCHAR(100) NOT NULL UNIQUE,
    audience ENUM('men','women','kids') NOT NULL,
    active BOOLEAN NOT NULL DEFAULT TRUE,
    INDEX ix_category_audience (audience, active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS products (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    category_id INT UNSIGNED NOT NULL,
    model_code VARCHAR(20) UNIQUE,
    name VARCHAR(160) NOT NULL,
    slug VARCHAR(160) NOT NULL UNIQUE,
    brand VARCHAR(100) NOT NULL,
    description TEXT NOT NULL,
    materials VARCHAR(500) NOT NULL,
    style CHAR(2) NOT NULL DEFAULT '10' CHECK (style IN ('10','20','30')),
    season CHAR(2) NOT NULL DEFAULT '04' CHECK (season IN ('01','02','03','04')),
    price DECIMAL(12,2) NOT NULL CHECK (price > 0),
    old_price DECIMAL(12,2),
    active BOOLEAN NOT NULL DEFAULT TRUE,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (category_id) REFERENCES categories(id),
    INDEX ix_products_catalog (category_id, active, price),
    INDEX ix_products_brand (brand, active),
    CHECK (old_price IS NULL OR old_price >= price)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS product_images (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    product_id INT UNSIGNED NOT NULL,
    path VARCHAR(500) NOT NULL,
    alt VARCHAR(250) NOT NULL DEFAULT '',
    sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
    INDEX ix_images_sort (product_id, sort_order, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS product_variants (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    product_id INT UNSIGNED NOT NULL,
    sku VARCHAR(60) NOT NULL UNIQUE,
    color VARCHAR(80) NOT NULL,
    color_code VARCHAR(3) NOT NULL DEFAULT 'BLK',
    color_hex CHAR(7) NOT NULL DEFAULT '#202020',
    size DECIMAL(4,1) NOT NULL CHECK (size > 0),
    stock_qty INT NOT NULL DEFAULT 0 CHECK (stock_qty >= 0),
    reserved_qty INT NOT NULL DEFAULT 0 CHECK (reserved_qty >= 0),
    active BOOLEAN NOT NULL DEFAULT TRUE,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (product_id) REFERENCES products(id),
    UNIQUE KEY uq_variant_attributes (product_id, color_code, size),
    INDEX ix_variant_size (size, active, product_id),
    CONSTRAINT ck_variant_reserve CHECK (reserved_qty <= stock_qty)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS favorites (
    user_id INT UNSIGNED NOT NULL,
    product_id INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, product_id),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS cart_items (
    user_id INT UNSIGNED NOT NULL,
    variant_id INT UNSIGNED NOT NULL,
    quantity SMALLINT NOT NULL CHECK (quantity > 0),
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, variant_id),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (variant_id) REFERENCES product_variants(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS promo_codes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(40) NOT NULL UNIQUE,
    discount_type ENUM('percent','fixed') NOT NULL,
    discount_value DECIMAL(12,2) NOT NULL CHECK (discount_value > 0),
    min_subtotal DECIMAL(12,2) NOT NULL DEFAULT 0 CHECK (min_subtotal >= 0),
    active BOOLEAN NOT NULL DEFAULT TRUE,
    starts_at DATETIME,
    ends_at DATETIME,
    CHECK (discount_type = 'fixed' OR discount_value <= 100),
    CHECK (starts_at IS NULL OR ends_at IS NULL OR starts_at <= ends_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS number_sequences (
    kind VARCHAR(12) NOT NULL,
    year SMALLINT UNSIGNED NOT NULL,
    current_number INT UNSIGNED NOT NULL,
    PRIMARY KEY (kind, year)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS orders (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    number VARCHAR(24) NOT NULL UNIQUE,
    user_id INT UNSIGNED NOT NULL,
    status CHAR(3) NOT NULL DEFAULT 'S10' CHECK (status IN ('S10','S20','S30','S40','S50','S60','S61','S70','S80','S90','S95')),
    contact_name VARCHAR(100) NOT NULL,
    contact_email VARCHAR(190) NOT NULL,
    contact_phone VARCHAR(32) NOT NULL,
    delivery_method ENUM('delivery','pickup') NOT NULL,
    delivery_address VARCHAR(500),
    pickup_point VARCHAR(250),
    payment_method ENUM('online','on_receipt') NOT NULL,
    payment_status ENUM('unpaid','awaiting','failed','paid','refunded','partially_refunded') NOT NULL DEFAULT 'unpaid',
    promo_id INT UNSIGNED,
    subtotal DECIMAL(12,2) NOT NULL CHECK (subtotal >= 0),
    discount DECIMAL(12,2) NOT NULL DEFAULT 0 CHECK (discount >= 0),
    delivery_fee DECIMAL(12,2) NOT NULL DEFAULT 0 CHECK (delivery_fee >= 0),
    total DECIMAL(12,2) NOT NULL CHECK (total >= 0),
    paid_total DECIMAL(12,2) NOT NULL DEFAULT 0 CHECK (paid_total >= 0),
    refunded_total DECIMAL(12,2) NOT NULL DEFAULT 0 CHECK (refunded_total >= 0),
    manager_note VARCHAR(1000),
    fulfillment_partner VARCHAR(160),
    tracking_number VARCHAR(80),
    checkout_key VARCHAR(128) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id),
    FOREIGN KEY (promo_id) REFERENCES promo_codes(id),
    UNIQUE KEY uq_order_checkout (user_id, checkout_key),
    INDEX ix_order_status_date (status, created_at),
    INDEX ix_order_user_date (user_id, created_at),
    CHECK (refunded_total <= paid_total),
    CHECK (discount <= subtotal),
    CHECK (total = subtotal - discount + delivery_fee),
    CHECK (paid_total <= total)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS order_items (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    order_id INT UNSIGNED NOT NULL,
    variant_id INT UNSIGNED NOT NULL,
    product_id INT UNSIGNED NOT NULL,
    product_name VARCHAR(160) NOT NULL,
    sku VARCHAR(60) NOT NULL,
    color VARCHAR(80) NOT NULL,
    size DECIMAL(4,1) NOT NULL,
    unit_price DECIMAL(12,2) NOT NULL CHECK (unit_price >= 0),
    quantity SMALLINT NOT NULL CHECK (quantity > 0),
    FOREIGN KEY (order_id) REFERENCES orders(id),
    FOREIGN KEY (variant_id) REFERENCES product_variants(id),
    FOREIGN KEY (product_id) REFERENCES products(id),
    UNIQUE KEY uq_order_variant (order_id, variant_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS order_status_history (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    order_id INT UNSIGNED NOT NULL,
    status CHAR(3) NOT NULL CHECK (status IN ('S10','S20','S30','S40','S50','S60','S61','S70','S80','S90','S95')),
    actor_id INT UNSIGNED,
    note VARCHAR(1000) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (order_id) REFERENCES orders(id),
    FOREIGN KEY (actor_id) REFERENCES users(id),
    INDEX ix_history_order (order_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS payments (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    number VARCHAR(24) UNIQUE,
    order_id INT UNSIGNED NOT NULL,
    type ENUM('payment','refund') NOT NULL,
    method ENUM('online','on_receipt') NOT NULL,
    status ENUM('success','failed') NOT NULL,
    amount DECIMAL(12,2) NOT NULL CHECK (amount >= 0),
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (order_id) REFERENCES orders(id),
    INDEX ix_payments_order (order_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS order_requests (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    number VARCHAR(24) UNIQUE,
    order_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    type ENUM('cancel','return') NOT NULL,
    reason VARCHAR(1000) NOT NULL,
    status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    pending_kind VARCHAR(8) GENERATED ALWAYS AS (IF(status = 'pending',type,NULL)) STORED,
    resolution VARCHAR(1000),
    handled_by INT UNSIGNED,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (order_id) REFERENCES orders(id),
    FOREIGN KEY (user_id) REFERENCES users(id),
    FOREIGN KEY (handled_by) REFERENCES users(id),
    UNIQUE KEY uq_order_pending_kind (order_id, pending_kind),
    INDEX ix_requests_status (status, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS reviews (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    product_id INT UNSIGNED NOT NULL,
    order_id INT UNSIGNED NOT NULL,
    rating TINYINT UNSIGNED NOT NULL CHECK (rating BETWEEN 1 AND 5),
    body VARCHAR(2000) NOT NULL,
    status ENUM('pending','published','rejected') NOT NULL DEFAULT 'pending',
    moderation_note VARCHAR(1000),
    moderated_by INT UNSIGNED,
    moderated_at DATETIME,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id),
    FOREIGN KEY (product_id) REFERENCES products(id),
    FOREIGN KEY (order_id) REFERENCES orders(id),
    FOREIGN KEY (moderated_by) REFERENCES users(id),
    UNIQUE KEY uq_review_customer_product (user_id, product_id),
    INDEX ix_reviews_product (product_id, status, created_at),
    INDEX ix_reviews_moderation (status, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS notifications (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    number VARCHAR(24) UNIQUE,
    order_id INT UNSIGNED NOT NULL,
    email VARCHAR(190) NOT NULL,
    subject VARCHAR(250) NOT NULL,
    body TEXT NOT NULL,
    kind VARCHAR(32),
    status ENUM('pending','sent','failed') NOT NULL DEFAULT 'pending',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    sent_at DATETIME,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (order_id) REFERENCES orders(id),
    INDEX ix_notifications_queue (status, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
