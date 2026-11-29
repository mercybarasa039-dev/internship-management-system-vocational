# Internship system setup

## Database

1. Back up any database you need to keep.
2. Import `internship_system_schema.sql` in phpMyAdmin. This is a **fresh-install script**: it drops and recreates the system tables in `internship_db`; existing records in those tables will be lost.
3. If MySQL credentials are different from the defaults, update `config.php`.
4. Create the first institutional administrator from a Windows command prompt. Set credentials only in the current process environment; do not put them in the repository:

   ```powershell
   $env:INTERN_ADMIN_NAME = "Institute Administrator"
   $env:INTERN_ADMIN_EMAIL = "admin@example.edu"
   $env:INTERN_ADMIN_PASSWORD = "use-a-unique-password-of-at-least-12-characters"
   & "C:\xampp\php\php.exe" "C:\xampp\htdocs\intern-system\web\backend\create_initial_admin.php"
   Remove-Item Env:INTERN_ADMIN_NAME, Env:INTERN_ADMIN_EMAIL, Env:INTERN_ADMIN_PASSWORD
   ```

   Adjust the XAMPP paths if your installation is elsewhere. The bootstrap script is command-line-only and refuses to create another administrator once one exists.

## Role workflow

- Students and workplace supervisors can self-register. New host organizations start as `pending`.
- The institutional administrator uses **Institution management and reports** to create departments, register verified host organizations, create department coordinators, verify pending organizations, and export institute-wide summaries.
- Workplace supervisors can post internship openings and review applications only after their organization is verified.
- Students may apply to multiple openings. A host's `accepted` decision means the placement was approved by that organization; it is not the final student placement.
- Students choose one host-approved application in **My Applications**. Only this selected placement appears in coordinator assignments, and the database enforces at most one selected placement per student.
- Coordinators and assessors must be assigned to their department. A coordinator can add multiple assessors to one placement. Each assessor can schedule on-site or virtual visits.
- Students check in/out daily and submit weekly logbooks with photo evidence. Rejected logbooks require feedback and can be revised with a new evidence image.
- Workplace supervisors review attendance and logbooks and submit workplace scores. Assessors can review records and submit academic scores. Department coordinators verify progress and sign off; sign-off requires no pending logbooks, both evaluation types, and enough approved hours to meet the student's required-hours target.

The interfaces use the roles **Institutional administrator**, **Department coordinator**, **Workplace supervisor**, **Assessor**, and **Student**. For compatibility with existing authentication code and stored records, the database/API still use `employer` for workplace supervisors and `lecturer` for assessors. New coordinator accounts created through the mobile academic setup are stored as the `coordinator` role.

## Evidence uploads

The API stores evidence under `web/backend/uploads/logbook-evidence`. Ensure Apache can write to this directory. The supplied `.htaccess` disables directory listings and blocks PHP-like files in the upload folder. Do not configure this folder to execute uploaded files.

## Mobile app

The Expo app uses the same PHP backend and session-based authentication. For a physical device, set `EXPO_PUBLIC_AUTH_API_URL` (and, if needed, `EXPO_PUBLIC_WEB_API_URL`) to the PHP server's LAN address instead of `localhost`. Configure the allowed mobile origin in `MOBILE_APP_ORIGINS` when the app is served from a non-local browser origin.
