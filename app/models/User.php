<?php

declare(strict_types=1);

class User extends BaseModel
{
    protected string $table = 'users';
    protected string $primaryKey = 'user_id';

    public const RECOVERY_QUESTIONS = [
        'What is the name of your first pet?',
        'What barangay or street did you grow up in?',
        'What is your mother\'s maiden first name?',
        'What was the name of your elementary school?',
        'What is your favorite local food?',
    ];

    private ?int $userId = null;
    private int $roleId = 0;
    private string $roleName = '';
    private string $fullName = '';
    private ?string $username = null;
    private string $email = '';
    private string $passwordHash = '';
    private bool $isActive = true;
    private ?int $riderId = null;
    private ?int $customerId = null;

    public function getUserId(): ?int { return $this->userId; }
    public function setUserId(?int $userId): void { $this->userId = $userId; }

    public function getRoleId(): int { return $this->roleId; }
    public function setRoleId(int $roleId): void { $this->roleId = $roleId; }

    public function getRoleName(): string { return $this->roleName; }
    public function setRoleName(string $roleName): void { $this->roleName = $roleName; }

    public function getFullName(): string { return $this->fullName; }
    public function setFullName(string $fullName): void { $this->fullName = trim($fullName); }

    public function getUsername(): ?string { return $this->username; }
    public function setUsername(?string $username): void
    {
        $u = $username !== null ? strtolower(trim($username)) : '';
        $this->username = $u !== '' ? $u : null;
    }

    public function getEmail(): string { return $this->email; }
    public function setEmail(?string $email): void { $this->email = strtolower(trim((string) ($email ?? ''))); }

    public function getPasswordHash(): string { return $this->passwordHash; }
    public function setPasswordHash(string $passwordHash): void { $this->passwordHash = $passwordHash; }

    public function getIsActive(): bool { return $this->isActive; }
    public function setIsActive(bool $isActive): void { $this->isActive = $isActive; }

    public function getRiderId(): ?int { return $this->riderId; }
    public function setRiderId(?int $riderId): void { $this->riderId = $riderId; }

    public function getCustomerId(): ?int { return $this->customerId; }
    public function setCustomerId(?int $customerId): void { $this->customerId = $customerId; }

    public function findByIdentifier(string $identifier): ?array
    {
        $id = trim($identifier);
        if ($id === '') {
            return null;
        }

        try {
            $sql = 'SELECT u.user_id, u.role_id, r.role_name, u.full_name, u.username, u.email, u.password_hash, u.is_active,
                           u.recovery_question, u.recovery_answer_hash,
                           rd.rider_id, rd.rider_code, c.customer_id, c.customer_code
                    FROM users u
                    JOIN roles r ON r.role_id = u.role_id
                    LEFT JOIN riders rd ON rd.user_id = u.user_id
                    LEFT JOIN customers c ON c.user_id = u.user_id
                    WHERE LOWER(COALESCE(u.email, \'\')) = LOWER(:id)
                       OR LOWER(COALESCE(u.username, \'\')) = LOWER(:id2)
                       OR LOWER(COALESCE(rd.rider_code, \'\')) = LOWER(:id3)
                       OR LOWER(COALESCE(c.customer_code, \'\')) = LOWER(:id4)
                    LIMIT 1';
            $stmt = $this->db->prepare($sql);
            $stmt->execute([':id' => $id, ':id2' => $id, ':id3' => $id, ':id4' => $id]);
            $row = $stmt->fetch();
            return $row ?: null;
        } catch (PDOException $e) {
            $this->handleDbException($e, 'Account lookup failed.');
        }
    }

    public function findWithRoleById(int $userId): ?array
    {
        try {
            $sql = 'SELECT u.user_id, u.role_id, r.role_name, u.full_name, u.username, u.email, u.is_active,
                           u.recovery_question,
                           rd.rider_id, rd.rider_code, rd.contact_no,
                           c.customer_id, c.customer_code, c.receipt_display_name
                    FROM users u
                    JOIN roles r ON r.role_id = u.role_id
                    LEFT JOIN riders rd ON rd.user_id = u.user_id
                    LEFT JOIN customers c ON c.user_id = u.user_id
                    WHERE u.user_id = :uid
                    LIMIT 1';
            $stmt = $this->db->prepare($sql);
            $stmt->execute([':uid' => $userId]);
            $row = $stmt->fetch();
            return $row ?: null;
        } catch (PDOException $e) {
            $this->handleDbException($e, 'Failed to load user account.');
        }
    }

    public function authenticate(string $identifier, string $password): ?array
    {
        $user = $this->findByIdentifier($identifier);
        if (!$user || !password_verify($password, $user['password_hash'])) {
            return null;
        }

        if (!(bool) $user['is_active']) {
            throw new RuntimeException('This account is inactive. Please contact the Administrator.');
        }

        return $user;
    }

    public static function createTypedUser(array $sessionUser): User
    {
        $role = $sessionUser['role_name'] ?? '';
        $instance = match ($role) {
            'Administrator' => new AdministratorUser(),
            'Customer' => new CustomerUser(),
            default => new RiderUser(),
        };
        $instance->setUserId((int) $sessionUser['user_id']);
        $instance->setRoleName($role);
        $instance->setFullName($sessionUser['full_name']);
        $instance->setUsername($sessionUser['username'] ?? null);
        $instance->setEmail($sessionUser['email'] ?? '');
        $instance->setRiderId(isset($sessionUser['rider_id']) ? (int) $sessionUser['rider_id'] : null);
        $instance->setCustomerId(isset($sessionUser['customer_id']) ? (int) $sessionUser['customer_id'] : null);
        return $instance;
    }

    public function getDashboardData(): array
    {
        return [];
    }

    public function getMenuItems(): array
    {
        return [];
    }

    public function setSecurityRecovery(int $userId, string $question, string $answer): void
    {
        $cleanQ = trim($question);
        $cleanA = strtolower(trim($answer));
        if ($cleanQ === '' || strlen($cleanA) < 2) {
            throw new RuntimeException('Choose a security recovery question and enter an answer (at least 2 characters).');
        }
        try {
            $this->db->prepare(
                'UPDATE users SET recovery_question = :q, recovery_answer_hash = :ah WHERE user_id = :uid'
            )->execute([
                ':q' => mb_substr($cleanQ, 0, 180),
                ':ah' => password_hash($cleanA, PASSWORD_BCRYPT),
                ':uid' => $userId,
            ]);
        } catch (PDOException $e) {
            $this->handleDbException($e, 'Failed to save security recovery question.');
        }
    }

    public function verifySecurityRecoveryAndResetPassword(string $identifier, string $answer, string $newPassword): bool
    {
        if (strlen($newPassword) < 8) {
            throw new RuntimeException('New password must be at least 8 characters.');
        }
        $user = $this->findByIdentifier($identifier);
        if (!$user || !(bool) $user['is_active']) {
            return false;
        }
        if (empty($user['recovery_answer_hash'])) {
            throw new RuntimeException('This account has not set a security recovery question. Please use Email Code sign-in or contact the Administrator.');
        }
        $cleanA = strtolower(trim($answer));
        if (!password_verify($cleanA, (string) $user['recovery_answer_hash'])) {
            return false;
        }

        try {
            $this->db->prepare('UPDATE users SET password_hash = :hash WHERE user_id = :uid')
                ->execute([
                    ':hash' => password_hash($newPassword, PASSWORD_BCRYPT),
                    ':uid' => (int) $user['user_id'],
                ]);
            return true;
        } catch (PDOException $e) {
            $this->handleDbException($e, 'Failed to reset password.');
        }
    }

    public function updatePassword(int $userId, string $newPassword): void
    {
        if (strlen($newPassword) < 8) {
            throw new RuntimeException('New password must be at least 8 characters.');
        }

        try {
            $this->db->prepare('UPDATE users SET password_hash = :hash WHERE user_id = :uid')
                ->execute([
                    ':hash' => password_hash($newPassword, PASSWORD_BCRYPT),
                    ':uid' => $userId,
                ]);
        } catch (PDOException $e) {
            $this->handleDbException($e, 'Failed to update password.');
        }
    }

    public function updateAccountDetails(
        int $userId,
        ?string $email,
        ?string $username,
        ?int $riderId = null,
        ?string $contactNo = null
    ): void {
        try {
            $this->db->beginTransaction();

            $stmt = $this->db->prepare('UPDATE users SET email = :email, username = :username WHERE user_id = :uid');
            $stmt->execute([
                ':email' => ($email !== null && $email !== '') ? $email : null,
                ':username' => ($username !== null && $username !== '') ? $username : null,
                ':uid' => $userId,
            ]);

            if ($riderId !== null && $riderId > 0 && $contactNo !== null) {
                $this->db->prepare('UPDATE riders SET contact_no = :contact WHERE rider_id = :rid')
                    ->execute([
                        ':contact' => $contactNo,
                        ':rid' => $riderId,
                    ]);
            }

            $this->db->commit();
        } catch (PDOException $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            if ((string) $e->getCode() === '23505') {
                throw new RuntimeException('That email or username is already in use by another account.');
            }
            $this->handleDbException($e, 'Failed to update account details.');
        }
    }
}
