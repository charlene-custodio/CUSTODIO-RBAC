-- Create Database
CREATE DATABASE IF NOT EXISTS attendance_system;
USE attendance_system;

-- Users Table
CREATE TABLE IF NOT EXISTS users (
    user_id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    email VARCHAR(100),
    role ENUM('admin', 'instructor', 'student') NOT NULL,
    is_approved TINYINT(1) NOT NULL DEFAULT 1,
    first_name VARCHAR(100),
    last_name VARCHAR(100),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Subjects Table
CREATE TABLE IF NOT EXISTS subjects (
    subject_id INT AUTO_INCREMENT PRIMARY KEY,
    subject_name VARCHAR(100) NOT NULL,
    subject_code VARCHAR(50) UNIQUE NOT NULL,
    description TEXT,
    created_by INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (created_by) REFERENCES users(user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Classes Table
CREATE TABLE IF NOT EXISTS classes (
    class_id INT AUTO_INCREMENT PRIMARY KEY,
    class_name VARCHAR(100) NOT NULL,
    subject_id INT NOT NULL,
    instructor_id INT NOT NULL,
    schedule_day VARCHAR(20),
    schedule_time TIME,
    schedule_end_time TIME,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (subject_id) REFERENCES subjects(subject_id),
    FOREIGN KEY (instructor_id) REFERENCES users(user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Students Table
CREATE TABLE IF NOT EXISTS students (
    student_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL UNIQUE,
    student_number VARCHAR(50) UNIQUE NOT NULL,
    student_id_encrypted TEXT,
    enrollment_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Class Enrollments Table
CREATE TABLE IF NOT EXISTS class_enrollments (
    enrollment_id INT AUTO_INCREMENT PRIMARY KEY,
    class_id INT NOT NULL,
    student_id INT NOT NULL,
    enrolled_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (class_id) REFERENCES classes(class_id) ON DELETE CASCADE,
    FOREIGN KEY (student_id) REFERENCES students(student_id) ON DELETE CASCADE,
    UNIQUE KEY unique_enrollment (class_id, student_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- QR Codes Table
CREATE TABLE IF NOT EXISTS qr_codes (
    qr_id INT AUTO_INCREMENT PRIMARY KEY,
    student_id INT NOT NULL UNIQUE,
    qr_code_data VARCHAR(255) NOT NULL,
    qr_image_path VARCHAR(255),
    generated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (student_id) REFERENCES students(student_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Attendance Table
CREATE TABLE IF NOT EXISTS attendance (
    attendance_id INT AUTO_INCREMENT PRIMARY KEY,
    class_id INT NOT NULL,
    student_id INT NOT NULL,
    attendance_date DATE NOT NULL,
    status ENUM('present', 'absent', 'late') DEFAULT 'absent',
    marked_by INT,
    marked_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (class_id) REFERENCES classes(class_id),
    FOREIGN KEY (student_id) REFERENCES students(student_id),
    FOREIGN KEY (marked_by) REFERENCES users(user_id),
    UNIQUE KEY unique_attendance (class_id, student_id, attendance_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Module Permissions Table
CREATE TABLE IF NOT EXISTS module_permissions (
    permission_id INT AUTO_INCREMENT PRIMARY KEY,
    module_key VARCHAR(100) NOT NULL,
    role ENUM('instructor', 'student') NOT NULL,
    is_enabled TINYINT(1) NOT NULL DEFAULT 1,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_module_role (module_key, role)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Insert Demo Accounts
INSERT INTO users (username, password, email, role, is_approved, first_name, last_name) VALUES
('admin', '$2y$10$YourHashedPasswordHere', 'admin@system.com', 'admin', 1, 'System', 'Admin'),
('instructor', '$2y$10$YourHashedPasswordHere', 'instructor@system.com', 'instructor', 1, 'John', 'Doe'),
('student', '$2y$10$YourHashedPasswordHere', 'student@system.com', 'student', 1, 'Jane', 'Smith');

-- Insert Demo Subjects
INSERT INTO subjects (subject_name, subject_code, description, created_by) VALUES
('Web Development', 'CS101', 'Introduction to Web Development', 1),
('Database Management', 'CS102', 'Database Design and Management', 1);

-- Insert Demo Classes
INSERT INTO classes (class_name, subject_id, instructor_id, schedule_day, schedule_time) VALUES
('Web Dev - Morning', 1, 2, 'Monday', '09:00:00'),
('Database - Afternoon', 2, 2, 'Wednesday', '14:00:00');

-- Insert Demo Student
INSERT INTO students (user_id, student_number, student_id_encrypted) VALUES
(3, '2023-33421', NULL);

-- Insert Demo Enrollments
INSERT INTO class_enrollments (class_id, student_id) VALUES
(1, 1),
(2, 1);

-- Default Module Permissions
INSERT INTO module_permissions (module_key, role, is_enabled) VALUES
('attendance_management', 'instructor', 1),
('attendance_management', 'student', 0),
('view_attendance', 'instructor', 1),
('view_attendance', 'student', 1),
('generate_reports', 'instructor', 1),
('generate_reports', 'student', 0),
('qr_code', 'instructor', 0),
('qr_code', 'student', 1)
ON DUPLICATE KEY UPDATE module_key = VALUES(module_key);

-- Create Indexes for better performance
CREATE INDEX idx_user_role ON users(role);
CREATE INDEX idx_attendance_date ON attendance(attendance_date);
CREATE INDEX idx_class_subject ON classes(subject_id);
CREATE INDEX idx_enrollment_class ON class_enrollments(class_id);
