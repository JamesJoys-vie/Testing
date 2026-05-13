# Noternal

Noternal is a React frontend with a plain PHP/MySQL backend for the Web Programming final project.

## Project Layout

- `src/`: React frontend source.
- `backend/`: PHP API, MySQL schema, and Postman collection.
- `source/`: clean submission staging folder with `frontend/` and `backend/`.
- `INSTRUCTION.md`: full setup guide for XAMPP, VS Code, ngrok, Gmail SMTP, and multi-device testing.

## Frontend

```bash
npm install
npm run dev
npm run build
```

The frontend calls `/api` by default. For Vite development with a separately served PHP backend, set `VITE_API_PROXY_TARGET` in `.env`.

## Backend

1. Start Apache and MySQL in XAMPP.
2. Import `backend/database/schema.sql`.
3. Optional: import `backend/database/seed.sql`.
4. Test the API with `backend/postman/noternal.postman_collection.json`.

Demo seed accounts:

- `demo.owner@example.com`
- `demo.friend@example.com`
- Password: `password`

If you want to test account verification and password-reset OTP with Gmail, create a Gmail app password and configure these values in `backend/.env`:

```.env
MAIL_HOST=smtp.gmail.com
MAIL_PORT=587
MAIL_ENCRYPTION=tls
MAIL_USERNAME=your-email@gmail.com
MAIL_PASSWORD=your-gmail-app-password
MAIL_FROM_ADDRESS=your-email@gmail.com
MAIL_FROM_NAME=Noternal
```

## Team Members

- 524H0086 - Tran Hong Nhat Duy
- 524H0023 - Huynh Tran Thien Phu
- 524H0081 - Phan Huy Binh
