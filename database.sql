-- JUFbook canonical schema (fresh install)
-- Target: MySQL 8+ / MariaDB 10.5+; charset utf8mb4.
-- Import this file INTO the database selected/created in your hosting panel.
-- It intentionally does not CREATE/USE a hard-coded database name, because
-- shared hosts commonly prefix database names (for example account_jufbook).
-- No default administrator password is embedded in source.

CREATE TABLE IF NOT EXISTS `admins` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `username` VARCHAR(50) NOT NULL UNIQUE,
    `email` VARCHAR(150) NOT NULL UNIQUE,
    `password_hash` VARCHAR(255) NOT NULL,
    `failed_logins` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    `lockout_until` DATETIME NULL,
    `session_version` INT UNSIGNED NOT NULL DEFAULT 0,
    `last_login_at` DATETIME NULL,
    `password_changed_at` DATETIME NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `users` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(100) NOT NULL,
    `email` VARCHAR(150) NOT NULL UNIQUE,
    `password_hash` VARCHAR(255) NOT NULL,
    `role` ENUM('reader','admin') NOT NULL DEFAULT 'reader',
    `account_status` ENUM('active','disabled') NOT NULL DEFAULT 'active',
    `failed_logins` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    `lockout_until` DATETIME NULL,
    `session_version` INT UNSIGNED NOT NULL DEFAULT 0,
    `last_login_at` DATETIME NULL,
    `password_changed_at` DATETIME NULL,
    `email_verified_at` DATETIME NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `email_verification_tokens` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `token_hash` CHAR(64) NOT NULL UNIQUE,
    `requested_ip_hash` CHAR(64) NOT NULL DEFAULT '',
    `expires_at` DATETIME NOT NULL,
    `used_at` DATETIME NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_email_verify_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    INDEX `idx_email_verify_user_time` (`user_id`,`created_at`),
    INDEX `idx_email_verify_expiry` (`expires_at`,`used_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `password_reset_tokens` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `token_hash` CHAR(64) NOT NULL UNIQUE,
    `requested_ip_hash` CHAR(64) NOT NULL DEFAULT '',
    `expires_at` DATETIME NOT NULL,
    `used_at` DATETIME NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_password_reset_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    INDEX `idx_password_reset_user_time` (`user_id`,`created_at`),
    INDEX `idx_password_reset_expiry` (`expires_at`,`used_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `categories` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name_bn` VARCHAR(100) NOT NULL,
    `slug` VARCHAR(100) NOT NULL UNIQUE,
    `theme_color` CHAR(7) NOT NULL DEFAULT '#2B231D',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `authors` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name_bn` VARCHAR(150) NOT NULL,
    `designation_bn` VARCHAR(150) DEFAULT 'লেখক ও সাহিত্যিক',
    `bio_bn` TEXT NULL,
    `is_top_author` TINYINT(1) NOT NULL DEFAULT 0,
    `is_indic` TINYINT(1) NOT NULL DEFAULT 0,
    `is_epic` TINYINT(1) NOT NULL DEFAULT 0,
    `photo` VARCHAR(255) NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_authors_name` (`name_bn`),
    INDEX `idx_authors_top` (`is_top_author`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `books` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `title_bn` VARCHAR(255) NOT NULL,
    `author_id` INT UNSIGNED NOT NULL,
    `category_id` INT UNSIGNED NOT NULL,
    `genre_tag_bn` VARCHAR(100) DEFAULT 'উপন্যাস',
    `short_desc_bn` TEXT NULL,
    `rating` DECIMAL(2,1) NOT NULL DEFAULT 5.0,
    `cover_image` VARCHAR(255) NULL,
    `theme_color` CHAR(7) NOT NULL DEFAULT '#1A2930',
    `is_new_release` TINYINT(1) NOT NULL DEFAULT 0,
    `is_featured` TINYINT(1) NOT NULL DEFAULT 0,
    `is_audiobook` TINYINT(1) NOT NULL DEFAULT 0,
    `is_premium` TINYINT(1) NOT NULL DEFAULT 0,
    `price` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `currency` CHAR(3) NOT NULL DEFAULT 'INR',
    `audio_duration_bn` VARCHAR(50) NULL,
    `audio_file_url` VARCHAR(500) NULL,
    `views_count` BIGINT UNSIGNED NOT NULL DEFAULT 0,
    `status` ENUM('published','draft') NOT NULL DEFAULT 'published',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_books_author` FOREIGN KEY (`author_id`) REFERENCES `authors` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_books_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    INDEX `idx_books_author` (`author_id`),
    INDEX `idx_books_category` (`category_id`),
    INDEX `idx_books_created` (`created_at`),
    INDEX `idx_books_featured` (`is_featured`),
    INDEX `idx_books_audio` (`is_audiobook`),
    INDEX `idx_books_premium` (`is_premium`,`status`),
    INDEX `idx_books_new` (`is_new_release`),
    INDEX `idx_books_title` (`title_bn`),
    INDEX `idx_books_status_created` (`status`,`created_at`,`id`),
    INDEX `idx_books_status_featured_created` (`status`,`is_featured`,`created_at`,`id`),
    INDEX `idx_books_status_audio_created` (`status`,`is_audiobook`,`created_at`,`id`),
    INDEX `idx_books_category_status_created` (`category_id`,`status`,`created_at`,`id`),
    INDEX `idx_books_author_status_created` (`author_id`,`status`,`created_at`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `chapters` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `book_id` INT UNSIGNED NOT NULL,
    `chapter_title_bn` VARCHAR(255) NOT NULL,
    `chapter_number` INT UNSIGNED NOT NULL,
    `content` LONGTEXT NOT NULL,
    `audio_file_url` VARCHAR(500) NULL,
    `status` ENUM('published','draft') NOT NULL DEFAULT 'published',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_chapters_book` FOREIGN KEY (`book_id`) REFERENCES `books` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    UNIQUE KEY `uq_book_chapter_number` (`book_id`,`chapter_number`),
    INDEX `idx_chapter_status` (`book_id`,`status`,`chapter_number`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `reviews` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `book_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NULL,
    `reviewer_name_bn` VARCHAR(100) NOT NULL DEFAULT 'পাঠক',
    `reviewer_location_bn` VARCHAR(120) NULL,
    `review_text_bn` TEXT NOT NULL,
    `status` ENUM('approved','pending') NOT NULL DEFAULT 'pending',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_reviews_book` FOREIGN KEY (`book_id`) REFERENCES `books` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_reviews_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    INDEX `idx_reviews_book_status` (`book_id`,`status`,`created_at`),
    INDEX `idx_reviews_status_created` (`status`,`created_at`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `testimonials` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_name_bn` VARCHAR(100) NOT NULL,
    `user_location_bn` VARCHAR(120) NOT NULL DEFAULT '',
    `review_bn` TEXT NOT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_testimonials_active` (`is_active`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `subscribers` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `email` VARCHAR(150) NOT NULL UNIQUE,
    `ip_address` VARCHAR(45) NOT NULL DEFAULT '',
    `subscribed_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_subscribers_ip_time` (`ip_address`,`subscribed_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `reading_history` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `book_id` INT UNSIGNED NOT NULL,
    `last_chapter_id` INT UNSIGNED NULL,
    `last_position_percent` DECIMAL(5,2) UNSIGNED NOT NULL DEFAULT 0.00,
    `started_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `completed_at` DATETIME NULL,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_history_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_history_book` FOREIGN KEY (`book_id`) REFERENCES `books` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_history_chapter` FOREIGN KEY (`last_chapter_id`) REFERENCES `chapters` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    UNIQUE KEY `uq_history_user_book` (`user_id`,`book_id`),
    INDEX `idx_history_recent` (`user_id`,`updated_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


CREATE TABLE IF NOT EXISTS `user_bookshelf` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `book_id` INT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_bookshelf_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_bookshelf_book` FOREIGN KEY (`book_id`) REFERENCES `books` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    UNIQUE KEY `uq_bookshelf_user_book` (`user_id`,`book_id`),
    INDEX `idx_bookshelf_recent` (`user_id`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


CREATE TABLE IF NOT EXISTS `user_author_follows` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `author_id` INT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_author_follow_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_author_follow_author` FOREIGN KEY (`author_id`) REFERENCES `authors` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    UNIQUE KEY `uq_author_follow_user_author` (`user_id`,`author_id`),
    INDEX `idx_author_follow_author` (`author_id`,`created_at`),
    INDEX `idx_author_follow_user` (`user_id`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;



CREATE TABLE IF NOT EXISTS `user_notifications` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `type` ENUM('release','review','system') NOT NULL DEFAULT 'system',
    `title_bn` VARCHAR(180) NOT NULL,
    `message_bn` VARCHAR(500) NOT NULL,
    `action_url` VARCHAR(500) NULL,
    `event_key` VARCHAR(190) NULL,
    `is_read` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `read_at` DATETIME NULL,
    CONSTRAINT `fk_notification_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    UNIQUE KEY `uq_notification_user_event` (`user_id`,`event_key`),
    INDEX `idx_notification_inbox` (`user_id`,`is_read`,`created_at`),
    INDEX `idx_notification_event` (`event_key`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `reader_bookmarks` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `book_id` INT UNSIGNED NOT NULL,
    `chapter_id` INT UNSIGNED NOT NULL,
    `position_percent` DECIMAL(5,2) UNSIGNED NOT NULL DEFAULT 0.00,
    `label_bn` VARCHAR(160) NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_bookmark_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_bookmark_book` FOREIGN KEY (`book_id`) REFERENCES `books` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_bookmark_chapter` FOREIGN KEY (`chapter_id`) REFERENCES `chapters` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    INDEX `idx_bookmark_chapter` (`user_id`,`chapter_id`,`position_percent`),
    INDEX `idx_bookmark_recent` (`user_id`,`updated_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `reader_highlights` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `book_id` INT UNSIGNED NOT NULL,
    `chapter_id` INT UNSIGNED NOT NULL,
    `start_offset` INT UNSIGNED NOT NULL,
    `end_offset` INT UNSIGNED NOT NULL,
    `selected_text` VARCHAR(1500) NOT NULL,
    `highlight_style` ENUM('amber','mint','rose') NOT NULL DEFAULT 'amber',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_highlight_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_highlight_book` FOREIGN KEY (`book_id`) REFERENCES `books` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_highlight_chapter` FOREIGN KEY (`chapter_id`) REFERENCES `chapters` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    INDEX `idx_highlight_chapter` (`user_id`,`chapter_id`,`start_offset`),
    INDEX `idx_highlight_recent` (`user_id`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


CREATE TABLE IF NOT EXISTS `contact_messages` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NULL,
    `name` VARCHAR(100) NOT NULL,
    `email` VARCHAR(150) NOT NULL,
    `subject` VARCHAR(180) NOT NULL,
    `message` TEXT NOT NULL,
    `ip_hash` CHAR(64) NOT NULL,
    `status` ENUM('new','read','replied','closed') NOT NULL DEFAULT 'new',
    `admin_reply` TEXT NULL,
    `replied_by_admin_id` INT UNSIGNED NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `read_at` DATETIME NULL,
    `replied_at` DATETIME NULL,
    CONSTRAINT `fk_contact_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    INDEX `idx_contact_status_created` (`status`,`created_at`),
    INDEX `idx_contact_ip_created` (`ip_hash`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `site_settings` (
    `setting_key` VARCHAR(80) PRIMARY KEY,
    `setting_value` TEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `site_analytics` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `page_url` VARCHAR(500) NOT NULL,
    `ip_address` VARCHAR(45) NOT NULL,
    `user_agent` VARCHAR(500) NOT NULL DEFAULT '',
    `visit_date` DATE NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_daily_page_visit` (`page_url`(191),`ip_address`,`visit_date`),
    INDEX `idx_analytics_date` (`visit_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hero_banners` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `badge_text_bn` VARCHAR(100) NOT NULL,
    `title_bn` VARCHAR(255) NOT NULL,
    `desc_bn` TEXT NOT NULL,
    `btn_text_bn` VARCHAR(100) NOT NULL,
    `btn_url` VARCHAR(500) NOT NULL,
    `bg_gradient` VARCHAR(255) NOT NULL,
    `book_title_bn` VARCHAR(255) NOT NULL,
    `author_name_bn` VARCHAR(255) NOT NULL,
    `genre_tag_bn` VARCHAR(100) NOT NULL,
    `theme_color` CHAR(7) NOT NULL DEFAULT '#1A2930',
    `sort_order` INT NOT NULL DEFAULT 0,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    INDEX `idx_hero_sort` (`is_active`,`sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ratings` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `book_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `rating` TINYINT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_ratings_book` FOREIGN KEY (`book_id`) REFERENCES `books` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_ratings_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    UNIQUE KEY `uq_rating_user_book` (`book_id`,`user_id`),
    CONSTRAINT `chk_rating_range` CHECK (`rating` BETWEEN 1 AND 5)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `purchases` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `book_id` INT UNSIGNED NOT NULL,
    `payment_status` VARCHAR(50) NOT NULL DEFAULT 'pending',
    `transaction_id` VARCHAR(150) NULL,
    `amount_paid` DECIMAL(10,2) NULL,
    `refunded_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `currency` CHAR(3) NOT NULL DEFAULT 'INR',
    `payment_provider` VARCHAR(50) NULL,
    `provider_order_id` VARCHAR(100) NULL,
    `provider_payment_id` VARCHAR(100) NULL,
    `provider_signature` VARCHAR(128) NULL,
    `provider_status` VARCHAR(50) NULL,
    `failure_reason` VARCHAR(500) NULL,
    `last_provider_sync_at` DATETIME NULL,
    `purchased_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_purchase_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_purchase_book` FOREIGN KEY (`book_id`) REFERENCES `books` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    INDEX `idx_purchase_user` (`user_id`,`purchased_at`),
    INDEX `idx_purchase_access` (`user_id`,`book_id`,`payment_status`),
    UNIQUE KEY `uq_purchase_provider_order` (`payment_provider`,`provider_order_id`),
    UNIQUE KEY `uq_purchase_provider_payment` (`payment_provider`,`provider_payment_id`),
    INDEX `idx_purchase_provider_status` (`payment_provider`,`payment_status`,`updated_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `payment_webhook_events` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `provider` VARCHAR(30) NOT NULL,
    `event_key` CHAR(64) NOT NULL,
    `event_type` VARCHAR(100) NOT NULL,
    `payload_json` LONGTEXT NOT NULL,
    `status` ENUM('queued','processing','processed','ignored','failed') NOT NULL DEFAULT 'queued',
    `signature_verified` TINYINT(1) NOT NULL DEFAULT 0,
    `attempts` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    `error_message` VARCHAR(500) NULL,
    `received_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `processed_at` DATETIME NULL,
    UNIQUE KEY `uq_payment_webhook_event` (`provider`,`event_key`),
    INDEX `idx_payment_webhook_queue` (`provider`,`status`,`id`),
    INDEX `idx_payment_webhook_type_time` (`event_type`,`received_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `admin_audit_logs` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `admin_id` INT UNSIGNED NULL,
    `action` VARCHAR(100) NOT NULL,
    `entity_type` VARCHAR(80) NULL,
    `entity_id` BIGINT UNSIGNED NULL,
    `ip_address` VARCHAR(45) NOT NULL DEFAULT '',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_audit_admin` FOREIGN KEY (`admin_id`) REFERENCES `admins` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    INDEX `idx_audit_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


CREATE TABLE IF NOT EXISTS `ai_assistant_usage` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `book_id` INT UNSIGNED NOT NULL,
    `chapter_id` INT UNSIGNED NULL,
    `question_hash` CHAR(64) NOT NULL,
    `status` ENUM('success','provider_error','rejected') NOT NULL DEFAULT 'success',
    `response_chars` INT UNSIGNED NOT NULL DEFAULT 0,
    `duration_ms` INT UNSIGNED NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_ai_usage_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_ai_usage_book` FOREIGN KEY (`book_id`) REFERENCES `books` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_ai_usage_chapter` FOREIGN KEY (`chapter_id`) REFERENCES `chapters` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    INDEX `idx_ai_user_daily` (`user_id`,`created_at`),
    INDEX `idx_ai_book_time` (`book_id`,`created_at`),
    INDEX `idx_ai_status_time` (`status`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `audio_play_sessions` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `session_token` CHAR(64) NOT NULL UNIQUE,
    `book_id` INT UNSIGNED NOT NULL,
    `chapter_id` INT UNSIGNED NULL,
    `user_id` INT UNSIGNED NULL,
    `visitor_hash` CHAR(64) NOT NULL,
    `source_type` ENUM('book','chapter') NOT NULL DEFAULT 'book',
    `user_agent` VARCHAR(500) NOT NULL DEFAULT '',
    `listened_seconds` INT UNSIGNED NOT NULL DEFAULT 0,
    `completed` TINYINT(1) NOT NULL DEFAULT 0,
    `started_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `last_ping_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `completed_at` DATETIME NULL,
    CONSTRAINT `fk_audio_session_book` FOREIGN KEY (`book_id`) REFERENCES `books` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_audio_session_chapter` FOREIGN KEY (`chapter_id`) REFERENCES `chapters` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_audio_session_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    INDEX `idx_audio_book_started` (`book_id`,`started_at`),
    INDEX `idx_audio_chapter_started` (`chapter_id`,`started_at`),
    INDEX `idx_audio_listener` (`visitor_hash`,`started_at`),
    INDEX `idx_audio_completed` (`book_id`,`completed`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `site_settings` (`setting_key`,`setting_value`) VALUES
('site_title','JUFbook'),
('site_tagline','প্রিমিয়াম বাংলা ই-বুক এবং অডিওবুক প্ল্যাটফর্ম।'),
('site_logo','assets/images/logo.png'),
('footer_tagline','প্রিমিয়াম বাংলা ই-বুক এবং অডিওবুক প্ল্যাটফর্ম।'),
('color_bg','#F8F5EE'),
('color_text','#1C1917'),
('color_muted','#6B5E54'),
('color_accent','#BA4E2C'),
('color_secondary','#0077B6'),
('color_surface','#FFFFFF'),
('color_border','#ECE5D8'),
('site_max_width','1220'),
('global_radius','16'),
('spacing_scale','1.00'),
('logo_height','100'),
('cover_style','editorial'),
('author_avatar_style','vector'),
('show_hero','1'),
('show_search','1'),
('show_author_cards','1'),
('show_audiobooks','1'),
('show_genres','1'),
('show_showcase','1'),
('show_new_releases','1'),
('show_author_follow','1'),
('show_testimonials','1'),
('show_newsletter','1'),
('hero_count','5'),
('showcase_per_page','20'),
('audiobook_limit','8'),
('new_release_limit','8'),
('author_limit','18'),
('testimonial_limit','8'),
('home_authors_title','Authors'),
('home_audiobook_title','Audiobook'),
('home_genres_title','Authors by Genres'),
('home_showcase_title','Books Showcase'),
('home_new_release_title','সদ্য প্রকাশিত'),
('home_follow_title','প্রিয় লেখকদের অনুসরণ করুন'),
('home_testimonial_title','যারা প্রতিদিন JUF-এ পড়েন'),
('search_placeholder','বই, লেখক বা জনরা খুঁজুন...'),
('primary_cta_text','পড়তে শুরু করুন'),
('secondary_cta_text','অডিওবুক শুনুন'),
('meta_title','JUFbook - বাংলা ই-বুক ও অডিওবুক'),
('meta_description','বাংলা ই-বুক, ক্লাসিক সাহিত্য ও অডিওবুক পড়ুন এবং শুনুন JUFbook-এ।'),
('contact_email','support@jufbook.com'),
('contact_rate_salt','jufbook-contact-v1'),
('smtp_host',''),
('smtp_port','587'),
('smtp_user',''),
('smtp_encryption','tls'),
('smtp_from_name','JUFbook'),
('smtp_from_email',''),
('require_email_verification','0'),
('newsletter_title','নতুন বই আর অফার সবার আগে পান'),
('newsletter_subtitle','প্রতি সপ্তাহে বাছাই করা বই আর পাঠক-প্রিয় লেখার আপডেট পাঠাই, ইমেইলে।'),
('copyright_text','© 2026 JUFbook Platform. সর্বস্বত্ব সংরক্ষিত।'),
('maintenance_mode','0'),
('anti_copy_protection','0'),
('reader_watermark','0'),
('font_reader','Tiro Bangla'),
('reader_font_size','19'),
('reader_line_height','1.95'),
('reader_content_width','760'),
('reader_default_theme','paper'),
('reader_zen_default','0'),
('free_chapter_limit','1'),
('allow_pdf_download','0'),
('ai_assistant_enabled','0'),
('ai_model',''),
('ai_daily_limit','20'),
('ai_context_chars','6000'),
('razorpay_enabled','0')
ON DUPLICATE KEY UPDATE `setting_value`=VALUES(`setting_value`);

INSERT INTO `categories` (`id`,`name_bn`,`slug`,`theme_color`) VALUES
(1,'উপন্যাস','novel','#1A2930'),
(2,'কবিতা','poetry','#8C3820'),
(3,'ইতিহাস','history','#223843'),
(4,'রহস্য ও রোমাঞ্চ','thriller','#402E32')
ON DUPLICATE KEY UPDATE `name_bn`=VALUES(`name_bn`), `theme_color`=VALUES(`theme_color`);

INSERT INTO `authors` (`id`,`name_bn`,`designation_bn`,`is_top_author`,`is_indic`,`is_epic`) VALUES
(1,'রবীন্দ্রনাথ ঠাকুর','বিশ্বকবি ও নোবেল বিজয়ী',1,1,1),
(2,'কাজী নজরুল ইসলাম','জাতীয় কবি ও বিদ্রোহী সাহিত্যিক',1,1,1),
(3,'শরৎচন্দ্র চট্টোপাধ্যায়','কথাশিল্পী',1,1,0),
(4,'বিভূতিভূষণ বন্দ্যোপাধ্যায়','কথাসাহিত্যিক',1,1,0),
(5,'হুমায়ূন আহমেদ','কথাসাহিত্যিক',1,0,0),
(6,'সুনীল গঙ্গোপাধ্যায়','কবি ও ঔপন্যাসিক',1,0,1),
(7,'মানিক বন্দ্যোপাধ্যায়','কথাসাহিত্যিক',0,1,0),
(8,'তারাশঙ্কর বন্দ্যোপাধ্যায়','সাহিত্যিক',0,1,1)
ON DUPLICATE KEY UPDATE `name_bn`=VALUES(`name_bn`), `designation_bn`=VALUES(`designation_bn`);

INSERT INTO `books` (`id`,`title_bn`,`author_id`,`category_id`,`genre_tag_bn`,`rating`,`theme_color`,`is_new_release`,`is_featured`) VALUES
(1,'গীতাঞ্জলি',1,2,'কাব্যগ্রন্থ',5.0,'#8C3820',1,1),
(2,'গোরা',1,1,'উপন্যাস',4.9,'#1A2930',1,1),
(3,'চোখের বালি',1,1,'সামাজিক উপন্যাস',4.8,'#402E32',1,1),
(4,'অগ্নিবীণা',2,2,'কাব্যসংকলন',5.0,'#8C3820',1,1),
(5,'মৃত্যুক্ষুধা',2,1,'উপন্যাস',4.7,'#223843',1,0),
(6,'দেবদাস',3,1,'রোমান্টিক ক্লাসিক',4.9,'#5C3D2E',0,0),
(7,'শ্রীকান্ত',3,1,'ভ্রমণ-উপন্যাস',5.0,'#1F3F35',0,0),
(8,'পথের পাঁচালী',4,1,'কালজয়ী ক্লাসিক',5.0,'#1F3F35',0,0),
(9,'অপরাজিত',4,1,'জীবনমুখী উপন্যাস',4.9,'#223843',0,0),
(10,'শঙ্খনীল কারাগার',5,1,'পারিবারিক ড্রামা',4.8,'#3D2B56',0,0),
(11,'নন্দিত নরকে',5,1,'মনস্তাত্ত্বিক উপন্যাস',4.8,'#402E32',0,0),
(12,'প্রথম আলো',6,3,'ঐতিহাসিক উপন্যাস',4.9,'#1A2930',0,0),
(13,'সেই সময়',6,3,'ইতিহাস-ভিত্তিক',5.0,'#8C3820',0,0),
(14,'পদ্মা নদীর মাঝি',7,1,'জীবনবাদী উপন্যাস',4.8,'#223843',0,0),
(15,'গণদেবতা',8,1,'মহাকাব্যিক উপন্যাস',4.9,'#5C3D2E',0,0)
ON DUPLICATE KEY UPDATE `title_bn`=VALUES(`title_bn`), `theme_color`=VALUES(`theme_color`);

INSERT INTO `testimonials` (`id`,`user_name_bn`,`user_location_bn`,`review_bn`,`is_active`) VALUES
(1,'সৌমেন চক্রবর্তী','কলকাতা, ভারত','JUFbook-এ ধ্রুপদী বাংলা সাহিত্যের সংগ্রহ ও পড়ার অভিজ্ঞতা অসাধারণ।',1),
(2,'আরিফ হোসেন','ঢাকা, বাংলাদেশ','প্রচ্ছদের উপস্থাপনা ও পড়ার অভিজ্ঞতা দারুণ লেগেছে।',1),
(3,'তনয়া মুখার্জী','শিলিগুড়ি, ভারত','সহজে পছন্দের লেখক ও বই খুঁজে পাওয়া যায়।',1)
ON DUPLICATE KEY UPDATE `review_bn`=VALUES(`review_bn`), `is_active`=VALUES(`is_active`);

INSERT INTO `hero_banners` (`id`,`badge_text_bn`,`title_bn`,`desc_bn`,`btn_text_bn`,`btn_url`,`bg_gradient`,`book_title_bn`,`author_name_bn`,`genre_tag_bn`,`theme_color`,`sort_order`) VALUES
(1,'— বিশেষ সংকলন —','বাঙালির অমর সাহিত্য সম্ভার','কালজয়ী উপন্যাস, কবিতা ও অডিওবুক পড়ুন একটি পরিচ্ছন্ন ডিজিটাল অভিজ্ঞতায়।','পড়তে শুরু করুন','#books-showcase-section','linear-gradient(135deg, #2B231D 0%, #171310 100%)','গীতাঞ্জলি','রবীন্দ্রনাথ ঠাকুর','কাব্যগ্রন্থ','#8C3820',1),
(2,'— অডিও লাইব্রেরি —','কানের ভেতর সাহিত্যের সুর','বাংলা সাহিত্যের নির্বাচিত অডিওবুক শুনুন।','অডিওবুক শুনুন','#audiobooks-section','linear-gradient(135deg, #1A2930 0%, #0D161A 100%)','পথের পাঁচালী','বিভূতিভূষণ বন্দ্যোপাধ্যায়','অডিওবুক','#1F3F35',2)
ON DUPLICATE KEY UPDATE `title_bn`=VALUES(`title_bn`), `sort_order`=VALUES(`sort_order`);

-- IMPORTANT: Create the first administrator through /admin/setup.php after import.
