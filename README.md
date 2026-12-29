# Assignment Management and Grading System (AMGS)

**Institution:** Federal Polytechnic of Oil and Gas, Bonny  
**Project Level:** ND Project  
**Specification:** SRS Version 1.1 (21 December 2026)

## Technology Stack
- **Backend:** Core PHP 8.x (`declare(strict_types=1)`) + PDO prepared statements
- **Frontend:** HTML5, Tailwind CSS (pre-compiled into `assets/css/app.css`), Vanilla JavaScript
- **Database:** MySQL 8.0+ / MariaDB 10.6+ (InnoDB, `utf8mb4_unicode_ci`)
- **Local Server:** Apache + MySQL via XAMPP
- **Build Tooling (optional):** Node.js is used *only* to recompile Tailwind CSS assets (`npm run build:css`). It is **not** the application backend.

## Quick Setup (XAMPP)
1. Copy the `assignment-management-system/` folder into your XAMPP `htdocs` directory.
2. Start **Apache** and **MySQL** in the XAMPP Control Panel.
3. Create a MySQL database named `amgs_fpog` (utf8mb4_unicode_ci).
4. Import the schema and safe starter seed:
   - `database/schema.sql`
   - `database/seed.sql` (no real PII, no plaintext passwords, **no assumed ND1 format**)
5. Configure database credentials:
   - **Recommended (outside web root):** Create `../amgs_db_config.php` or set env var `AMGS_DB_CONFIG` pointing to your credential file.
   - **Local dev fallback:** Copy `config/database.local.example.php` to `config/database.local.php` (gitignored) and enter your MySQL credentials.
6. Create the initial Administrator account securely from the command line:
   ```bash
   php setup.php
   ```
   *(Refuses to run in a web browser or if an admin already exists.)*
7. Open `http://localhost/assignment-management-system/` in your browser.

See [docs/SETUP.md](docs/SETUP.md) for full deployment guidance and [docs/BACKUP_RESTORE.md](docs/BACKUP_RESTORE.md) for backup/recovery steps.

## Key Implemented Rules (SRS v1.1)
- **Roles:** Administrator, Lecturer, and Student with strict RBAC and ownership/enrolment scoping.
- **Configurable Identifier Formats (zero hard-coded patterns):**
  - Lecturer Staff ID seeded as `FPOG/REG/PF/XXX` (active).
  - ND2 Matriculation seeded as `ND2025/1010/XXX` (active, session-dependent first segment).
  - **ND1 Matriculation is intentionally unconfigured** until officially confirmed by the institution.
  - Format edits never rewrite existing identifiers; all changes are logged with actor, timestamp, old/new values, and reason.
  - Concurrency-safe auto-generation uses InnoDB `SELECT ... FOR UPDATE` inside a transaction.
- **Bulk CSV Import:** Two-stage validate/preview → confirm import for lecturers and students. Blocks password columns; detects in-file and database duplicates; safe on re-upload; issues one-time hashed activation links.
- **Strict Server-Side Deadlines:** All timestamps are stored in **UTC** and displayed in `Africa/Lagos` (configurable). Final submissions and draft edits are rejected **at or after** the server deadline (`server_now >= deadline_at`). No per-student late override exists. Institutional deadline amendments are logged in `deadline_amendments`.
- **Hybrid Grading:** Rule-based auto-marking (exact MCQ/T-F, normalized/keyword/numeric-tolerance fill-in-the-blank & short answer) with no paid AI API. Subjective answers route to lecturers with rubrics. Original `auto_score` is preserved on adjustment, and `grading_history` records every change.
- **Publication Gate:** Students cannot view scores or feedback until the lecturer explicitly approves and publishes (`submission_status = 'results_published'`).
- **Protected Uploads:** Extensions and `finfo` MIME types are validated server-side, stored with random UUID filenames under `.htaccess`-protected `uploads/`, and served solely via `download.php` with RBAC checks.
- **Deadline Reminders:** In-application reminders are sent at configurable windows before closure (default 48, 24 and 1 hour). Run `php cron/send-reminders.php` on a schedule (see [docs/SETUP.md](docs/SETUP.md)). Each student receives at most one reminder per window.
- **Password Reset Requests:** Users can request a reset from the login page. Administrators are notified in-app and issue a single-use reset link from **User Accounts**.
- **Reports:** Administrators filter the students report by level, department, programme, session and status, and view assignment/result and system activity summaries. Lecturers see submission rates, marks distribution, average, highest/lowest scores and pass rate. All reports export to CSV and print.
- **Course Allocations:** Students see every course they are enrolled in and the lecturers assigned to each course under **My Courses**. Lecturers see all their assigned courses under **My Courses** and every student offering each course under **My Students**.
- **Continuous Assessment (CA) Gradebook:** Overall CA is 40 marks. In **CA Gradebook**, each lecturer sets the marks weight for the Assignments component and for any number of manual class activities (tests, class work, etc.); weights cannot exceed 40. Assignment CA marks come automatically from published results, scaled to the weight the lecturer set. The lecturer enters scores for tests and other class activities done outside the system. One table shows every student's score for each assignment and activity, the CA total out of 40, percentage and letter grade (A 70–100, B 60–69, C 50–59, D 45–49, E 40–44, F 0–39).
- **Controlled Question Editing:** Lecturers can edit questions before or after publication. Edits after student work begins are recorded in `assignment_revisions` and audit logs. Questions with student answers or grades cannot be deleted.
- **Visual Identity:** Exact navy-blue design tokens (`#101D35`, `#263B60`, `#D2DCEC`, `#34445D`), responsive layouts, print-friendly receipts/reports, and persisted Light/Dark mode.

## Rebuilding Tailwind CSS (Optional)
If you edit CSS classes in PHP/JS templates:
```bash
npm install
npm run build:css
```

## Deadline Reminders (Scheduler)
Reminders are generated from the authoritative UTC server clock and stored as in-app notifications.
Run the job every 15–60 minutes:
```bash
php cron/send-reminders.php
```
Reminder windows and the on/off switch are managed in **System Settings**. Existing databases created before this enhancement must run `database/migrations/2026_12_29_enhancements.sql` once.

## CA Gradebook Migration
Existing databases must also run `database/migrations/2026_12_29_grading_ca.sql` once. It adds `course_ca_components` and `course_ca_manual_scores`. It is safe to re-run.

## Verification
Run the automated syntax & logic verification suite:
```bash
php tests/smoke_test.php
```
