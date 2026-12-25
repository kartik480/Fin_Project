-- YEEDI FINTRUST INDIA. MySQL 8.0+ or MariaDB 10.4+.
-- Money is DECIMAL. Times are UTC. Child rows carry tenant_id in the foreign key,
-- so a row can never point at another customer's verification.

CREATE TABLE tenants (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(160) NOT NULL,
  is_active SMALLINT NOT NULL DEFAULT 1,
  is_operator SMALLINT NOT NULL DEFAULT 0,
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

-- Bank account checks. Countries, banks and providers hold no customer data, so they have no tenant_id.

CREATE TABLE countries (
  code CHAR(2) NOT NULL PRIMARY KEY,
  name VARCHAR(80) NOT NULL,
  currency CHAR(3) NOT NULL,
  name_partial_min SMALLINT NULL,
  is_active SMALLINT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE country_rules (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  country_code CHAR(2) NOT NULL,
  kind VARCHAR(20) NOT NULL,
  label VARCHAR(80) NOT NULL,
  pattern VARCHAR(200) NOT NULL,
  checksum VARCHAR(20) NULL,
  is_required SMALLINT NOT NULL DEFAULT 1,
  source VARCHAR(255) NOT NULL,
  source_date DATE NOT NULL,
  UNIQUE (country_code, kind),
  CONSTRAINT fk_rule_country FOREIGN KEY (country_code) REFERENCES countries (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE bank_directory (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  country_code CHAR(2) NOT NULL,
  kind VARCHAR(20) NOT NULL,
  code VARCHAR(34) NOT NULL,
  bank_name VARCHAR(160) NOT NULL,
  branch_name VARCHAR(160) NULL,
  source VARCHAR(255) NOT NULL,
  source_date DATE NOT NULL,
  UNIQUE (country_code, kind, code),
  CONSTRAINT fk_bank_country FOREIGN KEY (country_code) REFERENCES countries (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE providers (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(30) NOT NULL,
  name VARCHAR(80) NOT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'not_connected',
  sandbox_url VARCHAR(255) NULL,
  production_url VARCHAR(255) NULL,
  timeout_seconds SMALLINT NOT NULL DEFAULT 30,
  max_retries SMALLINT NOT NULL DEFAULT 0,
  calls_per_minute INT NOT NULL DEFAULT 60,
  contract_note VARCHAR(255) NULL,
  production_asked_by BIGINT NULL,
  production_approved_by BIGINT NULL,
  created_at DATETIME NOT NULL,
  UNIQUE (code),
  CONSTRAINT ck_prov_status CHECK (status IN ('not_connected','sandbox','production','paused')),
  CONSTRAINT fk_prov_asked FOREIGN KEY (production_asked_by) REFERENCES users (id),
  CONSTRAINT fk_prov_approved FOREIGN KEY (production_approved_by) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE provider_methods (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  provider_id BIGINT NOT NULL,
  country_code CHAR(2) NOT NULL,
  method VARCHAR(30) NOT NULL,
  is_active SMALLINT NOT NULL DEFAULT 0,
  cost DECIMAL(18,2) NULL,
  currency CHAR(3) NULL,
  fallback_order SMALLINT NULL,
  fallback_max_cost DECIMAL(18,2) NULL,
  UNIQUE (provider_id, country_code, method),
  CONSTRAINT ck_pm_method CHECK (method IN ('penny_drop','penniless','reverse_penny_drop','bank_api','open_banking')),
  CONSTRAINT fk_pm_provider FOREIGN KEY (provider_id) REFERENCES providers (id),
  CONSTRAINT fk_pm_country FOREIGN KEY (country_code) REFERENCES countries (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE provider_credentials (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  provider_id BIGINT NOT NULL,
  environment VARCHAR(10) NOT NULL,
  version_no INT NOT NULL,
  secrets_enc TEXT NOT NULL,
  last4 CHAR(4) NOT NULL,
  is_active SMALLINT NOT NULL DEFAULT 1,
  created_by BIGINT NOT NULL,
  created_at DATETIME NOT NULL,
  UNIQUE (provider_id, environment, version_no),
  CONSTRAINT ck_cred_env CHECK (environment IN ('sandbox','production')),
  CONSTRAINT fk_cred_provider FOREIGN KEY (provider_id) REFERENCES providers (id),
  CONSTRAINT fk_cred_user FOREIGN KEY (created_by) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE account_checks (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  tenant_id BIGINT NOT NULL,
  reference VARCHAR(40) NOT NULL,
  customer_ref VARCHAR(80) NOT NULL,
  verification_id BIGINT NULL,
  country_code CHAR(2) NOT NULL,
  identifier_kind VARCHAR(20) NULL,
  identifier VARCHAR(34) NULL,
  number_enc VARCHAR(255) NULL,
  number_last4 CHAR(4) NOT NULL,
  holder_enc VARCHAR(1200) NULL,
  method VARCHAR(30) NULL,
  provider_id BIGINT NULL,
  status VARCHAR(30) NOT NULL,
  level_no SMALLINT NOT NULL DEFAULT 0,
  evidence_json TEXT NOT NULL,
  bank_name VARCHAR(160) NULL,
  branch_name VARCHAR(160) NULL,
  account_status VARCHAR(80) NULL,
  provider_ref VARCHAR(100) NULL,
  created_by BIGINT NULL,
  api_key_id BIGINT NULL,
  idempotency_key VARCHAR(100) NULL,
  review_decision VARCHAR(20) NULL,
  review_note VARCHAR(500) NULL,
  reviewer_id BIGINT NULL,
  reviewed_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  data_deleted_at DATETIME NULL,
  UNIQUE (reference),
  UNIQUE (tenant_id, id),
  UNIQUE (tenant_id, idempotency_key),
  CONSTRAINT ck_ac_status CHECK (status IN ('PENDING','CONSENT_REQUIRED','CONSENT_GRANTED','PROCESSING','FORMAT_VALIDATED','BANK_IDENTIFIED','ACCOUNT_VERIFIED','OWNERSHIP_VERIFIED','NAME_MATCHED','PARTIAL_MATCH','MISMATCH','FAILED','PROVIDER_UNAVAILABLE','EXPIRED','REVOKED','MANUAL_REVIEW')),
  CONSTRAINT ck_ac_level CHECK (level_no BETWEEN 0 AND 5),
  CONSTRAINT ck_ac_method CHECK (method IN ('penny_drop','penniless','reverse_penny_drop','bank_api','open_banking')),
  CONSTRAINT ck_ac_review CHECK (review_decision IN ('accepted','rejected')),
  CONSTRAINT fk_ac_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id),
  CONSTRAINT fk_ac_ver FOREIGN KEY (tenant_id, verification_id) REFERENCES verifications (tenant_id, id),
  CONSTRAINT fk_ac_country FOREIGN KEY (country_code) REFERENCES countries (code),
  CONSTRAINT fk_ac_provider FOREIGN KEY (provider_id) REFERENCES providers (id),
  CONSTRAINT fk_ac_user FOREIGN KEY (created_by) REFERENCES users (id),
  CONSTRAINT fk_ac_reviewer FOREIGN KEY (reviewer_id) REFERENCES users (id),
  CONSTRAINT fk_ac_key FOREIGN KEY (api_key_id) REFERENCES api_keys (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE INDEX ix_ac_list ON account_checks (tenant_id, status, created_at);

CREATE TABLE account_consents (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  tenant_id BIGINT NOT NULL,
  check_id BIGINT NOT NULL,
  purpose VARCHAR(200) NOT NULL,
  wording VARCHAR(1000) NOT NULL,
  record_ref VARCHAR(255) NOT NULL,
  recorded_by VARCHAR(190) NOT NULL,
  given_at DATETIME NOT NULL,
  expires_at DATETIME NOT NULL,
  withdrawn_at DATETIME NULL,
  CONSTRAINT fk_acon_check FOREIGN KEY (tenant_id, check_id) REFERENCES account_checks (tenant_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE account_names (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  tenant_id BIGINT NOT NULL,
  check_id BIGINT NOT NULL,
  returned_enc VARCHAR(1200) NULL,
  given_normal_enc VARCHAR(1200) NULL,
  returned_normal_enc VARCHAR(1200) NULL,
  method VARCHAR(40) NOT NULL,
  result VARCHAR(20) NOT NULL,
  created_at DATETIME NOT NULL,
  CONSTRAINT fk_aname_check FOREIGN KEY (tenant_id, check_id) REFERENCES account_checks (tenant_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE account_reports (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  tenant_id BIGINT NOT NULL,
  check_id BIGINT NOT NULL,
  version_no INT NOT NULL,
  snapshot_enc LONGTEXT NOT NULL,
  seal CHAR(64) NOT NULL,
  created_at DATETIME NOT NULL,
  UNIQUE (check_id, version_no),
  CONSTRAINT fk_arep_check FOREIGN KEY (tenant_id, check_id) REFERENCES account_checks (tenant_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE provider_calls (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  tenant_id BIGINT NOT NULL,
  check_id BIGINT NOT NULL,
  provider_id BIGINT NOT NULL,
  environment VARCHAR(10) NOT NULL,
  request_no VARCHAR(40) NOT NULL,
  status VARCHAR(20) NOT NULL,
  http_status INT NULL,
  error_code VARCHAR(80) NULL,
  answer_enc LONGTEXT NULL,
  cost DECIMAL(18,2) NULL,
  currency CHAR(3) NULL,
  created_at DATETIME NOT NULL,
  sent_at DATETIME NULL,
  answered_at DATETIME NULL,
  next_at DATETIME NULL,
  tries INT NOT NULL DEFAULT 0,
  UNIQUE (request_no),
  CONSTRAINT ck_call_env CHECK (environment IN ('sandbox','production')),
  CONSTRAINT ck_call_status CHECK (status IN ('waiting','sent','answered','failed','unknown')),
  CONSTRAINT fk_call_provider FOREIGN KEY (provider_id) REFERENCES providers (id),
  CONSTRAINT fk_call_check FOREIGN KEY (tenant_id, check_id) REFERENCES account_checks (tenant_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE INDEX ix_call_queue ON provider_calls (status, created_at);

CREATE TABLE provider_webhooks (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  provider_id BIGINT NOT NULL,
  tenant_id BIGINT NULL,
  check_id BIGINT NULL,
  event_hash CHAR(64) NOT NULL,
  body_enc LONGTEXT NULL,
  received_at DATETIME NOT NULL,
  handled_at DATETIME NULL,
  UNIQUE (provider_id, event_hash),
  CONSTRAINT fk_hook_provider FOREIGN KEY (provider_id) REFERENCES providers (id),
  CONSTRAINT fk_hook_check FOREIGN KEY (tenant_id, check_id) REFERENCES account_checks (tenant_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- India. 80 percent for similar names is a first choice, not measured. Such a match always goes to a person.
INSERT INTO countries (code, name, currency, name_partial_min, is_active) VALUES ('IN', 'India', 'INR', 80, 1);
INSERT INTO country_rules (country_code, kind, label, pattern, is_required, source, source_date) VALUES
  ('IN', 'ifsc', 'IFSC', '[A-Z]{4}0[A-Z0-9]{6}', 1, 'Reserve Bank of India, questions and answers on NEFT, updated 20 November 2026', '2026-12-25'),
  ('IN', 'account_number', 'Account number', '[A-Z0-9]{6,34}', 1, 'No official rule on the length was found. The lower limit is that of the Cashfree account check. The upper one is ours', '2026-12-25');

-- International countries, all switched off until YEEDI's administrator switches one on.
INSERT INTO countries (code, name, currency, is_active) VALUES
  ('AE', 'United Arab Emirates', 'AED', 0),
  ('AT', 'Austria', 'EUR', 0),
  ('AU', 'Australia', 'AUD', 0),
  ('BE', 'Belgium', 'EUR', 0),
  ('BG', 'Bulgaria', 'EUR', 0),
  ('CA', 'Canada', 'CAD', 0),
  ('CY', 'Cyprus', 'EUR', 0),
  ('CZ', 'Czechia', 'CZK', 0),
  ('DE', 'Germany', 'EUR', 0),
  ('DK', 'Denmark', 'DKK', 0),
  ('EE', 'Estonia', 'EUR', 0),
  ('ES', 'Spain', 'EUR', 0),
  ('FI', 'Finland', 'EUR', 0),
  ('FR', 'France', 'EUR', 0),
  ('GB', 'United Kingdom', 'GBP', 0),
  ('GR', 'Greece', 'EUR', 0),
  ('HR', 'Croatia', 'EUR', 0),
  ('HU', 'Hungary', 'HUF', 0),
  ('IE', 'Ireland', 'EUR', 0),
  ('IT', 'Italy', 'EUR', 0),
  ('LT', 'Lithuania', 'EUR', 0),
  ('LU', 'Luxembourg', 'EUR', 0),
  ('LV', 'Latvia', 'EUR', 0),
  ('MT', 'Malta', 'EUR', 0),
  ('NL', 'Netherlands', 'EUR', 0),
  ('PL', 'Poland', 'PLN', 0),
  ('PT', 'Portugal', 'EUR', 0),
  ('RO', 'Romania', 'RON', 0),
  ('SA', 'Saudi Arabia', 'SAR', 0),
  ('SE', 'Sweden', 'SEK', 0),
  ('SG', 'Singapore', 'SGD', 0),
  ('SI', 'Slovenia', 'EUR', 0),
  ('SK', 'Slovakia', 'EUR', 0),
  ('US', 'United States', 'USD', 0);
INSERT INTO country_rules (country_code, kind, label, pattern, checksum, is_required, source, source_date) VALUES
  ('AE', 'bic', 'BIC, if known', '[A-Z]{6}[A-Z0-9]{2}(?:[A-Z0-9]{3})?', NULL, 0, 'ISO 9362 as described by Wikipedia. The standard itself was not read', '2026-12-25'),
  ('AE', 'account_number', 'IBAN', 'AE[0-9]{2}[A-Z0-9]{19}', 'mod97', 1, 'Length 23: register at iban.com, data of 8 May 2026. Only length and check digits are tested, not the layout inside. SWIFT’s own registry was not read', '2026-12-25'),
  ('AT', 'bic', 'BIC, if known', '[A-Z]{6}[A-Z0-9]{2}(?:[A-Z0-9]{3})?', NULL, 0, 'ISO 9362 as described by Wikipedia. The standard itself was not read', '2026-12-25'),
  ('AT', 'account_number', 'IBAN', 'AT[0-9]{2}[A-Z0-9]{16}', 'mod97', 1, 'Length 20: register at iban.com, data of 8 May 2026. Only length and check digits are tested, not the layout inside. SWIFT’s own registry was not read', '2026-12-25'),
  ('AU', 'bsb', 'BSB', '[0-9]{6}', NULL, 1, 'Wikipedia, Bank state branch: 6 digits. AusPayNet’s own text could not be read', '2026-12-25'),
  ('AU', 'account_number', 'Account number', '[0-9]{4,9}', NULL, 1, 'Upper limit: Australian Taxation Office, tax return instructions, at most 9 digits. The lower limit is ours', '2026-12-25'),
  ('BE', 'bic', 'BIC, if known', '[A-Z]{6}[A-Z0-9]{2}(?:[A-Z0-9]{3})?', NULL, 0, 'ISO 9362 as described by Wikipedia. The standard itself was not read', '2026-12-25'),
  ('BE', 'account_number', 'IBAN', 'BE[0-9]{2}[A-Z0-9]{12}', 'mod97', 1, 'Length 16: register at iban.com, data of 8 May 2026. Only length and check digits are tested, not the layout inside. SWIFT’s own registry was not read', '2026-12-25'),
  ('BG', 'bic', 'BIC, if known', '[A-Z]{6}[A-Z0-9]{2}(?:[A-Z0-9]{3})?', NULL, 0, 'ISO 9362 as described by Wikipedia. The standard itself was not read', '2026-12-25'),
  ('BG', 'account_number', 'IBAN', 'BG[0-9]{2}[A-Z0-9]{18}', 'mod97', 1, 'Length 22: register at iban.com, data of 8 May 2026. Only length and check digits are tested, not the layout inside. SWIFT’s own registry was not read', '2026-12-25'),
  ('CA', 'routing_number', 'Routing number: 0, institution (3 digits), transit (5 digits)', '0[0-9]{8}', NULL, 1, 'Payments Canada, CACPA code formatting best practices, 26 March 2026', '2026-12-25'),
  ('CA', 'account_number', 'Account number', '[A-Z0-9]{4,34}', NULL, 1, 'No official rule on the length was found. The limits are ours', '2026-12-25'),
  ('CY', 'bic', 'BIC, if known', '[A-Z]{6}[A-Z0-9]{2}(?:[A-Z0-9]{3})?', NULL, 0, 'ISO 9362 as described by Wikipedia. The standard itself was not read', '2026-12-25'),
  ('CY', 'account_number', 'IBAN', 'CY[0-9]{2}[A-Z0-9]{24}', 'mod97', 1, 'Length 28: register at iban.com, data of 8 May 2026. Only length and check digits are tested, not the layout inside. SWIFT’s own registry was not read', '2026-12-25'),
  ('CZ', 'bic', 'BIC, if known', '[A-Z]{6}[A-Z0-9]{2}(?:[A-Z0-9]{3})?', NULL, 0, 'ISO 9362 as described by Wikipedia. The standard itself was not read', '2026-12-25'),
  ('CZ', 'account_number', 'IBAN', 'CZ[0-9]{2}[A-Z0-9]{20}', 'mod97', 1, 'Length 24: register at iban.com, data of 8 May 2026. Only length and check digits are tested, not the layout inside. SWIFT’s own registry was not read', '2026-12-25'),
  ('DE', 'bic', 'BIC, if known', '[A-Z]{6}[A-Z0-9]{2}(?:[A-Z0-9]{3})?', NULL, 0, 'ISO 9362 as described by Wikipedia. The standard itself was not read', '2026-12-25'),
  ('DE', 'account_number', 'IBAN', 'DE[0-9]{2}[A-Z0-9]{18}', 'mod97', 1, 'Length 22: register at iban.com, data of 8 May 2026. Only length and check digits are tested, not the layout inside. SWIFT’s own registry was not read', '2026-12-25'),
  ('DK', 'bic', 'BIC, if known', '[A-Z]{6}[A-Z0-9]{2}(?:[A-Z0-9]{3})?', NULL, 0, 'ISO 9362 as described by Wikipedia. The standard itself was not read', '2026-12-25'),
  ('DK', 'account_number', 'IBAN', 'DK[0-9]{2}[A-Z0-9]{14}', 'mod97', 1, 'Length 18: register at iban.com, data of 8 May 2026. Only length and check digits are tested, not the layout inside. SWIFT’s own registry was not read', '2026-12-25'),
  ('EE', 'bic', 'BIC, if known', '[A-Z]{6}[A-Z0-9]{2}(?:[A-Z0-9]{3})?', NULL, 0, 'ISO 9362 as described by Wikipedia. The standard itself was not read', '2026-12-25'),
  ('EE', 'account_number', 'IBAN', 'EE[0-9]{2}[A-Z0-9]{16}', 'mod97', 1, 'Length 20: register at iban.com, data of 8 May 2026. Only length and check digits are tested, not the layout inside. SWIFT’s own registry was not read', '2026-12-25'),
  ('ES', 'bic', 'BIC, if known', '[A-Z]{6}[A-Z0-9]{2}(?:[A-Z0-9]{3})?', NULL, 0, 'ISO 9362 as described by Wikipedia. The standard itself was not read', '2026-12-25'),
  ('ES', 'account_number', 'IBAN', 'ES[0-9]{2}[A-Z0-9]{20}', 'mod97', 1, 'Length 24: register at iban.com, data of 8 May 2026. Only length and check digits are tested, not the layout inside. SWIFT’s own registry was not read', '2026-12-25'),
  ('FI', 'bic', 'BIC, if known', '[A-Z]{6}[A-Z0-9]{2}(?:[A-Z0-9]{3})?', NULL, 0, 'ISO 9362 as described by Wikipedia. The standard itself was not read', '2026-12-25'),
  ('FI', 'account_number', 'IBAN', 'FI[0-9]{2}[A-Z0-9]{14}', 'mod97', 1, 'Length 18: register at iban.com, data of 8 May 2026. Only length and check digits are tested, not the layout inside. SWIFT’s own registry was not read', '2026-12-25'),
  ('FR', 'bic', 'BIC, if known', '[A-Z]{6}[A-Z0-9]{2}(?:[A-Z0-9]{3})?', NULL, 0, 'ISO 9362 as described by Wikipedia. The standard itself was not read', '2026-12-25'),
  ('FR', 'account_number', 'IBAN', 'FR[0-9]{2}[A-Z0-9]{23}', 'mod97', 1, 'Length 27: register at iban.com, data of 8 May 2026. Only length and check digits are tested, not the layout inside. SWIFT’s own registry was not read', '2026-12-25'),
  ('GB', 'sort_code', 'Sort code', '[0-9]{6}', NULL, 1, 'Common format, 6 digits. The checksum for each bank (Vocalink, 13 July 2026) is not built', '2026-12-25'),
  ('GB', 'account_number', 'Account number, 8 digits. Put zeros in front of a shorter one', '[0-9]{8}', NULL, 1, 'Vocalink, Validating Account Numbers, 13 July 2026', '2026-12-25'),
  ('GR', 'bic', 'BIC, if known', '[A-Z]{6}[A-Z0-9]{2}(?:[A-Z0-9]{3})?', NULL, 0, 'ISO 9362 as described by Wikipedia. The standard itself was not read', '2026-12-25'),
  ('GR', 'account_number', 'IBAN', 'GR[0-9]{2}[A-Z0-9]{23}', 'mod97', 1, 'Length 27: register at iban.com, data of 8 May 2026. Only length and check digits are tested, not the layout inside. SWIFT’s own registry was not read', '2026-12-25'),
  ('HR', 'bic', 'BIC, if known', '[A-Z]{6}[A-Z0-9]{2}(?:[A-Z0-9]{3})?', NULL, 0, 'ISO 9362 as described by Wikipedia. The standard itself was not read', '2026-12-25'),
  ('HR', 'account_number', 'IBAN', 'HR[0-9]{2}[A-Z0-9]{17}', 'mod97', 1, 'Length 21: register at iban.com, data of 8 May 2026. Only length and check digits are tested, not the layout inside. SWIFT’s own registry was not read', '2026-12-25'),
  ('HU', 'bic', 'BIC, if known', '[A-Z]{6}[A-Z0-9]{2}(?:[A-Z0-9]{3})?', NULL, 0, 'ISO 9362 as described by Wikipedia. The standard itself was not read', '2026-12-25'),
  ('HU', 'account_number', 'IBAN', 'HU[0-9]{2}[A-Z0-9]{24}', 'mod97', 1, 'Length 28: register at iban.com, data of 8 May 2026. Only length and check digits are tested, not the layout inside. SWIFT’s own registry was not read', '2026-12-25'),
  ('IE', 'bic', 'BIC, if known', '[A-Z]{6}[A-Z0-9]{2}(?:[A-Z0-9]{3})?', NULL, 0, 'ISO 9362 as described by Wikipedia. The standard itself was not read', '2026-12-25'),
  ('IE', 'account_number', 'IBAN', 'IE[0-9]{2}[A-Z0-9]{18}', 'mod97', 1, 'Length 22: register at iban.com, data of 8 May 2026. Only length and check digits are tested, not the layout inside. SWIFT’s own registry was not read', '2026-12-25'),
  ('IT', 'bic', 'BIC, if known', '[A-Z]{6}[A-Z0-9]{2}(?:[A-Z0-9]{3})?', NULL, 0, 'ISO 9362 as described by Wikipedia. The standard itself was not read', '2026-12-25'),
  ('IT', 'account_number', 'IBAN', 'IT[0-9]{2}[A-Z0-9]{23}', 'mod97', 1, 'Length 27: register at iban.com, data of 8 May 2026. Only length and check digits are tested, not the layout inside. SWIFT’s own registry was not read', '2026-12-25'),
  ('LT', 'bic', 'BIC, if known', '[A-Z]{6}[A-Z0-9]{2}(?:[A-Z0-9]{3})?', NULL, 0, 'ISO 9362 as described by Wikipedia. The standard itself was not read', '2026-12-25'),
  ('LT', 'account_number', 'IBAN', 'LT[0-9]{2}[A-Z0-9]{16}', 'mod97', 1, 'Length 20: register at iban.com, data of 8 May 2026. Only length and check digits are tested, not the layout inside. SWIFT’s own registry was not read', '2026-12-25'),
  ('LU', 'bic', 'BIC, if known', '[A-Z]{6}[A-Z0-9]{2}(?:[A-Z0-9]{3})?', NULL, 0, 'ISO 9362 as described by Wikipedia. The standard itself was not read', '2026-12-25'),
  ('LU', 'account_number', 'IBAN', 'LU[0-9]{2}[A-Z0-9]{16}', 'mod97', 1, 'Length 20: register at iban.com, data of 8 May 2026. Only length and check digits are tested, not the layout inside. SWIFT’s own registry was not read', '2026-12-25'),
  ('LV', 'bic', 'BIC, if known', '[A-Z]{6}[A-Z0-9]{2}(?:[A-Z0-9]{3})?', NULL, 0, 'ISO 9362 as described by Wikipedia. The standard itself was not read', '2026-12-25'),
  ('LV', 'account_number', 'IBAN', 'LV[0-9]{2}[A-Z0-9]{17}', 'mod97', 1, 'Length 21: register at iban.com, data of 8 May 2026. Only length and check digits are tested, not the layout inside. SWIFT’s own registry was not read', '2026-12-25'),
  ('MT', 'bic', 'BIC, if known', '[A-Z]{6}[A-Z0-9]{2}(?:[A-Z0-9]{3})?', NULL, 0, 'ISO 9362 as described by Wikipedia. The standard itself was not read', '2026-12-25'),
  ('MT', 'account_number', 'IBAN', 'MT[0-9]{2}[A-Z0-9]{27}', 'mod97', 1, 'Length 31: register at iban.com, data of 8 May 2026. Only length and check digits are tested, not the layout inside. SWIFT’s own registry was not read', '2026-12-25'),
  ('NL', 'bic', 'BIC, if known', '[A-Z]{6}[A-Z0-9]{2}(?:[A-Z0-9]{3})?', NULL, 0, 'ISO 9362 as described by Wikipedia. The standard itself was not read', '2026-12-25'),
  ('NL', 'account_number', 'IBAN', 'NL[0-9]{2}[A-Z0-9]{14}', 'mod97', 1, 'Length 18: register at iban.com, data of 8 May 2026. Only length and check digits are tested, not the layout inside. SWIFT’s own registry was not read', '2026-12-25'),
  ('PL', 'bic', 'BIC, if known', '[A-Z]{6}[A-Z0-9]{2}(?:[A-Z0-9]{3})?', NULL, 0, 'ISO 9362 as described by Wikipedia. The standard itself was not read', '2026-12-25'),
  ('PL', 'account_number', 'IBAN', 'PL[0-9]{2}[A-Z0-9]{24}', 'mod97', 1, 'Length 28: register at iban.com, data of 8 May 2026. Only length and check digits are tested, not the layout inside. SWIFT’s own registry was not read', '2026-12-25'),
  ('PT', 'bic', 'BIC, if known', '[A-Z]{6}[A-Z0-9]{2}(?:[A-Z0-9]{3})?', NULL, 0, 'ISO 9362 as described by Wikipedia. The standard itself was not read', '2026-12-25'),
  ('PT', 'account_number', 'IBAN', 'PT[0-9]{2}[A-Z0-9]{21}', 'mod97', 1, 'Length 25: register at iban.com, data of 8 May 2026. Only length and check digits are tested, not the layout inside. SWIFT’s own registry was not read', '2026-12-25'),
  ('RO', 'bic', 'BIC, if known', '[A-Z]{6}[A-Z0-9]{2}(?:[A-Z0-9]{3})?', NULL, 0, 'ISO 9362 as described by Wikipedia. The standard itself was not read', '2026-12-25'),
  ('RO', 'account_number', 'IBAN', 'RO[0-9]{2}[A-Z0-9]{20}', 'mod97', 1, 'Length 24: register at iban.com, data of 8 May 2026. Only length and check digits are tested, not the layout inside. SWIFT’s own registry was not read', '2026-12-25'),
  ('SA', 'bic', 'BIC, if known', '[A-Z]{6}[A-Z0-9]{2}(?:[A-Z0-9]{3})?', NULL, 0, 'ISO 9362 as described by Wikipedia. The standard itself was not read', '2026-12-25'),
  ('SA', 'account_number', 'IBAN', 'SA[0-9]{2}[A-Z0-9]{20}', 'mod97', 1, 'Length 24: register at iban.com, data of 8 May 2026. Only length and check digits are tested, not the layout inside. SWIFT’s own registry was not read', '2026-12-25'),
  ('SE', 'bic', 'BIC, if known', '[A-Z]{6}[A-Z0-9]{2}(?:[A-Z0-9]{3})?', NULL, 0, 'ISO 9362 as described by Wikipedia. The standard itself was not read', '2026-12-25'),
  ('SE', 'account_number', 'IBAN', 'SE[0-9]{2}[A-Z0-9]{20}', 'mod97', 1, 'Length 24: register at iban.com, data of 8 May 2026. Only length and check digits are tested, not the layout inside. SWIFT’s own registry was not read', '2026-12-25'),
  ('SG', 'bic', 'BIC', '[A-Z]{6}[A-Z0-9]{2}(?:[A-Z0-9]{3})?', NULL, 1, 'ISO 9362 as described by Wikipedia. The standard itself was not read', '2026-12-25'),
  ('SG', 'account_number', 'Account number', '[0-9]{6,19}', NULL, 1, 'Association of Banks in Singapore, FAST fact sheet, 7 July 2026: shortest and longest bank account numbers listed', '2026-12-25'),
  ('SI', 'bic', 'BIC, if known', '[A-Z]{6}[A-Z0-9]{2}(?:[A-Z0-9]{3})?', NULL, 0, 'ISO 9362 as described by Wikipedia. The standard itself was not read', '2026-12-25'),
  ('SI', 'account_number', 'IBAN', 'SI[0-9]{2}[A-Z0-9]{15}', 'mod97', 1, 'Length 19: register at iban.com, data of 8 May 2026. Only length and check digits are tested, not the layout inside. SWIFT’s own registry was not read', '2026-12-25'),
  ('SK', 'bic', 'BIC, if known', '[A-Z]{6}[A-Z0-9]{2}(?:[A-Z0-9]{3})?', NULL, 0, 'ISO 9362 as described by Wikipedia. The standard itself was not read', '2026-12-25'),
  ('SK', 'account_number', 'IBAN', 'SK[0-9]{2}[A-Z0-9]{20}', 'mod97', 1, 'Length 24: register at iban.com, data of 8 May 2026. Only length and check digits are tested, not the layout inside. SWIFT’s own registry was not read', '2026-12-25'),
  ('US', 'routing_number', 'Routing number', '[0-9]{9}', 'aba', 1, 'Wikipedia, ABA routing transit number: 9 digits, weights 3, 7, 1. No official page could be read', '2026-12-25'),
  ('US', 'account_number', 'Account number', '[A-Z0-9]{4,17}', NULL, 1, 'Upper limit: 17 places in ACH files, from software guides. The lower limit is ours', '2026-12-25');
