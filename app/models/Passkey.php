<?php

declare(strict_types=1);

class Passkey extends BaseModel
{
    protected string $table = 'user_passkeys';
    protected string $primaryKey = 'passkey_id';

    public function getForUser(int $userId): array
    {
        try {
            $stmt = $this->db->prepare(
                'SELECT passkey_id, user_id, credential_id, device_name, created_at, last_used_at
                 FROM user_passkeys
                 WHERE user_id = :uid
                 ORDER BY passkey_id DESC'
            );
            $stmt->execute([':uid' => $userId]);
            return $stmt->fetchAll();
        } catch (PDOException $e) {
            $this->handleDbException($e, 'Failed to load passkeys.');
        }
    }

    public function findByCredentialId(string $credentialId): ?array
    {
        try {
            $stmt = $this->db->prepare(
                'SELECT * FROM user_passkeys WHERE credential_id = :cid LIMIT 1'
            );
            $stmt->execute([':cid' => $credentialId]);
            $row = $stmt->fetch();
            return $row ?: null;
        } catch (PDOException $e) {
            $this->handleDbException($e, 'Failed to look up passkey.');
        }
    }

    public function create(
        int $userId,
        string $credentialId,
        string $publicKeyPem,
        int $coseAlg,
        int $signCount,
        string $deviceName
    ): int {
        $name = trim($deviceName);
        if ($name === '') {
            $name = 'Passkey';
        }
        $name = mb_substr($name, 0, 100);

        try {
            $stmt = $this->db->prepare(
                'INSERT INTO user_passkeys (user_id, credential_id, public_key_pem, cose_alg, sign_count, device_name)
                 VALUES (:uid, :cid, :pem, :alg, :sc, :name)
                 RETURNING passkey_id'
            );
            $stmt->execute([
                ':uid' => $userId,
                ':cid' => $credentialId,
                ':pem' => $publicKeyPem,
                ':alg' => $coseAlg,
                ':sc' => $signCount,
                ':name' => $name,
            ]);
            return (int) $stmt->fetchColumn();
        } catch (PDOException $e) {
            $this->handleDbException($e, 'Failed to save passkey.');
        }
    }

    public function updateUsage(int $passkeyId, int $signCount): void
    {
        try {
            $this->db->prepare(
                'UPDATE user_passkeys SET sign_count = :sc, last_used_at = NOW() WHERE passkey_id = :id'
            )->execute([
                ':sc' => $signCount,
                ':id' => $passkeyId,
            ]);
        } catch (PDOException $e) {
            $this->handleDbException($e, 'Failed to update passkey usage.');
        }
    }

    public function deleteForUser(int $passkeyId, int $userId): bool
    {
        try {
            $stmt = $this->db->prepare(
                'DELETE FROM user_passkeys WHERE passkey_id = :id AND user_id = :uid'
            );
            $stmt->execute([
                ':id' => $passkeyId,
                ':uid' => $userId,
            ]);
            return $stmt->rowCount() > 0;
        } catch (PDOException $e) {
            $this->handleDbException($e, 'Failed to remove passkey.');
        }
    }
}
