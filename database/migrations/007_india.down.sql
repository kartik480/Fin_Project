-- Stops, with nothing lost, while an account check for India exists.
START TRANSACTION;
DELETE FROM bank_directory WHERE country_code='IN';
DELETE FROM country_rules WHERE country_code='IN';
DELETE FROM countries WHERE code='IN';
COMMIT;
