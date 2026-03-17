-- Update demo account passwords with bcrypt hashes
-- admin123 hashed
UPDATE users SET password = '$2y$10$N9qo8uLOickgx2ZMRZoMy.2LjXQhgdUbpH8P3k.2Hj/K5eGgKhX6K' WHERE username = 'admin';

-- instructor123 hashed
UPDATE users SET password = '$2y$10$7s0pXGTKKhVqGnYH2YNHZ.xVVjQCT5lKx2c4F5N3Kj2x8QK6W0zJa' WHERE username = 'instructor';

-- student123 hashed
UPDATE users SET password = '$2y$10$TdJWtQsPVCxVu2/kqW/jv.z9wYSsUHf5kqP4QKOsVa1HqJ8DU5Jfe' WHERE username = 'student';
