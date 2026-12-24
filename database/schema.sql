-- YEEDI FINTRUST INDIA. MySQL 8.0+ or MariaDB 10.4+.
-- Money is DECIMAL. Times are UTC. Child rows carry tenant_id in the foreign key,
-- so a row can never point at another customer's verification.

CREATE TABLE tenants (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(160) NOT NULL,
  is_active SMALLINT NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE users (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  tenant_id BIGINT NOT NULL,
  name VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role VARCHAR(20) NOT NULL,
  is_active SMALLINT NOT NULL DEFAULT 1,
  totp_secret VARCHAR(255) NULL,
  totp_last_step BIGINT NULL,
  created_at DATETIME NOT NULL,
  UNIQUE (email),
  CONSTRAINT ck_users_role CHECK (role IN ('admin','officer','reviewer','auditor')),
  CONSTRAINT fk_users_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE recovery_codes (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT NOT NULL,
  code_hash CHAR(64) NOT NULL,
  UNIQUE (user_id, code_hash),
  CONSTRAINT fk_recovery_user FOREIGN KEY (user_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE login_attempts (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(190) NOT NULL,
  ip VARCHAR(45) NOT NULL,
  created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE INDEX ix_login_time ON login_attempts (created_at, ip);

CREATE TABLE api_keys (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  tenant_id BIGINT NOT NULL,
  label VARCHAR(100) NOT NULL,
  key_prefix VARCHAR(16) NOT NULL,
  key_hash CHAR(64) NOT NULL,
  is_active SMALLINT NOT NULL DEFAULT 1,
  last_used_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  UNIQUE (key_hash),
  CONSTRAINT fk_keys_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE api_requests (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  api_key_id BIGINT NOT NULL,
  created_at DATETIME NOT NULL,
  CONSTRAINT fk_apireq_key FOREIGN KEY (api_key_id) REFERENCES api_keys (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE INDEX ix_apireq ON api_requests (api_key_id, created_at);

CREATE TABLE verifications (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  tenant_id BIGINT NOT NULL,
  reference VARCHAR(40) NOT NULL,
  customer_ref VARCHAR(80) NOT NULL,
  legal_basis VARCHAR(30) NOT NULL,
  consent_note VARCHAR(255) NOT NULL,
  created_by BIGINT NULL,
  api_key_id BIGINT NULL,
  idempotency_key VARCHAR(100) NULL,
  status VARCHAR(20) NOT NULL,
  original_name VARCHAR(255) NOT NULL,
  file_type VARCHAR(10) NOT NULL,
  file_size BIGINT NOT NULL,
  sha256 CHAR(64) NOT NULL,
  storage_name VARCHAR(80) NULL,
  bank_name VARCHAR(80) NULL,
  account_mask VARCHAR(30) NULL,
  period_from DATE NULL,
  period_to DATE NULL,
  opening_balance DECIMAL(18,2) NULL,
  closing_balance DECIMAL(18,2) NULL,
  total_credits DECIMAL(18,2) NULL,
  total_debits DECIMAL(18,2) NULL,
  summary_json LONGTEXT NULL,
  created_at DATETIME NOT NULL,
  document_deleted_at DATETIME NULL,
  UNIQUE (reference),
  UNIQUE (tenant_id, id),
  UNIQUE (tenant_id, idempotency_key),
  CONSTRAINT ck_ver_status CHECK (status IN ('completed','pending_review','info_requested','escalated','accepted','rejected')),
  CONSTRAINT fk_ver_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id),
  CONSTRAINT fk_ver_user FOREIGN KEY (created_by) REFERENCES users (id),
  CONSTRAINT fk_ver_key FOREIGN KEY (api_key_id) REFERENCES api_keys (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE INDEX ix_ver_list ON verifications (tenant_id, status, created_at);
CREATE INDEX ix_ver_hash ON verifications (tenant_id, sha256);

CREATE TABLE statement_transactions (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  tenant_id BIGINT NOT NULL,
  verification_id BIGINT NOT NULL,
  seq INT NOT NULL,
  txn_date DATE NOT NULL,
  narration VARCHAR(500) NULL,
  narration_enc VARCHAR(2800) NULL,
  debit DECIMAL(18,2) NOT NULL,
  credit DECIMAL(18,2) NOT NULL,
  balance DECIMAL(18,2) NOT NULL,
  expected_balance DECIMAL(18,2) NULL,
  channel VARCHAR(20) NOT NULL,
  category VARCHAR(30) NOT NULL,
  page_no INT NOT NULL,
  source_line INT NOT NULL,
  UNIQUE (verification_id, seq),
  CONSTRAINT fk_txn_ver FOREIGN KEY (tenant_id, verification_id) REFERENCES verifications (tenant_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE findings (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  tenant_id BIGINT NOT NULL,
  verification_id BIGINT NOT NULL,
  dimension VARCHAR(40) NOT NULL,
  reason_code VARCHAR(40) NULL,
  result VARCHAR(30) NOT NULL,
  severity VARCHAR(10) NOT NULL,
  confidence VARCHAR(10) NOT NULL,
  page_no INT NULL,
  title VARCHAR(200) NOT NULL,
  evidence VARCHAR(500) NOT NULL,
  explanation VARCHAR(500) NOT NULL,
  CONSTRAINT fk_find_ver FOREIGN KEY (tenant_id, verification_id) REFERENCES verifications (tenant_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE reviews (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  tenant_id BIGINT NOT NULL,
  verification_id BIGINT NOT NULL,
  reviewer_id BIGINT NOT NULL,
  decision VARCHAR(20) NOT NULL,
  note VARCHAR(500) NOT NULL,
  created_at DATETIME NOT NULL,
  CONSTRAINT fk_rev_ver FOREIGN KEY (tenant_id, verification_id) REFERENCES verifications (tenant_id, id),
  CONSTRAINT fk_rev_user FOREIGN KEY (reviewer_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE reports (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  tenant_id BIGINT NOT NULL,
  verification_id BIGINT NOT NULL,
  version_no INT NOT NULL,
  snapshot_json LONGTEXT NOT NULL,
  seal CHAR(64) NOT NULL,
  created_at DATETIME NOT NULL,
  UNIQUE (verification_id, version_no),
  CONSTRAINT fk_rep_ver FOREIGN KEY (tenant_id, verification_id) REFERENCES verifications (tenant_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE audit_events (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  tenant_id BIGINT NOT NULL,
  actor VARCHAR(190) NOT NULL,
  action VARCHAR(60) NOT NULL,
  target VARCHAR(100) NOT NULL,
  detail VARCHAR(500) NOT NULL,
  ip VARCHAR(45) NOT NULL,
  created_at DATETIME NOT NULL,
  prev_hash CHAR(64) NOT NULL,
  row_hash CHAR(64) NOT NULL,
  CONSTRAINT fk_audit_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE INDEX ix_audit ON audit_events (tenant_id, id);

CREATE TABLE demo_requests (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  organisation VARCHAR(160) NOT NULL,
  email VARCHAR(190) NOT NULL,
  message VARCHAR(1000) NOT NULL,
  ip VARCHAR(45) NOT NULL,
  created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
