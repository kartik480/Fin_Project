-- Stops, with nothing lost, while an account check or a provider's method for one of these countries exists.
START TRANSACTION;
DELETE FROM bank_directory WHERE country_code IN ('AE', 'AT', 'AU', 'BE', 'BG', 'CA', 'CY', 'CZ', 'DE', 'DK', 'EE', 'ES', 'FI', 'FR', 'GB', 'GR', 'HR', 'HU', 'IE', 'IT', 'LT', 'LU', 'LV', 'MT', 'NL', 'PL', 'PT', 'RO', 'SA', 'SE', 'SG', 'SI', 'SK', 'US');
DELETE FROM country_rules WHERE country_code IN ('AE', 'AT', 'AU', 'BE', 'BG', 'CA', 'CY', 'CZ', 'DE', 'DK', 'EE', 'ES', 'FI', 'FR', 'GB', 'GR', 'HR', 'HU', 'IE', 'IT', 'LT', 'LU', 'LV', 'MT', 'NL', 'PL', 'PT', 'RO', 'SA', 'SE', 'SG', 'SI', 'SK', 'US');
DELETE FROM countries WHERE code IN ('AE', 'AT', 'AU', 'BE', 'BG', 'CA', 'CY', 'CZ', 'DE', 'DK', 'EE', 'ES', 'FI', 'FR', 'GB', 'GR', 'HR', 'HU', 'IE', 'IT', 'LT', 'LU', 'LV', 'MT', 'NL', 'PL', 'PT', 'RO', 'SA', 'SE', 'SG', 'SI', 'SK', 'US');
COMMIT;
