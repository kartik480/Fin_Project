-- Providers, what each can do and cost, and their encrypted keys. No customer data.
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
