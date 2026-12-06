<?php

declare(strict_types=1);

/**
 * Manages order-specific temporary customer-rider conversations (order_conversations),
 * persisted real-time messages (order_messages), substitution/price-change approvals,
 * automatic conversation closure on receipt confirmation / cancellation resolution,
 * separate post-closure support requests (order_support_requests), and notifications.
 */
class OrderConversation extends BaseModel
{
    protected string $table = 'order_conversations';
    protected string $primaryKey = 'conversation_id';

    public const CLOSED_NOTICE = 'This conversation has been closed because the final receipt has been confirmed.';
    public const CANCELLED_CLOSED_NOTICE = 'This conversation has been closed because the order cancellation has been finalized.';

    public const RIDER_QUICK_REPLIES = [
        ['label' => 'Item unavailable', 'type' => 'quick_reply', 'body' => 'An item in your order is currently unavailable at the store.'],
        ['label' => 'Store closed', 'type' => 'quick_reply', 'body' => 'The preferred store is currently closed. Would you like me to check a nearby alternative?'],
        ['label' => 'Alternative available', 'type' => 'quick_reply', 'body' => 'An alternative brand/product is available. Please confirm if you would like me to substitute it.'],
        ['label' => 'Price changed', 'type' => 'quick_reply', 'body' => 'The actual store price is different from the estimate. Please confirm if I should proceed.'],
        ['label' => 'Running late', 'type' => 'quick_reply', 'body' => 'I am running slightly behind schedule due to store queue/traffic, on the way soon.'],
        ['label' => 'Arrived at destination', 'type' => 'quick_reply', 'body' => 'I have arrived near your delivery address. Please prepare your handoff confirmation.'],
    ];

    public const CUSTOMER_QUICK_REPLIES = [
        ['label' => 'Proceed please', 'type' => 'quick_reply', 'body' => 'Yes, please go ahead with that.'],
        ['label' => 'Skip unavailable item', 'type' => 'quick_reply', 'body' => 'Please skip the unavailable item and proceed with the rest.'],
        ['label' => 'Waiting at gate', 'type' => 'quick_reply', 'body' => 'Thank you! I am ready at the gate/entrance.'],
    ];

    /**
     * Open (or return existing) conversation for an accepted order.
     */
    public function openForOrder(int $orderId, int $customerId, ?int $riderId, int $actorUserId): int
    {
        $existing = $this->findByOrder($orderId);
        if ($existing) {
            if ($riderId !== null && (int) ($existing['rider_id'] ?? 0) !== $riderId && $existing['status'] === 'Active') {
                $this->db->prepare('UPDATE order_conversations SET rider_id = :rid WHERE conversation_id = :cid')
                    ->execute([':rid' => $riderId, ':cid' => (int) $existing['conversation_id']]);
            }
            return (int) $existing['conversation_id'];
        }

        try {
            $stmt = $this->db->prepare(
                'INSERT INTO order_conversations (order_id, customer_id, rider_id, status)
                 VALUES (:oid, :cid, :rid, \'Active\')
                 RETURNING conversation_id'
            );
            $stmt->execute([
                ':oid' => $orderId,
                ':cid' => $customerId,
                ':rid' => $riderId,
            ]);
            $convId = (int) $stmt->fetchColumn();

            $this->insertMessageInternal(
                $convId,
                $orderId,
                $actorUserId,
                'System',
                'system',
                'Order accepted! This order-specific conversation is now active for clarification, substitutions, and delivery updates. It will close automatically once the final receipt is confirmed.',
                null
            );

            return $convId;
        } catch (PDOException $e) {
            $this->handleDbException($e, 'Failed to open order conversation.');
        }
    }

    public function findByOrder(int $orderId): ?array
    {
        try {
            $stmt = $this->db->prepare('SELECT * FROM order_conversations WHERE order_id = :oid LIMIT 1');
            $stmt->execute([':oid' => $orderId]);
            $row = $stmt->fetch();
            return $row ?: null;
        } catch (PDOException $e) {
            $this->handleDbException($e, 'Failed to load order conversation.');
        }
    }

    /**
     * Strictly verify that the authenticated user is an authorized participant
     * (the order's customer, the assigned rider, or an administrator).
     */
    public function assertOrderParticipant(array $order, ?int $userId, string $role, ?int $riderId, ?int $customerId): void
    {
        if ($role === 'Administrator') {
            return;
        }
        if ($role === 'Rider' && $riderId !== null && (int) ($order['rider_id'] ?? 0) === $riderId) {
            return;
        }
        if ($role === 'Customer' && $customerId !== null && (int) ($order['customer_id'] ?? 0) === $customerId) {
            return;
        }
        throw new RuntimeException('Access denied. You are not an authorized participant in this order conversation.');
    }

    /**
     * Send a message (or structured substitution / price-change approval request) in an ACTIVE conversation.
     * Strictly rejects any message attempt once the conversation is CLOSED.
     */
    public function sendMessage(
        int $orderId,
        int $senderUserId,
        string $senderRole,
        string $body,
        string $messageType = 'text',
        ?array $meta = null
    ): array {
        $cleanBody = trim($body);
        if ($cleanBody === '') {
            throw new RuntimeException('Message text cannot be empty.');
        }
        $allowedTypes = ['text', 'quick_reply', 'substitution_request', 'price_change_request', 'approval_response', 'system'];
        if (!in_array($messageType, $allowedTypes, true)) {
            $messageType = 'text';
        }

        $conv = $this->findByOrder($orderId);
        if (!$conv) {
            throw new RuntimeException('Conversation is not active yet. It opens automatically once a rider accepts the order.');
        }
        if ($conv['status'] !== 'Active') {
            throw new RuntimeException($conv['closed_reason'] ?: self::CLOSED_NOTICE);
        }

        try {
            $this->db->beginTransaction();

            $msgId = $this->insertMessageInternal(
                (int) $conv['conversation_id'],
                $orderId,
                $senderUserId,
                $senderRole,
                $messageType,
                $cleanBody,
                $meta
            );

            // Notify the counterparty cleanly
            $this->notifyCounterpartyOnMessage($orderId, $senderUserId, $senderRole, $cleanBody, $messageType);

            $this->db->commit();
            return $this->findMessageById($msgId);
        } catch (PDOException $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $this->handleDbException($e, 'Failed to send message.');
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Customer responds (Approve / Decline) to a rider's substitution or price-change request.
     * Records decision both on the request message's metadata AND in the order event history.
     */
    public function respondToApproval(int $orderId, int $requestMessageId, string $decision, string $note, int $customerUserId): array
    {
        if (!in_array($decision, ['approved', 'declined'], true)) {
            throw new RuntimeException('Invalid approval decision.');
        }

        $conv = $this->findByOrder($orderId);
        if (!$conv || $conv['status'] !== 'Active') {
            throw new RuntimeException('This conversation is closed and no longer accepts approval responses.');
        }

        try {
            $this->db->beginTransaction();

            $stmt = $this->db->prepare(
                'SELECT * FROM order_messages WHERE message_id = :mid AND order_id = :oid AND message_type IN (\'substitution_request\', \'price_change_request\') LIMIT 1'
            );
            $stmt->execute([':mid' => $requestMessageId, ':oid' => $orderId]);
            $reqMsg = $stmt->fetch();
            if (!$reqMsg) {
                throw new RuntimeException('Approval request message not found.');
            }

            $meta = $reqMsg['meta_json'] ? json_decode((string) $reqMsg['meta_json'], true) : [];
            if (!is_array($meta)) {
                $meta = [];
            }
            $meta['approval_status'] = $decision;
            $meta['responded_by'] = $customerUserId;
            $meta['responded_at'] = date('c');
            if (trim($note) !== '') {
                $meta['response_note'] = trim($note);
            }

            $this->db->prepare('UPDATE order_messages SET meta_json = :meta WHERE message_id = :mid')
                ->execute([':meta' => json_encode($meta, JSON_UNESCAPED_UNICODE), ':mid' => $requestMessageId]);

            $label = $decision === 'approved' ? 'APPROVED' : 'DECLINED';
            $kind = $reqMsg['message_type'] === 'price_change_request' ? 'price change' : 'substitution';
            $respBody = "Customer {$label} {$kind} request" . (trim($note) !== '' ? ': ' . trim($note) : '.');

            $respId = $this->insertMessageInternal(
                (int) $conv['conversation_id'],
                $orderId,
                $customerUserId,
                'Customer',
                'approval_response',
                $respBody,
                ['ref_message_id' => $requestMessageId, 'decision' => $decision, 'kind' => $kind]
            );

            // Log into order_events audit trail
            $ordStatus = (string) ($this->db->query("SELECT status FROM customer_orders WHERE order_id = {$orderId}")->fetchColumn() ?: 'Shopping in Progress');
            $this->db->prepare(
                'INSERT INTO order_events (order_id, actor_user_id, event_type, order_status, summary)
                 VALUES (:oid, :uid, \'customer_approval\', :st, :sum)'
            )->execute([
                ':oid' => $orderId,
                ':uid' => $customerUserId,
                ':st' => $ordStatus,
                ':sum' => $respBody,
            ]);

            $this->notifyCounterpartyOnMessage($orderId, $customerUserId, 'Customer', $respBody, 'approval_response');

            $this->db->commit();
            return $this->findMessageById($respId);
        } catch (PDOException $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $this->handleDbException($e, 'Failed to record approval response.');
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Automatically close and archive the order conversation (read-only).
     * Triggered ONLY on Final Receipt Confirmation or Finalized Cancellation Resolution.
     */
    public function closeForOrder(int $orderId, int $actorUserId, string $reason = self::CLOSED_NOTICE): void
    {
        $conv = $this->findByOrder($orderId);
        if (!$conv || $conv['status'] === 'Closed') {
            return;
        }

        $this->db->prepare(
            'UPDATE order_conversations
             SET status = \'Closed\',
                 closed_at = NOW(),
                 closed_reason = :reason,
                 closed_by = :uid
             WHERE conversation_id = :cid'
        )->execute([
            ':reason' => $reason,
            ':uid' => $actorUserId,
            ':cid' => (int) $conv['conversation_id'],
        ]);

        $this->insertMessageInternal(
            (int) $conv['conversation_id'],
            $orderId,
            $actorUserId,
            'System',
            'system',
            $reason,
            ['event' => 'conversation_closed']
        );

        // Immediately clear any active ephemeral typing state on closure
        $typingFile = BASE_PATH . '/storage/typing/order_' . $orderId . '.json';
        if (is_file($typingFile)) {
            @unlink($typingFile);
        }
    }

    /**
     * Automatically clear archived or closed inbox threads older than 7 days
     * so both Customer and Rider inboxes stay clean automatically.
     * Legal order, receipt, and audit history remain preserved in the database.
     */
    public function autoCleanExpiredInboxThreads(): void
    {
        try {
            $this->db->exec(
                "UPDATE order_conversations
                 SET customer_deleted_at = COALESCE(customer_deleted_at, NOW())
                 WHERE customer_deleted_at IS NULL
                   AND (
                       (customer_archived_at IS NOT NULL AND customer_archived_at < NOW() - INTERVAL '7 days')
                       OR (status = 'Closed' AND COALESCE(closed_at, last_message_at, opened_at) < NOW() - INTERVAL '7 days')
                   )"
            );
            $this->db->exec(
                "UPDATE order_conversations
                 SET rider_deleted_at = COALESCE(rider_deleted_at, NOW())
                 WHERE rider_deleted_at IS NULL
                   AND (
                       (rider_archived_at IS NOT NULL AND rider_archived_at < NOW() - INTERVAL '7 days')
                       OR (status = 'Closed' AND COALESCE(closed_at, last_message_at, opened_at) < NOW() - INTERVAL '7 days')
                   )"
            );
        } catch (Throwable) {
            // Non-fatal maintenance sweep
        }
    }

    /**
     * Archive, unarchive, or remove an order thread from the caller's personal inbox view.
     */
    public function updateUserInboxState(int $orderId, string $role, string $op): bool
    {
        $isCustomer = ($role === 'Customer');
        $isRider = ($role === 'Rider');
        if (!$isCustomer && !$isRider) {
            return false;
        }
        $archCol = $isCustomer ? 'customer_archived_at' : 'rider_archived_at';
        $delCol = $isCustomer ? 'customer_deleted_at' : 'rider_deleted_at';

        $sql = match ($op) {
            'archive' => "UPDATE order_conversations SET {$archCol} = COALESCE({$archCol}, NOW()), {$delCol} = NULL WHERE order_id = :oid",
            'unarchive' => "UPDATE order_conversations SET {$archCol} = NULL, {$delCol} = NULL WHERE order_id = :oid",
            'delete' => "UPDATE order_conversations SET {$delCol} = NOW() WHERE order_id = :oid",
            default => null,
        };
        if ($sql === null) {
            return false;
        }
        try {
            $stmt = $this->db->prepare($sql);
            $stmt->execute([':oid' => $orderId]);
            return $stmt->rowCount() > 0;
        } catch (PDOException) {
            return false;
        }
    }

    /**
     * Gmail-style grouped conversation inbox for Rider, Customer, or Administrator.
     * Always groups messages under ONE row per order (never individual messages as separate rows).
     * Automatically cleans threads closed/archived > 7 days ago.
     * Supported filters: all | unread | active | archived
     */
    public function getInboxForUser(
        int $viewerUserId,
        string $role,
        ?int $customerId = null,
        ?int $riderId = null,
        string $filter = 'all',
        int $limit = 40
    ): array {
        $this->autoCleanExpiredInboxThreads();

        $filter = strtolower(trim($filter));
        if (!in_array($filter, ['all', 'unread', 'active', 'archived'], true)) {
            $filter = 'all';
        }

        $conditions = [];
        $params = [':uid' => $viewerUserId];
        $archCol = null;

        if ($role === 'Rider') {
            if ($riderId === null) {
                return [];
            }
            $conditions[] = 'co.rider_id = :rid';
            $conditions[] = 'oc.rider_deleted_at IS NULL';
            $params[':rid'] = $riderId;
            $archCol = 'oc.rider_archived_at';
        } elseif ($role === 'Customer') {
            if ($customerId === null) {
                return [];
            }
            $conditions[] = 'co.customer_id = :cid';
            $conditions[] = 'oc.customer_deleted_at IS NULL';
            $params[':cid'] = $customerId;
            $archCol = 'oc.customer_archived_at';
        }

        if ($filter === 'active') {
            $conditions[] = "oc.status = 'Active' AND co.status NOT IN ('Delivered', 'Cancelled')";
            if ($archCol !== null) {
                $conditions[] = "{$archCol} IS NULL";
            }
        } elseif ($filter === 'archived') {
            if ($archCol !== null) {
                $conditions[] = "({$archCol} IS NOT NULL OR oc.status = 'Closed' OR co.status IN ('Delivered', 'Cancelled'))";
            } else {
                $conditions[] = "(oc.status = 'Closed' OR co.status IN ('Delivered', 'Cancelled'))";
            }
        } else {
            // 'all' and 'unread' exclude manually archived threads so archiving cleans the main inbox immediately
            if ($archCol !== null) {
                $conditions[] = "{$archCol} IS NULL";
            }
        }

        $where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';

        try {
            $sql = "SELECT oc.conversation_id,
                           oc.order_id,
                           oc.status AS conversation_status,
                           oc.opened_at,
                           oc.closed_at,
                           oc.customer_archived_at,
                           oc.rider_archived_at,
                           COALESCE(oc.last_message_at, oc.opened_at, co.updated_at) AS last_message_at,
                           COALESCE(NULLIF(oc.last_message_preview, ''), LEFT(co.original_note, 180)) AS last_message_preview,
                           co.order_code,
                           co.status AS order_status,
                           co.original_note,
                           co.delivery_area_summary,
                           c.full_name AS customer_name,
                           ru.full_name AS rider_name,
                           r.rider_code,
                           (SELECT COUNT(*) FROM order_messages om
                            WHERE om.conversation_id = oc.conversation_id
                              AND om.sender_user_id <> :uid
                              AND om.sender_role <> 'System'
                              AND om.read_at IS NULL) AS unread_count
                    FROM order_conversations oc
                    JOIN customer_orders co ON co.order_id = oc.order_id
                    JOIN customers c ON c.customer_id = co.customer_id
                    LEFT JOIN riders r ON r.rider_id = co.rider_id
                    LEFT JOIN users ru ON ru.user_id = r.user_id
                    {$where}
                    ORDER BY COALESCE(oc.last_message_at, oc.opened_at) DESC, oc.conversation_id DESC
                    LIMIT :lim";
            $stmt = $this->db->prepare($sql);
            foreach ($params as $k => $v) {
                $stmt->bindValue($k, $v, PDO::PARAM_INT);
            }
            $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
            $stmt->execute();
            $rows = $stmt->fetchAll();

            if ($filter === 'unread') {
                $rows = array_values(array_filter($rows, fn(array $r): bool => (int) ($r['unread_count'] ?? 0) > 0));
            }

            foreach ($rows as &$row) {
                $counterparty = ($role === 'Customer')
                    ? ($row['rider_name'] ?: 'Assigned Rider')
                    : ($row['customer_name'] ?: 'Customer');
                $row['counterparty_name'] = $counterparty;
                $row['is_user_archived'] = ($role === 'Customer')
                    ? !empty($row['customer_archived_at'])
                    : !empty($row['rider_archived_at']);
                $parts = preg_split('/\s+/', trim($counterparty)) ?: [];
                $init = '';
                foreach (array_slice($parts, 0, 2) as $p) {
                    if ($p !== '') {
                        $init .= strtoupper(mb_substr($p, 0, 1));
                    }
                }
                $row['counterparty_initials'] = $init !== '' ? $init : 'U';
            }
            unset($row);

            return $rows;
        } catch (PDOException $e) {
            return [];
        }
    }

    /**
     * Fetch messages for an order (optionally after a given message_id for real-time SSE/WS sync).
     */
    public function getMessages(int $orderId, int $afterId = 0, int $limit = 120): array
    {
        try {
            $stmt = $this->db->prepare(
                'SELECT m.*, u.full_name AS sender_name
                 FROM order_messages m
                 JOIN users u ON u.user_id = m.sender_user_id
                 WHERE m.order_id = :oid AND m.message_id > :after_id
                 ORDER BY m.message_id ASC
                 LIMIT :lim'
            );
            $stmt->bindValue(':oid', $orderId, PDO::PARAM_INT);
            $stmt->bindValue(':after_id', $afterId, PDO::PARAM_INT);
            $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
            $stmt->execute();
            $rows = $stmt->fetchAll();
            foreach ($rows as &$r) {
                $r['meta'] = !empty($r['meta_json']) ? json_decode((string) $r['meta_json'], true) : null;
            }
            unset($r);
            return $rows;
        } catch (PDOException $e) {
            $this->handleDbException($e, 'Failed to load conversation messages.');
        }
    }

    /**
     * Mark unread messages from the other party as read.
     */
    public function markRead(int $orderId, int $readerUserId): int
    {
        try {
            $stmt = $this->db->prepare(
                'UPDATE order_messages
                 SET read_at = NOW(), read_by = :uid
                 WHERE order_id = :oid
                   AND sender_user_id <> :uid2
                   AND read_at IS NULL'
            );
            $stmt->execute([':uid' => $readerUserId, ':oid' => $orderId, ':uid2' => $readerUserId]);
            return $stmt->rowCount();
        } catch (PDOException $e) {
            return 0;
        }
    }

    public function countUnreadForOrder(int $orderId, int $viewerUserId): int
    {
        try {
            $stmt = $this->db->prepare(
                'SELECT COUNT(*) FROM order_messages
                 WHERE order_id = :oid AND sender_user_id <> :uid AND read_at IS NULL AND sender_role <> \'System\''
            );
            $stmt->execute([':oid' => $orderId, ':uid' => $viewerUserId]);
            return (int) $stmt->fetchColumn();
        } catch (PDOException $e) {
            return 0;
        }
    }

    /**
     * Separate post-closure support / dispute request (NEVER reopens the closed chat).
     */
    public function createSupportRequest(int $orderId, int $userId, string $category, string $subject, string $description): int
    {
        if (trim($subject) === '' || trim($description) === '') {
            throw new RuntimeException('Subject and description are required to submit a support request.');
        }
        try {
            $stmt = $this->db->prepare(
                'INSERT INTO order_support_requests (order_id, submitted_by, category, subject, description)
                 VALUES (:oid, :uid, :cat, :subj, :desc)
                 RETURNING support_id'
            );
            $stmt->execute([
                ':oid' => $orderId,
                ':uid' => $userId,
                ':cat' => trim($category) ?: 'order_issue',
                ':subj' => trim($subject),
                ':desc' => trim($description),
            ]);
            return (int) $stmt->fetchColumn();
        } catch (PDOException $e) {
            $this->handleDbException($e, 'Failed to submit support request.');
        }
    }

    public function getSupportRequestsForOrder(int $orderId): array
    {
        try {
            $stmt = $this->db->prepare(
                'SELECT sr.*, u.full_name AS submitted_by_name, ru.full_name AS reviewed_by_name
                 FROM order_support_requests sr
                 JOIN users u ON u.user_id = sr.submitted_by
                 LEFT JOIN users ru ON ru.user_id = sr.reviewed_by
                 WHERE sr.order_id = :oid
                 ORDER BY sr.created_at DESC'
            );
            $stmt->execute([':oid' => $orderId]);
            return $stmt->fetchAll();
        } catch (PDOException $e) {
            return [];
        }
    }

    public function reviewSupportRequest(int $supportId, string $status, string $response, int $adminUserId): int
    {
        if (!in_array($status, ['Open', 'Under Review', 'Resolved', 'Closed'], true)) {
            throw new RuntimeException('Invalid support request status.');
        }
        try {
            $stmt = $this->db->prepare(
                'UPDATE order_support_requests
                 SET status = :st, admin_response = :resp, reviewed_by = :uid, reviewed_at = NOW()
                 WHERE support_id = :sid
                 RETURNING order_id'
            );
            $stmt->execute([
                ':st' => $status,
                ':resp' => trim($response) ?: null,
                ':uid' => $adminUserId,
                ':sid' => $supportId,
            ]);
            $oid = $stmt->fetchColumn();
            if ($oid === false) {
                throw new RuntimeException('Support request not found.');
            }
            return (int) $oid;
        } catch (PDOException $e) {
            $this->handleDbException($e, 'Failed to update support request.');
        }
    }

    public function notifyUser(
        int $userId,
        ?int $orderId,
        string $type,
        string $title,
        string $body,
        string $linkUrl = '',
        ?array $meta = null,
        bool $uniqueForOrder = false
    ): int {
        try {
            if ($uniqueForOrder && $orderId !== null) {
                $chk = $this->db->prepare(
                    'SELECT notification_id FROM order_notifications
                     WHERE user_id = :uid AND order_id = :oid AND notif_type = :type LIMIT 1'
                );
                $chk->execute([':uid' => $userId, ':oid' => $orderId, ':type' => $type]);
                $existingId = $chk->fetchColumn();
                if ($existingId !== false) {
                    return (int) $existingId;
                }
            }

            $stmt = $this->db->prepare(
                'INSERT INTO order_notifications (user_id, order_id, notif_type, title, body, link_url, meta_json)
                 VALUES (:uid, :oid, :type, :title, :body, :link, :meta)
                 RETURNING notification_id'
            );
            $stmt->execute([
                ':uid' => $userId,
                ':oid' => $orderId,
                ':type' => $type,
                ':title' => mb_substr($title, 0, 138),
                ':body' => mb_substr($body, 0, 400),
                ':link' => $linkUrl !== '' ? $linkUrl : null,
                ':meta' => $meta !== null ? json_encode($meta, JSON_UNESCAPED_UNICODE) : null,
            ]);
            return (int) $stmt->fetchColumn();
        } catch (Throwable) {
            // Non-fatal notification failure (including unique duplicate guard) must never break transactional business flows
            return 0;
        }
    }

    public function getLatestNotificationIdForUser(int $userId): int
    {
        try {
            $stmt = $this->db->prepare('SELECT COALESCE(MAX(notification_id), 0) FROM order_notifications WHERE user_id = :uid');
            $stmt->execute([':uid' => $userId]);
            return (int) $stmt->fetchColumn();
        } catch (Throwable) {
            return 0;
        }
    }

    public function getNotificationsAfter(int $userId, int $afterId, int $limit = 20): array
    {
        try {
            $stmt = $this->db->prepare(
                'SELECT * FROM order_notifications
                 WHERE user_id = :uid AND notification_id > :after_id
                 ORDER BY notification_id ASC
                 LIMIT :lim'
            );
            $stmt->bindValue(':uid', $userId, PDO::PARAM_INT);
            $stmt->bindValue(':after_id', $afterId, PDO::PARAM_INT);
            $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
            $stmt->execute();
            $rows = $stmt->fetchAll();
            foreach ($rows as &$r) {
                $r['meta'] = !empty($r['meta_json']) ? json_decode((string) $r['meta_json'], true) : null;
            }
            unset($r);
            return $rows;
        } catch (Throwable) {
            return [];
        }
    }

    public function getUnreadNotifications(int $userId, int $limit = 10): array
    {
        try {
            $stmt = $this->db->prepare(
                'SELECT * FROM order_notifications
                 WHERE user_id = :uid AND is_read = FALSE
                 ORDER BY created_at DESC
                 LIMIT :lim'
            );
            $stmt->bindValue(':uid', $userId, PDO::PARAM_INT);
            $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll();
        } catch (PDOException $e) {
            return [];
        }
    }

    public function markNotificationsRead(int $userId, ?int $orderId = null): void
    {
        try {
            if ($orderId !== null) {
                $this->db->prepare('UPDATE order_notifications SET is_read = TRUE WHERE user_id = :uid AND order_id = :oid')
                    ->execute([':uid' => $userId, ':oid' => $orderId]);
            } else {
                $this->db->prepare('UPDATE order_notifications SET is_read = TRUE WHERE user_id = :uid')
                    ->execute([':uid' => $userId]);
            }
        } catch (Throwable) {
        }
    }

    private function insertMessageInternal(
        int $conversationId,
        int $orderId,
        int $senderUserId,
        string $senderRole,
        string $messageType,
        string $body,
        ?array $meta
    ): int {
        $stmt = $this->db->prepare(
            'INSERT INTO order_messages (conversation_id, order_id, sender_user_id, sender_role, message_type, body, meta_json)
             VALUES (:cid, :oid, :uid, :role, :type, :body, :meta)
             RETURNING message_id'
        );
        $stmt->execute([
            ':cid' => $conversationId,
            ':oid' => $orderId,
            ':uid' => $senderUserId,
            ':role' => $senderRole,
            ':type' => $messageType,
            ':body' => $body,
            ':meta' => $meta !== null ? json_encode($meta, JSON_UNESCAPED_UNICODE) : null,
        ]);
        $msgId = (int) $stmt->fetchColumn();

        // Keep Gmail-style inbox preview & timestamp updated atomically
        $this->db->prepare(
            'UPDATE order_conversations
             SET last_message_at = NOW(),
                 last_message_preview = :prev
             WHERE conversation_id = :cid'
        )->execute([
            ':prev' => mb_substr(trim($body), 0, 235),
            ':cid' => $conversationId,
        ]);

        return $msgId;
    }

    private function findMessageById(int $messageId): array
    {
        $stmt = $this->db->prepare(
            'SELECT m.*, u.full_name AS sender_name
             FROM order_messages m
             JOIN users u ON u.user_id = m.sender_user_id
             WHERE m.message_id = :mid LIMIT 1'
        );
        $stmt->execute([':mid' => $messageId]);
        $row = $stmt->fetch() ?: [];
        if (!empty($row['meta_json'])) {
            $row['meta'] = json_decode((string) $row['meta_json'], true);
        }
        return $row;
    }

    private function notifyCounterpartyOnMessage(int $orderId, int $senderUserId, string $senderRole, string $body, string $messageType): void
    {
        $stmt = $this->db->prepare(
            'SELECT co.order_code, c.user_id AS customer_user_id, r.user_id AS rider_user_id
             FROM customer_orders co
             JOIN customers c ON c.customer_id = co.customer_id
             LEFT JOIN riders r ON r.rider_id = co.rider_id
             WHERE co.order_id = :oid LIMIT 1'
        );
        $stmt->execute([':oid' => $orderId]);
        $row = $stmt->fetch();
        if (!$row) {
            return;
        }

        $title = match ($messageType) {
            'substitution_request' => "Substitution Approval Needed ({$row['order_code']})",
            'price_change_request' => "Price Change Approval Needed ({$row['order_code']})",
            'approval_response' => "Customer Approval Recorded ({$row['order_code']})",
            default => "New Message on {$row['order_code']}",
        };

        if ($senderRole !== 'Customer' && !empty($row['customer_user_id']) && (int) $row['customer_user_id'] !== $senderUserId) {
            $this->notifyUser((int) $row['customer_user_id'], $orderId, 'chat_message', $title, $body, 'index.php?page=portal&action=detail&id=' . $orderId);
        }
        if ($senderRole !== 'Rider' && !empty($row['rider_user_id']) && (int) $row['rider_user_id'] !== $senderUserId) {
            $this->notifyUser((int) $row['rider_user_id'], $orderId, 'chat_message', $title, $body, 'index.php?page=workspace&open=' . $orderId);
        }
    }

    public function getLatestReadMessageIdForSender(int $orderId, int $senderUserId): int
    {
        try {
            $stmt = $this->db->prepare(
                'SELECT COALESCE(MAX(message_id), 0)
                 FROM order_messages
                 WHERE order_id = :oid AND sender_user_id = :uid AND read_at IS NOT NULL'
            );
            $stmt->execute([':oid' => $orderId, ':uid' => $senderUserId]);
            return (int) $stmt->fetchColumn();
        } catch (PDOException $e) {
            error_log('Read receipt lookup error: ' . $e->getMessage());
            return 0;
        }
    }
}
