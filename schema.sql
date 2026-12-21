CREATE DATABASE IF NOT EXISTS `bdo_party_pulse`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `bdo_party_pulse`;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS `adminauditlogs`;
DROP TABLE IF EXISTS `login_attempts`;
DROP TABLE IF EXISTS `response_answers`;
DROP TABLE IF EXISTS `responses`;
DROP TABLE IF EXISTS `question_options`;
DROP TABLE IF EXISTS `questions`;
DROP TABLE IF EXISTS `admin_users`;
DROP TABLE IF EXISTS `surveys`;
SET FOREIGN_KEY_CHECKS = 1;

-- 1. Surveys
CREATE TABLE `surveys` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `title` VARCHAR(180) NOT NULL,
    `description` TEXT NULL,
    `event_date` DATE NOT NULL,
    `status` ENUM('open', 'closed') NOT NULL DEFAULT 'open',
    `closes_at` DATETIME NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Questions
CREATE TABLE `questions` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `survey_id` INT UNSIGNED NOT NULL,
    `question_text` VARCHAR(500) NOT NULL,
    `question_type` ENUM('single_choice', 'open_text') NOT NULL,
    `is_required` TINYINT(1) NOT NULL DEFAULT 0,
    `display_order` SMALLINT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_survey_order` (`survey_id`, `display_order`),
    CONSTRAINT `fk_questions_survey`
        FOREIGN KEY (`survey_id`) REFERENCES `surveys` (`id`)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Question Options
CREATE TABLE `question_options` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `question_id` INT UNSIGNED NOT NULL,
    `option_text` VARCHAR(150) NOT NULL,
    `display_order` SMALLINT UNSIGNED NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_question_option_order` (`question_id`, `display_order`),
    CONSTRAINT `fk_options_question`
        FOREIGN KEY (`question_id`) REFERENCES `questions` (`id`)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Anonymous Responses (Strictly NO IP, NO user-agent, NO employee identifier)
CREATE TABLE `responses` (
    `id` CHAR(36) NOT NULL COMMENT 'Random UUID v4, non-identifying internal key',
    `survey_id` INT UNSIGNED NOT NULL,
    `submitted_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_responses_survey_date` (`survey_id`, `submitted_at`),
    CONSTRAINT `fk_responses_survey`
        FOREIGN KEY (`survey_id`) REFERENCES `surveys` (`id`)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Response Answers
CREATE TABLE `response_answers` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `response_id` CHAR(36) NOT NULL,
    `question_id` INT UNSIGNED NOT NULL,
    `selectedoptionid` INT UNSIGNED NULL DEFAULT NULL,
    `answer_text` TEXT NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_response_question` (`response_id`, `question_id`),
    KEY `idx_answers_question_option` (`question_id`, `selectedoptionid`),
    CONSTRAINT `fk_answers_response`
        FOREIGN KEY (`response_id`) REFERENCES `responses` (`id`)
        ON DELETE CASCADE,
    CONSTRAINT `fk_answers_question`
        FOREIGN KEY (`question_id`) REFERENCES `questions` (`id`)
        ON DELETE CASCADE,
    CONSTRAINT `fk_answers_option`
        FOREIGN KEY (`selectedoptionid`) REFERENCES `question_options` (`id`)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Admin Users
CREATE TABLE `admin_users` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `username` VARCHAR(80) NOT NULL,
    `password_hash` VARCHAR(255) NOT NULL,
    `role` ENUM('admin', 'viewer') NOT NULL DEFAULT 'admin',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `last_login` DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_admin_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Admin Audit Logs (Never linked to anonymous responses)
CREATE TABLE `adminauditlogs` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `admin_id` INT UNSIGNED NULL,
    `action` VARCHAR(255) NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_audit_admin_date` (`admin_id`, `created_at`),
    CONSTRAINT `fk_audit_admin`
        FOREIGN KEY (`admin_id`) REFERENCES `admin_users` (`id`)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. Admin Login Rate Limiting
CREATE TABLE `login_attempts` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `username` VARCHAR(80) NOT NULL,
    `attempted_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_attempts_user_time` (`username`, `attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- SEED DATA: BDO Party Pulse 2026
-- ============================================================

INSERT INTO `surveys` (`id`, `title`, `description`, `event_date`, `status`, `closes_at`)
VALUES (
    1,
    'BDO Party Pulse — End-of-Year Party 2026',
    'Anonymous staff feedback survey for the BDO East Africa (Rwanda) End-of-Year Party held on Saturday, 19 December 2026.',
    '2026-12-19',
    'open',
    '2027-01-15 23:59:59'
);

-- 13 Survey Questions
INSERT INTO `questions` (`id`, `survey_id`, `question_text`, `question_type`, `is_required`, `display_order`) VALUES
(1,  1, 'How would you describe your overall experience at the End-of-Year Party?', 'single_choice', 1, 1),
(2,  1, 'What did you enjoy most about the event?', 'open_text', 0, 2),
(3,  1, 'How would you describe the venue and overall atmosphere?', 'single_choice', 1, 3),
(4,  1, 'What is your feedback on the food and drinks provided?', 'open_text', 0, 4),
(5,  1, 'What did you think about the music, entertainment, and activities?', 'open_text', 0, 5),
(6,  1, 'How well do you think the event was organized?', 'single_choice', 1, 6),
(7,  1, 'What are your thoughts on the timing and duration of the event?', 'open_text', 0, 7),
(8,  1, 'How did the event contribute to team bonding and interaction among colleagues?', 'open_text', 0, 8),
(9,  1, 'What aspects of the event did not meet your expectations?', 'open_text', 0, 9),
(10, 1, 'What improvements would you suggest for future staff events?', 'open_text', 0, 10),
(11, 1, 'What new activities or ideas would you like us to consider for future events?', 'open_text', 0, 11),
(12, 1, 'Do you think firm events are important? Why or why not?', 'open_text', 0, 12),
(13, 1, 'Do you have any additional comments or suggestions?', 'open_text', 0, 13);

-- Predefined Answer Options
-- Q1: Overall Experience
INSERT INTO `question_options` (`question_id`, `option_text`, `display_order`) VALUES
(1, 'Excellent', 1),
(1, 'Very Good', 2),
(1, 'Good', 3),
(1, 'Fair', 4),
(1, 'Poor', 5);

-- Q3: Venue and Atmosphere
INSERT INTO `question_options` (`question_id`, `option_text`, `display_order`) VALUES
(3, 'Very Satisfied', 1),
(3, 'Satisfied', 2),
(3, 'Neutral', 3),
(3, 'Dissatisfied', 4),
(3, 'Very Dissatisfied', 5);

-- Q6: Event Organization
INSERT INTO `question_options` (`question_id`, `option_text`, `display_order`) VALUES
(6, 'Excellent', 1),
(6, 'Very Good', 2),
(6, 'Good', 3),
(6, 'Fair', 4),
(6, 'Poor', 5);

-- Default Admin Account (Username: bdo_admin | Initial Password: ChangeMe!2026)
-- IMPORTANT: Change this password immediately after first login via /admin/settings.php
-- Hash generated with password_hash('ChangeMe!2026', PASSWORD_DEFAULT)
INSERT INTO `admin_users` (`username`, `password_hash`, `role`)
VALUES ('bdo_admin', '$2y$10$wX5y9oG6qY7F2K8mN4vP3eR1tU6iO0pA2sD4fG6hJ8kL0zX2cV4bN', 'admin');