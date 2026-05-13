<?php

class ShareController {
    public function __construct(private PDO $db) {}

    public function create(): void {
        try {
            json_response((new ShareService($this->db))->create(
                (int)($_GET['id'] ?? 0),
                require_user_id(),
                json_input()
            ), 201);
        } catch (InvalidArgumentException $e) {
            json_response(['error' => $e->getMessage()], 400);
        } catch (Throwable $e) {
            json_response(['error' => $e->getMessage()], 404);
        }
    }

    public function list(): void {
        try {
            json_response((new ShareService($this->db))->listForNote((int)($_GET['id'] ?? 0), require_user_id()));
        } catch (Throwable $e) {
            json_response(['error' => $e->getMessage()], 404);
        }
    }

    public function updatePermission(): void {
        try {
            (new ShareService($this->db))->updatePermission(
                (int)($_GET['id'] ?? 0),
                (int)($_GET['sid'] ?? 0),
                require_user_id(),
                json_input()['permission'] ?? ''
            );
            json_response(['message' => 'Permission updated.']);
        } catch (Throwable $e) {
            json_response(['error' => $e->getMessage()], 400);
        }
    }

    public function revoke(): void {
        try {
            (new ShareService($this->db))->revoke((int)($_GET['id'] ?? 0), (int)($_GET['sid'] ?? 0), require_user_id());
            json_response(['message' => 'Share revoked.']);
        } catch (Throwable $e) {
            json_response(['error' => $e->getMessage()], 404);
        }
    }

    public function leave(): void {
        try {
            (new NoteService($this->db))->deleteOrLeave((int)($_GET['id'] ?? 0), require_user_id());
            json_response(['message' => 'Left shared note.']);
        } catch (Throwable $e) {
            json_response(['error' => $e->getMessage()], 404);
        }
    }

    public function sharedWithMe(): void {
        json_response((new ShareService($this->db))->sharedWithMe(require_user_id()));
    }
}
