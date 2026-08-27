-- ============================================================================
-- HostFlow - CyberPanel Hosting Billing & Automation Platform
-- Complete MySQL 8 installation schema.
--
-- Conventions:
--   * InnoDB + utf8mb4_unicode_ci everywhere
--   * All timestamps are UTC (the app sets time_zone = '+00:00')
--   * Money is DECIMAL(12,2) - never FLOAT
--   * created_at / updated_at on every mutable table
--   * Foreign keys use RESTRICT for financial records (nothing silently
--     disappears from an audit trail) and CASCADE for owned child rows
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ---------------------------------------------------------------------------
-- Identity, roles and permissions
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `roles` (
  `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`        VARCHAR(80)  NOT NULL,
  `slug`        VARCHAR(80)  NOT NULL,
  `description` VARCHAR(255) NULL,
  `is_system`   TINYINT(1)   NOT NULL DEFAULT 0,
  `created_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_roles_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `permissions` (
  `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`        VARCHAR(80)  NOT NULL COMMENT 'e.g. orders.manage',
  `group_name`  VARCHAR(60)  NOT NULL,
  `description` VARCHAR(255) NULL,
  `created_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_permissions_name` (`name`),
  KEY `idx_permissions_group` (`group_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `role_permissions` (
  `role_id`       INT UNSIGNED NOT NULL,
  `permission_id` INT UNSIGNED NOT NULL,
  PRIMARY KEY (`role_id`, `permission_id`),
  KEY `idx_rp_permission` (`permission_id`),
  CONSTRAINT `fk_rp_role`       FOREIGN KEY (`role_id`)       REFERENCES `roles` (`id`)       ON DELETE CASCADE,
  CONSTRAINT `fk_rp_permission` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `users` (
  `id`                INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `role_id`           INT UNSIGNED NULL COMMENT 'NULL for customers',
  `type`              ENUM('admin','staff','customer') NOT NULL DEFAULT 'customer',
  `first_name`        VARCHAR(60)  NOT NULL,
  `last_name`         VARCHAR(60)  NOT NULL,
  `email`             VARCHAR(190) NOT NULL,
  `phone`             VARCHAR(30)  NULL,
  `company`           VARCHAR(150) NULL,
  `password`          VARCHAR(255) NOT NULL COMMENT 'password_hash() output only',
  `status`            ENUM('active','pending','inactive','suspended','closed') NOT NULL DEFAULT 'pending',
  `email_verified_at` DATETIME     NULL,
  `last_login_at`     DATETIME     NULL,
  `last_login_ip`     VARCHAR(45)  NULL,
  `failed_logins`     SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  `locked_until`      DATETIME     NULL,
  `created_at`        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_email` (`email`),
  KEY `idx_users_type_status` (`type`, `status`),
  KEY `idx_users_role` (`role_id`),
  KEY `idx_users_created` (`created_at`),
  CONSTRAINT `fk_users_role` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `customer_profiles` (
  `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`     INT UNSIGNED NOT NULL,
  `address1`    VARCHAR(190) NULL,
  `address2`    VARCHAR(190) NULL,
  `city`        VARCHAR(90)  NULL,
  `state`       VARCHAR(90)  NULL,
  `country`     CHAR(2)      NULL COMMENT 'ISO 3166-1 alpha-2',
  `postcode`    VARCHAR(20)  NULL,
  `tax_id`      VARCHAR(60)  NULL,
  `currency`    CHAR(3)      NOT NULL DEFAULT 'INR',
  `admin_notes` TEXT         NULL COMMENT 'Never shown to the customer',
  `created_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_profile_user` (`user_id`),
  KEY `idx_profile_country` (`country`),
  CONSTRAINT `fk_profile_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `password_resets` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`    INT UNSIGNED NOT NULL,
  `token_hash` CHAR(64)     NOT NULL COMMENT 'sha256 of the emailed token',
  `expires_at` DATETIME     NOT NULL,
  `used_at`    DATETIME     NULL,
  `ip_address` VARCHAR(45)  NULL,
  `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_reset_token` (`token_hash`),
  KEY `idx_reset_user` (`user_id`),
  KEY `idx_reset_expiry` (`expires_at`),
  CONSTRAINT `fk_reset_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `email_verifications` (
  `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`     INT UNSIGNED NOT NULL,
  `token_hash`  CHAR(64)     NOT NULL,
  `expires_at`  DATETIME     NOT NULL,
  `verified_at` DATETIME     NULL,
  `created_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_verify_token` (`token_hash`),
  KEY `idx_verify_user` (`user_id`),
  CONSTRAINT `fk_verify_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `sessions` (
  `id`            VARCHAR(128) NOT NULL,
  `user_id`       INT UNSIGNED NULL,
  `ip_address`    VARCHAR(45)  NULL,
  `user_agent`    VARCHAR(255) NULL,
  `payload`       TEXT         NULL,
  `last_activity` INT UNSIGNED NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_sessions_user` (`user_id`),
  KEY `idx_sessions_activity` (`last_activity`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `login_attempts` (
  `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `email`      VARCHAR(190) NULL,
  `ip_address` VARCHAR(45)  NOT NULL,
  `successful` TINYINT(1)   NOT NULL DEFAULT 0,
  `user_agent` VARCHAR(255) NULL,
  `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_attempts_email_time` (`email`, `created_at`),
  KEY `idx_attempts_ip_time` (`ip_address`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `rate_limits` (
  `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `rate_key`   CHAR(64)        NOT NULL,
  `hits`       INT UNSIGNED    NOT NULL DEFAULT 0,
  `expires_at` DATETIME        NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_rate_key` (`rate_key`),
  KEY `idx_rate_expiry` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Catalogue: categories, products, pricing
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `product_categories` (
  `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`        VARCHAR(120) NOT NULL,
  `slug`        VARCHAR(140) NOT NULL,
  `description` TEXT         NULL,
  `status`      ENUM('active','hidden') NOT NULL DEFAULT 'active',
  `sort_order`  SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  `created_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_category_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `servers` (
  `id`               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`             VARCHAR(120) NOT NULL,
  `hostname`         VARCHAR(190) NOT NULL,
  `ip_address`       VARCHAR(45)  NOT NULL,
  `panel_type`       VARCHAR(40)  NOT NULL DEFAULT 'cyberpanel',
  `api_endpoint`     VARCHAR(255) NULL COMMENT 'Base URL, e.g. https://srv1.example.com:8090',
  `port`             SMALLINT UNSIGNED NOT NULL DEFAULT 8090,
  `ssl_enabled`      TINYINT(1)   NOT NULL DEFAULT 1,
  `verify_ssl`       TINYINT(1)   NOT NULL DEFAULT 0 COMMENT 'CyberPanel often uses a self-signed cert',
  `api_username`     VARCHAR(120) NULL,
  `status`           ENUM('active','inactive','maintenance') NOT NULL DEFAULT 'active',
  `max_accounts`     INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '0 = unlimited',
  `current_accounts` INT UNSIGNED NOT NULL DEFAULT 0,
  `nameserver1`      VARCHAR(190) NULL,
  `nameserver2`      VARCHAR(190) NULL,
  `nameserver3`      VARCHAR(190) NULL,
  `nameserver4`      VARCHAR(190) NULL,
  `panel_url`        VARCHAR(255) NULL COMMENT 'Customer facing control panel URL',
  `notes`            TEXT         NULL,
  `last_status`      ENUM('unknown','online','offline') NOT NULL DEFAULT 'unknown',
  `last_status_at`   DATETIME     NULL,
  `last_status_message` VARCHAR(255) NULL,
  `created_at`       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_servers_name` (`name`),
  KEY `idx_servers_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Secrets live apart from the server record and are always stored encrypted.
CREATE TABLE IF NOT EXISTS `server_credentials` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `server_id`  INT UNSIGNED NOT NULL,
  `type`       ENUM('api_password','api_token','ssh_key') NOT NULL,
  `value`      TEXT         NOT NULL COMMENT 'Encrypted with the app key (enc:v1:...)',
  `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_server_credential` (`server_id`, `type`),
  CONSTRAINT `fk_credential_server` FOREIGN KEY (`server_id`) REFERENCES `servers` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `products` (
  `id`                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `category_id`        INT UNSIGNED NULL,
  `server_id`          INT UNSIGNED NULL COMMENT 'NULL = auto-select least loaded active server',
  `name`               VARCHAR(150) NOT NULL,
  `slug`               VARCHAR(170) NOT NULL,
  `short_description`  VARCHAR(255) NULL,
  `description`        TEXT         NULL,
  `status`             ENUM('active','hidden','retired') NOT NULL DEFAULT 'active',
  `cyberpanel_package` VARCHAR(120) NULL COMMENT 'Package name as configured in CyberPanel',
  `php_selection`      VARCHAR(20)  NOT NULL DEFAULT 'PHP 8.2',
  `disk_limit`         VARCHAR(40)  NULL COMMENT 'Display value, e.g. 10 GB',
  `bandwidth_limit`    VARCHAR(40)  NULL,
  `email_accounts`     VARCHAR(40)  NULL,
  `databases_limit`    VARCHAR(40)  NULL,
  `ftp_accounts`       VARCHAR(40)  NULL,
  `domains_limit`      VARCHAR(40)  NULL,
  `subdomains_limit`   VARCHAR(40)  NULL,
  `ssl_included`       TINYINT(1)   NOT NULL DEFAULT 1,
  `auto_provision`     TINYINT(1)   NOT NULL DEFAULT 1,
  `requires_domain`    TINYINT(1)   NOT NULL DEFAULT 1,
  `setup_fee`          DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `trial_days`         SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  `taxable`            TINYINT(1)   NOT NULL DEFAULT 1,
  `stock_limit`        INT NOT NULL DEFAULT -1 COMMENT '-1 = unlimited',
  `sold_count`         INT UNSIGNED NOT NULL DEFAULT 0,
  `is_featured`        TINYINT(1)   NOT NULL DEFAULT 0,
  `sort_order`         SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  `welcome_email_key`  VARCHAR(80)  NULL COMMENT 'Overrides the default service_activated template',
  `created_at`         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_products_slug` (`slug`),
  KEY `idx_products_status` (`status`),
  KEY `idx_products_category` (`category_id`),
  KEY `idx_products_server` (`server_id`),
  CONSTRAINT `fk_products_category` FOREIGN KEY (`category_id`) REFERENCES `product_categories` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_products_server`   FOREIGN KEY (`server_id`)   REFERENCES `servers` (`id`)            ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `product_pricing` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `product_id` INT UNSIGNED NOT NULL,
  `cycle`      ENUM('monthly','quarterly','semiannually','annually','biennially','onetime') NOT NULL,
  `price`      DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `setup_fee`  DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `enabled`    TINYINT(1)   NOT NULL DEFAULT 1,
  `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_pricing_product_cycle` (`product_id`, `cycle`),
  KEY `idx_pricing_enabled` (`enabled`),
  CONSTRAINT `fk_pricing_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Discounts and tax
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `coupons` (
  `id`                INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code`              VARCHAR(60)  NOT NULL,
  `description`       VARCHAR(255) NULL,
  `discount_type`     ENUM('percentage','fixed') NOT NULL DEFAULT 'percentage',
  `discount_value`    DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `max_discount`      DECIMAL(12,2) NULL COMMENT 'Cap for percentage coupons',
  `min_order_amount`  DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `starts_at`         DATETIME     NULL,
  `expires_at`        DATETIME     NULL,
  `usage_limit`       INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '0 = unlimited',
  `used_count`        INT UNSIGNED NOT NULL DEFAULT 0,
  `per_user_limit`    INT UNSIGNED NOT NULL DEFAULT 1 COMMENT '0 = unlimited',
  `applies_to`        ENUM('all','selected') NOT NULL DEFAULT 'all',
  `applies_to_cycles` VARCHAR(190) NULL COMMENT 'CSV of billing cycles, empty = all',
  `recurring`         TINYINT(1)   NOT NULL DEFAULT 0 COMMENT 'Also discount renewals',
  `first_order_only`  TINYINT(1)   NOT NULL DEFAULT 0,
  `status`            ENUM('active','inactive') NOT NULL DEFAULT 'active',
  `created_at`        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_coupon_code` (`code`),
  KEY `idx_coupon_status_dates` (`status`, `starts_at`, `expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `coupon_products` (
  `coupon_id`  INT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED NOT NULL,
  PRIMARY KEY (`coupon_id`, `product_id`),
  KEY `idx_cp_product` (`product_id`),
  CONSTRAINT `fk_cp_coupon`  FOREIGN KEY (`coupon_id`)  REFERENCES `coupons` (`id`)  ON DELETE CASCADE,
  CONSTRAINT `fk_cp_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `tax_rules` (
  `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`        VARCHAR(80)  NOT NULL,
  `rate`        DECIMAL(6,3) NOT NULL DEFAULT 0.000 COMMENT 'Percentage, e.g. 18.000',
  `country`     CHAR(2)      NULL COMMENT 'NULL = any country',
  `state`       VARCHAR(90)  NULL COMMENT 'NULL = any state',
  `priority`    SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  `inclusive`   TINYINT(1)   NOT NULL DEFAULT 0 COMMENT '1 = price already includes tax',
  `compound`    TINYINT(1)   NOT NULL DEFAULT 0,
  `status`      ENUM('active','inactive') NOT NULL DEFAULT 'active',
  `created_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_tax_lookup` (`status`, `country`, `state`, `priority`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Orders
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `orders` (
  `id`                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_number`       VARCHAR(40)  NOT NULL,
  `user_id`            INT UNSIGNED NOT NULL,
  `status`             ENUM('pending','awaiting_payment','paid','processing','active','cancelled','fraud_review','failed','refunded')
                       NOT NULL DEFAULT 'pending',
  `provisioning_status` ENUM('not_required','pending','queued','processing','completed','failed')
                       NOT NULL DEFAULT 'pending',
  `currency`           CHAR(3)      NOT NULL DEFAULT 'INR',
  `subtotal`           DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `setup_fees`         DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `discount`           DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `tax`                DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `total`              DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `coupon_id`          INT UNSIGNED NULL,
  `coupon_code`        VARCHAR(60)  NULL,
  `payment_method`     VARCHAR(40)  NULL,
  `ip_address`         VARCHAR(45)  NULL,
  `user_agent`         VARCHAR(255) NULL,
  `notes`              TEXT         NULL,
  `admin_notes`        TEXT         NULL,
  `fraud_reason`       VARCHAR(255) NULL,
  `paid_at`            DATETIME     NULL,
  `cancelled_at`       DATETIME     NULL,
  `created_at`         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_order_number` (`order_number`),
  KEY `idx_orders_user_status` (`user_id`, `status`),
  KEY `idx_orders_status_created` (`status`, `created_at`),
  KEY `idx_orders_provisioning` (`provisioning_status`),
  CONSTRAINT `fk_orders_user`   FOREIGN KEY (`user_id`)   REFERENCES `users` (`id`)   ON DELETE RESTRICT,
  CONSTRAINT `fk_orders_coupon` FOREIGN KEY (`coupon_id`) REFERENCES `coupons` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Services (a purchased hosting account)
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `services` (
  `id`                   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`              INT UNSIGNED NOT NULL,
  `order_id`             INT UNSIGNED NULL,
  `product_id`           INT UNSIGNED NULL,
  `server_id`            INT UNSIGNED NULL,
  `domain`               VARCHAR(190) NOT NULL,
  `username`             VARCHAR(64)  NULL COMMENT 'CyberPanel website owner account',
  `password`             TEXT         NULL COMMENT 'Encrypted initial panel password',
  `remote_website_id`    VARCHAR(64)  NULL COMMENT 'CyberPanel website identifier when returned',
  `cyberpanel_package`   VARCHAR(120) NULL COMMENT 'Package actually used at provisioning time',
  `status`               ENUM('pending','provisioning','active','suspended','terminated','cancelled','failed')
                         NOT NULL DEFAULT 'pending',
  `provisioning_status`  ENUM('not_required','pending','queued','processing','completed','failed')
                         NOT NULL DEFAULT 'pending',
  `billing_cycle`        ENUM('monthly','quarterly','semiannually','annually','biennially','onetime') NOT NULL DEFAULT 'monthly',
  `currency`             CHAR(3)      NOT NULL DEFAULT 'INR',
  `amount`               DECIMAL(12,2) NOT NULL DEFAULT 0.00 COMMENT 'Recurring amount per cycle',
  `setup_fee`            DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `registration_date`    DATE         NULL,
  `next_due_date`        DATE         NULL,
  `expiry_date`          DATE         NULL,
  `last_renewal_date`    DATE         NULL,
  `trial_ends_at`        DATE         NULL,
  `suspended_at`         DATETIME     NULL,
  `suspend_reason`       VARCHAR(255) NULL,
  `unsuspended_at`       DATETIME     NULL,
  `terminated_at`        DATETIME     NULL,
  `cancelled_at`         DATETIME     NULL,
  `cancellation_reason`  VARCHAR(255) NULL,
  `auto_renew`           TINYINT(1)   NOT NULL DEFAULT 1,
  `creation_response`    JSON         NULL COMMENT 'Sanitised provisioning metadata',
  `last_api_sync_at`     DATETIME     NULL,
  `last_error`           VARCHAR(500) NULL,
  `admin_notes`          TEXT         NULL,
  `created_at`           DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`           DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_services_user_status` (`user_id`, `status`),
  KEY `idx_services_domain` (`domain`),
  KEY `idx_services_due` (`status`, `next_due_date`),
  KEY `idx_services_server` (`server_id`),
  KEY `idx_services_product` (`product_id`),
  KEY `idx_services_provisioning` (`provisioning_status`),
  KEY `idx_services_order` (`order_id`),
  CONSTRAINT `fk_services_user`    FOREIGN KEY (`user_id`)    REFERENCES `users` (`id`)    ON DELETE RESTRICT,
  CONSTRAINT `fk_services_order`   FOREIGN KEY (`order_id`)   REFERENCES `orders` (`id`)   ON DELETE SET NULL,
  CONSTRAINT `fk_services_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_services_server`  FOREIGN KEY (`server_id`)  REFERENCES `servers` (`id`)  ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `order_items` (
  `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_id`      INT UNSIGNED NOT NULL,
  `product_id`    INT UNSIGNED NULL,
  `service_id`    INT UNSIGNED NULL,
  `description`   VARCHAR(255) NOT NULL,
  `domain`        VARCHAR(190) NULL,
  `billing_cycle` ENUM('monthly','quarterly','semiannually','annually','biennially','onetime') NOT NULL DEFAULT 'monthly',
  `quantity`      SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  `unit_price`    DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `setup_fee`     DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `discount`      DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `tax`           DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `total`         DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `created_at`    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_items_order` (`order_id`),
  KEY `idx_items_service` (`service_id`),
  KEY `idx_items_product` (`product_id`),
  CONSTRAINT `fk_items_order`   FOREIGN KEY (`order_id`)   REFERENCES `orders` (`id`)   ON DELETE CASCADE,
  CONSTRAINT `fk_items_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_items_service` FOREIGN KEY (`service_id`) REFERENCES `services` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `coupon_usages` (
  `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `coupon_id`       INT UNSIGNED NOT NULL,
  `user_id`         INT UNSIGNED NOT NULL,
  `order_id`        INT UNSIGNED NULL,
  `discount_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `created_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_coupon_order` (`coupon_id`, `order_id`),
  KEY `idx_usage_user` (`user_id`),
  CONSTRAINT `fk_usage_coupon` FOREIGN KEY (`coupon_id`) REFERENCES `coupons` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_usage_user`   FOREIGN KEY (`user_id`)   REFERENCES `users` (`id`)   ON DELETE CASCADE,
  CONSTRAINT `fk_usage_order`  FOREIGN KEY (`order_id`)  REFERENCES `orders` (`id`)  ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Invoicing and payments
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `invoices` (
  `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `invoice_number`  VARCHAR(40)  NOT NULL,
  `user_id`         INT UNSIGNED NOT NULL,
  `order_id`        INT UNSIGNED NULL,
  `status`          ENUM('draft','unpaid','partially_paid','paid','overdue','cancelled','refunded') NOT NULL DEFAULT 'unpaid',
  `currency`        CHAR(3)      NOT NULL DEFAULT 'INR',
  `subtotal`        DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `discount`        DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `tax`             DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `total`           DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `paid_amount`     DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `balance`         DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `issue_date`      DATE         NOT NULL,
  `due_date`        DATE         NOT NULL,
  `paid_at`         DATETIME     NULL,
  `payment_method`  VARCHAR(40)  NULL,
  `transaction_id`  VARCHAR(120) NULL,
  `is_renewal`      TINYINT(1)   NOT NULL DEFAULT 0,
  `reminders_sent`  TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `last_reminder_at` DATETIME    NULL,
  `overdue_notified` TINYINT(1)  NOT NULL DEFAULT 0,
  `notes`           TEXT         NULL,
  `admin_notes`     TEXT         NULL,
  `cancelled_at`    DATETIME     NULL,
  `refunded_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `created_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_invoice_number` (`invoice_number`),
  KEY `idx_invoices_user_status` (`user_id`, `status`),
  KEY `idx_invoices_status_due` (`status`, `due_date`),
  KEY `idx_invoices_order` (`order_id`),
  KEY `idx_invoices_created` (`created_at`),
  CONSTRAINT `fk_invoices_user`  FOREIGN KEY (`user_id`)  REFERENCES `users` (`id`)  ON DELETE RESTRICT,
  CONSTRAINT `fk_invoices_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `invoice_items` (
  `id`             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `invoice_id`     INT UNSIGNED NOT NULL,
  `service_id`     INT UNSIGNED NULL,
  `order_item_id`  INT UNSIGNED NULL,
  `type`           ENUM('hosting','setup','domain','addon','credit','adjustment','tax','late_fee') NOT NULL DEFAULT 'hosting',
  `description`    VARCHAR(255) NOT NULL,
  `quantity`       SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  `unit_amount`    DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `discount`       DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `tax_amount`     DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `total`          DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `period_start`   DATE         NULL,
  `period_end`     DATE         NULL,
  `created_at`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_inv_items_invoice` (`invoice_id`),
  KEY `idx_inv_items_service` (`service_id`),
  CONSTRAINT `fk_inv_items_invoice` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_inv_items_service` FOREIGN KEY (`service_id`) REFERENCES `services` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `payments` (
  `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `invoice_id`      INT UNSIGNED NOT NULL,
  `user_id`         INT UNSIGNED NOT NULL,
  `gateway`         VARCHAR(40)  NOT NULL,
  `transaction_id`  VARCHAR(190) NOT NULL COMMENT 'Gateway payment identifier',
  `amount`          DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `fee`             DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `currency`        CHAR(3)      NOT NULL DEFAULT 'INR',
  `status`          ENUM('pending','completed','failed','refunded','partially_refunded') NOT NULL DEFAULT 'pending',
  `refunded_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `paid_at`         DATETIME     NULL,
  `notes`           VARCHAR(500) NULL,
  `recorded_by`     INT UNSIGNED NULL COMMENT 'Staff user for manual payments',
  `created_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  -- The same gateway transaction can never be recorded twice: this is the
  -- database level guarantee behind webhook idempotency.
  UNIQUE KEY `uq_payment_gateway_txn` (`gateway`, `transaction_id`),
  KEY `idx_payments_invoice` (`invoice_id`),
  KEY `idx_payments_user` (`user_id`),
  KEY `idx_payments_status_date` (`status`, `paid_at`),
  CONSTRAINT `fk_payments_invoice` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_payments_user`    FOREIGN KEY (`user_id`)    REFERENCES `users` (`id`)    ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `payment_transactions` (
  `id`                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `payment_id`          INT UNSIGNED NULL,
  `invoice_id`          INT UNSIGNED NULL,
  `user_id`             INT UNSIGNED NULL,
  `gateway`             VARCHAR(40)  NOT NULL,
  `type`                ENUM('initiate','payment','refund','failed','verification') NOT NULL DEFAULT 'payment',
  `gateway_order_id`    VARCHAR(190) NULL,
  `gateway_payment_id`  VARCHAR(190) NULL,
  `idempotency_key`     VARCHAR(190) NOT NULL,
  `amount`              DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `currency`            CHAR(3)      NOT NULL DEFAULT 'INR',
  `status`              VARCHAR(40)  NOT NULL DEFAULT 'pending',
  `message`             VARCHAR(500) NULL,
  `response`            JSON         NULL COMMENT 'Sanitised gateway response',
  `created_at`          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_txn_idempotency` (`idempotency_key`),
  KEY `idx_txn_invoice` (`invoice_id`),
  KEY `idx_txn_gateway_order` (`gateway`, `gateway_order_id`),
  KEY `idx_txn_created` (`created_at`),
  CONSTRAINT `fk_txn_payment` FOREIGN KEY (`payment_id`) REFERENCES `payments` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_txn_invoice` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `refunds` (
  `id`                INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `payment_id`        INT UNSIGNED NOT NULL,
  `invoice_id`        INT UNSIGNED NOT NULL,
  `user_id`           INT UNSIGNED NOT NULL,
  `amount`            DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `currency`          CHAR(3)      NOT NULL DEFAULT 'INR',
  `gateway`           VARCHAR(40)  NOT NULL,
  `gateway_refund_id` VARCHAR(190) NULL,
  `status`            ENUM('pending','completed','failed') NOT NULL DEFAULT 'pending',
  `reason`            VARCHAR(255) NULL,
  `service_action`    ENUM('none','suspend','terminate') NOT NULL DEFAULT 'none',
  `created_by`        INT UNSIGNED NULL,
  `created_at`        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_refund_gateway_id` (`gateway`, `gateway_refund_id`),
  KEY `idx_refunds_payment` (`payment_id`),
  KEY `idx_refunds_invoice` (`invoice_id`),
  CONSTRAINT `fk_refunds_payment` FOREIGN KEY (`payment_id`) REFERENCES `payments` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_refunds_invoice` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Domains
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `domains` (
  `id`                INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`           INT UNSIGNED NOT NULL,
  `service_id`        INT UNSIGNED NULL,
  `domain`            VARCHAR(190) NOT NULL,
  `registrar`         VARCHAR(80)  NOT NULL DEFAULT 'manual',
  `registration_date` DATE         NULL,
  `expiry_date`       DATE         NULL,
  `status`            ENUM('pending','active','expired','transferred','cancelled') NOT NULL DEFAULT 'pending',
  `auto_renew`        TINYINT(1)   NOT NULL DEFAULT 0,
  `billing_cycle`     ENUM('annually','biennially') NOT NULL DEFAULT 'annually',
  `amount`            DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `nameserver1`       VARCHAR(190) NULL,
  `nameserver2`       VARCHAR(190) NULL,
  `nameserver3`       VARCHAR(190) NULL,
  `nameserver4`       VARCHAR(190) NULL,
  `notes`             TEXT         NULL,
  `created_at`        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_domain_name` (`domain`),
  KEY `idx_domains_user` (`user_id`),
  KEY `idx_domains_expiry` (`status`, `expiry_date`),
  CONSTRAINT `fk_domains_user`    FOREIGN KEY (`user_id`)    REFERENCES `users` (`id`)    ON DELETE CASCADE,
  CONSTRAINT `fk_domains_service` FOREIGN KEY (`service_id`) REFERENCES `services` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Support
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `ticket_departments` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`       VARCHAR(80)  NOT NULL,
  `email`      VARCHAR(190) NULL,
  `is_public`  TINYINT(1)   NOT NULL DEFAULT 1,
  `auto_assign_to` INT UNSIGNED NULL,
  `sort_order` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  `status`     ENUM('active','inactive') NOT NULL DEFAULT 'active',
  `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_department_name` (`name`),
  CONSTRAINT `fk_department_assignee` FOREIGN KEY (`auto_assign_to`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `tickets` (
  `id`             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `ticket_number`  VARCHAR(30)  NOT NULL,
  `user_id`        INT UNSIGNED NOT NULL,
  `department_id`  INT UNSIGNED NULL,
  `service_id`     INT UNSIGNED NULL,
  `subject`        VARCHAR(190) NOT NULL,
  `priority`       ENUM('low','medium','high','urgent') NOT NULL DEFAULT 'medium',
  `status`         ENUM('open','customer_reply','staff_reply','pending','closed') NOT NULL DEFAULT 'open',
  `assigned_to`    INT UNSIGNED NULL,
  `last_reply_at`  DATETIME     NULL,
  `last_reply_by`  ENUM('customer','staff','system') NULL,
  `closed_at`      DATETIME     NULL,
  `created_at`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ticket_number` (`ticket_number`),
  KEY `idx_tickets_user_status` (`user_id`, `status`),
  KEY `idx_tickets_status_updated` (`status`, `updated_at`),
  KEY `idx_tickets_assigned` (`assigned_to`),
  CONSTRAINT `fk_tickets_user`       FOREIGN KEY (`user_id`)       REFERENCES `users` (`id`)              ON DELETE CASCADE,
  CONSTRAINT `fk_tickets_department` FOREIGN KEY (`department_id`) REFERENCES `ticket_departments` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_tickets_service`    FOREIGN KEY (`service_id`)    REFERENCES `services` (`id`)           ON DELETE SET NULL,
  CONSTRAINT `fk_tickets_assignee`   FOREIGN KEY (`assigned_to`)   REFERENCES `users` (`id`)              ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ticket_messages` (
  `id`          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `ticket_id`   INT UNSIGNED NOT NULL,
  `user_id`     INT UNSIGNED NULL,
  `author_type` ENUM('customer','staff','system') NOT NULL DEFAULT 'customer',
  `author_name` VARCHAR(120) NULL,
  `message`     MEDIUMTEXT   NOT NULL,
  `is_internal` TINYINT(1)   NOT NULL DEFAULT 0 COMMENT 'Staff-only note',
  `ip_address`  VARCHAR(45)  NULL,
  `created_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_messages_ticket` (`ticket_id`, `created_at`),
  CONSTRAINT `fk_messages_ticket` FOREIGN KEY (`ticket_id`) REFERENCES `tickets` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_messages_user`   FOREIGN KEY (`user_id`)   REFERENCES `users` (`id`)   ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ticket_attachments` (
  `id`          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `message_id`  BIGINT UNSIGNED NOT NULL,
  `ticket_id`   INT UNSIGNED NOT NULL,
  `filename`    VARCHAR(190) NOT NULL COMMENT 'Original name, display only',
  `stored_name` VARCHAR(190) NOT NULL COMMENT 'Random name on disk',
  `mime_type`   VARCHAR(120) NOT NULL,
  `size_bytes`  INT UNSIGNED NOT NULL DEFAULT 0,
  `created_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_attachment_stored` (`stored_name`),
  KEY `idx_attachments_message` (`message_id`),
  KEY `idx_attachments_ticket` (`ticket_id`),
  CONSTRAINT `fk_attachments_message` FOREIGN KEY (`message_id`) REFERENCES `ticket_messages` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_attachments_ticket`  FOREIGN KEY (`ticket_id`)  REFERENCES `tickets` (`id`)         ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Messaging: templates, queue, notifications
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `email_templates` (
  `id`             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `template_key`   VARCHAR(80)  NOT NULL,
  `name`           VARCHAR(120) NOT NULL,
  `subject`        VARCHAR(255) NOT NULL,
  `body`           MEDIUMTEXT   NOT NULL COMMENT 'HTML with {{variables}}',
  `type`           ENUM('customer','admin','system') NOT NULL DEFAULT 'customer',
  `available_vars` VARCHAR(500) NULL,
  `enabled`        TINYINT(1)   NOT NULL DEFAULT 1,
  `created_at`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_template_key` (`template_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `email_queue` (
  `id`           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `to_email`     VARCHAR(190) NOT NULL,
  `to_name`      VARCHAR(120) NULL,
  `cc`           VARCHAR(500) NULL,
  `subject`      VARCHAR(255) NOT NULL,
  `body`         MEDIUMTEXT   NOT NULL,
  `template_key` VARCHAR(80)  NULL,
  `user_id`      INT UNSIGNED NULL,
  `status`       ENUM('queued','sending','sent','failed') NOT NULL DEFAULT 'queued',
  `priority`     TINYINT UNSIGNED NOT NULL DEFAULT 5 COMMENT '1 = highest',
  `attempts`     TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `max_attempts` TINYINT UNSIGNED NOT NULL DEFAULT 3,
  `last_error`   VARCHAR(500) NULL,
  `sent_at`      DATETIME     NULL,
  `created_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_queue_status_priority` (`status`, `priority`, `id`),
  KEY `idx_queue_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `notifications` (
  `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`    INT UNSIGNED NOT NULL,
  `type`       VARCHAR(60)  NOT NULL COMMENT 'invoice_created, payment_received, ...',
  `title`      VARCHAR(190) NOT NULL,
  `message`    VARCHAR(500) NULL,
  `url`        VARCHAR(255) NULL,
  `icon`       VARCHAR(40)  NULL,
  `is_read`    TINYINT(1)   NOT NULL DEFAULT 0,
  `read_at`    DATETIME     NULL,
  `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_notifications_user_read` (`user_id`, `is_read`, `created_at`),
  CONSTRAINT `fk_notifications_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Provisioning queue and automation
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `provisioning_jobs` (
  `id`              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `service_id`      INT UNSIGNED NULL,
  `order_id`        INT UNSIGNED NULL,
  `server_id`       INT UNSIGNED NULL,
  `action`          ENUM('create','suspend','unsuspend','terminate','change_package','sync','issue_ssl','create_database','create_email')
                    NOT NULL DEFAULT 'create',
  `status`          ENUM('queued','processing','completed','failed','retrying','cancelled') NOT NULL DEFAULT 'queued',
  -- Guarantees a repeated payment callback cannot enqueue a duplicate job.
  `idempotency_key` VARCHAR(190) NOT NULL,
  `attempts`        TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `max_attempts`    TINYINT UNSIGNED NOT NULL DEFAULT 5,
  `priority`        TINYINT UNSIGNED NOT NULL DEFAULT 5,
  `run_at`          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `locked_at`       DATETIME     NULL,
  `locked_by`       VARCHAR(60)  NULL,
  `payload`         JSON         NULL,
  `response`        JSON         NULL COMMENT 'Sanitised API response',
  `last_error`      VARCHAR(500) NULL,
  `completed_at`    DATETIME     NULL,
  `created_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_job_idempotency` (`idempotency_key`),
  KEY `idx_jobs_status_run` (`status`, `run_at`, `priority`),
  KEY `idx_jobs_service` (`service_id`),
  KEY `idx_jobs_order` (`order_id`),
  CONSTRAINT `fk_jobs_service` FOREIGN KEY (`service_id`) REFERENCES `services` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_jobs_order`   FOREIGN KEY (`order_id`)   REFERENCES `orders` (`id`)   ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `cron_locks` (
  `name`       VARCHAR(60)  NOT NULL,
  `locked_by`  VARCHAR(60)  NOT NULL,
  `locked_at`  DATETIME     NOT NULL,
  `expires_at` DATETIME     NOT NULL,
  PRIMARY KEY (`name`),
  KEY `idx_locks_expiry` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `cron_logs` (
  `id`          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `job`         VARCHAR(60)  NOT NULL,
  `status`      ENUM('running','success','partial','failed','skipped') NOT NULL DEFAULT 'running',
  `started_at`  DATETIME     NOT NULL,
  `finished_at` DATETIME     NULL,
  `duration_ms` INT UNSIGNED NULL,
  `processed`   INT UNSIGNED NOT NULL DEFAULT 0,
  `failed`      INT UNSIGNED NOT NULL DEFAULT 0,
  `summary`     TEXT         NULL,
  `triggered_by` VARCHAR(40) NOT NULL DEFAULT 'cli',
  `created_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_cron_logs_job_time` (`job`, `started_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Logging and audit
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `activity_logs` (
  `id`          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`     INT UNSIGNED NULL,
  `user_name`   VARCHAR(120) NULL COMMENT 'Denormalised so history survives deletion',
  `role`        VARCHAR(60)  NULL,
  `ip_address`  VARCHAR(45)  NULL,
  `user_agent`  VARCHAR(255) NULL,
  `action`      VARCHAR(80)  NOT NULL,
  `module`      VARCHAR(60)  NOT NULL,
  `entity_type` VARCHAR(60)  NULL,
  `entity_id`   INT UNSIGNED NULL,
  `description` VARCHAR(500) NOT NULL,
  `created_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_activity_user` (`user_id`, `created_at`),
  KEY `idx_activity_module` (`module`, `created_at`),
  KEY `idx_activity_entity` (`entity_type`, `entity_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `api_logs` (
  `id`             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `service`        VARCHAR(40)  NOT NULL DEFAULT 'cyberpanel',
  `server_id`      INT UNSIGNED NULL,
  `endpoint`       VARCHAR(120) NOT NULL COMMENT 'Identifier only, never a full URL with credentials',
  `method`         VARCHAR(10)  NOT NULL DEFAULT 'POST',
  `http_status`    SMALLINT UNSIGNED NULL,
  `success`        TINYINT(1)   NOT NULL DEFAULT 0,
  `execution_ms`   INT UNSIGNED NULL,
  `request_summary` TEXT        NULL COMMENT 'Sanitised - no passwords or tokens',
  `response_summary` TEXT       NULL COMMENT 'Sanitised and truncated',
  `error`          VARCHAR(500) NULL,
  `related_type`   VARCHAR(40)  NULL,
  `related_id`     INT UNSIGNED NULL,
  `created_at`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_api_logs_time` (`created_at`),
  KEY `idx_api_logs_server` (`server_id`, `created_at`),
  KEY `idx_api_logs_success` (`success`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `webhook_logs` (
  `id`               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `gateway`          VARCHAR(40)  NOT NULL,
  `event`            VARCHAR(80)  NULL,
  `signature_valid`  TINYINT(1)   NOT NULL DEFAULT 0,
  `http_status`      SMALLINT UNSIGNED NOT NULL DEFAULT 200,
  `ip_address`       VARCHAR(45)  NULL,
  `reference`        VARCHAR(190) NULL COMMENT 'Gateway order/payment id',
  `payload`          MEDIUMTEXT   NULL COMMENT 'Sanitised payload',
  `processed`        TINYINT(1)   NOT NULL DEFAULT 0,
  `duplicate`        TINYINT(1)   NOT NULL DEFAULT 0,
  `error`            VARCHAR(500) NULL,
  `created_at`       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_webhook_gateway_time` (`gateway`, `created_at`),
  KEY `idx_webhook_reference` (`reference`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `service_logs` (
  `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `service_id` INT UNSIGNED NOT NULL,
  `user_id`    INT UNSIGNED NULL COMMENT 'Actor, NULL for automation',
  `action`     VARCHAR(60)  NOT NULL,
  `status`     ENUM('success','failed','info') NOT NULL DEFAULT 'info',
  `message`    VARCHAR(500) NULL,
  `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_service_logs_service` (`service_id`, `created_at`),
  CONSTRAINT `fk_service_logs_service` FOREIGN KEY (`service_id`) REFERENCES `services` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Settings and backups
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `settings` (
  `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `group_name`    VARCHAR(40)  NOT NULL,
  `setting_key`   VARCHAR(120) NOT NULL COMMENT 'group.key, globally unique',
  `setting_value` TEXT         NULL,
  `value_type`    ENUM('string','integer','decimal','boolean','json','text') NOT NULL DEFAULT 'string',
  `is_encrypted`  TINYINT(1)   NOT NULL DEFAULT 0,
  `is_public`     TINYINT(1)   NOT NULL DEFAULT 0 COMMENT 'Safe to expose in the customer panel',
  `label`         VARCHAR(190) NULL,
  `description`   VARCHAR(500) NULL,
  `created_at`    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_setting_key` (`setting_key`),
  KEY `idx_settings_group` (`group_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `backups` (
  `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `filename`    VARCHAR(190) NOT NULL,
  `size_bytes`  BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `tables`      SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  `status`      ENUM('running','completed','failed') NOT NULL DEFAULT 'running',
  `error`       VARCHAR(500) NULL,
  `created_by`  INT UNSIGNED NULL,
  `created_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_backup_filename` (`filename`),
  KEY `idx_backups_created` (`created_at`),
  CONSTRAINT `fk_backups_user` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
