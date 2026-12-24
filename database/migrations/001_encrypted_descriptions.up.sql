-- Room for encrypted descriptions. Then run: php bin/encrypt-descriptions.php
ALTER TABLE statement_transactions MODIFY narration VARCHAR(500) NULL, ADD COLUMN narration_enc VARCHAR(2800) NULL AFTER narration;
