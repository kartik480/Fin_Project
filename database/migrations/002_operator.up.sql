-- Marks YEEDI's own organisation. Its admins manage countries and providers, never a customer's records.
ALTER TABLE tenants ADD COLUMN is_operator SMALLINT NOT NULL DEFAULT 0 AFTER is_active;
