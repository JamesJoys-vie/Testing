<?php

class AuthController {
    public function __construct(private PDO $db) {}

    public function register(): void {
        try {
            json_response((new AuthService($this->db))->register(json_input()), 201);
        } catch (Throwable $e) {
            json_response(['error' => $e->getMessage()], 400);
        }
    }

    public function login(): void {
        $data = json_input();
        try {
            $user = (new AuthService($this->db))->login($data['email'] ?? '', $data['password'] ?? '');
            json_response($user);
        } catch (Throwable $e) {
            json_response(['error' => $e->getMessage()], 401);
        }
    }

    public function logout(): void {
        (new AuthService($this->db))->logout();
        json_response(['message' => 'Logged out.']);
    }

    public function me(): void {
        $user = (new AuthService($this->db))->currentUser();
        if (!$user) {
            json_response(['error' => 'Unauthorized'], 401);
            return;
        }

        json_response($user);
    }

    public function activate(): void {
        $ok = (new AuthService($this->db))->activate($_GET['token'] ?? '');
        if (!$ok) {
            json_response(['error' => 'Invalid activation token.'], 400);
            return;
        }

        json_response(['message' => 'Account activated.']);
    }

    public function activationStatus(): void {
        json_response((new AuthService($this->db))->activationStatus(require_user_id()));
    }

    public function resendActivation(): void {
        try {
            json_response((new AuthService($this->db))->resendActivation(json_input()['email'] ?? ''));
        } catch (Throwable $e) {
            json_response(['error' => $e->getMessage()], 400);
        }
    }

    public function forgotPassword(): void {
        try {
            json_response((new AuthService($this->db))->forgotPassword(json_input()['email'] ?? ''));
        } catch (Throwable $e) {
            json_response(['error' => $e->getMessage()], 400);
        }
    }

    public function verifyResetOtp(): void {
        $data = json_input();
        $ok = (new AuthService($this->db))->verifyResetOtp($data['email'] ?? '', $data['otp'] ?? $data['code'] ?? '');
        json_response(['success' => $ok]);
    }

    public function resetPassword(): void {
        try {
            (new AuthService($this->db))->resetPassword(json_input());
            json_response(['message' => 'Password reset successfully.']);
        } catch (Throwable $e) {
            json_response(['error' => $e->getMessage()], 400);
        }
    }

    public function changePassword(): void {
        try {
            (new AuthService($this->db))->changePassword(require_user_id(), json_input());
            json_response(['message' => 'Password changed successfully.']);
        } catch (Throwable $e) {
            json_response(['error' => $e->getMessage()], 400);
        }
    }
}
