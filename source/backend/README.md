# Noternal PHP Backend

This backend is a plain PHP + MySQL API designed for XAMPP and Postman testing.

## Setup

1. Create the database by importing `backend/database/schema.sql` in phpMyAdmin.
2. Optional: import `backend/database/seed.sql` for demo accounts. Both demo accounts use the password `password`.
3. Run `composer install` inside `backend/` if `vendor/` is not present.
4. Copy `backend/.env.example` to `backend/.env` and adjust the database values if needed.
5. Configure `FRONTEND_URL` plus Gmail SMTP values for activation and OTP email delivery.
6. Put the project in XAMPP `htdocs`, or configure a virtual host that points to `backend/public`.
7. Test `GET /api/health` from Postman.

The router strips any folder prefix before `/api`, so both of these are accepted:

- `/api/health`
- `/Testing/backend/public/api/health`

## Main Postman Endpoints

- `POST /api/auth/register`
- `POST /api/auth/login`
- `POST /api/auth/logout`
- `GET /api/auth/me`
- `GET /api/auth/activate?token=...`
- `POST /api/auth/forgot-password`
- `POST /api/auth/verify-reset-otp`
- `POST /api/auth/reset-password`
- `GET /api/notes`
- `POST /api/notes`
- `PUT /api/notes/{id}`
- `DELETE /api/notes/{id}`
- `POST /api/notes/{id}/lock`
- `POST /api/notes/{id}/unlock`
- `POST /api/notes/{id}/shares`
- `GET /api/labels`

Passwords are stored with `password_hash(..., PASSWORD_BCRYPT)`. Image uploads can be sent either as multipart files or as JSON data URLs.

## Activation Email

Registration automatically logs the user in, stores an activation token, and sends an activation email through PHPMailer when SMTP is configured.

Required mail setup:

```env
FRONTEND_URL=https://your-public-site.example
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

For Gmail, create an app password and use it as `MAIL_PASSWORD`; do not use your normal Gmail password.

If Gmail SMTP is not configured or rejects the request and `MAIL_REQUIRE_DELIVERY=false`, the backend writes a preview to `backend/storage/mail/mail-preview.log` so local registration and OTP reset still work during development.
