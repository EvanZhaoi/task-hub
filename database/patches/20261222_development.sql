-- 仅已部署的 MySQL 8 库执行一次，不重建任务表。
ALTER TABLE task ADD COLUMN
  business_type VARCHAR(32) NOT NULL DEFAULT 'DEVELOPMENT';

CREATE TABLE development_system (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL UNIQUE,
  owner_employee_no VARCHAR(32) NOT NULL,
  owner_name VARCHAR(120) NOT NULL,
  owner_department VARCHAR(512) NULL,
  created_by VARCHAR(32) NOT NULL,
  enabled BOOLEAN NOT NULL DEFAULT TRUE,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;

CREATE TABLE task_development (
  task_id BIGINT UNSIGNED PRIMARY KEY,
  system_id BIGINT UNSIGNED NULL,
  system_type VARCHAR(16) NOT NULL,
  system_name_snapshot VARCHAR(100) NOT NULL,
  FOREIGN KEY (task_id) REFERENCES task(id),
  FOREIGN KEY (system_id) REFERENCES development_system(id),
  INDEX (system_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE user_subscription (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  employee_no VARCHAR(32) NOT NULL,
  subscription_type VARCHAR(32) NOT NULL,
  display_name VARCHAR(120) NOT NULL,
  email VARCHAR(254) NULL,
  enabled BOOLEAN NOT NULL DEFAULT FALSE,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE (subscription_type, employee_no)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE notification_outbox (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  task_id BIGINT UNSIGNED NOT NULL,
  notification_type VARCHAR(32) NOT NULL,
  employee_no VARCHAR(32) NOT NULL,
  email VARCHAR(254) NULL,
  status VARCHAR(16) NOT NULL DEFAULT 'PENDING',
  attempts INT UNSIGNED NOT NULL DEFAULT 0,
  available_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE (task_id, notification_type, employee_no),
  INDEX (status, available_at, id),
  FOREIGN KEY (task_id) REFERENCES task(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
