<?php

class AuthService {
    public function __construct(private PDO $db, private ?EmailService $mailer = null) {
        $this->mailer = $mailer ?? new EmailService();
    }

    public function register(array $data): array {
        $email = normalize_email($data['email'] ?? '');
        $displayName = clean_display_name($data['displayName'] ?? $data['display_name'] ?? '');
        $password = (string)($data['password'] ?? '');
        $confirm = (string)($data['confirmPassword'] ?? $data['confirm'] ?? '');

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('A valid email address is required.');
        }
        if ($displayName === '') {
            throw new InvalidArgumentException('Display name can only use letters and spaces.');
        }
        if (strlen($password) < 6) {
            throw new InvalidArgumentException('Password must have at least 6 characters.');
        }
        if ($password !== $confirm) {
            throw new InvalidArgumentException('Passwords do not match.');
        }
        if ($this->findByEmail($email)) {
            throw new InvalidArgumentException('This email already has an account.');
        }

        $activationToken = bin2hex(random_bytes(32));
        $stmt = $this->db->prepare(
            'INSERT INTO users (email, display_name, password_hash, activation_token) VALUES (?, ?, ?, ?)'
        );
        $stmt->execute([$email, $displayName, password_hash($password, PASSWORD_BCRYPT), $activationToken]);

        $_SESSION['user_id'] = (int)$this->db->lastInsertId();
        $user = $this->findById($_SESSION['user_id']);
        $activationUrl = activation_url($activationToken);
        $mailResult = $this->mailer->sendActivation($email, $displayName, $activationUrl);
        $user['activationEmailSent'] = $mailResult['sent'];
        $user['activationMailError'] = $mailResult['error'];
        if (($_ENV['APP_ENV'] ?? 'development') !== 'production') {
            $user['activationUrl'] = $activationUrl;
        }

        return $user;
    }

    public function login(string $email, string $password): array {
        $userRow = $this->findRowByEmail(normalize_email($email));
        if (!$userRow || !password_verify($password, $userRow['password_hash'])) {
            throw new InvalidArgumentException('Email or password is incorrect.');
        }

        $_SESSION['user_id'] = (int)$userRow['id'];
        return $this->formatUser($userRow);
    }

    public function logout(): void {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
        session_destroy();
    }

    public function currentUser(): ?array {
        $userId = current_user_id();
        return $userId ? $this->findById($userId) : null;
    }

    public function activate(string $token): bool {
        if ($token === '') return false;

        $stmt = $this->db->prepare('SELECT id FROM users WHERE activation_token = ?');
        $stmt->execute([$token]);
        $userId = $stmt->fetchColumn();
        if (!$userId) return false;

        $update = $this->db->prepare('UPDATE users SET is_active = 1, activation_token = NULL WHERE id = ?');
        $update->execute([(int)$userId]);
        return true;
    }

    public function activationStatus(int $userId): array {
        $stmt = $this->db->prepare('SELECT is_active FROM users WHERE id = ?');
        $stmt->execute([$userId]);
        $active = (bool)$stmt->fetchColumn();

        return ['activationPending' => !$active];
    }

    public function resendActivation(string $email): array {
        $row = $this->findRowByEmail(normalize_email($email));
        if (!$row) {
            throw new InvalidArgumentException('Email not found.');
        }
        if ((bool)$row['is_active']) {
            throw new InvalidArgumentException('Account is already active.');
        }

        $token = (string)($row['activation_token'] ?? '');
        if ($token === '') {
            $token = bin2hex(random_bytes(32));
            $stmt = $this->db->prepare('UPDATE users SET activation_token = ? WHERE id = ?');
            $stmt->execute([$token, (int)$row['id']]);
        }

        $activationUrl = activation_url($token);
        $mailResult = $this->mailer->sendActivation($row['email'], $row['display_name'], $activationUrl);

        $response = [
            'message' => 'Activation link generated.',
            'activationEmailSent' => $mailResult['sent'],
            'activationMailError' => $mailResult['error'],
        ];
        if (($_ENV['APP_ENV'] ?? 'development') !== 'production') {
            $response['activationUrl'] = $activationUrl;
        }

        return $response;
    }

    public function forgotPassword(string $email): array {
        $email = normalize_email($email);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('A valid email address is required.');
        }

        $row = $this->findRowByEmail($email);
        if (!$row) {
            throw new InvalidArgumentException('No account was found for that email.');
        }

        $otp = (string)random_int(100000, 999999);
        $stmt = $this->db->prepare(
            'UPDATE users SET reset_otp = ?, reset_otp_expires_at = DATE_ADD(NOW(), INTERVAL 15 MINUTE) WHERE id = ?'
        );
        $stmt->execute([$otp, (int)$row['id']]);
        $mailResult = $this->mailer->sendResetOtp($email, $otp);

        $response = [
            'message' => 'Reset OTP generated.',
            'email' => $email,
            'resetEmailSent' => $mailResult['sent'],
            'resetMailError' => $mailResult['error'],
            'expiresInMinutes' => 15,
        ];
        if (($_ENV['APP_ENV'] ?? 'development') !== 'production') {
            $response['code'] = $otp;
        }

        return $response;
    }

    public function verifyResetOtp(string $email, string $otp): bool {
        $stmt = $this->db->prepare(
            'SELECT id FROM users WHERE email = ? AND reset_otp = ? AND reset_otp_expires_at > NOW()'
        );
        $stmt->execute([normalize_email($email), trim($otp)]);

        return (bool)$stmt->fetchColumn();
    }

    public function resetPassword(array $data): void {
        $email = normalize_email($data['email'] ?? '');
        $otp = trim((string)($data['otp'] ?? $data['code'] ?? ''));
        $password = (string)($data['password'] ?? $data['newPassword'] ?? '');
        $confirm = (string)($data['confirmPassword'] ?? $data['confirm'] ?? '');

        if (!$this->verifyResetOtp($email, $otp)) {
            throw new InvalidArgumentException('The OTP code does not match or has expired.');
        }
        if (strlen($password) < 6) {
            throw new InvalidArgumentException('New password must have at least 6 characters.');
        }
        if ($password !== $confirm) {
            throw new InvalidArgumentException('New passwords do not match.');
        }

        $stmt = $this->db->prepare(
            'UPDATE users SET password_hash = ?, reset_otp = NULL, reset_otp_expires_at = NULL WHERE email = ?'
        );
        $stmt->execute([password_hash($password, PASSWORD_BCRYPT), $email]);
    }

    public function changePassword(int $userId, array $data): void {
        $current = (string)($data['currentPassword'] ?? $data['current_password'] ?? '');
        $new = (string)($data['newPassword'] ?? $data['new_password'] ?? '');
        $confirm = (string)($data['confirmPassword'] ?? $data['confirm'] ?? $new);

        $row = $this->findRowById($userId);
        if (!$row || !password_verify($current, $row['password_hash'])) {
            throw new InvalidArgumentException('Current password is incorrect.');
        }
        if (strlen($new) < 6) {
            throw new InvalidArgumentException('New password must have at least 6 characters.');
        }
        if ($new !== $confirm) {
            throw new InvalidArgumentException('New passwords do not match.');
        }

        $stmt = $this->db->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
        $stmt->execute([password_hash($new, PASSWORD_BCRYPT), $userId]);
    }

    public function findByEmail(string $email): ?array {
        $row = $this->findRowByEmail($email);
        return $row ? $this->formatUser($row) : null;
    }

    public function findById(int $userId): ?array {
        $row = $this->findRowById($userId);
        return $row ? $this->formatUser($row) : null;
    }

    private function findRowByEmail(string $email): ?array {
        $stmt = $this->db->prepare('SELECT * FROM users WHERE email = ?');
        $stmt->execute([$email]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    private function findRowById(int $userId): ?array {
        $stmt = $this->db->prepare('SELECT * FROM users WHERE id = ?');
        $stmt->execute([$userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    private function formatUser(array $row): array {
        return [
            'id' => (int)$row['id'],
            'user_id' => (int)$row['id'],
            'email' => $row['email'],
            'displayName' => $row['display_name'],
            'display_name' => $row['display_name'],
            'avatar' => asset_url($row['avatar_url'] ?? ''),
            'avatarUrl' => asset_url($row['avatar_url'] ?? ''),
            'activationPending' => !(bool)$row['is_active'],
            'activation_pending' => !(bool)$row['is_active'],
            'preferences' => [
                'themeMode' => $row['theme_mode'] ?? 'light',
                'fontSize' => (int)($row['font_size'] ?? 16),
                'defaultNoteColor' => $row['default_note_color'] ?? 'white',
            ],
        ];
    }
}
