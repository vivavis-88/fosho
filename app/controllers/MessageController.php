<?php

declare(strict_types=1);

class MessageController extends BaseController
{
    private function authorizeOrder(int $orderId): array
    {
        $this->requireLogin();
        $order = (new CustomerOrder())->find($orderId);
        if (!$order) {
            $this->jsonResponse(['ok' => false, 'error' => 'Order not found.'], 404);
        }
        try {
            (new OrderConversation())->assertOrderParticipant(
                $order,
                Session::userId(),
                Session::role(),
                Session::riderId(),
                Session::customerId()
            );
        } catch (RuntimeException $e) {
            $this->jsonResponse(['ok' => false, 'error' => $e->getMessage()], 403);
        }
        return $order;
    }

    /**
     * Best-effort push to optional local Node WebSocket relay server (never blocks or fails if WS relay is not running).
     */
    public static function pushToOptionalWsRelay(int $orderId, string $event, array $payload): void
    {
        $wsInternal = trim((string) (getenv('MEMOLOG_WS_INTERNAL_URL') ?: Config::get('MEMOLOG_WS_INTERNAL_URL', '')));
        if ($wsInternal === '') {
            return;
        }
        $ctx = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => "Content-Type: application/json\r\n",
                'content' => json_encode(['order_id' => $orderId, 'event' => $event, 'payload' => $payload]),
                'timeout' => 0.3,
                'ignore_errors' => true,
            ],
        ]);
        @file_get_contents($wsInternal, false, $ctx);
    }

    public function inboxJson(): void
    {
        $this->requireLogin();
        $filter = trim((string) ($_GET['filter'] ?? 'all'));
        $items = (new OrderConversation())->getInboxForUser(
            (int) Session::userId(),
            Session::role(),
            Session::customerId(),
            Session::riderId(),
            $filter
        );
        $this->jsonResponse(['ok' => true, 'filter' => $filter, 'items' => $items]);
    }

    public function listJson(): void
    {
        $orderId = (int) ($_GET['order_id'] ?? 0);
        $afterId = max(0, (int) ($_GET['after_id'] ?? 0));
        $markRead = !empty($_GET['mark_read']);

        $this->authorizeOrder($orderId);

        $convModel = new OrderConversation();
        $conv = $convModel->findByOrder($orderId);
        if (!$conv) {
            $this->jsonResponse([
                'ok' => true,
                'conversation' => null,
                'messages' => [],
                'unread_count' => 0,
            ]);
        }

        if ($markRead && Session::role() !== 'Administrator') {
            $convModel->markRead($orderId, (int) Session::userId());
        }

        $messages = $convModel->getMessages($orderId, $afterId);
        $unread = $convModel->countUnreadForOrder($orderId, (int) Session::userId());

        $this->jsonResponse([
            'ok' => true,
            'conversation' => $conv,
            'messages' => $messages,
            'unread_count' => $unread,
        ]);
    }

    public function sendJson(): void
    {
        $this->requireLogin();
        if (!$this->isPost()) {
            $this->jsonResponse(['ok' => false, 'error' => 'Method not allowed.'], 405);
        }
        $this->requireJsonCsrf();

        $payload = json_decode((string) file_get_contents('php://input'), true);
        if (!is_array($payload)) {
            $payload = $_POST;
        }

        $orderId = (int) ($payload['order_id'] ?? 0);
        $body = trim((string) ($payload['body'] ?? ''));
        $msgType = trim((string) ($payload['message_type'] ?? 'text'));
        $meta = isset($payload['meta']) && is_array($payload['meta']) ? $payload['meta'] : null;

        if (Session::role() === 'Administrator') {
            $this->jsonResponse(['ok' => false, 'error' => 'Administrators have read-only audit access to customer–rider conversations.'], 403);
        }

        $this->authorizeOrder($orderId);

        try {
            $convModel = new OrderConversation();
            $msg = $convModel->sendMessage(
                $orderId,
                (int) Session::userId(),
                Session::role(),
                $body,
                $msgType,
                $meta
            );
            $this->writeTypingState($orderId, (int) Session::userId(), Session::role(), (string) (Session::user()['full_name'] ?? Session::role()), false);
            self::pushToOptionalWsRelay($orderId, 'message', $msg);
            $this->jsonResponse(['ok' => true, 'message' => $msg]);
        } catch (RuntimeException $e) {
            $this->jsonResponse(['ok' => false, 'error' => $e->getMessage()], 400);
        }
    }

    public function respondApproval(): void
    {
        $this->requireLogin();
        if (!$this->isPost()) {
            $this->jsonResponse(['ok' => false, 'error' => 'Method not allowed.'], 405);
        }
        $this->requireJsonCsrf();

        $payload = json_decode((string) file_get_contents('php://input'), true);
        if (!is_array($payload)) {
            $payload = $_POST;
        }

        $orderId = (int) ($payload['order_id'] ?? 0);
        $messageId = (int) ($payload['message_id'] ?? 0);
        $decision = trim((string) ($payload['decision'] ?? ''));
        $note = trim((string) ($payload['note'] ?? ''));

        $this->authorizeOrder($orderId);
        if (!in_array(Session::role(), ['Customer', 'Administrator'], true)) {
            $this->jsonResponse(['ok' => false, 'error' => 'Only the customer can approve or decline substitution/price-change requests.'], 403);
        }

        try {
            $reply = (new OrderConversation())->respondToApproval(
                $orderId,
                $messageId,
                $decision,
                $note,
                (int) Session::userId()
            );
            self::pushToOptionalWsRelay($orderId, 'message', $reply);
            $this->jsonResponse(['ok' => true, 'message' => $reply]);
        } catch (RuntimeException $e) {
            $this->jsonResponse(['ok' => false, 'error' => $e->getMessage()], 400);
        }
    }

    public function markReadJson(): void
    {
        $this->requireLogin();
        if (!$this->isPost()) {
            $this->jsonResponse(['ok' => false, 'error' => 'Method not allowed.'], 405);
        }
        $this->requireJsonCsrf();

        $payload = json_decode((string) file_get_contents('php://input'), true);
        $orderId = (int) ($payload['order_id'] ?? $_POST['order_id'] ?? 0);
        $this->authorizeOrder($orderId);

        $convModel = new OrderConversation();
        $conv = $convModel->findByOrder($orderId);
        $count = 0;
        if ($conv && Session::role() !== 'Administrator') {
            $count = $convModel->markRead($orderId, (int) Session::userId());
        }
        $this->jsonResponse(['ok' => true, 'marked' => $count]);
    }

    /**
     * Ephemeral typing indicator state stored temporarily in storage/typing/ (NEVER permanently written to PostgreSQL).
     */
    private function typingFilePath(int $orderId): string
    {
        $dir = BASE_PATH . '/storage/typing';
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        return $dir . '/order_' . $orderId . '.json';
    }

    private function writeTypingState(int $orderId, int $userId, string $role, string $name, bool $isTyping): void
    {
        $path = $this->typingFilePath($orderId);
        $state = [];
        if (is_file($path)) {
            $decoded = json_decode((string) @file_get_contents($path), true);
            if (is_array($decoded)) {
                $state = $decoded;
            }
        }
        $key = (string) $userId;
        if ($isTyping) {
            $state[$key] = [
                'user_id' => $userId,
                'role' => $role,
                'name' => $name,
                'expires_at' => time() + 5,
            ];
        } else {
            unset($state[$key]);
        }
        // Prune expired entries
        $now = time();
        foreach ($state as $k => $entry) {
            if (!is_array($entry) || (int) ($entry['expires_at'] ?? 0) < $now) {
                unset($state[$k]);
            }
        }
        if (empty($state)) {
            @unlink($path);
        } else {
            @file_put_contents($path, json_encode($state), LOCK_EX);
        }
    }

    private function getOtherPartyTyping(int $orderId, int $viewerUserId): ?array
    {
        $path = $this->typingFilePath($orderId);
        if (!is_file($path)) {
            return null;
        }
        $state = json_decode((string) @file_get_contents($path), true);
        if (!is_array($state)) {
            return null;
        }
        $now = time();
        foreach ($state as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            if ((int) ($entry['user_id'] ?? 0) !== $viewerUserId && (int) ($entry['expires_at'] ?? 0) >= $now) {
                return [
                    'is_typing' => true,
                    'role' => (string) ($entry['role'] ?? 'User'),
                    'name' => (string) ($entry['name'] ?? 'User'),
                    'label' => (($entry['role'] ?? '') === 'Rider') ? 'Rider is typing...' : 'Customer is typing...',
                ];
            }
        }
        return null;
    }

    public function typingJson(): void
    {
        $this->requireLogin();
        if (!$this->isPost()) {
            $this->jsonResponse(['ok' => false, 'error' => 'Method not allowed.'], 405);
        }
        $this->requireJsonCsrf();

        if (Session::role() === 'Administrator') {
            $this->jsonResponse(['ok' => true]);
        }

        $payload = json_decode((string) file_get_contents('php://input'), true);
        if (!is_array($payload)) {
            $payload = $_POST;
        }
        $orderId = (int) ($payload['order_id'] ?? 0);
        $isTyping = !empty($payload['is_typing']);

        $this->authorizeOrder($orderId);
        $conv = (new OrderConversation())->findByOrder($orderId);
        if (!$conv || $conv['status'] !== 'Active') {
            // Stop typing indicators once conversation is closed
            $this->writeTypingState($orderId, (int) Session::userId(), Session::role(), '', false);
            $this->jsonResponse(['ok' => true, 'closed' => true]);
        }

        $this->writeTypingState(
            $orderId,
            (int) Session::userId(),
            Session::role(),
            (string) (Session::user()['full_name'] ?? Session::role()),
            $isTyping
        );
        self::pushToOptionalWsRelay($orderId, 'typing', [
            'is_typing' => $isTyping,
            'user_id' => (int) Session::userId(),
            'role' => Session::role(),
            'label' => Session::role() === 'Rider' ? 'Rider is typing...' : 'Customer is typing...',
        ]);
        $this->jsonResponse(['ok' => true]);
    }

    /**
     * Secure image/receipt attachment upload for an active order conversation.
     * Validates MIME via finfo (JPEG/PNG/WEBP only, max 3 MB), stores outside public/, and serves via authorized endpoint.
     */
    public function uploadAttachmentJson(): void
    {
        $this->requireLogin();
        if (!$this->isPost()) {
            $this->jsonResponse(['ok' => false, 'error' => 'Method not allowed.'], 405);
        }
        $this->requireJsonCsrf();

        if (Session::role() === 'Administrator') {
            $this->jsonResponse(['ok' => false, 'error' => 'Administrators have read-only audit access.'], 403);
        }

        $orderId = (int) ($_POST['order_id'] ?? 0);
        $caption = trim((string) ($_POST['body'] ?? ''));
        $this->authorizeOrder($orderId);

        $convModel = new OrderConversation();
        $conv = $convModel->findByOrder($orderId);
        if (!$conv || $conv['status'] !== 'Active') {
            $this->jsonResponse(['ok' => false, 'error' => OrderConversation::CLOSED_NOTICE], 400);
        }

        if (empty($_FILES['attachment']) || !is_uploaded_file((string) ($_FILES['attachment']['tmp_name'] ?? ''))) {
            $this->jsonResponse(['ok' => false, 'error' => 'Please select an image file to attach (JPG, PNG, or WEBP, max 3 MB).'], 400);
        }

        $file = $_FILES['attachment'];
        if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
            $this->jsonResponse(['ok' => false, 'error' => 'Upload failed. Please try a smaller image.'], 400);
        }
        if ((int) ($file['size'] ?? 0) > 3 * 1024 * 1024) {
            $this->jsonResponse(['ok' => false, 'error' => 'Attachment exceeds 3 MB limit.'], 400);
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $finfo ? (string) finfo_file($finfo, (string) $file['tmp_name']) : '';
        if ($finfo) {
            finfo_close($finfo);
        }
        $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        if (!isset($allowed[$mime])) {
            $this->jsonResponse(['ok' => false, 'error' => 'Only JPG, PNG, or WEBP images are allowed as order attachments.'], 400);
        }

        $ext = $allowed[$mime];
        $safeName = 'att_' . date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
        $dir = BASE_PATH . '/storage/chat_uploads/order_' . $orderId;
        if (!is_dir($dir) && !@mkdir($dir, 0750, true)) {
            $this->jsonResponse(['ok' => false, 'error' => 'Unable to store attachment on server.'], 500);
        }

        $dest = $dir . '/' . $safeName;
        if (!move_uploaded_file((string) $file['tmp_name'], $dest)) {
            $this->jsonResponse(['ok' => false, 'error' => 'Failed to save uploaded image.'], 500);
        }

        $origName = mb_substr(preg_replace('/[^A-Za-z0-9._\-\s]/', '_', basename((string) ($file['name'] ?? $safeName))) ?: $safeName, 0, 120);
        $bodyText = $caption !== '' ? $caption : ('Attached photo: ' . $origName);

        try {
            $msg = $convModel->sendMessage(
                $orderId,
                (int) Session::userId(),
                Session::role(),
                $bodyText,
                'text',
                [
                    'attachment' => [
                        'file' => $safeName,
                        'original_name' => $origName,
                        'mime' => $mime,
                        'url' => 'index.php?page=messages&action=attachment&order_id=' . $orderId . '&file=' . urlencode($safeName),
                    ],
                ]
            );
            $this->writeTypingState($orderId, (int) Session::userId(), Session::role(), '', false);
            self::pushToOptionalWsRelay($orderId, 'message', $msg);
            $this->jsonResponse(['ok' => true, 'message' => $msg]);
        } catch (RuntimeException $e) {
            @unlink($dest);
            $this->jsonResponse(['ok' => false, 'error' => $e->getMessage()], 400);
        }
    }

    /**
     * Serve an order chat attachment strictly to authorized order participants (Customer, assigned Rider, or Admin).
     */
    public function attachment(): void
    {
        $orderId = (int) ($_GET['order_id'] ?? 0);
        $file = basename((string) ($_GET['file'] ?? ''));
        if ($orderId <= 0 || !preg_match('/^att_[0-9]{8}_[0-9]{6}_[a-f0-9]{12}\.(jpg|png|webp)$/', $file)) {
            http_response_code(404);
            exit('Not found');
        }

        $this->authorizeOrder($orderId);

        $path = BASE_PATH . '/storage/chat_uploads/order_' . $orderId . '/' . $file;
        if (!is_file($path)) {
            http_response_code(404);
            exit('Not found');
        }
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $mime = match ($ext) {
            'png' => 'image/png',
            'webp' => 'image/webp',
            default => 'image/jpeg',
        };
        header('Content-Type: ' . $mime);
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, max-age=3600');
        header('Content-Length: ' . filesize($path));
        readfile($path);
        exit;
    }

    /**
     * Build a concise real-time order state snapshot (status, progress, rider, items, receipts)
     * so Customer & Rider interfaces synchronize without manual page refreshes.
     */
    private function buildOrderRealtimeSnapshot(int $orderId): ?array
    {
        $ord = (new CustomerOrder())->findFull($orderId);
        if (!$ord) {
            return null;
        }

        $itemsOut = [];
        foreach ($ord['items'] ?? [] as $it) {
            $itemsOut[] = [
                'item_id' => (int) $it['item_id'],
                'item_name' => (string) $it['item_name'],
                'quantity' => $it['quantity'] !== null ? (float) $it['quantity'] : null,
                'unit' => (string) ($it['unit'] ?? ''),
                'preferred_store' => (string) ($it['preferred_store'] ?? ''),
                'status' => (string) $it['status'],
                'estimated_unit_price' => $it['estimated_unit_price'] !== null ? (float) $it['estimated_unit_price'] : null,
                'actual_price' => $it['actual_price'] !== null ? (float) $it['actual_price'] : null,
                'substitute_note' => (string) ($it['substitute_note'] ?? ''),
            ];
        }

        $receiptsOut = [];
        $pendingConfirm = null;
        foreach ($ord['receipts'] ?? [] as $rec) {
            $row = [
                'receipt_id' => (int) $rec['receipt_id'],
                'receipt_number' => (string) $rec['receipt_number'],
                'receipt_type' => (string) $rec['receipt_type'],
                'version_no' => (int) $rec['version_no'],
                'grand_total' => (float) $rec['grand_total'],
                'issued_at' => (string) $rec['issued_at'],
                'confirmed_at' => $rec['confirmed_at'] ?: null,
            ];
            $receiptsOut[] = $row;
            if ($pendingConfirm === null && in_array($row['receipt_type'], ['final', 'cancellation'], true) && $row['confirmed_at'] === null) {
                $pendingConfirm = $row;
            }
        }

        return [
            'order_id' => $orderId,
            'order_code' => (string) $ord['order_code'],
            'status' => (string) $ord['status'],
            'progress_percent' => (int) ($ord['progress_percent'] ?? 10),
            'assignment_status' => (string) ($ord['assignment_status'] ?? 'open_pool'),
            'rider_id' => $ord['rider_id'] !== null ? (int) $ord['rider_id'] : null,
            'rider_name' => (string) ($ord['rider_name'] ?? ''),
            'rider_code' => (string) ($ord['rider_code'] ?? ''),
            'preferred_rider_name' => (string) ($ord['preferred_rider_name'] ?? ''),
            'customer_arrived_at' => $ord['customer_arrived_at'] ?: null,
            'handoff_confirmed_at' => $ord['handoff_confirmed_at'] ?: null,
            'customer_confirmed_at' => $ord['customer_confirmed_at'] ?: null,
            'finalized_at' => $ord['finalized_at'] ?: null,
            'max_spending_limit' => $ord['max_spending_limit'] !== null ? (float) $ord['max_spending_limit'] : null,
            'substitution_preference' => (string) ($ord['substitution_preference'] ?? 'ask_first'),
            'handoff_confirmed_at' => $ord['handoff_confirmed_at'] ?: null,
            'receipt_confirmed_at' => $ord['receipt_confirmed_at'] ?: null,
            'conversation_status' => !empty($ord['conversation']) ? (string) $ord['conversation']['status'] : 'NotOpen',
            'items' => $itemsOut,
            'receipts' => $receiptsOut,
            'pending_confirm_receipt' => $pendingConfirm,
        ];
    }

    /**
     * Real-time Server-Sent Events (SSE) stream for order lifecycle, instant Waiting->Active
     * conversation activation, messages, Messenger-style typing indicators, read receipts,
     * live order progress/items/receipts, and automatic read-only closure.
     * Immediately releases PHP session lock via session_write_close() so POST sends never block!
     */
    public function stream(): void
    {
        $orderId = (int) ($_GET['order_id'] ?? 0);
        $afterId = max(0, (int) ($_GET['after_id'] ?? ($_SERVER['HTTP_LAST_EVENT_ID'] ?? 0)));
        $clientConvState = trim((string) ($_GET['conv_state'] ?? 'NotOpen'));

        $this->authorizeOrder($orderId);
        $userId = (int) Session::userId();
        $role = Session::role();

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        @ini_set('output_buffering', 'off');
        @ini_set('zlib.output_compression', '0');
        @set_time_limit(0);
        header('Content-Type: text/event-stream; charset=utf-8');
        header('Cache-Control: no-cache, no-store, must-revalidate');
        header('Connection: keep-alive');
        header('X-Accel-Buffering: no');

        if (function_exists('apache_setenv')) {
            @apache_setenv('no-gzip', '1');
        }
        while (ob_get_level() > 0) {
            @ob_end_flush();
        }

        $convModel = new OrderConversation();
        $lastId = $afterId;
        $lastConvStatus = $clientConvState;
        $lastTypingKey = '';
        $lastMaxReadId = 0;
        $lastStateHash = '';
        $deadline = time() + 24;
        $tick = 0;

        echo "retry: 1000\n\n";
        flush();

        while (time() < $deadline && !connection_aborted()) {
            $conv = $convModel->findByOrder($orderId);
            $curConvStatus = $conv ? (string) $conv['status'] : 'NotOpen';

            // 1. Instant Waiting -> Active Conversation Activation!
            if ($curConvStatus === 'Active' && $lastConvStatus === 'NotOpen') {
                $snap = $this->buildOrderRealtimeSnapshot($orderId);
                echo "event: conversation_activated\n";
                echo 'data: ' . json_encode([
                    'order_id' => $orderId,
                    'status' => 'Active',
                    'opened_at' => $conv['opened_at'] ?? date('c'),
                    'order' => $snap,
                ], JSON_UNESCAPED_UNICODE) . "\n\n";
                if ($snap !== null) {
                    $lastStateHash = md5((string) json_encode($snap));
                }
                $lastConvStatus = 'Active';
                flush();
            }

            if ($conv) {
                // 2. Immediate delivery of new persisted messages (deduplicated via after_id)
                $newMessages = $convModel->getMessages($orderId, $lastId);
                if (!empty($newMessages)) {
                    foreach ($newMessages as $msg) {
                        $lastId = max($lastId, (int) $msg['message_id']);
                        echo "id: {$lastId}\n";
                        echo "event: message\n";
                        echo 'data: ' . json_encode($msg, JSON_UNESCAPED_UNICODE) . "\n\n";
                    }
                    if ($role !== 'Administrator') {
                        $convModel->markRead($orderId, $userId);
                    }
                    flush();
                }

                // 3. Real-time read receipt push when counterparty reads sender's messages
                if ($role !== 'Administrator' && ($tick % 2 === 0)) {
                    $maxReadId = $convModel->getLatestReadMessageIdForSender($orderId, $userId);
                    if ($maxReadId > $lastMaxReadId) {
                        $lastMaxReadId = $maxReadId;
                        echo "event: read_receipt\n";
                        echo 'data: ' . json_encode(['max_read_id' => $maxReadId]) . "\n\n";
                        flush();
                    }
                }

                // 4. Instant automatic conversation closure upon receipt confirmation
                if ($curConvStatus === 'Closed' && $lastConvStatus !== 'Closed') {
                    echo "event: typing\n";
                    echo 'data: ' . json_encode(['is_typing' => false, 'label' => '']) . "\n\n";
                    echo "event: conversation_closed\n";
                    echo 'data: ' . json_encode([
                        'status' => 'Closed',
                        'closed_at' => $conv['closed_at'],
                        'closed_reason' => $conv['closed_reason'] ?: OrderConversation::CLOSED_NOTICE,
                    ], JSON_UNESCAPED_UNICODE) . "\n\n";
                    $snap = $this->buildOrderRealtimeSnapshot($orderId);
                    if ($snap !== null) {
                        echo "event: order_state\n";
                        echo 'data: ' . json_encode($snap, JSON_UNESCAPED_UNICODE) . "\n\n";
                    }
                    flush();
                    break;
                }

                // 5. Ephemeral Messenger-style typing indicator (checked every tick = 350ms!)
                if ($curConvStatus === 'Active') {
                    $typing = $this->getOtherPartyTyping($orderId, $userId);
                    $curKey = $typing ? ($typing['role'] . ':' . $typing['name'] . ':1') : ':0';
                    if ($curKey !== $lastTypingKey) {
                        $lastTypingKey = $curKey;
                        echo "event: typing\n";
                        echo 'data: ' . json_encode($typing ?: ['is_typing' => false, 'label' => '', 'name' => ''], JSON_UNESCAPED_UNICODE) . "\n\n";
                        flush();
                    }
                }
            }

            // 6. Full real-time Order State synchronization (status, progress, items, prices, arrivals, receipts)
            if ($tick % 2 === 0) {
                $snap = $this->buildOrderRealtimeSnapshot($orderId);
                if ($snap !== null) {
                    $hash = md5((string) json_encode($snap));
                    if ($lastStateHash === '') {
                        $lastStateHash = $hash;
                    } elseif ($hash !== $lastStateHash) {
                        $lastStateHash = $hash;
                        echo "event: order_state\n";
                        echo 'data: ' . json_encode($snap, JSON_UNESCAPED_UNICODE) . "\n\n";
                        flush();
                    }
                }
            }

            $lastConvStatus = $curConvStatus;
            $tick++;
            if ($tick % 10 === 0) {
                echo ": ping\n\n";
                flush();
            }
            usleep(350000); // 350ms responsive cadence
        }
        exit;
    }

    /**
     * Global authenticated User Notification SSE Stream (Customer Acceptance Popups + Rider Incoming Alerts).
     * Immediately releases PHP session lock so it never blocks normal navigation or POST actions.
     */
    public function userStream(): void
    {
        $this->requireLogin();
        $userId = (int) Session::userId();
        $afterNotifId = max(0, (int) ($_GET['after_notif_id'] ?? ($_SERVER['HTTP_LAST_EVENT_ID'] ?? 0)));

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        @ini_set('output_buffering', 'off');
        @ini_set('zlib.output_compression', '0');
        @set_time_limit(0);
        header('Content-Type: text/event-stream; charset=utf-8');
        header('Cache-Control: no-cache, no-store, must-revalidate');
        header('Connection: keep-alive');
        header('X-Accel-Buffering: no');

        if (function_exists('apache_setenv')) {
            @apache_setenv('no-gzip', '1');
        }
        while (ob_get_level() > 0) {
            @ob_end_flush();
        }

        $convModel = new OrderConversation();
        $lastNotifId = $afterNotifId > 0 ? $afterNotifId : $convModel->getLatestNotificationIdForUser($userId);
        $deadline = time() + 20;
        $tick = 0;

        echo "retry: 1500\n\n";
        flush();

        while (time() < $deadline && !connection_aborted()) {
            $newNotifs = $convModel->getNotificationsAfter($userId, $lastNotifId, 15);
            if (!empty($newNotifs)) {
                foreach ($newNotifs as $n) {
                    $nid = (int) $n['notification_id'];
                    if ($nid > $lastNotifId) {
                        $lastNotifId = $nid;
                    }
                    echo "id: {$nid}\n";
                    echo "event: order_notification\n";
                    echo 'data: ' . json_encode($n, JSON_UNESCAPED_UNICODE) . "\n\n";
                }
                flush();
            }

            $tick++;
            if ($tick % 10 === 0) {
                echo ": ping\n\n";
                flush();
            }
            usleep(500000); // 500ms cadence
        }
        exit;
    }

    /**
     * Archive, unarchive, or remove an order conversation from the caller's personal Inbox.
     * Preserves all underlying orders, receipts, and audit history.
     */
    public function inboxAction(): void
    {
        $this->requireLogin();
        if (!$this->isPost()) {
            $this->redirect('index.php?page=dashboard');
        }
        $returnTo = trim((string) ($_POST['return_to'] ?? ''));
        if ($returnTo === '' || !str_starts_with($returnTo, 'index.php')) {
            $returnTo = Session::isCustomer() ? 'index.php?page=portal' : 'index.php?page=workspace';
        }
        $this->requireCsrf($returnTo);

        $orderId = (int) ($_POST['order_id'] ?? 0);
        $op = trim((string) ($_POST['inbox_op'] ?? ''));
        if ($orderId <= 0 || !in_array($op, ['archive', 'unarchive', 'delete'], true)) {
            Session::setFlash('error', 'Invalid inbox action.');
            $this->redirect($returnTo);
        }

        $order = (new CustomerOrder())->find($orderId);
        if (!$order) {
            Session::setFlash('error', 'Order not found.');
            $this->redirect($returnTo);
        }
        $convModel = new OrderConversation();
        try {
            $convModel->assertOrderParticipant(
                $order,
                Session::userId(),
                Session::role(),
                Session::riderId(),
                Session::customerId()
            );
        } catch (RuntimeException $e) {
            Session::setFlash('error', $e->getMessage());
            $this->redirect($returnTo);
        }

        $ok = $convModel->updateUserInboxState($orderId, Session::role(), $op);
        if ($ok) {
            $msg = match ($op) {
                'archive' => 'Conversation moved to Archived (auto-clears after 7 days).',
                'unarchive' => 'Conversation restored to your Inbox.',
                default => 'Conversation removed from your Inbox. Order and receipt history remain saved.',
            };
            Session::setFlash('success', $msg);
        } else {
            Session::setFlash('error', 'Unable to update inbox conversation.');
        }

        $this->redirect($returnTo);
    }
}
