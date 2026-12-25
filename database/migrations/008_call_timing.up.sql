-- When the worker looks at a call again, and how often it was sent.
ALTER TABLE provider_calls ADD COLUMN next_at DATETIME NULL AFTER answered_at, ADD COLUMN tries INT NOT NULL DEFAULT 0 AFTER next_at;
