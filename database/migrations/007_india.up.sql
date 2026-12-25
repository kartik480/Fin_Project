-- India: rules for IFSC and account number. The bank list is loaded with bin/import-banks.php.
-- 80 percent for similar names is a first choice, not measured. Such a match always goes to a person.
START TRANSACTION;
INSERT INTO countries (code, name, currency, name_partial_min, is_active) VALUES ('IN', 'India', 'INR', 80, 1);
INSERT INTO country_rules (country_code, kind, label, pattern, is_required, source, source_date) VALUES
  ('IN', 'ifsc', 'IFSC', '[A-Z]{4}0[A-Z0-9]{6}', 1, 'Reserve Bank of India, questions and answers on NEFT, updated 20 November 2026', '2026-12-25'),
  ('IN', 'account_number', 'Account number', '[A-Z0-9]{6,34}', 1, 'No official rule on the length was found. The lower limit is that of the Cashfree account check. The upper one is ours', '2026-12-25');
COMMIT;
