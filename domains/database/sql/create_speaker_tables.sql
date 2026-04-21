-- =============================================
-- SQL สำหรับสร้างตาราง Speaker Sessions และ Events
-- รันคำสั่งนี้ใน phpMyAdmin หรือ MySQL Client
-- =============================================

-- =============================================
-- 1. สร้างตาราง speaker_sessions
-- =============================================
CREATE TABLE `speaker_sessions` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    `speaker_id` BIGINT UNSIGNED NOT NULL,
    `title` VARCHAR(255) NOT NULL COMMENT 'ชื่อหัวข้อ/Session',
    `description` TEXT NULL COMMENT 'รายละเอียด',
    `type` ENUM('workshop', 'lecture', 'webinar', 'training', 'other') NOT NULL DEFAULT 'lecture' COMMENT 'ประเภท',
    `session_date` DATETIME NOT NULL COMMENT 'วันที่จัด',
    `duration_minutes` INT NULL COMMENT 'ระยะเวลา (นาที)',
    `location` VARCHAR(255) NULL COMMENT 'สถานที่',
    `platform` VARCHAR(255) NULL COMMENT 'Platform (Zoom, Teams, On-site)',
    `attendees_count` INT NULL COMMENT 'จำนวนผู้เข้าร่วม',
    `recording_url` VARCHAR(255) NULL COMMENT 'ลิงก์บันทึกการสอน',
    `materials_url` VARCHAR(255) NULL COMMENT 'ลิงก์เอกสารประกอบ',
    `cover_image` VARCHAR(255) NULL COMMENT 'รูปปก',
    `status` ENUM('upcoming', 'completed', 'cancelled') NOT NULL DEFAULT 'upcoming' COMMENT 'สถานะ',
    `created_at` TIMESTAMP NULL,
    `updated_at` TIMESTAMP NULL,
    CONSTRAINT `speaker_sessions_speaker_id_foreign` FOREIGN KEY (`speaker_id`) REFERENCES `speakers` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =============================================
-- 2. สร้างตาราง speaker_events
-- =============================================
CREATE TABLE `speaker_events` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    `speaker_id` BIGINT UNSIGNED NOT NULL,
    `event_name` VARCHAR(255) NOT NULL COMMENT 'ชื่อ Event',
    `description` TEXT NULL COMMENT 'รายละเอียด',
    `role` ENUM('keynote', 'panelist', 'workshop_leader', 'moderator', 'guest', 'other') NOT NULL DEFAULT 'guest' COMMENT 'บทบาท',
    `session_title` VARCHAR(255) NULL COMMENT 'ชื่อ Session ที่พูด',
    `event_date` DATE NOT NULL COMMENT 'วันที่เริ่มงาน',
    `event_end_date` DATE NULL COMMENT 'วันสิ้นสุด',
    `location` VARCHAR(255) NULL COMMENT 'สถานที่/เมือง',
    `venue` VARCHAR(255) NULL COMMENT 'ชื่อสถานที่จัดงาน',
    `organizer` VARCHAR(255) NULL COMMENT 'ผู้จัดงาน',
    `event_url` VARCHAR(255) NULL COMMENT 'ลิงก์ไปงาน',
    `cover_image` VARCHAR(255) NULL COMMENT 'รูปปก',
    `photos` JSON NULL COMMENT 'รูปภาพจากงาน',
    `status` ENUM('upcoming', 'completed', 'cancelled') NOT NULL DEFAULT 'upcoming' COMMENT 'สถานะ',
    `created_at` TIMESTAMP NULL,
    `updated_at` TIMESTAMP NULL,
    CONSTRAINT `speaker_events_speaker_id_foreign` FOREIGN KEY (`speaker_id`) REFERENCES `speakers` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =============================================
-- เสร็จสิ้นการสร้างตาราง!
-- =============================================
