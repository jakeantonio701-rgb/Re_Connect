CREATE DATABASE IF NOT EXISTS registrarconnect CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE registrarconnect;

CREATE TABLE IF NOT EXISTS users (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(150) NOT NULL,
    email VARCHAR(190) NOT NULL UNIQUE,
    student_no VARCHAR(60) NULL UNIQUE,
    profile_photo VARCHAR(40) NULL,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('student', 'registrar', 'admin') NOT NULL DEFAULT 'student',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS login_attempts (
    attempt_key CHAR(64) PRIMARY KEY,
    failed_attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
    locked_until DATETIME NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS document_types (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL UNIQUE,
    description VARCHAR(255) NOT NULL,
    icon_color VARCHAR(20) NOT NULL DEFAULT 'red',
    icon_symbol VARCHAR(10) NOT NULL DEFAULT '▤',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    sort_order INT NOT NULL DEFAULT 0
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS document_requests (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id BIGINT UNSIGNED NOT NULL,
    document_type_id INT UNSIGNED NOT NULL,
    purpose VARCHAR(100) NOT NULL,
    academic_period VARCHAR(100) NULL,
    student_remarks TEXT NULL,
    registrar_remarks VARCHAR(2000) NULL,
    status ENUM('Pending', 'Under Review', 'Processing', 'Ready for Release', 'Completed', 'Rejected') NOT NULL DEFAULT 'Pending',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_request_student FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT fk_request_document FOREIGN KEY (document_type_id) REFERENCES document_types(id),
    INDEX idx_request_status_created (status, created_at),
    INDEX idx_request_student_created (student_id, created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS request_status_history (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    request_id BIGINT UNSIGNED NOT NULL,
    changed_by BIGINT UNSIGNED NULL,
    old_status VARCHAR(40) NULL,
    new_status VARCHAR(40) NOT NULL,
    remarks VARCHAR(2000) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_history_request FOREIGN KEY (request_id) REFERENCES document_requests(id) ON DELETE CASCADE,
    CONSTRAINT fk_history_user FOREIGN KEY (changed_by) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_history_request_created (request_id, created_at)
) ENGINE=InnoDB;

INSERT IGNORE INTO document_types (name, description, icon_color, icon_symbol, sort_order) VALUES
    ('Certificate of Enrollment', 'Official proof of your current enrollment status.', 'blue', '▤', 1),
    ('Certificate of Grades', 'Certified copy of grades for a selected term.', 'green', '✓', 2),
    ('Transcript of Records', 'Complete record of courses and academic grades.', 'purple', '▤', 3),
    ('Good Moral Certificate', 'Certification of good conduct and character.', 'orange', '✦', 4),
    ('Other School Documents', 'Request certifications and other registrar records.', 'red', '＋', 5);

-- Local demonstration accounts only. Change or remove these before deployment.
INSERT IGNORE INTO users (full_name, email, student_no, password_hash, role) VALUES
    ('ReConnect Demo Registrar', 'registrar.demo@reconnect.local', NULL, '$2y$10$cXcJv7YKX14tfB5gvBwixOFO.PgSRpNBbKWVV9lm0It4msCvai2rO', 'registrar'),
    ('ReConnect Demo Student', 'student.demo@reconnect.local', 'DEMO-STU-001', '$2y$10$K6PVM/s/rmNi4/EfQ2zZ3OvRYg4RjLldJf4fZQv2G3H20NJ19iSA2', 'student');

INSERT IGNORE INTO users (full_name, email, student_no, password_hash, role)
SELECT 'ReConnect Demo Administrator', 'admin.demo@reconnect.local', NULL,
       '$2y$10$ljgPxNc16mlUNaDSIt2bXOlmuIzxNzDyHNEkiUyJT9f15ixxdiJ16', 'admin'
WHERE NOT EXISTS (SELECT 1 FROM users WHERE role = 'admin');
