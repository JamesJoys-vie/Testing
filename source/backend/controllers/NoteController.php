<?php

class NoteController {
    public function __construct(private PDO $db) {}

    public function list(): void {
        json_response((new NoteService($this->db))->listVisible(require_user_id()));
    }

    public function search(): void {
        json_response((new NoteService($this->db))->search(require_user_id(), $_GET['q'] ?? ''));
    }

    public function create(): void {
        try {
            json_response((new NoteService($this->db))->create(require_user_id(), json_input()), 201);
        } catch (Throwable $e) {
            json_response(['error' => $e->getMessage()], 400);
        }
    }

    public function get(): void {
        try {
            json_response((new NoteService($this->db))->getVisible((int)($_GET['id'] ?? 0), require_user_id()));
        } catch (Throwable $e) {
            json_response(['error' => $e->getMessage()], 404);
        }
    }

    public function update(): void {
        try {
            json_response((new NoteService($this->db))->update((int)($_GET['id'] ?? 0), require_user_id(), json_input()));
        } catch (InvalidArgumentException $e) {
            json_response(['error' => $e->getMessage()], 400);
        } catch (Throwable $e) {
            json_response(['error' => $e->getMessage()], 404);
        }
    }

    public function delete(): void {
        try {
            (new NoteService($this->db))->deleteOrLeave((int)($_GET['id'] ?? 0), require_user_id());
            json_response(['message' => 'Note removed.']);
        } catch (Throwable $e) {
            json_response(['error' => $e->getMessage()], 404);
        }
    }

    public function pin(): void {
        try {
            $data = json_input();
            json_response((new NoteService($this->db))->update(
                (int)($_GET['id'] ?? 0),
                require_user_id(),
                ['pinned' => (bool)($data['pinned'] ?? $data['is_pinned'] ?? false)]
            ));
        } catch (Throwable $e) {
            json_response(['error' => $e->getMessage()], 404);
        }
    }

    public function uploadImage(): void {
        $userId = require_user_id();
        $noteId = (int)($_GET['id'] ?? 0);

        try {
            if (!empty($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
                $file = $_FILES['image'];
                $info = getimagesize($file['tmp_name']);
                if ($info === false) throw new InvalidArgumentException('Invalid image file.');

                $dataUrl = 'data:' . ($info['mime'] ?? 'image/png') . ';base64,' . base64_encode(file_get_contents($file['tmp_name']));
                json_response((new NoteService($this->db))->update($noteId, $userId, ['image' => $dataUrl]), 201);
                return;
            }

            json_response((new NoteService($this->db))->update($noteId, $userId, json_input()), 201);
        } catch (Throwable $e) {
            json_response(['error' => $e->getMessage()], 400);
        }
    }

    public function deleteImage(): void {
        try {
            json_response((new NoteService($this->db))->update((int)($_GET['id'] ?? 0), require_user_id(), ['image' => null]));
        } catch (Throwable $e) {
            json_response(['error' => $e->getMessage()], 404);
        }
    }

    public function lock(): void {
        $data = json_input();
        try {
            json_response((new NoteService($this->db))->lock(
                (int)($_GET['id'] ?? 0),
                require_user_id(),
                (string)($data['password'] ?? ''),
                (string)($data['confirmPassword'] ?? $data['confirm'] ?? '')
            ));
        } catch (InvalidArgumentException $e) {
            json_response(['error' => $e->getMessage()], 400);
        } catch (Throwable $e) {
            json_response(['error' => $e->getMessage()], 404);
        }
    }

    public function unlock(): void {
        $data = json_input();
        try {
            json_response((new NoteService($this->db))->unlock(
                (int)($_GET['id'] ?? 0),
                require_user_id(),
                (string)($data['password'] ?? '')
            ));
        } catch (InvalidArgumentException $e) {
            json_response(['error' => $e->getMessage()], 403);
        } catch (Throwable $e) {
            json_response(['error' => $e->getMessage()], 404);
        }
    }

    public function changeLockPassword(): void {
        $data = json_input();
        try {
            json_response((new NoteService($this->db))->changeLockPassword(
                (int)($_GET['id'] ?? 0),
                require_user_id(),
                (string)($data['currentPassword'] ?? $data['oldPassword'] ?? ''),
                (string)($data['newPassword'] ?? ''),
                (string)($data['confirmPassword'] ?? $data['confirm'] ?? '')
            ));
        } catch (InvalidArgumentException $e) {
            json_response(['error' => $e->getMessage()], 400);
        } catch (Throwable $e) {
            json_response(['error' => $e->getMessage()], 404);
        }
    }

    public function verifyPassword(): void {
        try {
            json_response((new NoteService($this->db))->verifyPassword(
                (int)($_GET['id'] ?? 0),
                require_user_id(),
                (string)(json_input()['password'] ?? '')
            ));
        } catch (Throwable $e) {
            json_response(['error' => $e->getMessage()], 404);
        }
    }
}
