# ReConnect

ReConnect is a PHP and MySQL web app for Celtech College of Olongapo City students to request academic documents and track their progress, and for registrar staff to review and update requests.

## Run locally with XAMPP

1. Copy the project into a folder under `C:\xampp\htdocs` (for example, `C:\xampp\htdocs\Re_Connect`).
2. Start Apache and MySQL in the XAMPP Control Panel.
3. Import `database/stockflow.sql` using phpMyAdmin. It creates the `registrarconnect` database and required tables.
4. For an existing installation, run `database/upgrade-registrarconnect.sql`, `database/upgrade-login-throttle.sql`, and `database/upgrade-profile-photos.sql` once each in phpMyAdmin. To add local demo accounts, also run `database/demo-accounts.sql`.
5. Configure `DB_HOST`, `DB_NAME`, `DB_USER`, and `DB_PASSWORD` environment variables if your local MySQL connection differs. Defaults are `127.0.0.1`, `registrarconnect`, `root`, and an empty password.
6. Browse to `http://localhost/Re_Connect/` (replace `Re_Connect` with your folder name) and create a student account.

The app detects its URL path from its location under the web server document root. If needed, set `APP_URL` (for example, `/registrarconnect`) to override it.

## Accounts and roles

- Local demo logins (select the matching account type): **Administrator** `admin.demo@reconnect.local` / `RC_Admin_Demo_2026!`; **Staff** `registrar.demo@reconnect.local` / `RC_Staff_Demo_2026!`; **Student** `student.demo@reconnect.local` / `RC_Student_Demo_2026!`. The demo SQL creates only one administrator, and skips creating it if an administrator already exists. These are public demo credentials—never use them on a live or internet-accessible system; change or remove them before deployment.
- Public registration creates student accounts only. To authorize registrar staff, set the account's `role` to `registrar` in the `users` table. The first public account is not automatically granted staff privileges.
- The sign-in screen separates **Student** and **Staff** access and checks the account role against the selected path. Staff accounts are provisioned by an administrator; registrar staff can create student accounts from **Students**.
- Promote the institution's head registrar to `admin` in the `users` table. Administrators can add registrar accounts, disable or re-enable registrar access, and configure available document types from **System settings**. For example: `UPDATE users SET role = 'admin' WHERE email = 'head.registrar@school.edu';`
- Set `is_active` to `0` to disable an account; inactive accounts cannot sign in.
- Sign-in is rate-limited by email address and client IP: five failed password attempts trigger a five-minute lock. The limiter applies across browser sessions. For existing installations, run `database/upgrade-login-throttle.sql` once in phpMyAdmin.
- Every signed-in user can open **Profile** from the sidebar or their top-bar account name to view their details. Only an administrator can edit profile information and photos for student and staff accounts. Photos are limited to JPEG, PNG, or WebP, up to 5 MB and 3000 × 3000 pixels. Existing installations must run `database/upgrade-profile-photos.sql` before using this feature.

## Request workflow

Students submit a document type, student number, academic period when applicable, and purpose; their student number is saved to their account and must match on later requests. Students can review their own submissions and registrar notes. Staff see the complete request queue and move requests through review, processing, ready for release, and completed, or decline them with a required reason. Status and note changes are recorded in `request_status_history`. Staff can also create, edit, disable, and delete student portal accounts from **Students**; a student with request history is disabled instead of being deleted so the academic audit trail remains intact.

Document types are loaded from the active rows in `document_types`. Request statuses are Pending, Under Review, Processing, Ready for Release, Completed, and Rejected. Passwords are stored as PHP password hashes. Mutating forms use session CSRF tokens, database writes use prepared statements, student views are restricted to their own requests, and staff-only actions are role-checked.

## Interim database and future SIS connection

`database/stockflow.sql` is the complete standalone ReConnect database schema for this prototype. It creates the `registrarconnect` database and its app-owned tables (`users`, `document_types`, `document_requests`, `request_status_history`, and `login_attempts`), with sample document types but no school or student production records. Import it into a local/test MySQL instance to run ReConnect.

This schema is a temporary application database, not a replacement SIS schema. When Celtech provides its registrar database, keep a backup and do not overwrite that database with this file. First inspect the school's tables and permitted connection method, then map only the necessary student identity fields (such as student number and name) to ReConnect and choose a safe read-only integration or a reviewed import/migration. The current ReConnect request and history tables can remain app-owned. No live SIS connection is configured until the school's schema and access requirements are available.

## Scope boundaries

ReConnect records, organizes, and tracks document requests. The registrar remains responsible for verifying academic records and preparing, approving, signing, and releasing official documents. The initial system does not integrate with an existing student information system, collect online payments, send automated email or SMS notices, or issue digitally signed academic documents.
