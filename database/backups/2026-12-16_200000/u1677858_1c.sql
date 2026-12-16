-- phpMyAdmin SQL Dump
-- version 5.2.1-1.el8
-- https://www.phpmyadmin.net/
--
-- Хост: localhost
-- Время создания: Дек 16 2026 г., 17:53
-- Версия сервера: 5.7.44-48
-- Версия PHP: 8.2.36

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- База данных: `u1677858_1c`
--

-- --------------------------------------------------------

--
-- Структура таблицы `connection_test`
--

CREATE TABLE `connection_test` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `source` varchar(32) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Структура таблицы `loyalty_cards_1c`
--

CREATE TABLE `loyalty_cards_1c` (
  `id` int(10) UNSIGNED NOT NULL,
  `card_guid` char(36) NOT NULL,
  `owner_guid` char(36) DEFAULT NULL,
  `user_id` int(11) DEFAULT NULL,
  `card_number` varchar(100) DEFAULT NULL,
  `barcode` varchar(100) DEFAULT NULL,
  `last_name` varchar(100) DEFAULT NULL,
  `first_name` varchar(100) DEFAULT NULL,
  `middle_name` varchar(100) DEFAULT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `birth_date` date DEFAULT NULL,
  `loyalty_program` varchar(150) DEFAULT NULL,
  `cashback_percent` decimal(5,2) DEFAULT NULL,
  `bonus_balance` decimal(15,2) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `linked_at` datetime DEFAULT NULL,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Структура таблицы `loyalty_card_reserve`
--

CREATE TABLE `loyalty_card_reserve` (
  `card_id` int(10) UNSIGNED NOT NULL,
  `state` enum('pending','ready','issued','blocked') NOT NULL DEFAULT 'pending',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `ready_at` datetime DEFAULT NULL,
  `issued_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Структура таблицы `loyalty_link_attempts`
--

CREATE TABLE `loyalty_link_attempts` (
  `user_id` int(11) NOT NULL,
  `window_started` datetime NOT NULL,
  `attempts` int(10) UNSIGNED NOT NULL DEFAULT '0'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Структура таблицы `loyalty_link_codes`
--

CREATE TABLE `loyalty_link_codes` (
  `card_id` int(10) UNSIGNED NOT NULL,
  `code_hash` binary(32) NOT NULL,
  `owner_guid` char(36) NOT NULL,
  `expires_at` datetime NOT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `consumed_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Структура таблицы `loyalty_link_global_limit`
--

CREATE TABLE `loyalty_link_global_limit` (
  `id` tinyint(3) UNSIGNED NOT NULL,
  `window_started` datetime NOT NULL,
  `attempts` int(10) UNSIGNED NOT NULL DEFAULT '0'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Структура таблицы `loyalty_link_log`
--

CREATE TABLE `loyalty_link_log` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `card_id` int(10) UNSIGNED DEFAULT NULL,
  `user_id` int(11) DEFAULT NULL,
  `event_type` varchar(32) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Структура таблицы `loyalty_profile_requests`
--

CREATE TABLE `loyalty_profile_requests` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `user_id` int(11) NOT NULL,
  `card_guid` char(36) NOT NULL,
  `owner_guid` char(36) NOT NULL,
  `old_data` json NOT NULL,
  `new_data` json NOT NULL,
  `status` enum('pending','approved','rejected','applied') NOT NULL DEFAULT 'pending',
  `open_user_id` int(11) DEFAULT NULL,
  `admin_id` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `decided_at` datetime DEFAULT NULL,
  `applied_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Структура таблицы `loyalty_receipts`
--

CREATE TABLE `loyalty_receipts` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `receipt_guid` char(36) COLLATE utf8mb4_unicode_ci NOT NULL,
  `receipt_number` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `receipt_date` datetime NOT NULL,
  `card_guid` char(36) COLLATE utf8mb4_unicode_ci NOT NULL,
  `card_number` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `owner_guid` char(36) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `owner_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `store_guid` char(36) COLLATE utf8mb4_unicode_ci NOT NULL,
  `store_name` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `bonus_accrued` decimal(15,2) NOT NULL DEFAULT '0.00',
  `bonus_spent` decimal(15,2) NOT NULL DEFAULT '0.00',
  `total_amount` decimal(15,2) NOT NULL DEFAULT '0.00',
  `tobacco_amount` decimal(15,2) NOT NULL DEFAULT '0.00',
  `eligible_amount` decimal(15,2) GENERATED ALWAYS AS ((`total_amount` - `tobacco_amount`)) STORED,
  `is_return` tinyint(1) NOT NULL DEFAULT '0',
  `is_cancelled` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `lottery_items_json` mediumtext COLLATE utf8mb4_unicode_ci
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Структура таблицы `loyalty_welcome_promos`
--

CREATE TABLE `loyalty_welcome_promos` (
  `user_id` int(11) NOT NULL,
  `card_id` int(10) UNSIGNED NOT NULL,
  `code` varchar(10) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `title` varchar(150) NOT NULL,
  `issued_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Структура таблицы `promo_batches`
--

CREATE TABLE `promo_batches` (
  `batch_id` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `payload_hash` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `code_count` int(10) UNSIGNED NOT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Структура таблицы `promo_codes`
--

CREATE TABLE `promo_codes` (
  `id` int(10) UNSIGNED NOT NULL,
  `code` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  `status` enum('active','reserved','used','disabled') NOT NULL DEFAULT 'active',
  `reservation_id` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `reserved_at` datetime DEFAULT NULL,
  `used_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `user_id` int(11) DEFAULT NULL,
  `valid_from` date DEFAULT NULL,
  `valid_until` date DEFAULT NULL,
  `promo_type` enum('gift','discount','gift_group','welcome_discount') DEFAULT NULL,
  `discount_percent` decimal(5,2) DEFAULT NULL,
  `product_sku` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `gift_quantity` decimal(10,3) DEFAULT NULL,
  `site_managed` tinyint(3) UNSIGNED NOT NULL DEFAULT '0',
  `product_group_guid` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `include_subgroups` tinyint(3) UNSIGNED NOT NULL DEFAULT '0',
  `excluded_product_guids` mediumtext CHARACTER SET ascii COLLATE ascii_bin,
  `template_guid` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `template_version` bigint(20) UNSIGNED DEFAULT NULL,
  `reserved_gift_quantity` decimal(10,3) DEFAULT NULL,
  `allowed_group_guids` text CHARACTER SET utf8mb4 COLLATE utf8mb4_bin,
  `excluded_group_guids` text CHARACTER SET utf8mb4 COLLATE utf8mb4_bin,
  `queue_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Структура таблицы `promo_group_policies`
--

CREATE TABLE `promo_group_policies` (
  `product_group_guid` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `excluded_product_guids` mediumtext CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Структура таблицы `promo_templates`
--

CREATE TABLE `promo_templates` (
  `template_guid` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `name` varchar(150) NOT NULL,
  `is_active` tinyint(3) UNSIGNED NOT NULL DEFAULT '0',
  `auto_replenish` tinyint(3) UNSIGNED NOT NULL DEFAULT '0',
  `min_stock` int(10) UNSIGNED NOT NULL DEFAULT '0',
  `target_stock` int(10) UNSIGNED NOT NULL DEFAULT '0',
  `current_version` bigint(20) UNSIGNED NOT NULL DEFAULT '0',
  `active_version` bigint(20) UNSIGNED DEFAULT NULL,
  `revision` bigint(20) UNSIGNED NOT NULL DEFAULT '0',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Структура таблицы `promo_template_versions`
--

CREATE TABLE `promo_template_versions` (
  `template_guid` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `template_version` bigint(20) UNSIGNED NOT NULL,
  `metadata_json` mediumtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  `metadata_hash` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

--
-- Индексы сохранённых таблиц
--

--
-- Индексы таблицы `connection_test`
--
ALTER TABLE `connection_test`
  ADD PRIMARY KEY (`id`);

--
-- Индексы таблицы `loyalty_cards_1c`
--
ALTER TABLE `loyalty_cards_1c`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uniq_card_guid` (`card_guid`),
  ADD UNIQUE KEY `uniq_user_id` (`user_id`),
  ADD KEY `idx_phone` (`phone`),
  ADD KEY `idx_barcode` (`barcode`),
  ADD KEY `idx_owner_guid` (`owner_guid`);

--
-- Индексы таблицы `loyalty_card_reserve`
--
ALTER TABLE `loyalty_card_reserve`
  ADD PRIMARY KEY (`card_id`),
  ADD KEY `idx_reserve_state` (`state`,`card_id`);

--
-- Индексы таблицы `loyalty_link_attempts`
--
ALTER TABLE `loyalty_link_attempts`
  ADD PRIMARY KEY (`user_id`);

--
-- Индексы таблицы `loyalty_link_codes`
--
ALTER TABLE `loyalty_link_codes`
  ADD PRIMARY KEY (`card_id`),
  ADD UNIQUE KEY `uniq_code_hash` (`code_hash`),
  ADD KEY `idx_expires` (`expires_at`);

--
-- Индексы таблицы `loyalty_link_global_limit`
--
ALTER TABLE `loyalty_link_global_limit`
  ADD PRIMARY KEY (`id`);

--
-- Индексы таблицы `loyalty_link_log`
--
ALTER TABLE `loyalty_link_log`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_card_time` (`card_id`,`created_at`),
  ADD KEY `idx_user_time` (`user_id`,`created_at`);

--
-- Индексы таблицы `loyalty_profile_requests`
--
ALTER TABLE `loyalty_profile_requests`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `one_open_request` (`open_user_id`),
  ADD KEY `user_history` (`user_id`,`id`),
  ADD KEY `status_idx` (`status`,`id`);

--
-- Индексы таблицы `loyalty_receipts`
--
ALTER TABLE `loyalty_receipts`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uniq_receipt_guid` (`receipt_guid`),
  ADD KEY `idx_card_date` (`card_guid`,`receipt_date`),
  ADD KEY `idx_owner_date` (`owner_guid`,`receipt_date`),
  ADD KEY `idx_store_date` (`store_guid`,`receipt_date`),
  ADD KEY `idx_receipt_date` (`receipt_date`);

--
-- Индексы таблицы `loyalty_welcome_promos`
--
ALTER TABLE `loyalty_welcome_promos`
  ADD PRIMARY KEY (`user_id`),
  ADD UNIQUE KEY `uniq_welcome_card` (`card_id`),
  ADD UNIQUE KEY `uniq_welcome_code` (`code`);

--
-- Индексы таблицы `promo_batches`
--
ALTER TABLE `promo_batches`
  ADD PRIMARY KEY (`batch_id`);

--
-- Индексы таблицы `promo_codes`
--
ALTER TABLE `promo_codes`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_promo_code` (`code`),
  ADD UNIQUE KEY `uq_reservation` (`reservation_id`),
  ADD KEY `ix_promo_user` (`user_id`),
  ADD KEY `ix_promo_site_group` (`site_managed`,`promo_type`,`product_group_guid`,`status`,`user_id`),
  ADD KEY `ix_promo_template_stock` (`template_guid`,`template_version`,`status`,`user_id`),
  ADD KEY `ix_promo_fifo` (`template_guid`,`template_version`,`status`,`user_id`,`queue_at`,`id`);

--
-- Индексы таблицы `promo_group_policies`
--
ALTER TABLE `promo_group_policies`
  ADD PRIMARY KEY (`product_group_guid`);

--
-- Индексы таблицы `promo_templates`
--
ALTER TABLE `promo_templates`
  ADD PRIMARY KEY (`template_guid`);

--
-- Индексы таблицы `promo_template_versions`
--
ALTER TABLE `promo_template_versions`
  ADD PRIMARY KEY (`template_guid`,`template_version`);

--
-- AUTO_INCREMENT для сохранённых таблиц
--

--
-- AUTO_INCREMENT для таблицы `connection_test`
--
ALTER TABLE `connection_test`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `loyalty_cards_1c`
--
ALTER TABLE `loyalty_cards_1c`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `loyalty_link_log`
--
ALTER TABLE `loyalty_link_log`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `loyalty_profile_requests`
--
ALTER TABLE `loyalty_profile_requests`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `loyalty_receipts`
--
ALTER TABLE `loyalty_receipts`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `promo_codes`
--
ALTER TABLE `promo_codes`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- Ограничения внешнего ключа сохраненных таблиц
--

--
-- Ограничения внешнего ключа таблицы `loyalty_card_reserve`
--
ALTER TABLE `loyalty_card_reserve`
  ADD CONSTRAINT `fk_reserve_card` FOREIGN KEY (`card_id`) REFERENCES `loyalty_cards_1c` (`id`);

--
-- Ограничения внешнего ключа таблицы `loyalty_link_codes`
--
ALTER TABLE `loyalty_link_codes`
  ADD CONSTRAINT `fk_loyalty_link_card` FOREIGN KEY (`card_id`) REFERENCES `loyalty_cards_1c` (`id`) ON DELETE CASCADE;

--
-- Ограничения внешнего ключа таблицы `loyalty_welcome_promos`
--
ALTER TABLE `loyalty_welcome_promos`
  ADD CONSTRAINT `fk_welcome_card` FOREIGN KEY (`card_id`) REFERENCES `loyalty_cards_1c` (`id`);

--
-- Ограничения внешнего ключа таблицы `promo_template_versions`
--
ALTER TABLE `promo_template_versions`
  ADD CONSTRAINT `fk_promo_template_versions_template` FOREIGN KEY (`template_guid`) REFERENCES `promo_templates` (`template_guid`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;