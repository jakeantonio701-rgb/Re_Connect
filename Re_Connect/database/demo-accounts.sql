USE registrarconnect;

-- Local demonstration accounts only. Change or remove these before deployment.
INSERT IGNORE INTO users (full_name, email, student_no, password_hash, role) VALUES
    ('ReConnect Demo Registrar', 'registrar.demo@reconnect.local', NULL, '$2y$10$cXcJv7YKX14tfB5gvBwixOFO.PgSRpNBbKWVV9lm0It4msCvai2rO', 'registrar'),
    ('ReConnect Demo Student', 'student.demo@reconnect.local', 'DEMO-STU-001', '$2y$10$K6PVM/s/rmNi4/EfQ2zZ3OvRYg4RjLldJf4fZQv2G3H20NJ19iSA2', 'student');

-- Create the single demo administrator only when no administrator exists.
INSERT IGNORE INTO users (full_name, email, student_no, password_hash, role)
SELECT 'ReConnect Demo Administrator', 'admin.demo@reconnect.local', NULL,
       '$2y$10$ljgPxNc16mlUNaDSIt2bXOlmuIzxNzDyHNEkiUyJT9f15ixxdiJ16', 'admin'
WHERE NOT EXISTS (SELECT 1 FROM users WHERE role = 'admin');
