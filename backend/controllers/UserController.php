<?php

class UserController {
    public function __construct(private PDO $db) {}

    public function lookup(): void {
        $user = (new UserService($this->db))->lookupByEmail($_GET['email'] ?? '');
        if (!$user) {
            json_response(['error' => 'User not found.'], 404);
            return;
        }

        json_response($user);
    }

    public function updateProfile(): void {
        try {
            json_response((new UserService($this->db))->updateProfile(require_user_id(), json_input()));
        } catch (Throwable $e) {
            json_response(['error' => $e->getMessage()], 400);
        }
    }

    public function updateAvatar(): void {
        $userId = require_user_id();

        try {
            if (!empty($_FILES['avatar']) && $_FILES['avatar']['error'] === UPLOAD_ERR_OK) {
                $file = $_FILES['avatar'];
                if ($file['size'] > 2 * 1024 * 1024) {
                    throw new InvalidArgumentException('File must be 2 MB or smaller.');
                }
                $info = getimagesize($file['tmp_name']);
                if ($info === false) throw new InvalidArgumentException('File is not a valid image.');

                $mime = $info['mime'] ?? '';
                $binary = base64_encode(file_get_contents($file['tmp_name']));
                $dataUrl = 'data:' . $mime . ';base64,' . $binary;
                json_response((new UserService($this->db))->updateProfile($userId, ['avatar' => $dataUrl]));
                return;
            }

            json_response((new UserService($this->db))->updateProfile($userId, json_input()));
        } catch (Throwable $e) {
            json_response(['error' => $e->getMessage()], 400);
        }
    }
}
