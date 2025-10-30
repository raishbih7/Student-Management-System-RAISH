# Student Management System (SMS13)

A comprehensive student management system for educational institutions with multiple user roles (Admin, Teacher, Student) and features for managing academic and administrative data.

## Features

- Multi-role user system (Admin, Teacher, Student)
- Student profile management
- Teacher profile and salary management
- Subject and marks management
- Attendance tracking
- Fee management
- Leave request system
- Profile update request system
- Notifications system

## Database Structure

The system uses MySQL database with the following tables:

- users: Basic user information and authentication
- students: Detailed student information
- teachers: Detailed teacher information
- subjects: Course subjects
- marks: Student marks and results
- fees: Student fee records
- salary_payments: Teacher salary records
- attendance: Student and teacher attendance
- leave_requests: Teacher leave management
- update_requests: Profile update requests
- notifications: System notifications

## Setup Instructions

1. Database Setup:
   ```bash
   # Import the database schema
   mysql -u your_username -p < sms13.sql
   ```

2. Default Admin Credentials:
   - Email: raishbih786@gmail.com
   - Password: admin123

3. Directory Structure:
   ```
   sms13/
   ├── assets/
   │   ├── css/
   │   ├── js/
   │   └── images/
   │       └── profile_photos/
   ├── includes/
   │   ├── config.php
   │   ├── functions.php
   │   └── db.php
   ├── admin/
   │   ├── dashboard.php
   │   ├── manage-students.php
   │   └── manage-teachers.php
   ├── teacher/
   │   ├── dashboard.php
   │   └── leave-request.php
   ├── student/
   │   ├── dashboard.php
   │   └── view-marks.php
   └── index.php
   ```

## Requirements

- PHP 7.4 or higher
- MySQL 5.7 or higher
- Apache/Nginx web server
- mod_rewrite enabled (for Apache)

## Departments

The system supports the following departments:
- MHA (Master of Hospital Administration)
- BCA (Bachelor of Computer Applications)
- BBA (Bachelor of Business Administration)
- MCA (Master of Computer Applications)
- MBA (Master of Business Administration)

## Security Features

- Password hashing using bcrypt
- SQL injection prevention
- XSS protection
- CSRF protection
- Session management
- Input validation

## User Types and Permissions

### Admin
- Manage all users
- Approve/reject requests
- Manage subjects
- View/manage attendance
- Handle fees and salary

### Teacher
- View assigned subjects
- Mark attendance
- Submit leave requests
- View salary status
- Update profile

### Student
- View marks
- Check attendance
- View fee status
- Update profile
- Submit update requests

## License

This project is proprietary and confidential. 