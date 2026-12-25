-- What was sent to a provider and what came back, encrypted.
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
