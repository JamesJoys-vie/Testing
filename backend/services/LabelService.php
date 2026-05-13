<?php

class LabelService {
    public function __construct(private PDO $db) {}

    public function list(int $userId): array {
        $stmt = $this->db->prepare('SELECT id, name, color FROM labels WHERE user_id = ? ORDER BY name ASC');
        $stmt->execute([$userId]);

        return array_map(fn($row) => [
            'id' => (int)$row['id'],
            'name' => $row['name'],
            'color' => $row['color'],
        ], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    public function create(int $userId, string $name, ?string $color = null): array {
        $name = trim($name);
        if ($name === '') throw new InvalidArgumentException('Label name required.');

        $stmt = $this->db->prepare(
            'INSERT INTO labels (user_id, name, color) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE color = VALUES(color)'
        );
        $stmt->execute([$userId, $name, $color]);

        return ['id' => $this->findLabelId($userId, $name), 'name' => $name, 'color' => $color];
    }

    public function rename(int $userId, int $labelId, string $name, ?string $color = null): array {
        $name = trim($name);
        if ($name === '') throw new InvalidArgumentException('Label name required.');

        $old = $this->labelById($userId, $labelId);
        if (!$old) throw new RuntimeException('Label not found.');

        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare('UPDATE labels SET name = ?, color = ? WHERE id = ? AND user_id = ?');
            $stmt->execute([$name, $color, $labelId, $userId]);

            $stmt = $this->db->prepare(
                'UPDATE note_labels nl
                 JOIN notes n ON n.id = nl.note_id
                 SET nl.name = ?
                 WHERE n.user_id = ? AND nl.name = ?'
            );
            $stmt->execute([$name, $userId, $old['name']]);
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }

        return ['id' => $labelId, 'name' => $name, 'color' => $color];
    }

    public function delete(int $userId, int $labelId): void {
        $stmt = $this->db->prepare('DELETE FROM labels WHERE id = ? AND user_id = ?');
        $stmt->execute([$labelId, $userId]);
        if ($stmt->rowCount() === 0) throw new RuntimeException('Label not found.');
    }

    public function replaceNoteLabels(int $userId, int $noteId, array $labels): void {
        $this->assertOwnsNote($userId, $noteId);

        $cleanLabels = [];
        foreach ($labels as $label) {
            $name = trim((string)$label);
            if ($name !== '') $cleanLabels[$name] = true;
        }

        $this->db->prepare('DELETE FROM note_labels WHERE note_id = ?')->execute([$noteId]);
        foreach (array_keys($cleanLabels) as $label) {
            $this->db->prepare('INSERT IGNORE INTO note_labels (note_id, name) VALUES (?, ?)')->execute([$noteId, $label]);
            $this->create($userId, $label);
        }
    }

    private function findLabelId(int $userId, string $name): int {
        $stmt = $this->db->prepare('SELECT id FROM labels WHERE user_id = ? AND name = ?');
        $stmt->execute([$userId, $name]);
        return (int)$stmt->fetchColumn();
    }

    private function labelById(int $userId, int $labelId): ?array {
        $stmt = $this->db->prepare('SELECT * FROM labels WHERE id = ? AND user_id = ?');
        $stmt->execute([$labelId, $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    private function assertOwnsNote(int $userId, int $noteId): void {
        $stmt = $this->db->prepare('SELECT id FROM notes WHERE id = ? AND user_id = ?');
        $stmt->execute([$noteId, $userId]);
        if (!$stmt->fetchColumn()) throw new RuntimeException('Note not found.');
    }
}
