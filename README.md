# Student Attendance System with QR Code

A comprehensive web-based attendance management system using QR code technology.

## Project Structure

```
CUSTODIO-RBAC/
├── config/
│   └── db.php          # Database configuration
├── includes/
│   ├── init.php        # Initialization file
│   ├── header.php      # Navigation header
│   ├── footer.php      # Footer
│   └── functions.php   # Utility functions
├── pages/
│   ├── admin_dashboard.php
│   ├── instructor_dashboard.php
│   ├── student_dashboard.php
│   ├── manage_users.php
│   ├── manage_subjects.php
│   ├── manage_classes.php
│   ├── mark_attendance.php
│   ├── view_attendance.php
│   ├── student_qrcode.php
│   ├── student_attendance.php
│   └── generate_report.php
├── api/
│   ├── generate_pdf_report.php
│   ├── get_qr_code.php
│   └── scan_qr_code.php
├── assets/
│   ├── css/
│   │   └── style.css
│   └── js/
│       └── main.js
├── database/
│   └── attendance_system.sql
├── qrcodes/            # Generated QR code images
├── reports/            # Generated PDF reports
├── login.php
├── logout.php
├── index.php
└── unauthorized.php

```

## Installation

1. **Create Database**
   - Open phpMyAdmin
   - Import the SQL file: `database/attendance_system.sql`

2. **Configure Database**
   - Edit `config/db.php` with your database credentials
   - Default: localhost, root user, no password

3. **Access System**
   - Navigate to: `http://localhost/CUSTODIO-RBAC/`

## Demo Credentials

- **Admin**
  - Username: `admin`
  - Password: `admin123`

- **Instructor**
  - Username: `instructor`
  - Password: `instructor123`

- **Student**
  - Username: `student`
  - Password: `student123`

## Features

### Admin Features
- Manage user accounts (Create, Read, Update, Delete)
- Manage subjects/courses
- Manage classes
- View attendance records
- Generate PDF reports

### Instructor Features
- View assigned classes
- Mark student attendance
- Update attendance records
- View attendance reports
- Generate PDF reports

### Student Features
- View personal QR code
- Check attendance records
- View attendance percentage
- Track absences
- Receive absence warnings

## Database Schema

### Users Table
- Stores all system users (admin, instructors, students)
- Tracks user roles and credentials

### Subjects Table
- Contains course/subject information
- Created by admin

### Classes Table
- Links subjects with instructors
- Stores schedule information

### Students Table
- Extended information for student users
- Stores student numbers and contact info

### Attendance Table
- Records attendance status for each student per class per date
- Tracks present, absent, and late status

### QR Codes Table
- Stores QR code data for each student
- Used for quick check-in

## Attendance Rules

- Students receive a warning at 4 absences
- Maximum allowed absences: 5
- Attendance percentage calculated from present/total classes

## Technologies Used

- **Frontend**: HTML, CSS, JavaScript
- **Backend**: PHP
- **Database**: MySQL
- **QR Code**: QRCode.js library
- **PDF Generation**: HTML print functionality

## Notes

- All passwords are stored in plain text for demo purposes
- In production, use proper password hashing (password_hash, password_verify)
- PDF generation uses HTML output that can be printed to PDF
- For production, integrate mPDF or TCPDF library

## Future Enhancements

- Biometric integration
- Mobile app
- Email notifications
- Advanced reporting
- Mobile QR code scanner
- Real-time notifications
