-- Dynamic PHP Portfolio CMS Database Schema
-- Database: portfolio_cms

CREATE DATABASE IF NOT EXISTS `portfolio_cms`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `portfolio_cms`;

SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS `rate_limits`;
DROP TABLE IF EXISTS `activity_logs`;
DROP TABLE IF EXISTS `articles`;
DROP TABLE IF EXISTS `template_configs`;
DROP TABLE IF EXISTS `contact_messages`;
DROP TABLE IF EXISTS `social_links`;
DROP TABLE IF EXISTS `certifications`;
DROP TABLE IF EXISTS `education`;
DROP TABLE IF EXISTS `experience`;
DROP TABLE IF EXISTS `project_images`;
DROP TABLE IF EXISTS `projects`;
DROP TABLE IF EXISTS `skills`;
DROP TABLE IF EXISTS `about`;
DROP TABLE IF EXISTS `hero`;
DROP TABLE IF EXISTS `site_settings`;
DROP TABLE IF EXISTS `portfolios`;
DROP TABLE IF EXISTS `admins`;

SET FOREIGN_KEY_CHECKS = 1;

-- 1. Admins Table
CREATE TABLE `admins` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `username` VARCHAR(60) NOT NULL UNIQUE,
  `email` VARCHAR(150) NOT NULL UNIQUE,
  `password_hash` VARCHAR(255) NOT NULL,
  `full_name` VARCHAR(120) NOT NULL DEFAULT 'Portfolio Admin',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 1b. Multi-User Portfolios Table
CREATE TABLE `portfolios` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `owner_name` VARCHAR(140) NOT NULL,
  `slug` VARCHAR(100) NOT NULL,
  `email` VARCHAR(160) NOT NULL DEFAULT '',
  `status` ENUM('draft', 'published') NOT NULL DEFAULT 'published',
  `published_at` DATETIME NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_portfolios_slug` (`slug`),
  UNIQUE KEY `uniq_portfolios_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Rate Limits Table
CREATE TABLE `rate_limits` (
  `rate_key` VARCHAR(64) NOT NULL,
  `hits` INT UNSIGNED NOT NULL DEFAULT 1,
  `expires_at` DATETIME NOT NULL,
  PRIMARY KEY (`rate_key`),
  INDEX `idx_rate_exp` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Site Settings Table
CREATE TABLE `site_settings` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL DEFAULT 1,
  `site_title` VARCHAR(180) NOT NULL,
  `site_description` TEXT NOT NULL,
  `logo_path` VARCHAR(255) NOT NULL DEFAULT 'assets/logo/logo-template.svg',
  `nav_pill_text` VARCHAR(80) NOT NULL DEFAULT 'Let''s Talk',
  `nav_pill_url` VARCHAR(255) NOT NULL DEFAULT '#contact',
  `contact_heading` VARCHAR(120) NOT NULL DEFAULT 'Contact',
  `contact_intro` TEXT NOT NULL,
  `contact_email` VARCHAR(150) NOT NULL,
  `contact_phone` VARCHAR(60) DEFAULT '',
  `contact_location` VARCHAR(150) DEFAULT '',
  `footer_copyright` VARCHAR(200) NOT NULL,
  `footer_note` TEXT NOT NULL,
  `show_skills` TINYINT(1) NOT NULL DEFAULT 1,
  `show_education` TINYINT(1) NOT NULL DEFAULT 1,
  `show_certifications` TINYINT(1) NOT NULL DEFAULT 1,
  `show_contact_form` TINYINT(1) NOT NULL DEFAULT 1,
  `active_template` VARCHAR(60) NOT NULL DEFAULT 'modern-folio',
  `ui_modern_default` TINYINT(1) NOT NULL DEFAULT 1,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  INDEX `idx_site_settings_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Hero Section Table
CREATE TABLE `hero` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL DEFAULT 1,
  `greeting_prefix` VARCHAR(80) NOT NULL DEFAULT 'Hello! I Am',
  `name` VARCHAR(120) NOT NULL,
  `tagline_prefix` VARCHAR(120) NOT NULL DEFAULT 'A Designer who',
  `headline_before` VARCHAR(120) NOT NULL DEFAULT 'Judges a book',
  `headline_connector` VARCHAR(60) NOT NULL DEFAULT 'by its',
  `headline_highlight` VARCHAR(80) NOT NULL DEFAULT 'cover',
  `headline_suffix` VARCHAR(20) NOT NULL DEFAULT '...',
  `subtitle` VARCHAR(255) NOT NULL,
  `typing_roles` TEXT NOT NULL COMMENT 'JSON array of roles for typing animation',
  `current_role_prefix` VARCHAR(180) NOT NULL DEFAULT 'Currently, I''m a Software Developer at',
  `current_company` VARCHAR(120) NOT NULL DEFAULT 'Your Company',
  `current_company_logo` VARCHAR(255) NOT NULL DEFAULT '',
  `intro_text` TEXT NOT NULL,
  `profile_image` VARCHAR(255) NOT NULL DEFAULT 'assets/images/me.png',
  `profile_glow_image` VARCHAR(255) NOT NULL DEFAULT 'assets/images/me-glow.png',
  `resume_path` VARCHAR(255) DEFAULT '',
  `cta_text` VARCHAR(80) DEFAULT '',
  `cta_url` VARCHAR(255) DEFAULT '',
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  INDEX `idx_hero_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. About Section Table
CREATE TABLE `about` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL DEFAULT 1,
  `headline_prefix` VARCHAR(180) NOT NULL DEFAULT 'I''m currently looking to join a',
  `headline_highlight` VARCHAR(120) NOT NULL DEFAULT 'cross-functional team',
  `headline_subtext` VARCHAR(255) NOT NULL DEFAULT 'that values improving people''s lives through accessible design',
  `description` TEXT NOT NULL,
  `profile_image` VARCHAR(255) DEFAULT '',
  `illustration_image` VARCHAR(255) NOT NULL DEFAULT 'assets/images/illustration.png',
  `education_summary` TEXT,
  `achievements` TEXT,
  `bio_nodes` LONGTEXT NULL,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  INDEX `idx_about_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Skills Table
CREATE TABLE `skills` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL DEFAULT 1,
  `name` VARCHAR(100) NOT NULL,
  `category` VARCHAR(80) NOT NULL DEFAULT 'Technical',
  `icon_path` VARCHAR(255) DEFAULT '',
  `proficiency` TINYINT UNSIGNED NOT NULL DEFAULT 85,
  `sort_order` INT NOT NULL DEFAULT 0,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  INDEX `idx_skills_order` (`sort_order`),
  INDEX `idx_skills_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Projects Table
CREATE TABLE `projects` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL DEFAULT 1,
  `title` VARCHAR(180) NOT NULL,
  `category` VARCHAR(80) NOT NULL DEFAULT 'UI/UX Design',
  `overview` VARCHAR(255) DEFAULT '',
  `description` TEXT NOT NULL,
  `thumbnail` VARCHAR(255) NOT NULL,
  `technologies` VARCHAR(255) DEFAULT '',
  `github_url` VARCHAR(255) DEFAULT '',
  `live_url` VARCHAR(255) DEFAULT '',
  `qr_code_path` VARCHAR(255) DEFAULT '',
  `is_featured` TINYINT(1) NOT NULL DEFAULT 1,
  `sort_order` INT NOT NULL DEFAULT 0,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  INDEX `idx_projects_order` (`sort_order`),
  INDEX `idx_projects_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Project Images Table
CREATE TABLE `project_images` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `project_id` INT UNSIGNED NOT NULL,
  `image_path` VARCHAR(255) NOT NULL,
  `caption` VARCHAR(180) DEFAULT '',
  `sort_order` INT NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  INDEX `idx_project_images_pid` (`project_id`),
  CONSTRAINT `fk_project_images_project`
    FOREIGN KEY (`project_id`) REFERENCES `projects`(`id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. Experience Table
CREATE TABLE `experience` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL DEFAULT 1,
  `title` VARCHAR(180) NOT NULL,
  `company_name` VARCHAR(120) DEFAULT '',
  `role` VARCHAR(120) DEFAULT '',
  `duration` VARCHAR(100) DEFAULT '',
  `description` TEXT NOT NULL,
  `logo_path` VARCHAR(255) NOT NULL DEFAULT 'assets/cards/card-1.png',
  `learn_more_url` VARCHAR(255) DEFAULT '#lab',
  `sort_order` INT NOT NULL DEFAULT 0,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  INDEX `idx_experience_order` (`sort_order`),
  INDEX `idx_experience_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. Education Table
CREATE TABLE `education` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL DEFAULT 1,
  `institution` VARCHAR(180) NOT NULL,
  `university` VARCHAR(180) DEFAULT '',
  `degree` VARCHAR(120) NOT NULL,
  `branch` VARCHAR(120) DEFAULT '',
  `academic_year` VARCHAR(60) NOT NULL,
  `grade` VARCHAR(60) DEFAULT '',
  `description` TEXT,
  `sort_order` INT NOT NULL DEFAULT 0,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  INDEX `idx_education_order` (`sort_order`),
  INDEX `idx_education_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 10. Certifications Table
CREATE TABLE `certifications` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL DEFAULT 1,
  `name` VARCHAR(180) NOT NULL,
  `issuing_org` VARCHAR(150) NOT NULL,
  `issue_date` VARCHAR(60) NOT NULL,
  `credential_url` VARCHAR(255) DEFAULT '',
  `file_path` VARCHAR(255) DEFAULT '',
  `file_type` VARCHAR(20) DEFAULT 'image',
  `sort_order` INT NOT NULL DEFAULT 0,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  INDEX `idx_certifications_order` (`sort_order`),
  INDEX `idx_certifications_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 11. Social Links Table
CREATE TABLE `social_links` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL DEFAULT 1,
  `platform` VARCHAR(60) NOT NULL,
  `url` VARCHAR(255) NOT NULL,
  `icon_path` VARCHAR(255) DEFAULT '',
  `icon_key` VARCHAR(40) DEFAULT 'globe',
  `sort_order` INT NOT NULL DEFAULT 0,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  INDEX `idx_social_order` (`sort_order`),
  INDEX `idx_social_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 12. Contact Messages Table
CREATE TABLE `contact_messages` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL DEFAULT 1,
  `sender_name` VARCHAR(120) NOT NULL,
  `sender_email` VARCHAR(150) NOT NULL,
  `subject` VARCHAR(180) DEFAULT '',
  `message` TEXT NOT NULL,
  `is_read` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  INDEX `idx_messages_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 13. Activity Logs Table
CREATE TABLE `activity_logs` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `admin_id` INT UNSIGNED DEFAULT NULL,
  `action` VARCHAR(80) NOT NULL,
  `module` VARCHAR(80) NOT NULL,
  `details` VARCHAR(255) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  INDEX `idx_activity_created` (`created_at`),
  CONSTRAINT `fk_activity_admin`
    FOREIGN KEY (`admin_id`) REFERENCES `admins`(`id`)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 14. Template Configs Table (Template-specific appearance/layout stored separately from content)
CREATE TABLE `template_configs` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `template_id` VARCHAR(60) NOT NULL UNIQUE,
  `config_json` LONGTEXT NOT NULL,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 15. Articles / Blog Table
CREATE TABLE `articles` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `title` VARCHAR(200) NOT NULL,
  `summary` TEXT NOT NULL,
  `article_url` VARCHAR(255) DEFAULT '',
  `cover_image` VARCHAR(255) DEFAULT '',
  `reaction_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `is_featured` TINYINT(1) NOT NULL DEFAULT 0,
  `sort_order` INT NOT NULL DEFAULT 0,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  INDEX `idx_articles_order` (`sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- SEED DATA (Preserving Original Figma Portfolio Template)
-- ============================================================

-- Default Admin (admin / Admin@123)
INSERT INTO `admins` (`username`, `email`, `password_hash`, `full_name`) VALUES
('admin', 'admin@portfolio.local', '$2y$10$RhEO.C4JD2/CkIy3eAMUyOq5oXnvt7WoAQ1FmcsMjUiDKH4BHYFwG', 'Portfolio Admin');

-- Site Settings
INSERT INTO `site_settings` (
  `site_title`, `site_description`, `logo_path`, `nav_pill_text`, `nav_pill_url`,
  `contact_heading`, `contact_intro`, `contact_email`, `contact_phone`, `contact_location`,
  `footer_copyright`, `footer_note`, `show_skills`, `show_education`, `show_certifications`, `show_contact_form`
) VALUES (
  'Portfolio — Software Developer & UI/UX Designer',
  'Personal developer and UI/UX designer portfolio showcasing featured projects, work experience, skills, education, and certifications.',
  'assets/logo/logo-template.svg',
  'Let''s Talk',
  '#contact',
  'Contact',
  'I''m currently looking to join a cross-functional team that values improving people''s lives through accessible design, or have a project in mind? Let''s connect.',
  'hello@example.com',
  '+1 (555) 000-0000',
  'Your City, Country',
  '© 2026 Your Name. All rights reserved.',
  'Dynamic PHP Portfolio CMS — Upload your resume or manage sections from the Admin Dashboard.',
  1, 1, 1, 1
);

-- Hero Section (Neutral template placeholder copy)
INSERT INTO `hero` (
  `greeting_prefix`, `name`, `tagline_prefix`, `headline_before`, `headline_connector`,
  `headline_highlight`, `headline_suffix`, `subtitle`, `typing_roles`,
  `current_role_prefix`, `current_company`, `current_company_logo`, `intro_text`,
  `profile_image`, `profile_glow_image`, `resume_path`, `cta_text`, `cta_url`
) VALUES (
  'Hello! I Am',
  'Your Name',
  'A Designer who',
  'Judges a book',
  'by its',
  'cover',
  '...',
  'Because if the cover does not impress you what else can?',
  '["Software Developer","Full-Stack Engineer","UI/UX Designer"]',
  'Currently, I''m a Software Developer at',
  'Tech Studio',
  '',
  'A self-driven software developer and UI/UX designer crafting meaningful, accessible digital products that create an equilibrium between user needs and business goals.',
  'assets/images/me.png',
  'assets/images/me-glow.png',
  '',
  '',
  ''
);

-- About Section
INSERT INTO `about` (
  `headline_prefix`, `headline_highlight`, `headline_subtext`,
  `description`, `profile_image`, `illustration_image`, `education_summary`, `achievements`
) VALUES (
  'I''m currently looking to join a',
  'cross-functional team',
  'that values improving people''s lives through accessible design',
  'Passionate about crafting accessible, human-centered interfaces and scalable full-stack web & mobile applications. Update this section manually or auto-fill it directly from your resume in the Admin Dashboard.',
  'assets/images/me.png',
  'assets/images/illustration.png',
  'Bachelor''s Degree in Computer Science & Engineering',
  'Upload your resume in the Admin Dashboard to automatically populate your achievements, projects, and experience.'
);

-- Work Experience (Neutral placeholder cards preserving exact 4-card grid)
INSERT INTO `experience` (`title`, `company_name`, `role`, `duration`, `description`, `logo_path`, `learn_more_url`, `sort_order`, `is_active`) VALUES
('Full-Stack Web Platform', 'Tech Studio', 'Software Developer', '2024 - Present', 'Architected and shipped responsive web applications, REST APIs, and database-driven dashboards with modern frontend frameworks and clean backend services.', 'assets/cards/card-1.png', '#lab', 1, 1),
('Mobile Companion App', 'AppWorks', 'Mobile Developer', '2023 - 2024', 'Built cross-platform mobile interfaces focused on intuitive navigation, offline resilience, and seamless API synchronization.', 'assets/cards/card-2.png', '#lab', 2, 1),
('AI Workflow Automation', 'CloudLab', 'Product Engineer', '2023 - 2024', 'Designed automated workflow pipelines and interactive analytics dashboards to streamline repetitive operational tasks.', 'assets/cards/card-3.png', '#lab', 3, 1),
('Cloud File & Collaboration Suite', 'DesignHub', 'UI/UX Developer', '2022 - 2023', 'Created modular design systems and secure file-sharing experiences with a focus on accessibility and fast performance.', 'assets/cards/card-4.png', '#lab', 4, 1);

-- Projects (Neutral placeholder projects preserving exact alternating layout)
INSERT INTO `projects` (`title`, `category`, `overview`, `description`, `thumbnail`, `technologies`, `github_url`, `live_url`, `is_featured`, `sort_order`, `is_active`) VALUES
('AI Assistant Web Platform', 'Featured Project', 'Modern dark-themed AI web interface with interactive workflows.', 'A sleek, dark-themed AI web application concept featuring clean visual hierarchy, responsive components, and seamless user flows. Replace or add your own projects manually or by importing your resume in the Admin Dashboard.', 'assets/projects/project-1.png', 'PHP, MySQL, JavaScript, CSS3, Figma', 'https://github.com/', 'https://example.com/', 1, 1, 1),
('Interactive Analytics Workspace', 'Featured Project', 'Immersive spatial dashboard concept for real-time team metrics.', 'A futuristic workspace dashboard built to unify attendance, project tracking, and productivity insights inside a clean glassmorphic interface.', 'assets/projects/project-2.png', 'React, TypeScript, UI/UX, Design Systems', 'https://github.com/', 'https://example.com/', 1, 2, 1);

INSERT INTO `project_images` (`project_id`, `image_path`, `caption`, `sort_order`) VALUES
(1, 'assets/projects/project-1.png', 'Project Showcase Preview 1', 1),
(2, 'assets/projects/project-2.png', 'Project Showcase Preview 2', 1);

-- Skills
INSERT INTO `skills` (`name`, `category`, `icon_path`, `proficiency`, `sort_order`, `is_active`) VALUES
('UI/UX Design & Figma', 'Design', '', 92, 1, 1),
('HTML5, CSS3 & Responsive UI', 'Frontend', '', 95, 2, 1),
('JavaScript / TypeScript', 'Languages', '', 90, 3, 1),
('PHP & MySQL', 'Backend', '', 90, 4, 1),
('React / Next.js', 'Frontend', '', 88, 5, 1),
('Git & REST APIs', 'Tools', '', 88, 6, 1);

-- Education
INSERT INTO `education` (`institution`, `university`, `degree`, `branch`, `academic_year`, `grade`, `description`, `sort_order`, `is_active`) VALUES
('Institute of Engineering & Technology', 'State University', 'Bachelor of Technology (B.Tech)', 'Computer Science', '2020 - 2024', '8.8 / 10 CGPA', 'Coursework in Software Engineering, Database Management Systems, Web Development, and Human-Computer Interaction.', 1, 1);

-- Certifications
INSERT INTO `certifications` (`name`, `issuing_org`, `issue_date`, `credential_url`, `file_path`, `file_type`, `sort_order`, `is_active`) VALUES
('Full-Stack Web Development Certificate', 'Certified Academy', '2024', 'https://example.com/', '', 'url', 1, 1),
('UI/UX Design Specialization', 'Design Institute', '2023', 'https://example.com/', '', 'url', 2, 1);

-- Social Links
INSERT INTO `social_links` (`platform`, `url`, `icon_path`, `icon_key`, `sort_order`, `is_active`) VALUES
('Instagram', 'https://instagram.com/', '', 'instagram', 1, 1),
('GitHub', 'https://github.com/', '', 'github', 2, 1),
('LinkedIn', 'https://linkedin.com/', '', 'linkedin', 3, 1);

-- Initial Activity Log
INSERT INTO `activity_logs` (`admin_id`, `action`, `module`, `details`) VALUES
(1, 'Initialize', 'System', 'Initialized Dynamic PHP Portfolio CMS template');

-- Articles Seed
INSERT INTO `articles` (`title`, `summary`, `article_url`, `cover_image`, `reaction_count`, `is_featured`, `sort_order`, `is_active`) VALUES
('Modern CSS Architecture & Responsive Patterns', 'Practical CSS custom properties, fluid typography, and accessible layout techniques for scalable web interfaces.', 'https://example.com/', 'templates/devsyedmohsin/assets/images/featured-blog.webp', 128, 1, 1, 1),
('Building Clean REST APIs in Core PHP', 'Structuring secure PDO queries, input validation, and JSON endpoints without heavy framework overhead.', 'https://example.com/', '', 64, 0, 2, 1),
('Web Accessibility Checklist for Developers', 'Keyboard navigation, focus traps, semantic landmarks, and color contrast tips every frontend developer can ship today.', 'https://example.com/', '', 92, 0, 3, 1),
('Optimizing Web Performance & Asset Loading', 'Preloading critical fonts, lazy-loading images, and minimizing layout shifts for fast page loads.', 'https://example.com/', '', 75, 0, 4, 1);
