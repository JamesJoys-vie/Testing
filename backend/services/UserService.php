<?php

class UserService {
    public function __construct(private PDO $db) {}

    public function updateProfile(int $userId, array $data): array {
        $fields = [];
        $values = [];

        if (array_key_exists('displayName', $data) || array_key_exists('display_name', $data)) {
            $displayName = clean_display_name($data['displayName'] ?? $data['display_name'] ?? '');
            if ($displayName === '') {
                throw new InvalidArgumentException('Display name can only use letters and spaces.');
            }
            $fields[] = 'display_name = ?';
            $values[] = $displayName;
        }

        if (!empty($data['avatar']) && is_string($data['avatar'])) {
            $current = $this->rowById($userId);
            $avatarPath = save_data_url_upload($data['avatar'], 'avatars', 'avatar_' . $userId);
            delete_public_file($current['avatar_url'] ?? null);
            $fields[] = 'avatar_url = ?';
            $values[] = $avatarPath;
        }

        if (isset($data['preferences']) && is_array($data['preferences'])) {
            $preferences = $data['preferences'];
            if (isset($preferences['themeMode']) && in_array($preferences['themeMode'], ['light', 'dark'], true)) {
                $fields[] = 'theme_mode = ?';
                $values[] = $preferences['themeMode'];
            }
            if (isset($preferences['fontSize'])) {
                $fontSize = max(10, min(24, (int)$preferences['fontSize']));
                $fields[] = 'font_size = ?';
                $values[] = $fontSize;
            }
            if (isset($preferences['defaultNoteColor'])) {
                $fields[] = 'default_note_color = ?';
                $values[] = trim((string)$preferences['defaultNoteColor']);
            }
        }

        if ($fields) {
            $values[] = $userId;
            $stmt = $this->db->prepare('UPDATE users SET ' . implode(', ', $fields) . ' WHERE id = ?');
            $stmt->execute($values);
        }

        return (new AuthService($this->db))->findById($userId);
    }

    public function lookupByEmail(string $email): ?array {
        return (new AuthService($this->db))->findByEmail(normalize_email($email));
    }

    private function rowById(int $userId): array {
        $stmt = $this->db->prepare('SELECT * FROM users WHERE id = ?');
        $stmt->execute([$userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) throw new RuntimeException('User not found.');

        return $row;
    }
}
