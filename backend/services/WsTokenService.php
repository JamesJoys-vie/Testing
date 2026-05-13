<?php

class WsTokenService {
    private const TTL_SECONDS = 60;

    public function __construct(private PDO $db) {}

    public function issue(int $userId): array {
        $this->db->prepare('DELETE FROM ws_tokens WHERE expires_at < NOW()')->execute();

        $token = bin2hex(random_bytes(24));
        $stmt = $this->db->prepare(
            'INSERT INTO ws_tokens (token, user_id, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 60 SECOND))'
        );
        $stmt->execute([$token, $userId]);

        return ['token' => $token, 'expiresIn' => self::TTL_SECONDS];
    }
}
