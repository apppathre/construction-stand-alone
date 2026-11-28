<?php

namespace App\Models;

use CodeIgniter\Database\BaseConnection;

class LoginModel
{
    protected BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? db_connect();
    }

    /**
     * @return object|null user row
     */
    public function checkLogin(string $email, string $password): ?object
    {
        $email = trim($email);
        if ($email === '' || $password === '') {
            return null;
        }

        $user = $this->db->table('users')
            ->where('email', $email)
            ->where('is_active', 1)
            ->get()
            ->getRow();

        if ($user === null || ! password_verify($password, (string) $user->password_hash)) {
            return null;
        }

        return $user;
    }

    /**
     * @return array{session_token:string,hash_tag:string,sec_check:string,expiry:int}
     */
    public function createSession(int $userId, string $ipAddress = '', int $ttlSeconds = 21600): array
    {
        $sessionToken = bin2hex(random_bytes(24));
        $hashTag      = bin2hex(random_bytes(16));
        $secCheck     = bin2hex(random_bytes(16));
        $expiry       = time() + max(300, $ttlSeconds);
        $now          = date('Y-m-d H:i:s');

        $this->db->table('user_logged_sessions')->insert([
            'user_id'         => $userId,
            'session_token'   => $sessionToken,
            'hash_tag'        => $hashTag,
            'sec_check'       => $secCheck,
            'ip_address'      => $ipAddress !== '' ? $ipAddress : null,
            'logged_status'   => 1,
            'session_expiry'  => date('Y-m-d H:i:s', $expiry),
            'created_at'      => $now,
        ]);

        return [
            'session_token' => $sessionToken,
            'hash_tag'      => $hashTag,
            'sec_check'     => $secCheck,
            'expiry'        => $expiry,
        ];
    }

    /**
     * Validate cookies against users + sessions.
     */
    public function checkValidity(): ?object
    {
        if (
            empty($_COOKIE['_HEID'])
            || empty($_COOKIE['hashTag'])
            || empty($_COOKIE['secCheck'])
            || empty($_COOKIE['sessionId'])
        ) {
            return null;
        }

        $userId = convert_uudecode((string) $_COOKIE['_HEID']);
        if ($userId === false || $userId === '' || ! ctype_digit((string) $userId)) {
            return null;
        }

        $builder = $this->db->table('users as u');
        $builder->select('u.*, s.session_expiry');
        $builder->join('user_logged_sessions as s', 's.user_id = u.id', 'inner');
        $builder->where('u.id', (int) $userId);
        $builder->where('u.is_active', 1);
        $builder->where('s.session_token', (string) $_COOKIE['sessionId']);
        $builder->where('s.hash_tag', (string) $_COOKIE['hashTag']);
        $builder->where('s.sec_check', (string) $_COOKIE['secCheck']);
        $builder->where('s.logged_status', 1);

        $row = $builder->get()->getRow();
        if ($row === null) {
            return null;
        }

        if ((string) $row->session_expiry <= date('Y-m-d H:i:s')) {
            return null;
        }

        return $row;
    }

    public function invalidateSession(?string $sessionToken = null): void
    {
        $sessionToken = $sessionToken ?? ($_COOKIE['sessionId'] ?? '');
        if ($sessionToken === '') {
            return;
        }

        $this->db->table('user_logged_sessions')
            ->where('session_token', $sessionToken)
            ->update(['logged_status' => 0]);
    }

    /**
     * Recent login sessions for Profile (newest first).
     *
     * @return list<object>
     */
    public function listSessionsForUser(int $userId, int $limit = 15): array
    {
        if ($userId <= 0 || ! $this->db->tableExists('user_logged_sessions')) {
            return [];
        }

        return $this->db->table('user_logged_sessions')
            ->where('user_id', $userId)
            ->orderBy('id', 'DESC')
            ->limit(max(1, min(50, $limit)))
            ->get()
            ->getResult();
    }

    public function revokeSessionForUser(int $userId, string $sessionToken): bool
    {
        if ($userId <= 0 || $sessionToken === '') {
            return false;
        }
        $this->db->table('user_logged_sessions')
            ->where('user_id', $userId)
            ->where('session_token', $sessionToken)
            ->where('logged_status', 1)
            ->update(['logged_status' => 0]);

        return $this->db->affectedRows() > 0;
    }

    public function revokeOtherSessionsForUser(int $userId, string $keepToken): int
    {
        if ($userId <= 0) {
            return 0;
        }
        $b = $this->db->table('user_logged_sessions')
            ->where('user_id', $userId)
            ->where('logged_status', 1);
        if ($keepToken !== '') {
            $b->where('session_token !=', $keepToken);
        }
        $b->update(['logged_status' => 0]);

        return $this->db->affectedRows();
    }

    public function findActiveByEmail(string $email): ?object
    {
        $email = trim($email);
        if ($email === '') {
            return null;
        }

        return $this->db->table('users')
            ->where('email', $email)
            ->where('is_active', 1)
            ->get()
            ->getRow();
    }

    /**
     * Create reset token + 4-digit OTP (valid 10 minutes at verify time).
     */
    public function generatePasswordResetToken(int $userId): object
    {
        $tokenOtp = (string) random_int(1000, 9999);
        $tokenNo  = bin2hex(random_bytes(16));

        $this->db->table('forgot_pass_token')->insert([
            'user_id'    => $userId,
            'token_no'   => $tokenNo,
            'token_otp'  => $tokenOtp,
            'token_time' => date('Y-m-d H:i:s'),
        ]);

        $tokenId = (int) $this->db->insertID();

        return $this->db->table('forgot_pass_token')->where('token_id', $tokenId)->get()->getRow();
    }

    public function getValidUserDataForToken(string $tokenno, string $userid): ?object
    {
        $userId = (int) $userid;
        if ($tokenno === '' || $userId <= 0) {
            return null;
        }

        return $this->db->table('forgot_pass_token as a')
            ->select('a.*, u.id AS user_id, u.name, u.email')
            ->join('users as u', 'u.id = a.user_id', 'inner')
            ->where('a.token_no', $tokenno)
            ->where('u.id', $userId)
            ->where('u.is_active', 1)
            ->get()
            ->getRow();
    }

    public function verifyTokenAndOtp(string $tokenno, string $otp): ?object
    {
        return $this->db->table('forgot_pass_token')
            ->where('token_no', $tokenno)
            ->where('token_otp', $otp)
            ->get()
            ->getRow();
    }

    public function updatePassword(int $userId, string $plainPassword): void
    {
        $this->db->table('users')->where('id', $userId)->update([
            'password_hash' => password_hash($plainPassword, PASSWORD_DEFAULT),
            'updated_at'    => date('Y-m-d H:i:s'),
        ]);
    }

    public function deleteResetToken(int $tokenId): void
    {
        $this->db->table('forgot_pass_token')->where('token_id', $tokenId)->delete();
    }
}