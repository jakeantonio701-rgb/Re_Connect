USE registrarconnect;

ALTER TABLE users
    MODIFY role ENUM('student', 'registrar', 'admin', 'staff') NOT NULL DEFAULT 'student';

UPDATE users SET role = 'registrar' WHERE role = 'staff';

ALTER TABLE users
    MODIFY role ENUM('student', 'registrar', 'admin') NOT NULL DEFAULT 'student';
