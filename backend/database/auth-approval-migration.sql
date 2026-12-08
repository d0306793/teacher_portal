-- Run once, after importing the base schema into phpMyAdmin.
-- This migration does not drop tables or create accounts with default passwords.

USE school_teacher_portal_db;

ALTER TABLE users
    MODIFY username VARCHAR(100) NOT NULL,
    ADD COLUMN email VARCHAR(100) NULL AFTER username,
    ADD COLUMN account_status ENUM('Pending', 'Approved', 'Rejected')
        NOT NULL DEFAULT 'Pending' AFTER role,
    ADD COLUMN approved_by INT NULL AFTER account_status,
    ADD COLUMN approved_at DATETIME NULL AFTER approved_by,
    ADD COLUMN rejection_reason VARCHAR(255) NULL AFTER approved_at,
    ADD UNIQUE KEY uq_users_email (email),
    ADD KEY idx_users_status_role (account_status, role),
    ADD CONSTRAINT fk_users_approved_by
        FOREIGN KEY (approved_by) REFERENCES users(user_id)
        ON DELETE SET NULL;

-- Preserve access for accounts that existed before approval was introduced.
UPDATE users
SET account_status = 'Approved'
WHERE account_status = 'Pending';

CREATE TABLE auth_tokens (
    token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    user_id INT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expires_at DATETIME NOT NULL,
    revoked_at DATETIME NULL,
    PRIMARY KEY (token_hash),
    KEY idx_auth_tokens_user_expiry (user_id, expires_at),
    CONSTRAINT fk_auth_tokens_user
        FOREIGN KEY (user_id) REFERENCES users(user_id)
        ON DELETE CASCADE
) ENGINE=InnoDB;
