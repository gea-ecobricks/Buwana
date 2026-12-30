-- Made-up people. Everyone's password is made-up-password.
-- The same two people are in dev/accounts-api.ts in the Buwana-org repository.
SET NAMES utf8mb4;
SET @hash = '$2y$10$fiPPnjES4II8bDcApQLn/OAq4uqHHV1X/8aSfBOrCnQHFLWLnMQW2';

INSERT INTO continents_tb SET continent_code = 'AS', continent_name = 'Asia', continent_name_en = 'Asia',
  continent_name_es = '', continent_name_fr = '', continent_name_id = '';
INSERT INTO countries_tb SET country_id = 1, country_name = 'Philippines', country_population = 0,
  country_plastic_consumption = 0, per_capita_consumption = 0, country_code = 'PH', country_language = '',
  continent_code = 'AS';
INSERT INTO languages_tb SET language_id = 'en', language_name_en = 'English', language_code = 'en';
INSERT INTO communities_tb SET community_id = 7, com_name = 'Test Village', com_country = '', com_type = '',
  com_lang = 'en';
INSERT INTO watersheds_tb SET watershed_id = 3, watershed_name = 'Test River', watershed_name_en = 'Test River',
  watershed_name_fr = '', watershed_name_es = '', watershed_name_id = '', continent_code = 'AS';

INSERT INTO users_tb SET buwana_id = 101, open_id = '7d9f3c1e-made-up-open-id', first_name = 'Maya',
  last_name = 'Test', full_name = 'Maya Test', email = 'maya@example.org', password_hash = @hash,
  earthling_emoji = '🐢', color_mode = 'dark', created_at = '2025-06-01 08:30:00', birth_date = '1990-02-03',
  country_id = 1, continent_code = 'AS', community_id = 7, watershed_id = 3,
  location_full = 'Test Town, Philippines', location_watershed = 'Test River', brikcoin_balance = 12.5;
-- An older account, which 1.0 knows as buwana_102.
INSERT INTO users_tb SET buwana_id = 102, first_name = 'Budi', full_name = 'Budi',
  email = 'budi@example.org', password_hash = @hash;

INSERT INTO credentials_tb (buwana_id, credential_type, credential_key, last_login) VALUES
  (101, 'e-mail address', 'maya@example.org', '2025-06-01 08:30:00'),
  (102, 'e-mail address', 'budi@example.org', '2025-06-01 08:30:00'),
  (101, 'e-mail address', 'shared@example.org', '2025-06-01 08:30:00'),
  (102, 'e-mail address', 'shared@example.org', '2025-06-01 08:30:00'),
  -- A login left behind by a deleted account.
  (102, 'e-mail address', 'reused@example.org', '2025-06-01 08:30:00'),
  (999, 'e-mail address', 'reused@example.org', '2025-06-01 08:30:00');

-- The part of GoBrik's table that en/login_process.php reads. Nobody here has an old GoBrik account.
CREATE TABLE tb_ecobrickers (ecobricker_id INT, email_addr VARCHAR(255), buwana_activated TINYINT);

-- The parts of these tables that 1.0's main login page reads. Budi has connected to a made-up app.
CREATE TABLE apps_tb (client_id VARCHAR(255), app_domain VARCHAR(255), app_dashboard_url VARCHAR(255), jwt_private_key TEXT);
CREATE TABLE user_app_connections_tb (id INT, buwana_id INT, client_id VARCHAR(255), status VARCHAR(50));
INSERT INTO apps_tb SET client_id = 'test-app', app_domain = 'example.org';
INSERT INTO user_app_connections_tb VALUES (1, 102, 'test-app', 'registered');
