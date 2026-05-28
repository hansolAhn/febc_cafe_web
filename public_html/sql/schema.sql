CREATE TABLE IF NOT EXISTS cafe_employees (
  id VARCHAR(36) PRIMARY KEY,
  employee_no VARCHAR(50) NOT NULL UNIQUE,
  name VARCHAR(100) NOT NULL,
  department VARCHAR(150) NOT NULL,
  position VARCHAR(80) NOT NULL,
  phone VARCHAR(30) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cafe_employee_cards (
  id VARCHAR(36) PRIMARY KEY,
  uid VARCHAR(120) NOT NULL UNIQUE,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  employee_id VARCHAR(36) NOT NULL,
  CONSTRAINT fk_cafe_employee_cards_employee
    FOREIGN KEY (employee_id) REFERENCES cafe_employees(id)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cafe_kiosk_tag_events (
  id VARCHAR(36) PRIMARY KEY,
  kiosk_id VARCHAR(80) NOT NULL,
  card_uid VARCHAR(120) NOT NULL,
  source VARCHAR(80) NULL,
  bridge_version VARCHAR(80) NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'NEW',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  consumed_at DATETIME NULL,
  expires_at DATETIME NOT NULL,
  KEY idx_cafe_kiosk_tag_events_poll (kiosk_id, status, expires_at, created_at),
  KEY idx_cafe_kiosk_tag_events_uid_created (kiosk_id, card_uid, created_at),
  KEY idx_cafe_kiosk_tag_events_status_expires (status, expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cafe_employee_monthly_statuses (
  id VARCHAR(36) PRIMARY KEY,
  employee_id VARCHAR(36) NOT NULL,
  target_month CHAR(7) NOT NULL,
  charge_amount INT NOT NULL DEFAULT 0,
  granted_points INT NOT NULL DEFAULT 0,
  used_points INT NOT NULL DEFAULT 0,
  balance INT NOT NULL DEFAULT 0,
  is_charged TINYINT(1) NOT NULL DEFAULT 0,
  note TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_cafe_monthly_employee_month (employee_id, target_month),
  CONSTRAINT fk_cafe_monthly_employee
    FOREIGN KEY (employee_id) REFERENCES cafe_employees(id)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cafe_department_wallets (
  id VARCHAR(36) PRIMARY KEY,
  name VARCHAR(150) NOT NULL,
  department VARCHAR(150) NULL,
  target_month CHAR(7) NULL,
  charge_amount INT NOT NULL DEFAULT 0,
  granted_points INT NOT NULL DEFAULT 0,
  used_points INT NOT NULL DEFAULT 0,
  balance INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  note TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_cafe_department_wallets_department (department),
  KEY idx_cafe_department_wallets_year_month (target_month)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cafe_department_wallet_members (
  id VARCHAR(36) PRIMARY KEY,
  wallet_id VARCHAR(36) NOT NULL,
  employee_id VARCHAR(36) NOT NULL,
  can_use TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_cafe_department_wallet_member (wallet_id, employee_id),
  CONSTRAINT fk_cafe_department_wallet_members_wallet
    FOREIGN KEY (wallet_id) REFERENCES cafe_department_wallets(id)
    ON DELETE CASCADE,
  CONSTRAINT fk_cafe_department_wallet_members_employee
    FOREIGN KEY (employee_id) REFERENCES cafe_employees(id)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cafe_menu_items (
  id VARCHAR(36) PRIMARY KEY,
  name VARCHAR(150) NOT NULL,
  category VARCHAR(100) NOT NULL,
  price INT NOT NULL,
  description TEXT NULL,
  image_url VARCHAR(500) NULL,
  is_hidden TINYINT(1) NOT NULL DEFAULT 0,
  is_sold_out TINYINT(1) NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  is_deleted TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cafe_favorite_menus (
  id VARCHAR(36) PRIMARY KEY,
  employee_id VARCHAR(36) NOT NULL,
  menu_item_id VARCHAR(36) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_cafe_favorite_employee_menu (employee_id, menu_item_id),
  CONSTRAINT fk_cafe_favorite_employee
    FOREIGN KEY (employee_id) REFERENCES cafe_employees(id)
    ON DELETE CASCADE,
  CONSTRAINT fk_cafe_favorite_menu
    FOREIGN KEY (menu_item_id) REFERENCES cafe_menu_items(id)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cafe_orders (
  id VARCHAR(36) PRIMARY KEY,
  client_request_id VARCHAR(80) NOT NULL UNIQUE,
  order_number VARCHAR(20) NOT NULL UNIQUE,
  sequence_no INT NOT NULL UNIQUE,
  employee_id VARCHAR(36) NOT NULL,
  monthly_status_id VARCHAR(36) NULL,
  department_wallet_id VARCHAR(36) NULL,
  payment_wallet_type VARCHAR(20) NOT NULL DEFAULT 'PERSONAL',
  auth_method VARCHAR(20) NOT NULL DEFAULT 'CARD',
  card_uid VARCHAR(120) NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'NEW',
  total_amount INT NOT NULL,
  remaining_balance_after INT NOT NULL,
  memo TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  completed_at DATETIME NULL,
  canceled_at DATETIME NULL,
  canceled_reason TEXT NULL,
  KEY idx_cafe_orders_status_created (status, created_at),
  CONSTRAINT fk_cafe_orders_employee
    FOREIGN KEY (employee_id) REFERENCES cafe_employees(id)
    ON DELETE CASCADE,
  CONSTRAINT fk_cafe_orders_monthly_status
    FOREIGN KEY (monthly_status_id) REFERENCES cafe_employee_monthly_statuses(id)
    ON DELETE SET NULL,
  CONSTRAINT fk_cafe_orders_department_wallet
    FOREIGN KEY (department_wallet_id) REFERENCES cafe_department_wallets(id)
    ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cafe_order_items (
  id VARCHAR(36) PRIMARY KEY,
  order_id VARCHAR(36) NOT NULL,
  menu_item_id VARCHAR(36) NOT NULL,
  quantity INT NOT NULL,
  unit_price INT NOT NULL,
  option_text TEXT NULL,
  CONSTRAINT fk_cafe_order_items_order
    FOREIGN KEY (order_id) REFERENCES cafe_orders(id)
    ON DELETE CASCADE,
  CONSTRAINT fk_cafe_order_items_menu
    FOREIGN KEY (menu_item_id) REFERENCES cafe_menu_items(id)
    ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cafe_point_ledgers (
  id VARCHAR(36) PRIMARY KEY,
  employee_id VARCHAR(36) NOT NULL,
  wallet_type VARCHAR(20) NOT NULL DEFAULT 'PERSONAL',
  monthly_status_id VARCHAR(36) NULL,
  department_wallet_id VARCHAR(36) NULL,
  order_id VARCHAR(36) NULL,
  type VARCHAR(20) NOT NULL,
  amount INT NOT NULL,
  reason TEXT NOT NULL,
  before_balance INT NULL,
  after_balance INT NULL,
  created_by_user_id VARCHAR(36) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_cafe_point_ledgers_employee_created (employee_id, created_at),
  CONSTRAINT fk_cafe_point_ledgers_employee
    FOREIGN KEY (employee_id) REFERENCES cafe_employees(id)
    ON DELETE CASCADE,
  CONSTRAINT fk_cafe_point_ledgers_monthly_status
    FOREIGN KEY (monthly_status_id) REFERENCES cafe_employee_monthly_statuses(id)
    ON DELETE SET NULL,
  CONSTRAINT fk_cafe_point_ledgers_department_wallet
    FOREIGN KEY (department_wallet_id) REFERENCES cafe_department_wallets(id)
    ON DELETE SET NULL,
  CONSTRAINT fk_cafe_point_ledgers_order
    FOREIGN KEY (order_id) REFERENCES cafe_orders(id)
    ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cafe_users (
  id VARCHAR(36) PRIMARY KEY,
  username VARCHAR(80) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  name VARCHAR(100) NOT NULL,
  role VARCHAR(30) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cafe_audit_logs (
  id VARCHAR(36) PRIMARY KEY,
  actor_type VARCHAR(50) NOT NULL,
  actor_id VARCHAR(36) NULL,
  actor_name VARCHAR(100) NULL,
  action VARCHAR(100) NOT NULL,
  target_type VARCHAR(100) NOT NULL,
  target_id VARCHAR(36) NULL,
  before_json LONGTEXT NULL,
  after_json LONGTEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cafe_kiosk_settings (
  id TINYINT UNSIGNED PRIMARY KEY,
  theme_key VARCHAR(50) NOT NULL DEFAULT 'coffee',
  hero_image_url VARCHAR(500) NOT NULL DEFAULT '/assets/coffee.jpg',
  tag_bar_background_color VARCHAR(80) NOT NULL DEFAULT '#d6975c',
  tag_message_background_color VARCHAR(80) NOT NULL DEFAULT '#b97843',
  tag_text_color VARCHAR(80) NOT NULL DEFAULT '#ffffff',
  tag_search_button_background VARCHAR(120) NOT NULL DEFAULT 'rgba(255, 255, 255, 0.26)',
  tag_search_button_icon_color VARCHAR(80) NOT NULL DEFAULT '#533514',
  tag_search_button_border_color VARCHAR(120) NOT NULL DEFAULT 'rgba(255, 255, 255, 0.34)',
  show_brand_logo TINYINT(1) NOT NULL DEFAULT 0,
  show_brand_overlay TINYINT(1) NOT NULL DEFAULT 0,
  show_brand_shadow TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO cafe_kiosk_settings (
  id,
  theme_key,
  hero_image_url,
  tag_bar_background_color,
  tag_message_background_color,
  tag_text_color,
  tag_search_button_background,
  tag_search_button_icon_color,
  tag_search_button_border_color,
  show_brand_logo,
  show_brand_overlay,
  show_brand_shadow
) VALUES (
  1,
  'coffee',
  '/assets/coffee.jpg',
  '#d6975c',
  '#b97843',
  '#ffffff',
  'rgba(255, 255, 255, 0.26)',
  '#533514',
  'rgba(255, 255, 255, 0.34)',
  0,
  0,
  0
) ON DUPLICATE KEY UPDATE
  id = id;
