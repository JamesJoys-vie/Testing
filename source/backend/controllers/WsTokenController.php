<?php

class WsTokenController {
    public function __construct(private PDO $db) {}

    public function issue(): void {
        json_response((new WsTokenService($this->db))->issue(require_user_id()), 201);
    }
}
