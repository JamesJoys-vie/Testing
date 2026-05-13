# Noternal Setup Instructions

This file is the single setup guide for running Noternal on a local machine, from another device on the same network, or through a public ngrok URL.

Noternal has two parts:

- React frontend in `src/`, served by Vite.
- PHP/MySQL backend in `backend/`, served by Apache through XAMPP.

The backend stores data in MySQL and sends verification/password-reset emails through Gmail SMTP with PHPMailer.

## 1. Required Software

Install these tools before starting:

- XAMPP for Apache, MySQL, PHP, and phpMyAdmin.
- Node.js LTS and npm.
- Composer for PHP dependencies.
- Visual Studio Code.
- Git, optional but recommended.
- Postman, optional but useful for API testing.
- ngrok, only required when testing from another device or receiving public email activation links.

Recommended VS Code extensions:

- PHP Intelephense.
- ESLint.
- Prettier.
- Tailwind CSS IntelliSense.
- DotENV.

## 2. Project Placement

For XAMPP, place the project here:

```text
C:\xampp\htdocs\Testing
```

If your folder name is different, replace `Testing` in every URL and env value with your real folder name.

Expected structure:

```text
Testing/
  backend/
  public/
  source/
  src/
  package.json
  vite.config.js
```

## 3. XAMPP Setup

1. Open XAMPP Control Panel.
2. Start `Apache`.
3. Start `MySQL`.
4. Open phpMyAdmin:

```text
http://localhost/phpmyadmin
```

5. Import the database schema:

```text
backend/database/schema.sql
```

The schema creates this database:

```text
noternal_db
```

Optional demo data:

```text
backend/database/seed.sql
```

Demo accounts:

```text
demo.owner@example.com
demo.friend@example.com
password: password
```

## 4. Backend Environment

Copy this file:

```text
backend/.env.example
```

Rename the copy to:

```text
backend/.env
```

For normal XAMPP defaults:

```env
DB_HOST=localhost
DB_NAME=noternal_db
DB_USER=root
DB_PASS=
```

Set the frontend URL. For local-only testing:

```env
APP_URL=http://localhost:5173
FRONTEND_URL=http://localhost:5173
```

If using ngrok, set `FRONTEND_URL` to the ngrok HTTPS URL:

```env
APP_URL=http://localhost:5173
FRONTEND_URL=https://your-ngrok-url.ngrok-free.app
```

The activation email uses `FRONTEND_URL` to create links like:

```text
https://your-ngrok-url.ngrok-free.app/activate?token=...
```

## 5. Gmail Mail Setup

The backend uses Gmail SMTP through PHPMailer.

In `backend/.env`, configure:

```env
MAIL_HOST=smtp.gmail.com
MAIL_PORT=587
MAIL_ENCRYPTION=tls
MAIL_USERNAME=your-email@gmail.com
MAIL_PASSWORD=your-gmail-app-password
MAIL_FROM_ADDRESS=your-email@gmail.com
MAIL_FROM_NAME=Noternal
MAIL_TIMEOUT=10
MAIL_REQUIRE_DELIVERY=false
```

Important Gmail notes:

- Use a Gmail app password, not your normal Gmail password.
- Your Gmail account must have 2-Step Verification enabled before Google lets you create an app password.
- `MAIL_USERNAME` and `MAIL_FROM_ADDRESS` should usually be the same Gmail address.
- Keep `MAIL_REQUIRE_DELIVERY=false` during development so registration still works if email delivery fails.

If mail is not configured or Gmail rejects the request, the backend writes a local preview here:

```text
backend/storage/mail/mail-preview.log
```

## 6. PHP Dependencies

Open a terminal in the backend folder:

```bash
cd C:\xampp\htdocs\Testing\backend
composer install
```

This installs PHPMailer into:

```text
backend/vendor/
```

If `vendor/` already exists, this step may already be done.

## 7. Backend Health Check

With Apache and MySQL running, open:

```text
http://localhost/Testing/backend/public/api/health
```

If Apache rewrite is unavailable, use:

```text
http://localhost/Testing/backend/public/index.php/api/health
```

Expected response:

```json
{"status":"OK","message":"Noternal PHP backend ready"}
```

## 8. Frontend Setup

Open a terminal in the project root:

```bash
cd C:\xampp\htdocs\Testing
npm install
```

Create or edit the frontend `.env` file in the project root:

```env
VITE_API_BASE_URL=/api
VITE_API_PROXY_TARGET=http://localhost/Testing/backend/public
```

Start the Vite development server:

```bash
npm run dev
```

Open the URL printed by Vite, usually:

```text
http://localhost:5173
```

## 9. Visual Studio Code Setup

1. Open VS Code.
2. Choose `File > Open Folder`.
3. Open:

```text
C:\xampp\htdocs\Testing
```

4. Open the integrated terminal with `Terminal > New Terminal`.
5. Use one terminal for frontend commands:

```bash
npm run dev
```

6. Use another terminal for backend checks:

```bash
cd backend
php -l services/AuthService.php
php -l services/EmailService.php
```

If `php` is not recognized, add this folder to your Windows `Path`:

```text
C:\xampp\php
```

Then close and reopen VS Code.

## 10. Running On Another Device On The Same Wi-Fi

Use this when testing from a phone or another laptop on the same network.

1. Find the host computer IP address:

```powershell
ipconfig
```

Look for the IPv4 address, for example:

```text
192.168.1.20
```

2. Start Vite so other devices can connect:

```bash
npm run dev -- --host 0.0.0.0
```

3. On the other device, open:

```text
http://192.168.1.20:5173
```

4. Make sure Windows Firewall allows Node.js and Apache on private networks.

For email activation links from another device, ngrok is usually easier because Gmail links need a stable public URL.

## 11. ngrok Setup

Use ngrok when you need a public HTTPS URL for email verification links or mobile testing outside localhost.

1. Install ngrok from:

```text
https://ngrok.com/download
```

2. Sign in to ngrok and add your auth token:

```bash
ngrok config add-authtoken YOUR_NGROK_AUTH_TOKEN
```

3. Start the frontend dev server:

```bash
npm run dev -- --host 0.0.0.0
```

4. In another terminal, expose the frontend:

```bash
ngrok http 5173
```

5. Copy the HTTPS forwarding URL, for example:

```text
https://abc-123.ngrok-free.app
```

6. Put that URL in `backend/.env`:

```env
FRONTEND_URL=https://abc-123.ngrok-free.app
APP_URL=http://localhost:5173
```

7. Restart Apache or reload the backend after changing `backend/.env`.

8. In `vite.config.js`, add the ngrok host to `allowedHosts` if Vite blocks the request:

```js
server: {
  allowedHosts: [
    'abc-123.ngrok-free.app'
  ]
}
```

Do not include `https://` in `allowedHosts`; use only the host name.

## 12. Normal Start Order

Use this order each time:

1. Start XAMPP Apache.
2. Start XAMPP MySQL.
3. Start Vite:

```bash
npm run dev
```

4. If needed, start ngrok:

```bash
ngrok http 5173
```

5. Open the Vite or ngrok frontend URL.
6. Register a user.
7. Check Gmail for the activation email.
8. Click the activation link.
9. Log in or click `Refresh status` in the app.

## 13. Useful API URLs

Replace `Testing` if your folder name is different.

Backend health:

```text
http://localhost/Testing/backend/public/api/health
```

API base:

```text
http://localhost/Testing/backend/public/api
```

Activation route example:

```text
http://localhost/Testing/backend/public/api/auth/activate?token=...
```

Frontend local:

```text
http://localhost:5173
```

phpMyAdmin:

```text
http://localhost/phpmyadmin
```

## 14. Build And Check

Frontend lint:

```bash
npm run lint
```

Frontend production build:

```bash
npm run build
```

PHP syntax checks:

```bash
php -l backend/public/index.php
php -l backend/services/AuthService.php
php -l backend/services/EmailService.php
```

Composer dependency check:

```bash
cd backend
composer install
```

## 15. Troubleshooting

### The frontend cannot call the backend

Check project root `.env`:

```env
VITE_API_BASE_URL=/api
VITE_API_PROXY_TARGET=http://localhost/Testing/backend/public
```

Restart Vite after changing `.env`.

### Backend health returns 404

Try the fallback URL:

```text
http://localhost/Testing/backend/public/index.php/api/health
```

Also check that Apache is running and the project is inside `C:\xampp\htdocs`.

### MySQL connection fails

Confirm XAMPP MySQL is running and `backend/.env` matches your database credentials:

```env
DB_HOST=localhost
DB_NAME=noternal_db
DB_USER=root
DB_PASS=
```

### Verification email is not received

Check:

- Gmail app password is correct.
- `MAIL_USERNAME` is your Gmail address.
- `MAIL_FROM_ADDRESS` is your Gmail address.
- `MAIL_REQUIRE_DELIVERY=false` during development.
- `backend/storage/mail/mail-preview.log` for the generated link or error.

### Account remains unverified

Use the newest activation email. The resend flow reuses the same token, but older emails from before this fix may still contain invalid tokens.

You can inspect users in phpMyAdmin:

```sql
SELECT id, email, is_active, activation_token IS NOT NULL AS has_token
FROM users
ORDER BY id DESC;
```

`is_active` should become `1` after the activation link succeeds.

### ngrok page opens but API calls fail

Make sure Vite is running and proxying `/api` to XAMPP:

```env
VITE_API_PROXY_TARGET=http://localhost/Testing/backend/public
```

Also make sure the ngrok host is listed in `vite.config.js` `allowedHosts`.

### PHP or Composer command is not recognized

Add these folders to your Windows `Path`:

```text
C:\xampp\php
C:\ProgramData\ComposerSetup\bin
```

Restart VS Code after changing `Path`.

## 16. Packaging Notes

For submission, keep:

```text
backend/
src/
public/
package.json
package-lock.json
vite.config.js
INSTRUCTION.md
README.md
```

Do not include:

```text
node_modules/
dist/
```

Keep `backend/database/schema.sql` and `backend/postman/noternal.postman_collection.json` so the project can be recreated on another device.
