-- Run once after the auth-approval-migration.sql has been applied.
USE school_teacher_portal_db;

ALTER TABLE users
    ADD COLUMN phone VARCHAR(20) NULL AFTER email;