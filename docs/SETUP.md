# AMGS Setup & Deployment Guide

## 1. Local Development (XAMPP on Windows/Linux/macOS)
1. Install XAMPP with PHP 8.1+ and MySQL/MariaDB.
2. Confirm PHP extensions enabled in `php.ini`: `pdo_mysql`, `fileinfo`, `mbstring`, `openssl`, `intl`.
3. Place this folder at `<xampp>/htdocs/assignment-management-system/`.
4. Start Apache and MySQL.
5. In phpMyAdmin (or MySQL CLI), create database `amgs_fpog` with collation `utf8mb4_unicode_ci`:
   ```sql
   CREATE DATABASE amgs_fpog CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```
6. Import `database/schema.sql` followed by `database/seed.sql`.
7. Copy `config/database.local.example.php` to `config/database.local.php` and set your credentials.
8. Run `php setup.php` in terminal to securely create the first Administrator account.
9. Navigate to `http://localhost/assignment-management-system/`.

## 2. Production Hardening Recommendations
- Place DB credentials **outside** the web root and point the `AMGS_DB_CONFIG` environment variable to that file.
- Move the `uploads/` directory outside the web root (or verify Apache `AllowOverride All` is enabled so `.htaccess` denies direct HTTP access and disables PHP execution).
- Enable HTTPS so session cookies automatically gain the `Secure` flag.
- Verify `display_errors = Off` and `log_errors = On` in production `php.ini`.
- Ensure your server clock is synchronized with NTP (UTC). All deadlines depend on the server clock.

## 2.1 Deadline Reminder Scheduler (SRS §10.5)
Reminders are in-application notifications sent before an assignment closes. Windows default to `48,24,1` hours and are configured in **System Settings**.

- **Linux/macOS (cron)** — run every 30 minutes:
  ```cron
  */30 * * * * /usr/bin/php /path/to/assignment-management-system/cron/send-reminders.php >> /var/log/amgs-reminders.log 2>&1
  ```
- **Windows (XAMPP + Task Scheduler)** — create a task that runs every 30 minutes:
  ```
  C:\xampp\php\php.exe C:\xampp\htdocs\assignment-management-system\cron\send-reminders.php
  ```

The script is CLI-only, safe to re-run, and records each sent reminder in `deadline_reminders` so no student is reminded twice for the same window.

## 2.2 Upgrading an Existing Database
If the database was created from the earlier `schema.sql`, run the migration once:
```bash
mysql -u <db_user> -p amgs_fpog < database/migrations/2026_12_29_enhancements.sql
```
It adds `deadline_reminders`, `password_reset_requests` and the reminder settings. It is safe to re-run.

For the CA gradebook, run the second migration once:
```bash
mysql -u <db_user> -p amgs_fpog < database/migrations/2026_12_29_grading_ca.sql
```
It adds `course_ca_components` and `course_ca_manual_scores`. It is safe to re-run.

## 3. Initial Workflow After Login (Admin)
1. Review **Academic Sessions** (`2025/2026` seeded with `ND2025`).
2. Review **Identifier Formats** — confirm `FPOG/REG/PF/XXX` (Lecturer) and `ND2025/1010/XXX` (ND2). Configure **ND1** only after the official pattern is released.
3. Add or import **Lecturers** and **Students** via single registration or CSV bulk import. Share each user's one-time activation link securely.
4. Assign **Lecturers to Courses** and enrol **Students** into their courses for the active session/semester.
5. Students can then open **My Courses** to see their courses and assigned lecturers. Lecturers can open **My Courses** and **My Students** to see their courses and the students offering them.
6. Each lecturer opens **CA Gradebook**, allocates the 40 CA marks between the Assignments component and other class activities (tests, class work), and enters scores for activities done outside the system.
