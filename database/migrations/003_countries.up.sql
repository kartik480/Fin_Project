-- Countries, their identifier rules and bank lists. No customer data.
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
