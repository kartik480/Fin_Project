-- Account checks. Numbers, names and reports are encrypted.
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
