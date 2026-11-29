# Mobile Authentication Setup

The Expo app talks to `mobile_auth_api.php`; it must not connect directly to MySQL. This endpoint uses the existing `internship_db` tables and the PHP connection in `config.php`.

## Local Setup

1. Start Apache and MySQL in the XAMPP Control Panel and import the internship database dump into phpMyAdmin if it is not already installed.
2. Check that this URL responds from the computer running XAMPP: `http://localhost/intern-system/web/backend/mobile_auth_api.php`. A browser GET may return a JSON error because this endpoint expects a JSON POST.
3. Copy `intern-app2/.env.example` to `intern-app2/.env.local` and replace `YOUR_COMPUTER_LAN_IP` with the computer's current LAN IPv4 address (find it with `ipconfig`; it can change when reconnecting to Wi-Fi). Expo Web uses the separate `EXPO_PUBLIC_WEB_API_URL` localhost value. For a phone, use the computer's LAN IP and keep the phone and computer on the same network.
4. Allow Apache through Windows Firewall for private networks if the phone cannot reach the endpoint.
5. Restart Expo after changing `.env.local`, for example with `npx expo start --clear`.

The `.env.local` file contains only the API address, not database credentials. On a phone, `localhost` means the phone itself, not the computer running XAMPP.

## Account Registration

Public registration supports students and employers. Student accounts create a `student_profiles` row using the submitted student number and course. Employer accounts create or reuse a company and add an `employer_profiles` row. Coordinator, administrator, faculty supervisor, and lecturer accounts should be provisioned by an administrator, not selected during public registration.

New passwords are stored with PHP `password_hash`. On a successful login, a legacy plaintext password is upgraded to a password hash. Login establishes a PHP session, and the dashboard API checks the session role and scopes employer data to the linked company. Keep `config.php` server-side and replace its local XAMPP database credentials before deployment.

The mobile dashboard endpoint is `mobile_dashboard_api.php`. For a deployed Expo Web client, set the server environment variable `MOBILE_APP_ORIGINS` to a comma-separated list of exact allowed origins, such as `https://portal.example.com`; local development origins and private LAN origins are accepted automatically.

## Academic Administration in the Mobile App

The mobile app supports administrator, faculty supervisor, and lecturer accounts. Faculty are represented by rows in the existing `departments` table. Before using these dashboards, import and run `mobile_academic_setup.sql` in phpMyAdmin against `internship_db`. It adds the academic staff roles and department links, and promotes existing coordinator accounts to administrators. Existing lecturer accounts remain lecturers but must be linked to a department by an administrator or faculty supervisor.

Sign in as the promoted coordinator to add departments, create faculty supervisors, link student profiles to departments, and manage lecturer assignments across departments. The administrator can also complete missing student profiles while placing those students in a department. A faculty supervisor can create or link lecturers and assign only accepted placements within their own department. Lecturers can see only their assigned accepted placements. Student department membership must be set before a placement appears in faculty supervision.

## Password Reset

Reset codes are stored in `password_resets`, expire after 30 minutes, and are sent with PHP `mail()`. PHP's mail function does not send through Gmail by itself. The current XAMPP installation has no `sendmail_path` configured, so reset requests will now show a delivery error instead of claiming the code was sent.

### Configure Gmail on this XAMPP installation

1. In your Google Account, enable 2-Step Verification, then create an **App Password** for Mail. Use that generated password, not your normal Gmail password. Do not send the app password in chat or commit it to the project.
2. Open `C:\Users\DELL\OneDrive\Desktop\xammp folder\sendmail\sendmail.ini` and set these values, replacing both placeholders locally:

	```ini
	smtp_server=smtp.gmail.com
	smtp_port=587
	smtp_ssl=auto
	auth_username=YOUR_GMAIL_ADDRESS@gmail.com
	auth_password=YOUR_16_CHARACTER_GOOGLE_APP_PASSWORD
	force_sender=YOUR_GMAIL_ADDRESS@gmail.com
	```

	If the file uses `auth=`, set it to `login`. Remove spaces from the generated app password if Google displays it grouped with spaces.
3. Open the active PHP config file shown by `php.exe -i` under “Loaded Configuration File”. On this computer it is `C:\Users\DELL\OneDrive\Desktop\xammp folder\php\php.ini`. In its `[mail function]` section, set:

	```ini
	sendmail_path = "\"C:\Users\DELL\OneDrive\Desktop\xammp folder\sendmail\sendmail.exe\" -t"
	```

4. Add `SetEnv MAIL_FROM_ADDRESS "YOUR_GMAIL_ADDRESS@gmail.com"` to Apache's `C:\Users\DELL\OneDrive\Desktop\xammp folder\apache\conf\extra\httpd-xampp.conf`. Keep it the same address used for Gmail SMTP authentication.
5. Restart Apache in the XAMPP Control Panel, request a reset code again, and check Gmail Inbox, Spam, and All Mail. A reset email can take a short time to arrive.

If it still fails, inspect the sendmail error log in the `sendmail` folder. The app now displays a failure when PHP cannot hand off the message; PHP reporting success only means the local mail transport accepted it, not that Gmail placed it in the inbox. Never enable `APP_DEBUG=1` on a public server because it returns reset codes to the client.