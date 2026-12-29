-- The tables buwana2_accounts.php uses, from the live database's structure (exported December 29, 2026).
-- For tests only. people.sql fills them with made-up accounts.

CREATE TABLE `users_tb` (
  `buwana_id` int(11) NOT NULL,
  `open_id` varchar(255) DEFAULT NULL,
  `username` varchar(255) DEFAULT NULL,
  `first_name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `last_name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `full_name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `email` varchar(100) DEFAULT NULL,
  `password_hash` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `account_status` varchar(100) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `last_login` datetime DEFAULT NULL,
  `signup_timetaken` int(10) UNSIGNED DEFAULT NULL,
  `honeypotted` tinyint(1) DEFAULT NULL,
  `js_enabled_catch` tinyint(1) DEFAULT NULL COMMENT '1 if JS was enabled during signup, 0 if not',
  `bot_score` tinyint(3) UNSIGNED DEFAULT NULL,
  `role` varchar(255) NOT NULL DEFAULT 'user',
  `failed_login_attemptsXXX` int(11) DEFAULT 0,
  `password_reset_token` varchar(255) DEFAULT NULL,
  `password_reset_expires` datetime DEFAULT NULL,
  `password_last_reset_dt` datetime DEFAULT NULL,
  `is_two_factor_enabled` tinyint(1) NOT NULL DEFAULT 0,
  `brikcoin_balance` decimal(10,5) NOT NULL DEFAULT 0.00000,
  `gea_status` varchar(255) NOT NULL DEFAULT 'null',
  `terms_of_service` tinyint(1) NOT NULL DEFAULT 0,
  `notes` text NOT NULL DEFAULT 'null',
  `flagged` tinyint(1) NOT NULL DEFAULT 0,
  `suspended` tinyint(1) NOT NULL DEFAULT 0,
  `validation_credits` int(11) NOT NULL DEFAULT 3,
  `profile_pic` varchar(255) NOT NULL DEFAULT 'null',
  `country_id` int(11) DEFAULT NULL,
  `language_id` varchar(11) DEFAULT 'en',
  `earthen_newsletter_join` tinyint(1) DEFAULT 1,
  `legacy_unactivated` tinyint(1) NOT NULL DEFAULT 0,
  `login_count` smallint(6) NOT NULL DEFAULT 0,
  `birth_date` date DEFAULT NULL,
  `deleteable` tinyint(1) NOT NULL DEFAULT 1,
  `watershed_id` int(11) DEFAULT NULL,
  `continent_code` varchar(5) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `location_full` varchar(254) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `location_watershed` varchar(254) CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci DEFAULT NULL,
  `location_lat` decimal(10,8) DEFAULT NULL,
  `location_long` decimal(11,8) DEFAULT NULL,
  `community_id` int(11) DEFAULT NULL,
  `connected_app_ids` text DEFAULT NULL,
  `earthling_emoji` varchar(4) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `time_zone` varchar(50) NOT NULL DEFAULT 'Etc/GMT',
  `color_mode` varchar(5) NOT NULL DEFAULT 'light' COMMENT 'Canonical dark/light UI preference. Values: light | dark',
  `test_sent` tinyint(1) NOT NULL DEFAULT 0,
  `test_sent_date_time` datetime DEFAULT NULL,
  `validated` tinyint(1) NOT NULL DEFAULT 0,
  `processing` tinyint(1) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

ALTER TABLE `users_tb`
  ADD PRIMARY KEY (`buwana_id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `open_id` (`open_id`) USING BTREE,
  ADD KEY `users_tb_fk20` (`country_id`),
  ADD KEY `users_tb_fk22` (`language_id`),
  ADD KEY `idx_users_buwana_id` (`buwana_id`),
  ADD KEY `fk_user_watershed` (`watershed_id`),
  ADD KEY `fk_user_continent` (`continent_code`),
  ADD KEY `fk_users_community` (`community_id`);

ALTER TABLE `users_tb`
  MODIFY `buwana_id` int(11) NOT NULL AUTO_INCREMENT;

CREATE TABLE `credentials_tb` (
  `credential_id` int(11) NOT NULL,
  `buwana_id` int(11) NOT NULL,
  `credential_key` varchar(255) DEFAULT NULL,
  `credential_type` varchar(255) NOT NULL,
  `times_used` int(11) NOT NULL DEFAULT 0,
  `failed_password_count` int(11) NOT NULL DEFAULT 0,
  `failed_last_tm` datetime DEFAULT NULL,
  `last_login` datetime NOT NULL,
  `2fa_temp_code` varchar(6) DEFAULT NULL,
  `2fa_code_issued` datetime DEFAULT NULL,
  `2fa_issued_count` int(11) DEFAULT 0,
  `earthen_registered` tinyint(1) DEFAULT 0,
  `email_confirm_dt` datetime DEFAULT NULL,
  `activation_code` varchar(25) DEFAULT NULL
) ENGINE=MyISAM DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

ALTER TABLE `credentials_tb`
  ADD PRIMARY KEY (`credential_id`),
  ADD KEY `idx_credentials_buwana_id` (`buwana_id`);

ALTER TABLE `credentials_tb`
  MODIFY `credential_id` int(11) NOT NULL AUTO_INCREMENT;

CREATE TABLE `countries_tb` (
  `country_id` int(11) NOT NULL,
  `country_name` varchar(255) DEFAULT NULL,
  `country_population` int(11) NOT NULL,
  `country_plastic_consumption` decimal(15,2) NOT NULL,
  `per_capita_consumption` decimal(15,2) NOT NULL,
  `country_code` varchar(5) NOT NULL,
  `country_language` varchar(255) NOT NULL,
  `country_continent` varchar(100) DEFAULT NULL,
  `iso_alpha_2` char(2) DEFAULT NULL,
  `iso_alpha_3` char(3) DEFAULT NULL,
  `currency_code` char(3) DEFAULT NULL,
  `time_zone` varchar(100) DEFAULT NULL,
  `capital_city` varchar(255) DEFAULT NULL,
  `official_languages` text DEFAULT NULL,
  `internet_domain` varchar(10) DEFAULT NULL,
  `calling_code` varchar(10) DEFAULT NULL,
  `population_density` decimal(15,2) DEFAULT NULL,
  `area_sq_km` decimal(15,2) DEFAULT NULL,
  `gdp` decimal(15,2) DEFAULT NULL,
  `per_capita_data_year` year(4) DEFAULT NULL,
  `continent_code` varchar(5) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `countries_tb`
  ADD PRIMARY KEY (`country_id`),
  ADD KEY `country_name_index` (`country_name`),
  ADD KEY `country_code_index` (`country_code`),
  ADD KEY `fk_continent_code` (`continent_code`);

ALTER TABLE `countries_tb`
  MODIFY `country_id` int(11) NOT NULL AUTO_INCREMENT;

CREATE TABLE `languages_tb` (
  `language_id` varchar(10) NOT NULL,
  `language_name_en` varchar(255) NOT NULL,
  `language_name_id` varchar(255) DEFAULT NULL,
  `language_name_fr` varchar(255) DEFAULT NULL,
  `language_name_es` varchar(255) DEFAULT NULL,
  `languages_native_name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `lang_region` varchar(10) DEFAULT NULL,
  `language_code` varchar(10) NOT NULL,
  `country_code` varchar(2) DEFAULT NULL,
  `language_active` tinyint(1) DEFAULT 1,
  `text_direction` enum('LTR','RTL') DEFAULT 'LTR',
  `plural_forms` varchar(255) DEFAULT NULL,
  `date_format` varchar(20) DEFAULT NULL,
  `time_format` varchar(20) DEFAULT NULL,
  `currency_code` varchar(10) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `locale` varchar(10) DEFAULT NULL,
  `fallback_lang_id` varchar(10) DEFAULT NULL
) ENGINE=MyISAM DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

ALTER TABLE `languages_tb`
  ADD PRIMARY KEY (`language_id`),
  ADD KEY `fallback_lang_id` (`fallback_lang_id`);

CREATE TABLE `continents_tb` (
  `continent_code` varchar(5) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `continent_name` varchar(50) NOT NULL,
  `continent_name_en` varchar(50) NOT NULL,
  `continent_name_es` varchar(50) NOT NULL,
  `continent_name_fr` varchar(50) NOT NULL,
  `continent_name_id` varchar(50) NOT NULL,
  `number_of_countries` int(11) DEFAULT 0,
  `area_sq_km` decimal(15,2) DEFAULT NULL,
  `population` bigint(20) DEFAULT NULL,
  `description` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

ALTER TABLE `continents_tb`
  ADD PRIMARY KEY (`continent_code`);

CREATE TABLE `communities_tb` (
  `community_id` int(11) NOT NULL,
  `com_name` varchar(255) NOT NULL,
  `com_country` varchar(100) NOT NULL,
  `com_type` varchar(100) NOT NULL,
  `com_location_full` text DEFAULT NULL,
  `com_lang` varchar(50) NOT NULL,
  `com_status` varchar(50) DEFAULT 'active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `country_id` int(11) DEFAULT NULL
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

ALTER TABLE `communities_tb`
  ADD PRIMARY KEY (`community_id`),
  ADD UNIQUE KEY `com_name` (`com_name`) USING HASH,
  ADD KEY `fk_country_id` (`country_id`);

ALTER TABLE `communities_tb`
  MODIFY `community_id` int(11) NOT NULL AUTO_INCREMENT;

CREATE TABLE `watersheds_tb` (
  `watershed_id` int(11) NOT NULL,
  `watershed_name` varchar(255) NOT NULL,
  `watershed_name_en` varchar(255) NOT NULL,
  `watershed_name_fr` varchar(255) NOT NULL,
  `watershed_name_es` varchar(255) NOT NULL,
  `watershed_name_id` varchar(255) NOT NULL,
  `continent_code` varchar(5) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `area_sq_km` decimal(15,2) DEFAULT NULL,
  `main_rivers` text DEFAULT NULL,
  `population` int(11) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `average_rainfall_mm` decimal(8,2) DEFAULT NULL,
  `basin_type` enum('closed basin','river basin','lake basin','glacier basin','sea basin','ocean basin') DEFAULT 'river basin',
  `elevation_range_m` varchar(50) DEFAULT NULL,
  `biodiversity_index` decimal(5,2) DEFAULT NULL,
  `species_richness` int(11) DEFAULT NULL,
  `species_evenness` decimal(5,2) DEFAULT NULL,
  `simpsons_index` decimal(5,2) DEFAULT NULL,
  `shannon_wiener_index` decimal(5,2) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

ALTER TABLE `watersheds_tb`
  ADD PRIMARY KEY (`watershed_id`),
  ADD KEY `continent_code` (`continent_code`);

ALTER TABLE `watersheds_tb`
  MODIFY `watershed_id` int(11) NOT NULL AUTO_INCREMENT;
