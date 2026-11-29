# internship-management-system-vocational
## Here’s README-ready text you can copy and paste:

# Vocational Internship Management System

## Project description
The Vocational Internship Management System helps a vocational institute coordinate student internships from placement applications through final sign-off. It combines a PHP and MySQL web portal with a React Native mobile app built using Expo and TypeScript, both connected to a shared backend.

Students can browse internship openings, apply to multiple opportunities, choose one host-approved placement, record daily attendance, and submit weekly logbooks with photo evidence. Workplace supervisors can manage organization details, post openings after verification, review applications, monitor attendance and logbooks, and submit workplace evaluations. Assessors can be assigned to placements, schedule on-site or virtual visits, review student records, and provide academic evaluations. Department coordinators oversee placements, assign assessors, and sign off when required evaluations and approved hours are complete. Institutional administrators manage departments, organizations, coordinator accounts, and institute-wide reports.

## Languages and technologies

- **PHP** — web pages and backend API
- **TypeScript and JavaScript** — mobile app and interactive features
- **HTML and CSS** — web interface
- **SQL / MySQL** — database and schema
- **React Native, Expo, and Expo Router** — mobile app
- **XAMPP** — local Apache and MySQL development environment

## Main features

- **Students:** Browse openings, apply to multiple opportunities, select one host-approved placement, record daily attendance, and submit weekly logbooks with photo evidence.
- **Workplace supervisors:** Manage organization details, post openings after verification, review applications, monitor attendance and logbooks, and submit workplace evaluations.
- **Assessors:** Review student progress, schedule on-site or virtual visits, and submit academic evaluations.
- **Department coordinators:** Assign assessors, monitor placements, and sign off when required evaluations and approved hours are complete.
- **Institutional administrators:** Manage departments and organizations, verify hosts, create coordinator accounts, and prepare institute-wide summaries.

## How to run it locally

### Web portal and database

1. Install XAMPP and place the project folder inside `htdocs`.
2. Start **Apache** and **MySQL** in the XAMPP Control Panel.
3. In phpMyAdmin, import `web/backend/internship_system_schema.sql` to create a fresh database. **This script drops and recreates system tables; back up any existing data first.**
4. If your MySQL settings differ from the local XAMPP defaults, update `web/backend/config.php`.
5. Create the first administrator by following `web/backend/INSTALL.md`.
6. Open `http://localhost/<project-folder>/web/frontend/` in your browser. For example, if the folder is named `intern-system`, use `http://localhost/intern-system/web/frontend/`.

### Mobile app

1. Copy `intern-app2/.env.example` to `intern-app2/.env.local`.
2. Set the API URLs in `.env.local` to point to your PHP backend. For a physical phone, use your computer’s LAN IP address instead of `localhost`, and connect both devices to the same network.
3. In a terminal, run:

   ```powershell
   cd intern-app2
   npm install
   npm start
   ```

4. Open the project with Expo Go or an emulator using the instructions shown by Expo.

For more setup details, see `web/backend/INSTALL.md` and `web/backend/MOBILE_AUTH_SETUP.md`.

> The database credentials in `web/backend/config.php` are for local development. Set secure credentials before deploying the system.
