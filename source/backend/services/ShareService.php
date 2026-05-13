<?php

class ShareService {
    public function __construct(private PDO $db) {}

    public function create(int $noteId, int $ownerId, array $data): array {
        $emails = $data['emails'] ?? null;
        if (!is_array($emails)) {
            $email = $data['email'] ?? '';
            $emails = $email ? [$email] : [];
        }

        $permission = $data['permission'] ?? 'read';
        if (!in_array($permission, ['read', 'edit'], true)) {
            throw new InvalidArgumentException('Invalid permission.');
        }
        if (!$emails) {
            throw new InvalidArgumentException('Email required.');
        }

        $this->assertOwner($noteId, $ownerId);
        $created = [];

        foreach ($emails as $email) {
            $recipient = $this->findUserByEmail(normalize_email((string)$email));
            if (!$recipient) throw new RuntimeException('No account found with this email.');
            if ((int)$recipient['id'] === $ownerId) throw new InvalidArgumentException('Cannot share a note with yourself.');
            if (!(bool)$recipient['is_active']) {
                throw new InvalidArgumentException('This user must verify their account before they can receive shared notes.');
            }

            $stmt = $this->db->prepare(
                'INSERT INTO note_shares (note_id, shared_by, shared_with_user_id, permission)
                 VALUES (?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE permission = VALUES(permission), updated_at = CURRENT_TIMESTAMP'
            );
            $stmt->execute([$noteId, $ownerId, (int)$recipient['id'], $permission]);
            $created[] = normalize_email((string)$email);
        }

        $this->db->prepare('UPDATE notes SET is_shared = 1 WHERE id = ?')->execute([$noteId]);

        return [
            'message' => 'Note shared.',
            'sharedWith' => $created,
            'note' => (new NoteService($this->db))->getVisible($noteId, $ownerId),
        ];
    }

    public function listForNote(int $noteId, int $ownerId): array {
        $this->assertOwner($noteId, $ownerId);
        $stmt = $this->db->prepare(
            'SELECT ns.id, ns.permission, ns.created_at, u.email, u.display_name
             FROM note_shares ns
             JOIN users u ON u.id = ns.shared_with_user_id
             WHERE ns.note_id = ?
             ORDER BY ns.created_at DESC'
        );
        $stmt->execute([$noteId]);

        return array_map(fn($row) => [
            'id' => (int)$row['id'],
            'email' => $row['email'],
            'displayName' => $row['display_name'],
            'permission' => $row['permission'],
            'createdAt' => $row['created_at'],
        ], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    public function updatePermission(int $noteId, int $shareId, int $ownerId, string $permission): void {
        if (!in_array($permission, ['read', 'edit'], true)) {
            throw new InvalidArgumentException('Invalid permission.');
        }
        $this->assertOwner($noteId, $ownerId);

        $stmt = $this->db->prepare('UPDATE note_shares SET permission = ? WHERE id = ? AND note_id = ?');
        $stmt->execute([$permission, $shareId, $noteId]);
        if ($stmt->rowCount() === 0) throw new RuntimeException('Share not found.');
    }

    public function revoke(int $noteId, int $shareId, int $ownerId): void {
        $this->assertOwner($noteId, $ownerId);

        $stmt = $this->db->prepare('DELETE FROM note_shares WHERE id = ? AND note_id = ?');
        $stmt->execute([$shareId, $noteId]);
        if ($stmt->rowCount() === 0) throw new RuntimeException('Share not found.');

        $this->refreshSharedFlag($noteId);
    }

    public function sharedWithMe(int $userId): array {
        return array_values(array_filter(
            (new NoteService($this->db))->listVisible($userId),
            fn($note) => (bool)$note['received']
        ));
    }

    private function assertOwner(int $noteId, int $ownerId): void {
        $stmt = $this->db->prepare('SELECT id FROM notes WHERE id = ? AND user_id = ?');
        $stmt->execute([$noteId, $ownerId]);
        if (!$stmt->fetchColumn()) throw new RuntimeException('Note not found.');
    }

    private function findUserByEmail(string $email): ?array {
        $stmt = $this->db->prepare('SELECT id, email, is_active FROM users WHERE email = ?');
        $stmt->execute([$email]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    private function refreshSharedFlag(int $noteId): void {
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM note_shares WHERE note_id = ?');
        $stmt->execute([$noteId]);
        $hasShares = (int)$stmt->fetchColumn() > 0;

        $this->db->prepare('UPDATE notes SET is_shared = ? WHERE id = ?')->execute([$hasShares ? 1 : 0, $noteId]);
    }
}
