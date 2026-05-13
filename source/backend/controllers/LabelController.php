<?php

class LabelController {
    public function __construct(private PDO $db) {}

    public function list(): void {
        json_response((new LabelService($this->db))->list(require_user_id()));
    }

    public function create(): void {
        $data = json_input();
        try {
            json_response((new LabelService($this->db))->create(
                require_user_id(),
                $data['name'] ?? '',
                $data['color'] ?? null
            ), 201);
        } catch (Throwable $e) {
            json_response(['error' => $e->getMessage()], 400);
        }
    }

    public function update(): void {
        $data = json_input();
        try {
            json_response((new LabelService($this->db))->rename(
                require_user_id(),
                (int)($_GET['id'] ?? 0),
                $data['name'] ?? '',
                $data['color'] ?? null
            ));
        } catch (Throwable $e) {
            json_response(['error' => $e->getMessage()], 404);
        }
    }

    public function delete(): void {
        try {
            (new LabelService($this->db))->delete(require_user_id(), (int)($_GET['id'] ?? 0));
            json_response(['message' => 'Label deleted.']);
        } catch (Throwable $e) {
            json_response(['error' => $e->getMessage()], 404);
        }
    }

    public function attachLabel(): void {
        $data = json_input();
        try {
            (new LabelService($this->db))->replaceNoteLabels(
                require_user_id(),
                (int)($_GET['id'] ?? 0),
                $data['labels'] ?? [$data['name'] ?? '']
            );
            json_response(['message' => 'Labels updated.']);
        } catch (Throwable $e) {
            json_response(['error' => $e->getMessage()], 400);
        }
    }

    public function detachLabel(): void {
        try {
            $userId = require_user_id();
            $noteId = (int)($_GET['id'] ?? 0);
            $label = $_GET['labelId'] ?? '';
            $note = (new NoteService($this->db))->getVisible($noteId, $userId);
            $labels = array_values(array_filter($note['labels'], fn($name) => $name !== $label));
            (new LabelService($this->db))->replaceNoteLabels($userId, $noteId, $labels);
            json_response(['message' => 'Label detached.']);
        } catch (Throwable $e) {
            json_response(['error' => $e->getMessage()], 400);
        }
    }
}
