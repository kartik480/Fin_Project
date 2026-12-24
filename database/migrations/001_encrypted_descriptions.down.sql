-- First run: php bin/encrypt-descriptions.php undo
-- NOT NULL makes this stop, with nothing lost, while any row is still encrypted or removed.
ALTER TABLE statement_transactions MODIFY narration VARCHAR(500) NOT NULL, DROP COLUMN narration_enc;
