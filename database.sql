CREATE DATABASE IF NOT EXISTS fleetpass_enterprise
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE fleetpass_enterprise;

CREATE TABLE fleetpass_sessions (
  session_id VARCHAR(128) NOT NULL,
  payload MEDIUMBLOB NOT NULL,
  last_activity INT UNSIGNED NOT NULL,
  PRIMARY KEY (session_id),
  KEY idx_fleetpass_sessions_last_activity (last_activity)
) ENGINE=InnoDB;

CREATE TABLE branches (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(120) NOT NULL,
  address VARCHAR(255) NULL,
  city VARCHAR(100) NULL,
  phone VARCHAR(30) NULL,
  status ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_branches_city (city)
) ENGINE=InnoDB;

CREATE TABLE users (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  full_name VARCHAR(150) NOT NULL,
  email VARCHAR(190) NULL,
  phone VARCHAR(30) NULL,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('customer', 'driver', 'admin', 'station_staff') NOT NULL DEFAULT 'customer',
  city VARCHAR(100) NULL,
  address VARCHAR(255) NULL,
  status ENUM('pending', 'active', 'suspended') NOT NULL DEFAULT 'pending',
  terms_accepted_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_email (email),
  UNIQUE KEY uq_users_phone (phone),
  KEY idx_users_role_status (role, status)
) ENGINE=InnoDB;

CREATE TABLE vehicle_categories (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(80) NOT NULL,
  description VARCHAR(255) NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_vehicle_categories_name (name)
) ENGINE=InnoDB;

CREATE TABLE vehicles (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  category_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NULL,
  plate_number VARCHAR(20) NOT NULL,
  fleet_number VARCHAR(30) NULL,
  make VARCHAR(80) NOT NULL,
  model VARCHAR(100) NOT NULL,
  trim_name VARCHAR(100) NULL,
  model_year YEAR NULL,
  passenger_capacity TINYINT UNSIGNED NOT NULL,
  transmission ENUM('manual', 'automatic', 'other') NOT NULL DEFAULT 'other',
  fuel_type ENUM('gasoline', 'diesel', 'hybrid', 'electric', 'other') NOT NULL DEFAULT 'other',
  odometer_km INT UNSIGNED NOT NULL DEFAULT 0,
  fuel_percent DECIMAL(5,2) NULL,
  daily_rate DECIMAL(12,2) NOT NULL DEFAULT 0,
  status ENUM('available', 'reserved', 'rented', 'maintenance', 'inactive') NOT NULL DEFAULT 'available',
  notes TEXT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_vehicles_plate_number (plate_number),
  UNIQUE KEY uq_vehicles_fleet_number (fleet_number),
  KEY idx_vehicles_category_status (category_id, status),
  KEY idx_vehicles_branch_status (branch_id, status),
  CONSTRAINT fk_vehicles_category
    FOREIGN KEY (category_id) REFERENCES vehicle_categories (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_vehicles_branch
    FOREIGN KEY (branch_id) REFERENCES branches (id)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE reservations (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  booking_code VARCHAR(40) NOT NULL,
  customer_id INT UNSIGNED NOT NULL,
  vehicle_id INT UNSIGNED NULL,
  driver_id INT UNSIGNED NULL,
  pickup_branch_id INT UNSIGNED NULL,
  return_branch_id INT UNSIGNED NULL,
  contact_whatsapp VARCHAR(30) NULL,
  rental_category ENUM('personal', 'business', 'event', 'intercity', 'long_term') NOT NULL DEFAULT 'personal',
  starts_at DATETIME NULL,
  ends_at DATETIME NULL,
  destination VARCHAR(255) NULL,
  purpose TEXT NULL,
  reference_note VARCHAR(120) NULL,
  passenger_count TINYINT UNSIGNED NOT NULL DEFAULT 1,
  requires_driver BOOLEAN NOT NULL DEFAULT FALSE,
  status ENUM(
    'draft',
    'pending_approval',
    'rejected',
    'awaiting_payment',
    'confirmed',
    'ongoing',
    'completed',
    'cancelled'
  ) NOT NULL DEFAULT 'draft',
  estimated_total DECIMAL(12,2) NOT NULL DEFAULT 0,
  currency CHAR(3) NOT NULL DEFAULT 'IDR',
  cancellation_reason VARCHAR(255) NULL,
  cancellation_note TEXT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_reservations_booking_code (booking_code),
  KEY idx_reservations_customer_status (customer_id, status),
  KEY idx_reservations_vehicle_schedule (vehicle_id, starts_at, ends_at),
  KEY idx_reservations_driver (driver_id),
  KEY idx_reservations_status_dates (status, starts_at, ends_at),
  CONSTRAINT fk_reservations_customer
    FOREIGN KEY (customer_id) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_reservations_vehicle
    FOREIGN KEY (vehicle_id) REFERENCES vehicles (id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT fk_reservations_driver
    FOREIGN KEY (driver_id) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT fk_reservations_pickup_branch
    FOREIGN KEY (pickup_branch_id) REFERENCES branches (id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT fk_reservations_return_branch
    FOREIGN KEY (return_branch_id) REFERENCES branches (id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT chk_reservations_schedule
    CHECK (starts_at IS NULL OR ends_at IS NULL OR ends_at > starts_at)
) ENGINE=InnoDB;

CREATE TABLE reservation_addons (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  reservation_id INT UNSIGNED NOT NULL,
  name VARCHAR(120) NOT NULL,
  quantity SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  unit_price DECIMAL(12,2) NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  KEY idx_reservation_addons_reservation (reservation_id),
  CONSTRAINT fk_reservation_addons_reservation
    FOREIGN KEY (reservation_id) REFERENCES reservations (id)
    ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE reservation_status_history (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  reservation_id INT UNSIGNED NOT NULL,
  old_status VARCHAR(30) NULL,
  new_status VARCHAR(30) NOT NULL,
  note TEXT NULL,
  changed_by INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_reservation_status_history_reservation (reservation_id, created_at),
  CONSTRAINT fk_reservation_status_history_reservation
    FOREIGN KEY (reservation_id) REFERENCES reservations (id)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_reservation_status_history_user
    FOREIGN KEY (changed_by) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE reservation_reschedules (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  reservation_id INT UNSIGNED NOT NULL,
  requested_by INT UNSIGNED NOT NULL,
  old_starts_at DATETIME NULL,
  old_ends_at DATETIME NULL,
  proposed_starts_at DATETIME NOT NULL,
  proposed_ends_at DATETIME NOT NULL,
  reason VARCHAR(120) NOT NULL,
  note TEXT NULL,
  status ENUM('pending', 'approved', 'rejected', 'withdrawn') NOT NULL DEFAULT 'pending',
  reviewed_by INT UNSIGNED NULL,
  reviewed_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_reservation_reschedules_reservation (reservation_id, status),
  CONSTRAINT fk_reservation_reschedules_reservation
    FOREIGN KEY (reservation_id) REFERENCES reservations (id)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_reservation_reschedules_requester
    FOREIGN KEY (requested_by) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_reservation_reschedules_reviewer
    FOREIGN KEY (reviewed_by) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT chk_reservation_reschedules_schedule
    CHECK (proposed_ends_at > proposed_starts_at)
) ENGINE=InnoDB;

CREATE TABLE reservation_documents (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  reservation_id INT UNSIGNED NOT NULL,
  document_type VARCHAR(60) NOT NULL,
  file_path VARCHAR(500) NOT NULL,
  status ENUM('submitted', 'approved', 'rejected') NOT NULL DEFAULT 'submitted',
  uploaded_by INT UNSIGNED NULL,
  reviewed_by INT UNSIGNED NULL,
  review_note TEXT NULL,
  uploaded_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  reviewed_at DATETIME NULL,
  PRIMARY KEY (id),
  KEY idx_reservation_documents_reservation (reservation_id, status),
  CONSTRAINT fk_reservation_documents_reservation
    FOREIGN KEY (reservation_id) REFERENCES reservations (id)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_reservation_documents_uploader
    FOREIGN KEY (uploaded_by) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT fk_reservation_documents_reviewer
    FOREIGN KEY (reviewed_by) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE reservation_approvals (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  reservation_id INT UNSIGNED NOT NULL,
  stage ENUM('documents_and_dp', 'final_payment', 'handover_release') NOT NULL,
  decision ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
  reviewer_id INT UNSIGNED NULL,
  note TEXT NULL,
  reviewed_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_reservation_approvals_stage (reservation_id, stage),
  KEY idx_reservation_approvals_queue (stage, decision, created_at),
  CONSTRAINT fk_reservation_approvals_reservation
    FOREIGN KEY (reservation_id) REFERENCES reservations (id)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_reservation_approvals_reviewer
    FOREIGN KEY (reviewer_id) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE payments (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  reservation_id INT UNSIGNED NOT NULL,
  payment_type ENUM('deposit', 'balance', 'full', 'refund') NOT NULL,
  method ENUM('bank_transfer', 'card_qris', 'cash', 'other') NOT NULL,
  amount DECIMAL(12,2) NOT NULL,
  status ENUM('pending', 'paid', 'failed', 'refunded', 'void') NOT NULL DEFAULT 'pending',
  transaction_reference VARCHAR(120) NULL,
  receipt_path VARCHAR(500) NULL,
  recorded_by INT UNSIGNED NULL,
  paid_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_payments_reservation_status (reservation_id, status),
  KEY idx_payments_transaction_reference (transaction_reference),
  CONSTRAINT fk_payments_reservation
    FOREIGN KEY (reservation_id) REFERENCES reservations (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_payments_recorder
    FOREIGN KEY (recorded_by) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE rental_contracts (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  reservation_id INT UNSIGNED NOT NULL,
  contract_number VARCHAR(50) NOT NULL,
  status ENUM('draft', 'active', 'completed', 'cancelled') NOT NULL DEFAULT 'draft',
  agreed_total DECIMAL(12,2) NOT NULL DEFAULT 0,
  terms TEXT NULL,
  signed_at DATETIME NULL,
  contract_file_path VARCHAR(500) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_rental_contracts_reservation (reservation_id),
  UNIQUE KEY uq_rental_contracts_number (contract_number),
  CONSTRAINT fk_rental_contracts_reservation
    FOREIGN KEY (reservation_id) REFERENCES reservations (id)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE handover_events (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  reservation_id INT UNSIGNED NOT NULL,
  event_type ENUM('check_out', 'check_in') NOT NULL,
  vehicle_id INT UNSIGNED NOT NULL,
  recorded_by INT UNSIGNED NULL,
  odometer_km INT UNSIGNED NOT NULL,
  fuel_percent DECIMAL(5,2) NULL,
  condition_notes TEXT NULL,
  customer_signature_path VARCHAR(500) NULL,
  recorded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_handover_reservation_event (reservation_id, event_type),
  KEY idx_handover_vehicle_date (vehicle_id, recorded_at),
  CONSTRAINT fk_handover_reservation
    FOREIGN KEY (reservation_id) REFERENCES reservations (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_handover_vehicle
    FOREIGN KEY (vehicle_id) REFERENCES vehicles (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_handover_recorder
    FOREIGN KEY (recorded_by) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT chk_handover_fuel
    CHECK (fuel_percent IS NULL OR fuel_percent BETWEEN 0 AND 100)
) ENGINE=InnoDB;

CREATE TABLE handover_checklist_items (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  handover_event_id INT UNSIGNED NOT NULL,
  item_name VARCHAR(160) NOT NULL,
  is_checked BOOLEAN NOT NULL DEFAULT FALSE,
  note VARCHAR(500) NULL,
  PRIMARY KEY (id),
  KEY idx_handover_checklist_event (handover_event_id),
  CONSTRAINT fk_handover_checklist_event
    FOREIGN KEY (handover_event_id) REFERENCES handover_events (id)
    ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE handover_photos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  handover_event_id INT UNSIGNED NOT NULL,
  file_path VARCHAR(500) NOT NULL,
  caption VARCHAR(255) NULL,
  uploaded_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_handover_photos_event (handover_event_id),
  CONSTRAINT fk_handover_photos_event
    FOREIGN KEY (handover_event_id) REFERENCES handover_events (id)
    ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE vehicle_inspections (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  vehicle_id INT UNSIGNED NOT NULL,
  reservation_id INT UNSIGNED NULL,
  handover_event_id INT UNSIGNED NULL,
  inspector_id INT UNSIGNED NULL,
  inspection_type ENUM('pre_rental', 'return', 'maintenance_release', 'other') NOT NULL,
  result ENUM('passed', 'issues_found', 'failed') NOT NULL,
  findings TEXT NULL,
  inspected_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_vehicle_inspections_vehicle_date (vehicle_id, inspected_at),
  KEY idx_vehicle_inspections_reservation (reservation_id),
  CONSTRAINT fk_vehicle_inspections_vehicle
    FOREIGN KEY (vehicle_id) REFERENCES vehicles (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_vehicle_inspections_reservation
    FOREIGN KEY (reservation_id) REFERENCES reservations (id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT fk_vehicle_inspections_handover
    FOREIGN KEY (handover_event_id) REFERENCES handover_events (id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT fk_vehicle_inspections_inspector
    FOREIGN KEY (inspector_id) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE maintenance_vendors (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(150) NOT NULL,
  phone VARCHAR(30) NULL,
  address VARCHAR(255) NULL,
  status ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
  PRIMARY KEY (id),
  KEY idx_maintenance_vendors_name (name)
) ENGINE=InnoDB;

CREATE TABLE maintenance_jobs (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  vehicle_id INT UNSIGNED NOT NULL,
  vendor_id INT UNSIGNED NULL,
  created_by INT UNSIGNED NULL,
  assigned_user_id INT UNSIGNED NULL,
  job_type VARCHAR(120) NOT NULL,
  description TEXT NULL,
  status ENUM('scheduled', 'in_progress', 'waiting_parts', 'completed', 'cancelled') NOT NULL DEFAULT 'scheduled',
  start_date DATE NOT NULL,
  estimated_end_date DATE NULL,
  completed_at DATETIME NULL,
  odometer_km INT UNSIGNED NULL,
  estimated_cost DECIMAL(12,2) NOT NULL DEFAULT 0,
  actual_cost DECIMAL(12,2) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_maintenance_jobs_vehicle_status (vehicle_id, status),
  KEY idx_maintenance_jobs_schedule (status, start_date, estimated_end_date),
  CONSTRAINT fk_maintenance_jobs_vehicle
    FOREIGN KEY (vehicle_id) REFERENCES vehicles (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_maintenance_jobs_vendor
    FOREIGN KEY (vendor_id) REFERENCES maintenance_vendors (id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT fk_maintenance_jobs_creator
    FOREIGN KEY (created_by) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT fk_maintenance_jobs_assignee
    FOREIGN KEY (assigned_user_id) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE maintenance_checklist_items (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  maintenance_job_id INT UNSIGNED NOT NULL,
  item_name VARCHAR(180) NOT NULL,
  is_completed BOOLEAN NOT NULL DEFAULT FALSE,
  note VARCHAR(500) NULL,
  completed_at DATETIME NULL,
  PRIMARY KEY (id),
  KEY idx_maintenance_checklist_job (maintenance_job_id),
  CONSTRAINT fk_maintenance_checklist_job
    FOREIGN KEY (maintenance_job_id) REFERENCES maintenance_jobs (id)
    ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE notifications (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED NOT NULL,
  reservation_id INT UNSIGNED NULL,
  title VARCHAR(160) NOT NULL,
  message TEXT NOT NULL,
  read_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_notifications_user_unread (user_id, read_at, created_at),
  CONSTRAINT fk_notifications_user
    FOREIGN KEY (user_id) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_notifications_reservation
    FOREIGN KEY (reservation_id) REFERENCES reservations (id)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE password_reset_tokens (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED NOT NULL,
  token_hash VARCHAR(255) NOT NULL,
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_password_reset_tokens_hash (token_hash),
  KEY idx_password_reset_tokens_user_expiry (user_id, expires_at),
  CONSTRAINT fk_password_reset_tokens_user
    FOREIGN KEY (user_id) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB;

INSERT INTO vehicle_categories (name, description) VALUES
  ('MPV', 'Kendaraan multi-purpose untuk keluarga dan operasional'),
  ('SUV', 'Kendaraan sport utility'),
  ('Sedan VIP', 'Kendaraan sedan'),
  ('Blind Van', 'Kendaraan kargo tertutup'),
  ('Minibus Shuttle', 'Kendaraan penumpang kapasitas besar')
ON DUPLICATE KEY UPDATE description = VALUES(description);

