<?php

class NoteService {
    public function __construct(private PDO $db) {}

    public function create(int $userId, array $data): array {
        $title = trim((string)($data['title'] ?? ''));
        $content = (string)($data['content'] ?? '');

        $stmt = $this->db->prepare('INSERT INTO notes (user_id, title, content) VALUES (?, ?, ?)');
        $stmt->execute([$userId, $title, $content]);

        return $this->getVisible((int)$this->db->lastInsertId(), $userId);
    }

    public function listVisible(int $userId): array {
        $own = $this->fetchOwnRows($userId);
        $shared = $this->fetchSharedRows($userId);
        $notes = [];

        foreach ($own as $row) {
            $notes[] = $this->formatNote($row, $userId, false);
        }
        foreach ($shared as $row) {
            $notes[] = $this->formatNote($row, $userId, true);
        }

        usort($notes, function(array $a, array $b) {
            $pinCompare = (int)$b['pinned'] <=> (int)$a['pinned'];
            if ($pinCompare !== 0) return $pinCompare;

            $aTime = strtotime($a['pinnedAt'] ?: $a['updatedAt'] ?: $a['createdAt']) ?: 0;
            $bTime = strtotime($b['pinnedAt'] ?: $b['updatedAt'] ?: $b['createdAt']) ?: 0;
            return $bTime <=> $aTime;
        });

        return $notes;
    }

    public function getVisible(int $noteId, int $userId): array {
        $stmt = $this->db->prepare(
            'SELECT n.*, u.email AS owner_email, u.display_name AS owner_name
             FROM notes n
             JOIN users u ON u.id = n.user_id
             WHERE n.id = ? AND n.user_id = ?'
        );
        $stmt->execute([$noteId, $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row) return $this->formatNote($row, $userId, false);

        $stmt = $this->db->prepare(
            'SELECT n.*, u.email AS owner_email, u.display_name AS owner_name,
                    ns.id AS share_id, ns.permission, ns.created_at AS shared_at,
                    owner.email AS shared_by_email, owner.display_name AS shared_by_name
             FROM note_shares ns
             JOIN notes n ON n.id = ns.note_id
             JOIN users u ON u.id = n.user_id
             JOIN users owner ON owner.id = ns.shared_by
             WHERE n.id = ? AND ns.shared_with_user_id = ?'
        );
        $stmt->execute([$noteId, $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) throw new RuntimeException('Note not found.');

        return $this->formatNote($row, $userId, true);
    }

    public function update(int $noteId, int $userId, array $data): array {
        $access = $this->accessFor($noteId, $userId);
        if (!$access['found']) throw new RuntimeException('Note not found.');
        if ($access['received'] && $access['permission'] !== 'edit') {
            throw new RuntimeException('This shared note is read-only.');
        }

        $fields = [];
        $values = [];
        $canManage = !$access['received'];

        if (array_key_exists('title', $data)) {
            $fields[] = 'title = ?';
            $values[] = trim((string)$data['title']);
        }
        if (array_key_exists('content', $data)) {
            $fields[] = 'content = ?';
            $values[] = (string)$data['content'];
        }
        if ($canManage && array_key_exists('pinned', $data)) {
            $isPinned = (bool)$data['pinned'];
            $fields[] = 'is_pinned = ?';
            $values[] = $isPinned ? 1 : 0;
            $fields[] = 'pinned_at = ?';
            $values[] = $isPinned ? date('Y-m-d H:i:s') : null;
        }
        if ($canManage && array_key_exists('image', $data)) {
            $current = $this->rowById($noteId);
            delete_public_file($current['image_url'] ?? null);
            $imagePath = $data['image'] ? save_data_url_upload((string)$data['image'], 'notes', 'note_' . $noteId) : null;
            $fields[] = 'image_url = ?';
            $values[] = $imagePath;
        }

        if ($fields) {
            $values[] = $noteId;
            $stmt = $this->db->prepare('UPDATE notes SET ' . implode(', ', $fields) . ' WHERE id = ?');
            $stmt->execute($values);
        }

        if ($canManage && array_key_exists('labels', $data) && is_array($data['labels'])) {
            (new LabelService($this->db))->replaceNoteLabels($userId, $noteId, $data['labels']);
        }

        return $this->getVisible($noteId, $userId);
    }

    public function deleteOrLeave(int $noteId, int $userId): void {
        $access = $this->accessFor($noteId, $userId);
        if (!$access['found']) throw new RuntimeException('Note not found.');

        if ($access['received']) {
            $stmt = $this->db->prepare('DELETE FROM note_shares WHERE note_id = ? AND shared_with_user_id = ?');
            $stmt->execute([$noteId, $userId]);
            $this->refreshSharedFlag($noteId);
            return;
        }

        $current = $this->rowById($noteId);
        delete_public_file($current['image_url'] ?? null);
        $stmt = $this->db->prepare('DELETE FROM notes WHERE id = ? AND user_id = ?');
        $stmt->execute([$noteId, $userId]);
    }

    public function lock(int $noteId, int $userId, string $password, string $confirm): array {
        if (!preg_match('/^\d{4}$/', $password)) {
            throw new InvalidArgumentException('Passcode must be exactly 4 digits.');
        }
        if ($password !== $confirm) {
            throw new InvalidArgumentException('Passcodes do not match.');
        }
        $this->assertOwner($noteId, $userId);

        $stmt = $this->db->prepare('UPDATE notes SET is_locked = 1, lock_password_hash = ? WHERE id = ? AND user_id = ?');
        $stmt->execute([password_hash($password, PASSWORD_BCRYPT), $noteId, $userId]);

        return $this->getVisible($noteId, $userId);
    }

    public function unlock(int $noteId, int $userId, string $password): array {
        $row = $this->ownerRow($noteId, $userId);
        if (!$row) throw new RuntimeException('Note not found.');
        if (!password_verify($password, $row['lock_password_hash'] ?? '')) {
            throw new InvalidArgumentException('Passcode is incorrect.');
        }

        $stmt = $this->db->prepare('UPDATE notes SET is_locked = 0, lock_password_hash = NULL WHERE id = ? AND user_id = ?');
        $stmt->execute([$noteId, $userId]);

        return $this->getVisible($noteId, $userId);
    }

    public function changeLockPassword(int $noteId, int $userId, string $current, string $password, string $confirm): array {
        $row = $this->ownerRow($noteId, $userId);
        if (!$row) throw new RuntimeException('Note not found.');
        if (!password_verify($current, $row['lock_password_hash'] ?? '')) {
            throw new InvalidArgumentException('Current passcode is incorrect.');
        }
        if (!preg_match('/^\d{4}$/', $password)) {
            throw new InvalidArgumentException('New passcode must be exactly 4 digits.');
        }
        if ($password !== $confirm) {
            throw new InvalidArgumentException('New passcodes do not match.');
        }

        $stmt = $this->db->prepare('UPDATE notes SET lock_password_hash = ? WHERE id = ? AND user_id = ?');
        $stmt->execute([password_hash($password, PASSWORD_BCRYPT), $noteId, $userId]);

        return $this->getVisible($noteId, $userId);
    }

    public function verifyPassword(int $noteId, int $userId, string $password): array {
        $row = $this->ownerRow($noteId, $userId);
        if (!$row) throw new RuntimeException('Note not found.');

        return ['success' => password_verify($password, $row['lock_password_hash'] ?? '')];
    }

    public function search(int $userId, string $keyword): array {
        $keyword = trim($keyword);
        if ($keyword === '') return [];

        return array_values(array_filter($this->listVisible($userId), function(array $note) use ($keyword) {
            $haystack = strtolower(($note['title'] ?? '') . ' ' . ($note['content'] ?? ''));
            return str_contains($haystack, strtolower($keyword));
        }));
    }

    private function fetchOwnRows(int $userId): array {
        $stmt = $this->db->prepare(
            'SELECT n.*, u.email AS owner_email, u.display_name AS owner_name
             FROM notes n
             JOIN users u ON u.id = n.user_id
             WHERE n.user_id = ?
             ORDER BY n.is_pinned DESC, COALESCE(n.pinned_at, n.updated_at) DESC'
        );
        $stmt->execute([$userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    private function fetchSharedRows(int $userId): array {
        if (!$this->isUserActive($userId)) {
            return [];
        }

        $stmt = $this->db->prepare(
            'SELECT n.*, u.email AS owner_email, u.display_name AS owner_name,
                    ns.id AS share_id, ns.permission, ns.created_at AS shared_at,
                    owner.email AS shared_by_email, owner.display_name AS shared_by_name
             FROM note_shares ns
             JOIN notes n ON n.id = ns.note_id
             JOIN users u ON u.id = n.user_id
             JOIN users owner ON owner.id = ns.shared_by
             WHERE ns.shared_with_user_id = ?
             ORDER BY ns.created_at DESC'
        );
        $stmt->execute([$userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    private function isUserActive(int $userId): bool {
        $stmt = $this->db->prepare('SELECT is_active FROM users WHERE id = ?');
        $stmt->execute([$userId]);
        return (bool)$stmt->fetchColumn();
    }

    private function formatNote(array $row, int $viewerId, bool $received): array {
        $labels = $this->labelsForNote((int)$row['id']);
        $sharedWith = $received ? [] : $this->sharedEmailsForNote((int)$row['id']);

        return [
            'id' => (int)$row['id'],
            'ownerEmail' => $row['owner_email'] ?? '',
            'title' => $row['title'] ?? '',
            'content' => $row['content'] ?? '',
            'labels' => $labels,
            'image' => asset_url($row['image_url'] ?? ''),
            'imageKey' => $row['image_url'] ?? '',
            'pinned' => !$received && (bool)$row['is_pinned'],
            'pinnedAt' => $row['pinned_at'] ?? null,
            'locked' => !$received && (bool)$row['is_locked'],
            'lockPasscode' => '',
            'sharedWith' => $sharedWith,
            'received' => $received,
            'sharedBy' => $received ? ($row['shared_by_email'] ?? '') : '',
            'sharedByName' => $received ? ($row['shared_by_name'] ?? '') : '',
            'permission' => $received ? ($row['permission'] ?? 'read') : 'owner',
            'shareId' => isset($row['share_id']) ? (int)$row['share_id'] : null,
            'sharedAt' => $row['shared_at'] ?? null,
            'sourceNoteId' => $received ? (int)$row['id'] : null,
            'createdAt' => $row['created_at'] ?? null,
            'updatedAt' => $row['updated_at'] ?? null,
            'isNew' => false,
        ];
    }

    private function labelsForNote(int $noteId): array {
        $stmt = $this->db->prepare('SELECT name FROM note_labels WHERE note_id = ? ORDER BY name ASC');
        $stmt->execute([$noteId]);
        return array_column($stmt->fetchAll(PDO::FETCH_ASSOC), 'name');
    }

    private function sharedEmailsForNote(int $noteId): array {
        $stmt = $this->db->prepare(
            'SELECT u.email FROM note_shares ns JOIN users u ON u.id = ns.shared_with_user_id WHERE ns.note_id = ? ORDER BY u.email'
        );
        $stmt->execute([$noteId]);
        return array_column($stmt->fetchAll(PDO::FETCH_ASSOC), 'email');
    }

    private function accessFor(int $noteId, int $userId): array {
        if ($this->ownerRow($noteId, $userId)) {
            return ['found' => true, 'received' => false, 'permission' => 'owner'];
        }

        $stmt = $this->db->prepare('SELECT permission FROM note_shares WHERE note_id = ? AND shared_with_user_id = ?');
        $stmt->execute([$noteId, $userId]);
        $permission = $stmt->fetchColumn();
        if ($permission) {
            return ['found' => true, 'received' => true, 'permission' => $permission];
        }

        return ['found' => false, 'received' => false, 'permission' => null];
    }

    private function assertOwner(int $noteId, int $userId): void {
        if (!$this->ownerRow($noteId, $userId)) throw new RuntimeException('Note not found.');
    }

    private function ownerRow(int $noteId, int $userId): ?array {
        $stmt = $this->db->prepare('SELECT * FROM notes WHERE id = ? AND user_id = ?');
        $stmt->execute([$noteId, $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    private function rowById(int $noteId): ?array {
        $stmt = $this->db->prepare('SELECT * FROM notes WHERE id = ?');
        $stmt->execute([$noteId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    private function refreshSharedFlag(int $noteId): void {
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM note_shares WHERE note_id = ?');
        $stmt->execute([$noteId]);
        $hasShares = (int)$stmt->fetchColumn() > 0;

        $update = $this->db->prepare('UPDATE notes SET is_shared = ? WHERE id = ?');
        $update->execute([$hasShares ? 1 : 0, $noteId]);
    }
}
