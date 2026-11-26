USE registrarconnect;

ALTER TABLE users
    ADD COLUMN profile_photo VARCHAR(40) NULL AFTER student_no;
