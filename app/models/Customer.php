<?php

declare(strict_types=1);

class Customer extends BaseModel
{
    protected string $table = 'customers';
    protected string $primaryKey = 'customer_id';

    private ?int $customerId = null;
    private string $fullName = '';
    private string $contactNo = '';
    private bool $isActive = true;

    public function getCustomerId(): ?int { return $this->customerId; }
    public function setCustomerId(?int $customerId): void { $this->customerId = $customerId; }

    public function getFullName(): string { return $this->fullName; }
    public function setFullName(string $fullName): void { $this->fullName = trim($fullName); }

    public function getContactNo(): string { return $this->contactNo; }
    public function setContactNo(string $contactNo): void { $this->contactNo = trim($contactNo); }

    public function getIsActive(): bool { return $this->isActive; }
    public function setIsActive(bool $isActive): void { $this->isActive = $isActive; }

    public function getAllWithCounts(?string $statusFilter = null): array
    {
        try {
            $where = '';
            if ($statusFilter === 'active') {
                $where = 'WHERE c.is_active = TRUE';
            } elseif ($statusFilter === 'inactive') {
                $where = 'WHERE c.is_active = FALSE';
            }

            $sql = "SELECT c.*,
                           u.email AS account_email,
                           u.username AS account_username,
                           (SELECT COUNT(*) FROM deliveries d WHERE d.customer_id = c.customer_id) AS delivery_count,
                           (SELECT COUNT(*) FROM customer_orders co WHERE co.customer_id = c.customer_id) AS order_count
                    FROM customers c
                    LEFT JOIN users u ON u.user_id = c.user_id
                    {$where}
                    ORDER BY c.customer_id DESC";
            return $this->db->query($sql)->fetchAll();
        } catch (PDOException $e) {
            $this->handleDbException($e, 'Failed to load customers.');
        }
    }

    public function getActiveCustomers(): array
    {
        return $this->getAllWithCounts('active');
    }

    public function findOrCreateForOrder(string $fullName, string $contactNo = ''): int
    {
        $cleanName = trim($fullName);
        $cleanContact = trim($contactNo);
        if ($cleanName === '') {
            throw new RuntimeException('Customer name is required.');
        }

        try {
            if ($cleanContact !== '') {
                $stmt = $this->db->prepare(
                    'SELECT customer_id FROM customers
                     WHERE LOWER(full_name) = LOWER(:name) OR contact_no = :contact
                     ORDER BY is_active DESC, customer_id ASC
                     LIMIT 1'
                );
                $stmt->execute([':name' => $cleanName, ':contact' => $cleanContact]);
            } else {
                $stmt = $this->db->prepare(
                    'SELECT customer_id FROM customers
                     WHERE LOWER(full_name) = LOWER(:name)
                     ORDER BY is_active DESC, customer_id ASC
                     LIMIT 1'
                );
                $stmt->execute([':name' => $cleanName]);
            }

            $existingId = $stmt->fetchColumn();
            if ($existingId !== false) {
                return (int) $existingId;
            }

            $stmtIns = $this->db->prepare(
                'INSERT INTO customers (full_name, contact_no, is_active)
                 VALUES (:full_name, :contact_no, TRUE)
                 RETURNING customer_id'
            );
            $stmtIns->execute([
                ':full_name' => $cleanName,
                ':contact_no' => $cleanContact !== '' ? $cleanContact : 'Not provided',
            ]);
            return (int) $stmtIns->fetchColumn();
        } catch (PDOException $e) {
            $this->handleDbException($e, 'Failed to resolve customer record.');
        }
    }

    public function create(): int
    {
        try {
            $stmt = $this->db->prepare(
                'INSERT INTO customers (full_name, contact_no, is_active)
                 VALUES (:full_name, :contact_no, :is_active)
                 RETURNING customer_id'
            );
            $stmt->execute([
                ':full_name' => $this->fullName,
                ':contact_no' => $this->contactNo,
                ':is_active' => $this->isActive ? 'true' : 'false',
            ]);
            return (int) $stmt->fetchColumn();
        } catch (PDOException $e) {
            $this->handleDbException($e, 'Failed to create customer.');
        }
    }

    public function update(int $customerId): void
    {
        try {
            $stmt = $this->db->prepare(
                'UPDATE customers SET full_name = :full_name, contact_no = :contact_no, is_active = :is_active
                 WHERE customer_id = :id'
            );
            $stmt->execute([
                ':full_name' => $this->fullName,
                ':contact_no' => $this->contactNo,
                ':is_active' => $this->isActive ? 'true' : 'false',
                ':id' => $customerId,
            ]);
        } catch (PDOException $e) {
            $this->handleDbException($e, 'Failed to update customer.');
        }
    }

    public function deleteOrDeactivate(int $customerId): string
    {
        try {
            $countStmt = $this->db->prepare(
                'SELECT (SELECT COUNT(*) FROM deliveries WHERE customer_id = :id1)
                      + (SELECT COUNT(*) FROM customer_orders WHERE customer_id = :id2)'
            );
            $countStmt->execute([':id1' => $customerId, ':id2' => $customerId]);
            $hasActivity = (int) $countStmt->fetchColumn() > 0;

            if ($hasActivity) {
                $this->db->prepare('UPDATE customers SET is_active = FALSE WHERE customer_id = :id')->execute([':id' => $customerId]);
                return 'Customer has existing deliveries or orders and was deactivated instead of deleted.';
            }

            $this->deleteById($customerId);
            return 'Customer deleted permanently.';
        } catch (PDOException $e) {
            $this->handleDbException($e, 'Failed to remove customer.');
        }
    }

    public function findByUserId(int $userId): ?array
    {
        try {
            $stmt = $this->db->prepare(
                'SELECT c.*, u.email, u.username, u.is_active AS user_active
                 FROM customers c
                 JOIN users u ON u.user_id = c.user_id
                 WHERE c.user_id = :uid
                 LIMIT 1'
            );
            $stmt->execute([':uid' => $userId]);
            $row = $stmt->fetch();
            return $row ?: null;
        } catch (PDOException $e) {
            $this->handleDbException($e, 'Failed to load customer profile.');
        }
    }

    /**
     * Register a self-service Customer account linked cleanly to the existing users & customers tables.
     * Email is OPTIONAL — username is the required unique login identifier.
     * Receipt display name defaults automatically to the customer's registered name (customizable later in Profile).
     *
     * @return array{user_id: int, customer_id: int, customer_code: string}
     */
    public function registerCustomerAccount(
        string $fullName,
        ?string $email,
        string $username,
        string $contactNo,
        string $password,
        ?string $recoveryQuestion = null,
        ?string $recoveryAnswer = null
    ): array {
        $cleanName = trim($fullName);
        $cleanEmail = strtolower(trim((string) ($email ?? '')));
        $cleanEmail = $cleanEmail !== '' ? $cleanEmail : null;
        $cleanUser = strtolower(trim($username));
        $cleanContact = trim($contactNo);
        $cleanQ = trim((string) ($recoveryQuestion ?? ''));
        $cleanA = strtolower(trim((string) ($recoveryAnswer ?? '')));

        if ($cleanName === '' || $cleanUser === '' || $cleanContact === '' || strlen($password) < 8) {
            throw new RuntimeException('Username, full name, contact number, and an 8+ character password are required.');
        }
        if ($cleanEmail === null && ($cleanQ === '' || strlen($cleanA) < 2)) {
            throw new RuntimeException('Because no email address was provided, please select a security recovery question and answer so you can recover your account.');
        }

        try {
            $this->db->beginTransaction();

            $dupUser = $this->db->prepare('SELECT user_id FROM users WHERE LOWER(username) = LOWER(:un) LIMIT 1');
            $dupUser->execute([':un' => $cleanUser]);
            if ($dupUser->fetchColumn() !== false) {
                throw new RuntimeException('That username is already taken. Please choose another.');
            }

            if ($cleanEmail !== null) {
                $dupEmail = $this->db->prepare('SELECT user_id FROM users WHERE LOWER(email) = LOWER(:em) LIMIT 1');
                $dupEmail->execute([':em' => $cleanEmail]);
                if ($dupEmail->fetchColumn() !== false) {
                    throw new RuntimeException('An account with this email address already exists.');
                }
            }

            $roleId = (int) $this->db->query("SELECT role_id FROM roles WHERE role_name = 'Customer' LIMIT 1")->fetchColumn();
            if ($roleId <= 0) {
                throw new RuntimeException('Customer role is not configured in the database.');
            }

            $uStmt = $this->db->prepare(
                'INSERT INTO users (role_id, full_name, username, email, password_hash, recovery_question, recovery_answer_hash, is_active)
                 VALUES (:rid, :name, :uname, :email, :hash, :rq, :rah, TRUE)
                 RETURNING user_id'
            );
            $uStmt->execute([
                ':rid' => $roleId,
                ':name' => $cleanName,
                ':uname' => $cleanUser,
                ':email' => $cleanEmail,
                ':hash' => password_hash($password, PASSWORD_BCRYPT),
                ':rq' => $cleanQ !== '' ? mb_substr($cleanQ, 0, 180) : null,
                ':rah' => ($cleanQ !== '' && strlen($cleanA) >= 2) ? password_hash($cleanA, PASSWORD_BCRYPT) : null,
            ]);
            $userId = (int) $uStmt->fetchColumn();

            $cStmt = $this->db->prepare(
                'INSERT INTO customers (user_id, full_name, contact_no, receipt_display_name, default_payment_method, is_active)
                 VALUES (:uid, :name, :contact, :rname, \'cash_on_delivery\', TRUE)
                 RETURNING customer_id'
            );
            $cStmt->execute([
                ':uid' => $userId,
                ':name' => $cleanName,
                ':contact' => $cleanContact,
                ':rname' => mb_substr($cleanName, 0, 120),
            ]);
            $customerId = (int) $cStmt->fetchColumn();
            $code = 'CUS-' . str_pad((string) $customerId, 4, '0', STR_PAD_LEFT);
            $this->db->prepare('UPDATE customers SET customer_code = :code WHERE customer_id = :cid')
                ->execute([':code' => $code, ':cid' => $customerId]);

            $this->db->commit();
            return ['user_id' => $userId, 'customer_id' => $customerId, 'customer_code' => $code];
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            if ($e instanceof PDOException) {
                $this->handleDbException($e, 'Failed to register customer account.');
            }
            throw $e;
        }
    }

    public function updateCustomerProfile(int $customerId, int $userId, array $data): void
    {
        $fullName = trim((string) ($data['full_name'] ?? ''));
        $contactNo = trim((string) ($data['contact_no'] ?? ''));
        $receiptName = trim((string) ($data['receipt_display_name'] ?? ''));
        $defaultPay = in_array($data['default_payment_method'] ?? '', ['cash_on_delivery', 'advance_payment'], true)
            ? $data['default_payment_method']
            : 'cash_on_delivery';
        $hasEmailKey = array_key_exists('email', $data);
        $cleanEmail = $hasEmailKey ? strtolower(trim((string) ($data['email'] ?? ''))) : null;
        if ($hasEmailKey && $cleanEmail === '') {
            $cleanEmail = null;
        }
        if ($cleanEmail !== null && !filter_var($cleanEmail, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Please enter a valid email address, or leave it blank.');
        }

        if ($fullName === '' || $contactNo === '') {
            throw new RuntimeException('Full name and contact number are required.');
        }

        try {
            $this->db->beginTransaction();
            if ($hasEmailKey) {
                if ($cleanEmail !== null) {
                    $dup = $this->db->prepare('SELECT user_id FROM users WHERE LOWER(email) = LOWER(:em) AND user_id <> :uid LIMIT 1');
                    $dup->execute([':em' => $cleanEmail, ':uid' => $userId]);
                    if ($dup->fetchColumn() !== false) {
                        throw new RuntimeException('That email address is already linked to another account.');
                    }
                }
                $this->db->prepare('UPDATE users SET full_name = :name, email = :em WHERE user_id = :uid')
                    ->execute([':name' => $fullName, ':em' => $cleanEmail, ':uid' => $userId]);
            } else {
                $this->db->prepare('UPDATE users SET full_name = :name WHERE user_id = :uid')
                    ->execute([':name' => $fullName, ':uid' => $userId]);
            }
            $this->db->prepare(
                'UPDATE customers
                 SET full_name = :name,
                     contact_no = :contact,
                     receipt_display_name = :rname,
                     default_payment_method = :pay
                 WHERE customer_id = :cid AND user_id = :uid'
            )->execute([
                ':name' => $fullName,
                ':contact' => $contactNo,
                ':rname' => mb_substr($receiptName !== '' ? $receiptName : $fullName, 0, 120),
                ':pay' => $defaultPay,
                ':cid' => $customerId,
                ':uid' => $userId,
            ]);
            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            if ($e instanceof PDOException) {
                $this->handleDbException($e, 'Failed to update customer profile.');
            }
            throw $e;
        }
    }
}
