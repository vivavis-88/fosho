<?php

declare(strict_types=1);

class CustomerOrder extends BaseModel
{
    protected string $table = 'customer_orders';
    protected string $primaryKey = 'order_id';

    public const STATUSES = [
        'Draft',
        'Received',
        'Shopping in Progress',
        'Ready for Delivery',
        'Out for Delivery',
        'Delivered',
        'Cancelled',
        'Needs Attention',
    ];

    public const SUBSTITUTION_PREFERENCES = [
        'ask_first' => 'Ask me first before substituting',
        'allow_similar' => 'Allow similar brand/size automatically',
        'no_substitution' => 'Do not substitute (skip if unavailable)',
    ];

    public const CUSTOMER_CANCEL_REASONS = [
        'Changed my mind / No longer needed',
        'Ordered wrong items or quantity',
        'Taking longer than expected',
        'Price or budget concern',
        'Duplicate order or wrong address',
    ];

    public const RIDER_CANCEL_REASONS = [
        'Customer requested cancellation',
        'Items unavailable or store closed',
        'Unable to reach customer',
        'Incorrect or unreachable delivery address',
        'Operational or rider availability issue',
    ];

    public const NOTE_TYPES = [
        'general' => 'General Update',
        'unavailable' => 'Item Unavailable',
        'substitute' => 'Store Suggested Alternative',
        'store_closed' => 'Store Closed',
        'partial_purchase' => 'Partial Purchase',
        'customer_change' => 'Customer Changed Instruction',
        'expense' => 'Additional Expense',
        'delivery_issue' => 'Delivery Issue',
    ];

    public const EXPENSE_TYPES = [
        'purchased_products' => 'Purchased Products',
        'transportation' => 'Transportation Cost',
        'authorized_errand' => 'Authorized Errand Expense',
        'cancellation_expense' => 'Cancellation Expense',
    ];

    public const EXPENSE_POLICIES = [
        'Pending Review',
        'Approved Reimbursable',
        'Customer Billed',
        'Hub Absorbed',
        'Rejected',
    ];

    /**
     * Compute clear, unambiguous progress counters separating product types, unit quantities, and real store stops.
     * Never counts a brand/store note as an attached store stop unless an actual stop record exists.
     *
     * @return array{
     *   product_total: int,
     *   product_done: int,
     *   has_unit_quantities: bool,
     *   units_total: float,
     *   units_collected: float,
     *   stop_total: int,
     *   stop_done: int,
     *   item_summary_label: string,
     *   stop_summary_label: string
     * }
     */
    public static function summarizeProgress(array $items, array $stops): array
    {
        $activeItems = array_values(array_filter($items, fn(array $i): bool => ($i['status'] ?? '') !== 'Cancelled'));
        $productTotal = count($activeItems);
        $productDone = 0;
        $allHaveQty = $productTotal > 0;
        $unitsTotal = 0.0;
        $unitsCollected = 0.0;

        foreach ($activeItems as $it) {
            $st = (string) ($it['status'] ?? 'Pending');
            $isDone = in_array($st, ['Collected', 'Substituted'], true);
            if ($isDone) {
                $productDone++;
            }

            if ($it['quantity'] !== null && is_numeric($it['quantity']) && (float) $it['quantity'] > 0) {
                $q = (float) $it['quantity'];
                $unitsTotal += $q;
                if ($isDone) {
                    $unitsCollected += ($it['collected_quantity'] !== null && is_numeric($it['collected_quantity']))
                        ? min($q, (float) $it['collected_quantity'])
                        : $q;
                } elseif ($st === 'Partial' && $it['collected_quantity'] !== null && is_numeric($it['collected_quantity'])) {
                    $unitsCollected += min($q, max(0.0, (float) $it['collected_quantity']));
                }
            } else {
                $allHaveQty = false;
            }
        }

        $stopTotal = count($stops);
        $stopDone = count(array_filter($stops, fn(array $s): bool => ($s['status'] ?? '') === 'Collected'));

        $fmtNum = static fn(float $n): string => rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');

        if ($productTotal === 0) {
            $itemSummary = 'No organized items yet';
        } elseif ($allHaveQty && $productTotal === 1 && $unitsTotal > 1) {
            // e.g. 4 burgers -> "0 of 4 units collected" (never confusing "0/1 items"!)
            $itemSummary = $fmtNum($unitsCollected) . ' of ' . $fmtNum($unitsTotal) . ' units collected';
        } elseif ($allHaveQty && $unitsTotal > $productTotal) {
            $itemSummary = "{$productDone} of {$productTotal} product types ({$fmtNum($unitsCollected)} of {$fmtNum($unitsTotal)} units)";
        } else {
            $noun = $productTotal === 1 ? 'product' : 'product types';
            $itemSummary = "{$productDone} of {$productTotal} {$noun} collected";
        }

        if ($stopTotal === 0) {
            $stopSummary = 'No store stop selected';
        } else {
            $sNoun = $stopTotal === 1 ? 'store stop' : 'store stops';
            $stopSummary = "{$stopDone} of {$stopTotal} {$sNoun} completed";
        }

        return [
            'product_total' => $productTotal,
            'product_done' => $productDone,
            'has_unit_quantities' => $allHaveQty,
            'units_total' => $unitsTotal,
            'units_collected' => $unitsCollected,
            'stop_total' => $stopTotal,
            'stop_done' => $stopDone,
            'item_summary_label' => $itemSummary,
            'stop_summary_label' => $stopSummary,
        ];
    }

    public function generateOrderCode(): string
    {
        return 'ORD-' . date('Y') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
    }

    public function generateHandoffCode(): string
    {
        return str_pad((string) random_int(100000, 999999), 6, '0', STR_PAD_LEFT);
    }

    /**
     * Create a new customer order with optional structured items.
     * Preserves original_note verbatim and logs initial order history.
     */
    public function createOrder(array $data, array $items, int $actorUserId, ?int $riderId): int
    {
        $originalNote = trim((string) ($data['original_note'] ?? ''));
        $deliveryAddress = trim((string) ($data['delivery_address'] ?? ''));
        if ($originalNote === '' || $deliveryAddress === '') {
            throw new RuntimeException('Order note and delivery address are required.');
        }

        $initialStatus = (($data['save_as_draft'] ?? false) === true) ? 'Draft' : 'Received';
        $customerId = isset($data['customer_id']) && (int) $data['customer_id'] > 0
            ? (int) $data['customer_id']
            : (new Customer())->findOrCreateForOrder(
                (string) ($data['customer_name'] ?? ''),
                (string) ($data['customer_contact'] ?? '')
            );

        $orderCode = $this->generateOrderCode();
        $handoffCode = $this->generateHandoffCode();

        $defaultFee = 0.00;
        try {
            $defaultFee = (new Setting())->getDeliveryRate();
        } catch (Throwable) {
            $defaultFee = 0.00;
        }
        $estFee = isset($data['estimated_delivery_fee']) && is_numeric($data['estimated_delivery_fee'])
            ? max(0, (float) $data['estimated_delivery_fee'])
            : $defaultFee;

        try {
            $this->db->beginTransaction();

            $stmt = $this->db->prepare(
                'INSERT INTO customer_orders
                 (order_code, customer_id, rider_id, status, original_note, additional_instructions,
                  delivery_address, delivery_lat, delivery_lng, delivery_precision, delivery_area_summary,
                  address_privacy_status, handoff_code, estimated_delivery_fee, progress_percent, created_by)
                 VALUES
                 (:code, :cid, :rid, :status, :note, :instr, :addr, :lat, :lng, :prec, :area, \'active\', :hcode, :fee, :prog, :uid)
                 RETURNING order_id'
            );
            $latVal = (isset($data['delivery_lat']) && $data['delivery_lat'] !== '' && is_numeric($data['delivery_lat'])) ? (float) $data['delivery_lat'] : null;
            $lngVal = (isset($data['delivery_lng']) && $data['delivery_lng'] !== '' && is_numeric($data['delivery_lng'])) ? (float) $data['delivery_lng'] : null;
            $precision = (string) ($data['location_precision'] ?? (($latVal !== null && $lngVal !== null) ? 'manual_pin' : 'manual_text'));
            if (!array_key_exists($precision, CustomerAddress::PRECISION_LABELS)) {
                $precision = ($latVal !== null && $lngVal !== null) ? 'manual_pin' : 'manual_text';
            }
            $areaSummary = CustomerAddress::buildAreaSummary(
                $data['city_municipality'] ?? null,
                $data['province'] ?? null,
                $data['barangay'] ?? null,
                $deliveryAddress
            );

            $stmt->execute([
                ':code' => $orderCode,
                ':cid' => $customerId,
                ':rid' => $riderId,
                ':status' => $initialStatus,
                ':note' => $originalNote,
                ':instr' => trim((string) ($data['additional_instructions'] ?? '')) ?: null,
                ':addr' => $deliveryAddress,
                ':lat' => $latVal,
                ':lng' => $lngVal,
                ':prec' => $precision,
                ':area' => $areaSummary,
                ':hcode' => $handoffCode,
                ':fee' => number_format($estFee, 2, '.', ''),
                ':prog' => $initialStatus === 'Draft' ? 0 : 10,
                ':uid' => $actorUserId,
            ]);
            $orderId = (int) $stmt->fetchColumn();

            // Store separable order-specific delivery address record
            $savedAddressId = isset($data['saved_address_id']) && (int) $data['saved_address_id'] > 0
                ? (int) $data['saved_address_id']
                : null;
            $addrModel = new CustomerAddress();

            // Only save to customer's permanent profile address book when explicitly requested
            if (!empty($data['save_to_customer_profile']) && $savedAddressId === null) {
                $addrModel->setCustomerId($customerId);
                $addrModel->setLabel(trim((string) ($data['address_label'] ?? 'Saved Address')) ?: 'Saved Address');
                $addrModel->setFormattedAddress($deliveryAddress);
                $addrModel->setStreetAddress($data['street_address'] ?? null);
                $addrModel->setBarangay($data['barangay'] ?? null);
                $addrModel->setCityMunicipality($data['city_municipality'] ?? null);
                $addrModel->setProvince($data['province'] ?? null);
                $addrModel->setLandmarksDirections($data['landmarks_directions'] ?? null);
                $addrModel->setLatitude($latVal);
                $addrModel->setLongitude($lngVal);
                $addrModel->setLocationPrecision($precision);
                $addrModel->setIsDefault(false);
                $savedAddressId = $addrModel->saveProfileAddress($actorUserId);
            }

            $addrModel->upsertOrderAddress($orderId, [
                'saved_address_id' => $savedAddressId,
                'is_temporary' => $savedAddressId === null || !empty($data['is_temporary_address']),
                'formatted_address' => $deliveryAddress,
                'street_address' => $data['street_address'] ?? null,
                'barangay' => $data['barangay'] ?? null,
                'city_municipality' => $data['city_municipality'] ?? null,
                'province' => $data['province'] ?? null,
                'landmarks_directions' => $data['landmarks_directions'] ?? null,
                'latitude' => $latVal,
                'longitude' => $lngVal,
                'location_precision' => $precision,
                'geocode_provider' => $data['geocode_provider'] ?? ($savedAddressId ? 'saved_profile' : 'manual'),
            ]);

            $insertedCount = 0;
            foreach ($items as $item) {
                $name = trim((string) ($item['item_name'] ?? ''));
                if ($name === '') {
                    continue;
                }
                $qty = (isset($item['quantity']) && $item['quantity'] !== '' && is_numeric($item['quantity']) && (float) $item['quantity'] > 0)
                    ? (float) $item['quantity']
                    : null;
                $unit = trim((string) ($item['unit'] ?? '')) ?: null;
                $specs = trim((string) ($item['specifications'] ?? '')) ?: null;
                $brand = trim((string) ($item['preferred_brand'] ?? '')) ?: null;
                $prefStore = trim((string) ($item['preferred_store'] ?? '')) ?: null;
                $cat = trim((string) ($item['suggested_category'] ?? '')) ?: 'Other';
                $source = in_array($item['item_source'] ?? '', ['parsed_note', 'manual_entry', 'merchant_catalog', 'rider_reported', 'custom_errand'], true)
                    ? $item['item_source']
                    : 'parsed_note';

                $iStmt = $this->db->prepare(
                    'INSERT INTO order_items
                     (order_id, item_name, quantity, unit, specifications, preferred_brand, preferred_store, suggested_category, item_source, is_custom_task)
                     VALUES (:oid, :name, :qty, :unit, :specs, :brand, :pstore, :cat, :src, :custom)'
                );
                $iStmt->execute([
                    ':oid' => $orderId,
                    ':name' => $name,
                    ':qty' => $qty,
                    ':unit' => $unit,
                    ':specs' => $specs,
                    ':brand' => $brand,
                    ':pstore' => $prefStore,
                    ':cat' => $cat,
                    ':src' => $source,
                    ':custom' => !empty($item['is_custom_task']) ? 'true' : 'false',
                ]);
                $insertedCount++;
            }

            $this->logEvent(
                $orderId,
                $actorUserId,
                'order_created',
                $initialStatus,
                "Order {$orderCode} created" . ($insertedCount > 0 ? " with {$insertedCount} organized item(s)." : '.')
            );

            $this->db->commit();
            return $orderId;
        } catch (PDOException $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $this->handleDbException($e, 'Failed to create customer order.');
        }
    }

    /**
     * List orders with summary counts for Rider Workspace or Administrator Oversight.
     */
    public function getFiltered(array $filters = [], ?int $restrictRiderId = null): array
    {
        try {
            $conditions = [];
            $params = [];

            if ($restrictRiderId !== null) {
                $conditions[] = 'co.rider_id = :restrict_rid';
                $params[':restrict_rid'] = $restrictRiderId;
            } elseif (!empty($filters['rider_id'])) {
                $conditions[] = 'co.rider_id = :rider_id';
                $params[':rider_id'] = (int) $filters['rider_id'];
            }

            if (!empty($filters['customer_id'])) {
                $conditions[] = 'co.customer_id = :customer_id';
                $params[':customer_id'] = (int) $filters['customer_id'];
            }

            if (!empty($filters['status']) && in_array($filters['status'], self::STATUSES, true)) {
                $conditions[] = 'co.status = :status';
                $params[':status'] = $filters['status'];
            }

            if (!empty($filters['assignment_status']) && in_array($filters['assignment_status'], ['pending_rider', 'open_pool', 'accepted', 'declined', 'expired'], true)) {
                $conditions[] = 'co.assignment_status = :astatus';
                $params[':astatus'] = $filters['assignment_status'];
            }

            if (!empty($filters['order_origin']) && in_array($filters['order_origin'], ['customer', 'rider', 'admin'], true)) {
                $conditions[] = 'co.order_origin = :origin';
                $params[':origin'] = $filters['order_origin'];
            }

            if (!empty($filters['date_from'])) {
                $conditions[] = 'co.created_at::date >= :date_from';
                $params[':date_from'] = $filters['date_from'];
            }

            if (!empty($filters['date_to'])) {
                $conditions[] = 'co.created_at::date <= :date_to';
                $params[':date_to'] = $filters['date_to'];
            }

            if (!empty($filters['q'])) {
                $like = '%' . trim((string) $filters['q']) . '%';
                // Never match against redacted/deleted addresses in search results
                $conditions[] = '(LOWER(co.order_code) LIKE LOWER(:q1)
                               OR LOWER(c.full_name) LIKE LOWER(:q2)
                               OR LOWER(co.original_note) LIKE LOWER(:q3)
                               OR (co.address_privacy_status = \'active\' AND LOWER(co.delivery_address) LIKE LOWER(:q4)))';
                $params[':q1'] = $like;
                $params[':q2'] = $like;
                $params[':q3'] = $like;
                $params[':q4'] = $like;
            }

            $where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';

            $sql = "SELECT co.*,
                           c.full_name AS customer_name,
                           c.contact_no AS customer_contact,
                           c.customer_code,
                           r.rider_code,
                           ru.full_name AS rider_name,
                           pr.rider_code AS preferred_rider_code,
                           pru.full_name AS preferred_rider_name,
                           d.tracking_code AS delivery_tracking_code,
                           ds.status_name AS delivery_status_name,
                           d.rate_applied AS delivery_rate_applied,
                           oc.status AS conversation_status,
                           (SELECT COUNT(*) FROM order_items oi WHERE oi.order_id = co.order_id AND oi.status <> 'Cancelled') AS item_count,
                           (SELECT COUNT(*) FROM order_items oi WHERE oi.order_id = co.order_id AND oi.status IN ('Collected', 'Substituted')) AS collected_item_count,
                           (SELECT COUNT(*) FROM order_stops os WHERE os.order_id = co.order_id) AS stop_count,
                           (SELECT STRING_AGG(COALESCE(e.name, os.custom_store_name), ', ' ORDER BY os.stop_order, os.stop_id)
                            FROM order_stops os
                            LEFT JOIN establishments e ON e.establishment_id = os.establishment_id
                            WHERE os.order_id = co.order_id) AS selected_stores_summary,
                           (SELECT COALESCE(SUM(oe.amount), 0) FROM order_expenses oe WHERE oe.order_id = co.order_id AND oe.expense_type = 'purchased_products') AS purchase_total,
                           (SELECT COALESCE(SUM(oe.amount), 0) FROM order_expenses oe WHERE oe.order_id = co.order_id AND oe.expense_type <> 'purchased_products') AS other_expense_total,
                           (SELECT COALESCE(SUM(oe.amount), 0) FROM order_expenses oe WHERE oe.order_id = co.order_id) AS total_expenses,
                           (SELECT COUNT(*) FROM order_receipts orec WHERE orec.order_id = co.order_id) AS receipt_count,
                           (SELECT COUNT(*) FROM order_support_requests osr WHERE osr.order_id = co.order_id AND osr.status IN ('Open', 'Under Review')) AS open_support_count
                    FROM customer_orders co
                    JOIN customers c ON c.customer_id = co.customer_id
                    LEFT JOIN riders r ON r.rider_id = co.rider_id
                    LEFT JOIN users ru ON ru.user_id = r.user_id
                    LEFT JOIN riders pr ON pr.rider_id = co.preferred_rider_id
                    LEFT JOIN users pru ON pru.user_id = pr.user_id
                    LEFT JOIN deliveries d ON d.delivery_id = co.delivery_id
                    LEFT JOIN delivery_statuses ds ON ds.status_id = d.status_id
                    LEFT JOIN order_conversations oc ON oc.order_id = co.order_id
                    {$where}
                    ORDER BY co.updated_at DESC, co.order_id DESC";

            $stmt = $this->db->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll();
        } catch (PDOException $e) {
            $this->handleDbException($e, 'Failed to load customer orders.');
        }
    }

    /**
     * Load a single order hydrated with all items, stops, notes, expenses, and events.
     */
    public function findFull(int $orderId): ?array
    {
        try {
            $stmt = $this->db->prepare(
                'SELECT co.*,
                        c.user_id AS customer_user_id,
                        c.customer_code,
                        c.full_name AS customer_name,
                        c.contact_no AS customer_contact,
                        c.receipt_display_name AS customer_receipt_name,
                        r.user_id AS rider_user_id,
                        r.rider_code,
                        ru.full_name AS rider_name,
                        pr.rider_code AS preferred_rider_code,
                        pru.full_name AS preferred_rider_name,
                        cu.full_name AS created_by_name,
                        d.tracking_code AS delivery_tracking_code,
                        ds.status_name AS delivery_status_name,
                        d.rate_applied AS delivery_rate_applied,
                        d.proof_note AS delivery_proof_note
                 FROM customer_orders co
                 JOIN customers c ON c.customer_id = co.customer_id
                 LEFT JOIN riders r ON r.rider_id = co.rider_id
                 LEFT JOIN users ru ON ru.user_id = r.user_id
                 LEFT JOIN riders pr ON pr.rider_id = co.preferred_rider_id
                 LEFT JOIN users pru ON pru.user_id = pr.user_id
                 JOIN users cu ON cu.user_id = co.created_by
                 LEFT JOIN deliveries d ON d.delivery_id = co.delivery_id
                 LEFT JOIN delivery_statuses ds ON ds.status_id = d.status_id
                 WHERE co.order_id = :id
                 LIMIT 1'
            );
            $stmt->execute([':id' => $orderId]);
            $order = $stmt->fetch();
            if (!$order) {
                return null;
            }

            $stopsStmt = $this->db->prepare(
                'SELECT os.*,
                        e.name AS establishment_name,
                        e.category AS establishment_category,
                        e.address AS establishment_address,
                        e.contact_no AS establishment_contact,
                        e.latitude AS establishment_lat,
                        e.longitude AS establishment_lng,
                        e.info_source AS establishment_source,
                        u.full_name AS confirmed_by_name
                 FROM order_stops os
                 LEFT JOIN establishments e ON e.establishment_id = os.establishment_id
                 LEFT JOIN users u ON u.user_id = os.confirmed_by
                 WHERE os.order_id = :oid
                 ORDER BY os.stop_order ASC, os.stop_id ASC'
            );
            $stopsStmt->execute([':oid' => $orderId]);
            $order['stops'] = $stopsStmt->fetchAll();

            $itemsStmt = $this->db->prepare(
                'SELECT oi.*,
                        e.name AS establishment_name,
                        e.category AS establishment_category,
                        os.custom_store_name AS stop_custom_name
                 FROM order_items oi
                 LEFT JOIN establishments e ON e.establishment_id = oi.establishment_id
                 LEFT JOIN order_stops os ON os.stop_id = oi.stop_id
                 WHERE oi.order_id = :oid
                 ORDER BY oi.stop_id NULLS LAST, oi.item_id ASC'
            );
            $itemsStmt->execute([':oid' => $orderId]);
            $order['items'] = $itemsStmt->fetchAll();

            $notesStmt = $this->db->prepare(
                'SELECT n.*, u.full_name AS author_name, r.role_name AS author_role
                 FROM order_notes n
                 JOIN users u ON u.user_id = n.author_user_id
                 JOIN roles r ON r.role_id = u.role_id
                 WHERE n.order_id = :oid
                 ORDER BY n.created_at DESC, n.note_id DESC'
            );
            $notesStmt->execute([':oid' => $orderId]);
            $order['notes'] = $notesStmt->fetchAll();

            $expStmt = $this->db->prepare(
                'SELECT oe.*,
                        u.full_name AS recorded_by_name,
                        ru.full_name AS reviewed_by_name,
                        COALESCE(e.name, os.custom_store_name) AS stop_name
                 FROM order_expenses oe
                 JOIN users u ON u.user_id = oe.recorded_by
                 LEFT JOIN users ru ON ru.user_id = oe.reviewed_by
                 LEFT JOIN order_stops os ON os.stop_id = oe.stop_id
                 LEFT JOIN establishments e ON e.establishment_id = os.establishment_id
                 WHERE oe.order_id = :oid
                 ORDER BY oe.created_at DESC, oe.expense_id DESC'
            );
            $expStmt->execute([':oid' => $orderId]);
            $order['expenses'] = $expStmt->fetchAll();

            $evStmt = $this->db->prepare(
                'SELECT ev.*, u.full_name AS actor_name, r.role_name AS actor_role
                 FROM order_events ev
                 JOIN users u ON u.user_id = ev.actor_user_id
                 JOIN roles r ON r.role_id = u.role_id
                 WHERE ev.order_id = :oid
                 ORDER BY ev.created_at DESC, ev.order_event_id DESC'
            );
            $evStmt->execute([':oid' => $orderId]);
            $order['events'] = $evStmt->fetchAll();

            // Load separable order delivery address details & privacy status
            $order['address_detail'] = (new CustomerAddress())->findForOrder($orderId);

            // Load conversation, receipts, payment, assignments, and support requests
            $convModel = new OrderConversation();
            $order['conversation'] = $convModel->findByOrder($orderId);
            $order['support_requests'] = $convModel->getSupportRequestsForOrder($orderId);

            $receiptModel = new OrderReceipt();
            $order['receipts'] = $receiptModel->getForOrder($orderId);
            $order['latest_payment'] = $receiptModel->getLatestPayment($orderId);

            $asgStmt = $this->db->prepare(
                'SELECT oa.*, r.rider_code, u.full_name AS rider_name
                 FROM order_assignments oa
                 LEFT JOIN riders r ON r.rider_id = oa.rider_id
                 LEFT JOIN users u ON u.user_id = r.user_id
                 WHERE oa.order_id = :oid
                 ORDER BY oa.created_at DESC, oa.assignment_id DESC'
            );
            $asgStmt->execute([':oid' => $orderId]);
            $order['assignments'] = $asgStmt->fetchAll();

            // Compute clear financial breakdown (never mixing shopping expenses with rider earnings)
            $purchaseTotal = 0.0;
            $errandExpTotal = 0.0;
            $cancelExpTotal = 0.0;
            foreach ($order['expenses'] as $exp) {
                $amt = (float) $exp['amount'];
                if ($exp['expense_type'] === 'purchased_products') {
                    $purchaseTotal += $amt;
                } elseif ($exp['expense_type'] === 'cancellation_expense') {
                    $cancelExpTotal += $amt;
                } else {
                    $errandExpTotal += $amt;
                }
            }
            $order['financials'] = [
                'customer_purchase_amount' => $purchaseTotal,
                'delivery_fee' => $order['delivery_rate_applied'] !== null
                    ? (float) $order['delivery_rate_applied']
                    : (float) $order['estimated_delivery_fee'],
                'rider_errand_expenses' => $errandExpTotal + $cancelExpTotal,
                'cancellation_expenses' => $cancelExpTotal,
                'hub_remittance' => (float) $order['hub_remittance_amount'],
                'verified_gross_earnings' => $order['delivery_rate_applied'] !== null ? (float) $order['delivery_rate_applied'] : 0.0,
                'verified_net_earnings' => max(0.0, ($order['delivery_rate_applied'] !== null ? (float) $order['delivery_rate_applied'] : 0.0) - (float) $order['hub_remittance_amount']),
            ];

            return $order;
        } catch (PDOException $e) {
            $this->handleDbException($e, 'Failed to load full order details.');
        }
    }

    /**
     * Hydrate a list of orders for the expandable Smart Rider Order Notebook cards.
     */
    public function getFilteredHydrated(array $filters = [], ?int $restrictRiderId = null, int $limit = 30): array
    {
        $orders = array_slice($this->getFiltered($filters, $restrictRiderId), 0, $limit);
        $hydrated = [];
        foreach ($orders as $row) {
            $full = $this->findFull((int) $row['order_id']);
            if ($full !== null) {
                $hydrated[] = $full;
            }
        }
        return $hydrated;
    }

    public function getActiveForRiderShort(int $riderId): array
    {
        try {
            $stmt = $this->db->prepare(
                "SELECT co.order_id, co.order_code, co.status, co.original_note, co.created_at,
                        c.full_name AS customer_name,
                        (SELECT COUNT(*) FROM order_items oi WHERE oi.order_id = co.order_id AND oi.status <> 'Cancelled') AS product_total,
                        (SELECT COUNT(*) FROM order_items oi WHERE oi.order_id = co.order_id AND oi.status IN ('Collected', 'Substituted')) AS product_done,
                        (SELECT COALESCE(SUM(oi.quantity), 0) FROM order_items oi WHERE oi.order_id = co.order_id AND oi.status <> 'Cancelled') AS units_total,
                        (SELECT COALESCE(SUM(CASE WHEN oi.status IN ('Collected', 'Substituted') THEN COALESCE(oi.collected_quantity, oi.quantity, 0) WHEN oi.status = 'Partial' THEN COALESCE(oi.collected_quantity, 0) ELSE 0 END), 0) FROM order_items oi WHERE oi.order_id = co.order_id AND oi.status <> 'Cancelled') AS units_collected,
                        (SELECT COUNT(*) FROM order_stops os WHERE os.order_id = co.order_id) AS stop_total,
                        (SELECT COUNT(*) FROM order_stops os WHERE os.order_id = co.order_id AND os.status = 'Collected') AS stop_done
                 FROM customer_orders co
                 JOIN customers c ON c.customer_id = co.customer_id
                 WHERE co.rider_id = :rid
                   AND co.status NOT IN ('Delivered', 'Cancelled')
                 ORDER BY co.updated_at DESC
                 LIMIT 30"
            );
            $stmt->execute([':rid' => $riderId]);
            return $stmt->fetchAll();
        } catch (PDOException $e) {
            $this->handleDbException($e, 'Failed to load active rider orders.');
        }
    }

    public function addItem(int $orderId, array $data, int $actorUserId): int
    {
        $name = trim((string) ($data['item_name'] ?? ''));
        if ($name === '') {
            throw new RuntimeException('Item name is required.');
        }

        $qty = (isset($data['quantity']) && $data['quantity'] !== '' && is_numeric($data['quantity']) && (float) $data['quantity'] > 0)
            ? (float) $data['quantity']
            : null;
        $stopId = isset($data['stop_id']) && (int) $data['stop_id'] > 0 ? (int) $data['stop_id'] : null;
        $estId = isset($data['establishment_id']) && (int) $data['establishment_id'] > 0 ? (int) $data['establishment_id'] : null;
        $productId = isset($data['product_id']) && (int) $data['product_id'] > 0 ? (int) $data['product_id'] : null;
        $source = in_array($data['item_source'] ?? '', ['parsed_note', 'manual_entry', 'merchant_catalog', 'rider_reported', 'custom_errand'], true)
            ? $data['item_source']
            : 'manual_entry';

        try {
            $this->db->beginTransaction();

            // If establishment_id given without stop_id, auto-create or reuse stop for that establishment
            if ($estId !== null && $stopId === null) {
                $stopId = $this->ensureStopForEstablishment($orderId, $estId, $actorUserId);
            }

            $stmt = $this->db->prepare(
                'INSERT INTO order_items
                 (order_id, stop_id, establishment_id, product_id, item_name, quantity, unit, specifications,
                  suggested_category, item_source, is_custom_task)
                 VALUES (:oid, :sid, :eid, :pid, :name, :qty, :unit, :specs, :cat, :src, :custom)
                 RETURNING item_id'
            );
            $stmt->execute([
                ':oid' => $orderId,
                ':sid' => $stopId,
                ':eid' => $estId,
                ':pid' => $productId,
                ':name' => $name,
                ':qty' => $qty,
                ':unit' => trim((string) ($data['unit'] ?? '')) ?: null,
                ':specs' => trim((string) ($data['specifications'] ?? '')) ?: null,
                ':cat' => trim((string) ($data['suggested_category'] ?? '')) ?: OrderNoteParser::inferCategory($name),
                ':src' => $source,
                ':custom' => !empty($data['is_custom_task']) ? 'true' : 'false',
            ]);
            $itemId = (int) $stmt->fetchColumn();

            $this->recalculateProgress($orderId);
            $order = $this->find($orderId);
            $this->logEvent($orderId, $actorUserId, 'items_organized', $order['status'] ?? 'Received', "Added item: {$name}");

            $this->db->commit();
            return $itemId;
        } catch (PDOException $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $this->handleDbException($e, 'Failed to add item to order.');
        }
    }

    public function updateItem(int $orderId, int $itemId, array $data, int $actorUserId): void
    {
        $name = trim((string) ($data['item_name'] ?? ''));
        if ($name === '') {
            throw new RuntimeException('Item name cannot be empty.');
        }

        $qty = (isset($data['quantity']) && $data['quantity'] !== '' && is_numeric($data['quantity']) && (float) $data['quantity'] > 0)
            ? (float) $data['quantity']
            : null;
        $status = in_array($data['status'] ?? '', ['Pending', 'Collected', 'Partial', 'Unavailable', 'Substituted', 'Cancelled'], true)
            ? $data['status']
            : 'Pending';
        $collectedQty = (isset($data['collected_quantity']) && $data['collected_quantity'] !== '' && is_numeric($data['collected_quantity']))
            ? max(0, (float) $data['collected_quantity'])
            : ($status === 'Collected' ? $qty : null);
        $actualPrice = (isset($data['actual_price']) && $data['actual_price'] !== '' && is_numeric($data['actual_price']))
            ? max(0, (float) $data['actual_price'])
            : null;
        $stopId = isset($data['stop_id']) && (int) $data['stop_id'] > 0 ? (int) $data['stop_id'] : null;

        try {
            $this->db->beginTransaction();

            // Preserve original estimated_unit_price, status & detect actual price variance
            $prevItemStmt = $this->db->prepare('SELECT estimated_unit_price, actual_price, status AS prev_status FROM order_items WHERE item_id = :iid AND order_id = :oid LIMIT 1');
            $prevItemStmt->execute([':iid' => $itemId, ':oid' => $orderId]);
            $prevItem = $prevItemStmt->fetch() ?: [];

            $estId = null;
            if ($stopId !== null) {
                $sStmt = $this->db->prepare('SELECT establishment_id FROM order_stops WHERE stop_id = :sid AND order_id = :oid');
                $sStmt->execute([':sid' => $stopId, ':oid' => $orderId]);
                $val = $sStmt->fetchColumn();
                $estId = ($val !== false && $val !== null) ? (int) $val : null;
            }

            $stmt = $this->db->prepare(
                'UPDATE order_items
                 SET item_name = :name,
                     quantity = :qty,
                     unit = :unit,
                     specifications = :specs,
                     suggested_category = :cat,
                     stop_id = :sid,
                     establishment_id = COALESCE(:eid, establishment_id),
                     status = :status,
                     collected_quantity = :cqty,
                     actual_price = :price,
                     substitute_note = :sub,
                     collected_at = CASE WHEN :status2 IN (\'Collected\', \'Partial\', \'Substituted\') THEN COALESCE(collected_at, NOW()) ELSE collected_at END,
                     updated_at = NOW()
                 WHERE item_id = :iid AND order_id = :oid'
            );
            $stmt->execute([
                ':name' => $name,
                ':qty' => $qty,
                ':unit' => trim((string) ($data['unit'] ?? '')) ?: null,
                ':specs' => trim((string) ($data['specifications'] ?? '')) ?: null,
                ':cat' => trim((string) ($data['suggested_category'] ?? '')) ?: null,
                ':sid' => $stopId,
                ':eid' => $estId,
                ':status' => $status,
                ':status2' => $status,
                ':cqty' => $collectedQty,
                ':price' => $actualPrice !== null ? number_format($actualPrice, 2, '.', '') : null,
                ':sub' => trim((string) ($data['substitute_note'] ?? '')) ?: null,
                ':iid' => $itemId,
                ':oid' => $orderId,
            ]);

            if ($stopId !== null) {
                $this->syncStopStatusFromItems($stopId);
            }
            $this->recalculateProgress($orderId);

            $order = $this->find($orderId);
            $eventType = match ($status) {
                'Unavailable' => 'item_unavailable',
                'Substituted' => 'substitute_proposed',
                'Collected', 'Partial' => 'items_collected',
                default => 'items_organized',
            };
            $detail = "Item '{$name}' updated ({$status})";
            if (!empty($data['substitute_note'])) {
                $detail .= ' — ' . trim((string) $data['substitute_note']);
            }
            $this->logEvent($orderId, $actorUserId, $eventType, $order['status'] ?? 'Received', $detail);

            $this->db->commit();

            // Distinct product-collection notification only on genuine collection confirmation
            $prevStatus = (string) ($prevItem['prev_status'] ?? 'Pending');
            if (in_array($status, ['Collected', 'Partial'], true) && !in_array($prevStatus, ['Collected', 'Partial'], true)) {
                $fullOrdCol = $this->findFull($orderId);
                if ($fullOrdCol && !empty($fullOrdCol['customer_user_id'])) {
                    (new OrderConversation())->notifyUser(
                        (int) $fullOrdCol['customer_user_id'],
                        $orderId,
                        'items_collected',
                        "Product collected on {$fullOrdCol['order_code']}",
                        "Your rider confirmed collection of '{$name}'" . ($actualPrice !== null ? ' (P' . number_format($actualPrice, 2) . ')' : '') . '.',
                        "index.php?page=portal&action=detail&id={$orderId}",
                        ['order_id' => $orderId, 'order_code' => $fullOrdCol['order_code'], 'item_id' => $itemId, 'item_name' => $name, 'event_type' => 'items_collected']
                    );
                }
            }

            // If rider entered/updated actual_price and it changed or exceeded customer's estimate, notify customer
            if ($actualPrice !== null) {
                $prevActual = $prevItem['actual_price'] !== null ? (float) $prevItem['actual_price'] : null;
                $estUnit = $prevItem['estimated_unit_price'] !== null ? (float) $prevItem['estimated_unit_price'] : null;
                if ($prevActual === null || abs($actualPrice - $prevActual) > 0.009) {
                    $fullOrd = $this->findFull($orderId);
                    if ($fullOrd && !empty($fullOrd['customer_user_id'])) {
                        $convModel = new OrderConversation();
                        $priceMsg = ($estUnit !== null && $actualPrice > $estUnit)
                            ? "Actual price for '{$name}' is P" . number_format($actualPrice, 2) . ' (estimated P' . number_format($estUnit, 2) . '). Please approve or decline in chat.'
                            : "Rider recorded actual price for '{$name}': P" . number_format($actualPrice, 2) . '.';
                        $convModel->notifyUser(
                            (int) $fullOrd['customer_user_id'],
                            $orderId,
                            'price_update',
                            "Price Update on {$fullOrd['order_code']}",
                            $priceMsg,
                            "index.php?page=portal&action=detail&id={$orderId}"
                        );
                        if ($estUnit !== null && $actualPrice > $estUnit && !empty($fullOrd['conversation']) && ($fullOrd['conversation']['status'] ?? '') === 'Active') {
                            try {
                                $convModel->sendMessage(
                                    $orderId,
                                    $actorUserId,
                                    'Rider',
                                    $priceMsg,
                                    'price_change_request',
                                    [
                                        'item_id' => $itemId,
                                        'item_name' => $name,
                                        'estimated_unit_price' => $estUnit,
                                        'actual_unit_price' => $actualPrice,
                                        'approval_status' => 'pending',
                                    ]
                                );
                            } catch (Throwable) {
                                // Best-effort chat prompt; notification already persisted
                            }
                        }
                    }
                }
            }
        } catch (PDOException $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $this->handleDbException($e, 'Failed to update order item.');
        }
    }

    /**
     * Attach an establishment (or manual custom store) as a shopping stop on an order
     * and automatically associate unassigned matching items by category (or explicitly chosen items).
     */
    public function attachStop(
        int $orderId,
        ?int $establishmentId,
        string $customName,
        string $customAddress,
        array $itemIds,
        int $actorUserId,
        bool $autoMatchCategory = true
    ): int {
        try {
            $this->db->beginTransaction();

            $storeLabel = $customName;
            $storeCategory = null;

            if ($establishmentId !== null && $establishmentId > 0) {
                $est = (new Establishment())->find($establishmentId);
                if (!$est) {
                    throw new RuntimeException('Selected establishment was not found.');
                }
                $storeLabel = $est['name'];
                $storeCategory = $est['category'];
                $stopId = $this->ensureStopForEstablishment($orderId, $establishmentId, $actorUserId);
            } else {
                if (trim($customName) === '') {
                    throw new RuntimeException('Enter a store or stall name.');
                }
                $nextOrd = (int) $this->db->query("SELECT COALESCE(MAX(stop_order), 0) + 1 FROM order_stops WHERE order_id = {$orderId}")->fetchColumn();
                $sStmt = $this->db->prepare(
                    'INSERT INTO order_stops (order_id, custom_store_name, custom_store_address, stop_order, status)
                     VALUES (:oid, :name, :addr, :ord, \'Planned\')
                     RETURNING stop_id'
                );
                $sStmt->execute([
                    ':oid' => $orderId,
                    ':name' => trim($customName),
                    ':addr' => trim($customAddress) ?: null,
                    ':ord' => $nextOrd,
                ]);
                $stopId = (int) $sStmt->fetchColumn();
            }

            $associatedCount = 0;
            if (!empty($itemIds)) {
                $upd = $this->db->prepare(
                    'UPDATE order_items SET stop_id = :sid, establishment_id = :eid, updated_at = NOW()
                     WHERE item_id = :iid AND order_id = :oid'
                );
                foreach ($itemIds as $iid) {
                    $upd->execute([
                        ':sid' => $stopId,
                        ':eid' => $establishmentId,
                        ':iid' => (int) $iid,
                        ':oid' => $orderId,
                    ]);
                    $associatedCount += $upd->rowCount();
                }
            } elseif ($autoMatchCategory) {
                // Smart automatic association: match unassigned items by preferred_store name OR suggested_category
                $matchParams = [
                    ':sid' => $stopId,
                    ':eid' => $establishmentId,
                    ':oid' => $orderId,
                    ':slabel' => $storeLabel,
                ];
                $matchClauses = [
                    '(preferred_store IS NOT NULL AND preferred_store <> \'\' AND LOWER(:slabel) LIKE \'%\' || LOWER(preferred_store) || \'%\')',
                ];
                if ($storeCategory !== null && $storeCategory !== '') {
                    $matchClauses[] = 'suggested_category = :cat';
                    $matchParams[':cat'] = $storeCategory;
                }
                $upd = $this->db->prepare(
                    'UPDATE order_items
                     SET stop_id = :sid, establishment_id = :eid, updated_at = NOW()
                     WHERE order_id = :oid
                       AND stop_id IS NULL
                       AND status = \'Pending\'
                       AND (' . implode(' OR ', $matchClauses) . ')'
                );
                $upd->execute($matchParams);
                $associatedCount = $upd->rowCount();
            }

            $this->recalculateProgress($orderId);
            $order = $this->find($orderId);
            $msg = "Selected store '{$storeLabel}' as shopping stop";
            if ($associatedCount > 0) {
                $msg .= " and linked {$associatedCount} item(s).";
            }
            $this->logEvent($orderId, $actorUserId, 'store_selected', $order['status'] ?? 'Received', $msg);

            $this->db->commit();
            return $stopId;
        } catch (PDOException $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $this->handleDbException($e, 'Failed to attach store stop.');
        }
    }

    private function ensureStopForEstablishment(int $orderId, int $establishmentId, int $actorUserId): int
    {
        $chk = $this->db->prepare(
            'SELECT stop_id FROM order_stops WHERE order_id = :oid AND establishment_id = :eid LIMIT 1'
        );
        $chk->execute([':oid' => $orderId, ':eid' => $establishmentId]);
        $existing = $chk->fetchColumn();
        if ($existing !== false) {
            return (int) $existing;
        }

        $ordStmt = $this->db->prepare('SELECT COALESCE(MAX(stop_order), 0) + 1 FROM order_stops WHERE order_id = :oid');
        $ordStmt->execute([':oid' => $orderId]);
        $nextOrd = (int) $ordStmt->fetchColumn();

        $ins = $this->db->prepare(
            'INSERT INTO order_stops (order_id, establishment_id, stop_order, status)
             VALUES (:oid, :eid, :ord, \'Planned\')
             RETURNING stop_id'
        );
        $ins->execute([':oid' => $orderId, ':eid' => $establishmentId, ':ord' => $nextOrd]);
        return (int) $ins->fetchColumn();
    }

    /**
     * Record arrival at a store stop (GPS-assisted or manual).
     * NEVER marks items as purchased/collected automatically.
     */
    public function recordStopArrival(int $orderId, int $stopId, string $method, int $actorUserId): void
    {
        $safeMethod = ($method === 'gps_assisted') ? 'gps_assisted' : 'manual';
        try {
            $this->db->beginTransaction();

            $stmt = $this->db->prepare(
                "UPDATE order_stops
                 SET status = CASE WHEN status = 'Planned' THEN 'Arrived' ELSE status END,
                     arrived_at = COALESCE(arrived_at, NOW()),
                     arrival_method = :method,
                     updated_at = NOW()
                 WHERE stop_id = :sid AND order_id = :oid"
            );
            $stmt->execute([':method' => $safeMethod, ':sid' => $stopId, ':oid' => $orderId]);

            $this->db->prepare(
                "UPDATE customer_orders
                 SET status = CASE WHEN status IN ('Draft', 'Received') THEN 'Shopping in Progress' ELSE status END,
                     updated_at = NOW()
                 WHERE order_id = :oid"
            )->execute([':oid' => $orderId]);

            $this->recalculateProgress($orderId);
            $order = $this->find($orderId);
            $label = $safeMethod === 'gps_assisted' ? 'GPS-assisted arrival' : 'Manual arrival';
            $this->logEvent($orderId, $actorUserId, 'store_arrived', $order['status'] ?? 'Shopping in Progress', "{$label} recorded at stop #{$stopId}. Items still require rider collection confirmation.");

            $this->db->commit();

            // Notify customer distinctly about store arrival (NEVER claims items collected!)
            $fullOrd = $this->findFull($orderId);
            if ($fullOrd && !empty($fullOrd['customer_user_id'])) {
                $stopName = 'the establishment';
                foreach ($fullOrd['stops'] ?? [] as $st) {
                    if ((int) $st['stop_id'] === $stopId) {
                        $stopName = $st['establishment_name'] ?: ($st['custom_store_name'] ?: 'the establishment');
                        break;
                    }
                }
                (new OrderConversation())->notifyUser(
                    (int) $fullOrd['customer_user_id'],
                    $orderId,
                    'store_arrived',
                    "Rider arrived at {$stopName}",
                    "Your rider arrived at {$stopName} for order {$fullOrd['order_code']}. Product collection has not been confirmed yet.",
                    "index.php?page=portal&action=detail&id={$orderId}",
                    ['order_id' => $orderId, 'order_code' => $fullOrd['order_code'], 'store_name' => $stopName, 'event_type' => 'store_arrived']
                );
            }
        } catch (PDOException $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $this->handleDbException($e, 'Failed to record store arrival.');
        }
    }

    /**
     * One grouped confirmation for all pending items assigned to the same establishment stop.
     * Optionally records a single receipt/purchase expense for the stop in the same transaction.
     */
    public function confirmStopCollection(
        int $orderId,
        int $stopId,
        string $outcome,
        ?float $purchaseAmount,
        string $receiptRef,
        string $note,
        int $actorUserId
    ): void {
        $allowedOutcomes = ['Collected', 'Partially Collected', 'Unavailable'];
        if (!in_array($outcome, $allowedOutcomes, true)) {
            throw new RuntimeException('Invalid stop confirmation outcome.');
        }

        try {
            $this->db->beginTransaction();

            $stopStmt = $this->db->prepare(
                'SELECT os.*, COALESCE(e.name, os.custom_store_name, \'Store Stop\') AS store_label
                 FROM order_stops os
                 LEFT JOIN establishments e ON e.establishment_id = os.establishment_id
                 WHERE os.stop_id = :sid AND os.order_id = :oid
                 LIMIT 1'
            );
            $stopStmt->execute([':sid' => $stopId, ':oid' => $orderId]);
            $stop = $stopStmt->fetch();
            if (!$stop) {
                throw new RuntimeException('Shopping stop not found for this order.');
            }

            if ($outcome === 'Collected') {
                $this->db->prepare(
                    "UPDATE order_items
                     SET status = 'Collected',
                         collected_quantity = COALESCE(collected_quantity, quantity),
                         collected_at = NOW(),
                         updated_at = NOW()
                     WHERE order_id = :oid AND stop_id = :sid AND status IN ('Pending', 'Partial')"
                )->execute([':oid' => $orderId, ':sid' => $stopId]);
            } elseif ($outcome === 'Unavailable') {
                $this->db->prepare(
                    "UPDATE order_items
                     SET status = 'Unavailable',
                         updated_at = NOW()
                     WHERE order_id = :oid AND stop_id = :sid AND status = 'Pending'"
                )->execute([':oid' => $orderId, ':sid' => $stopId]);
            }

            $this->db->prepare(
                'UPDATE order_stops
                 SET status = :st,
                     arrived_at = COALESCE(arrived_at, NOW()),
                     completed_at = NOW(),
                     confirmed_by = :uid,
                     notes = COALESCE(NULLIF(:note, \'\'), notes),
                     updated_at = NOW()
                 WHERE stop_id = :sid AND order_id = :oid'
            )->execute([
                ':st' => $outcome,
                ':uid' => $actorUserId,
                ':note' => trim($note),
                ':sid' => $stopId,
                ':oid' => $orderId,
            ]);

            if ($purchaseAmount !== null && $purchaseAmount > 0) {
                $this->insertExpenseInternal(
                    $orderId,
                    $stopId,
                    'purchased_products',
                    'Items purchased at ' . $stop['store_label'],
                    $purchaseAmount,
                    $receiptRef,
                    $actorUserId
                );
            }

            if (trim($note) !== '') {
                $noteType = match ($outcome) {
                    'Unavailable' => 'unavailable',
                    'Partially Collected' => 'partial_purchase',
                    default => 'general',
                };
                $this->insertNoteInternal($orderId, $actorUserId, $noteType, "[{$stop['store_label']}] " . trim($note));
            }

            $this->recalculateProgress($orderId);
            $order = $this->find($orderId);
            $eventType = $outcome === 'Unavailable' ? 'item_unavailable' : 'items_collected';
            $summary = "Grouped stop confirmation at {$stop['store_label']}: {$outcome}";
            if ($purchaseAmount !== null && $purchaseAmount > 0) {
                $summary .= ' (Purchase logged: P' . number_format($purchaseAmount, 2) . ')';
            }
            $this->logEvent($orderId, $actorUserId, $eventType, $order['status'] ?? 'Shopping in Progress', $summary);

            $this->db->commit();

            // Issue product-collection notification ONLY after genuine rider collection confirmation
            if (in_array($outcome, ['Collected', 'Partially Collected'], true)) {
                $fullOrd = $this->findFull($orderId);
                if ($fullOrd && !empty($fullOrd['customer_user_id'])) {
                    (new OrderConversation())->notifyUser(
                        (int) $fullOrd['customer_user_id'],
                        $orderId,
                        'items_collected',
                        "Products collected ({$fullOrd['order_code']})",
                        "Your rider confirmed products as {$outcome} at {$stop['store_label']} for order {$fullOrd['order_code']}.",
                        "index.php?page=portal&action=detail&id={$orderId}",
                        ['order_id' => $orderId, 'order_code' => $fullOrd['order_code'], 'store_name' => $stop['store_label'], 'outcome' => $outcome, 'event_type' => 'items_collected']
                    );
                }
            }
        } catch (PDOException $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $this->handleDbException($e, 'Failed to confirm stop collection.');
        }
    }

    public function addNote(int $orderId, int $actorUserId, string $noteType, string $body): int
    {
        $cleanBody = trim($body);
        if ($cleanBody === '') {
            throw new RuntimeException('Note content cannot be empty.');
        }
        $safeType = array_key_exists($noteType, self::NOTE_TYPES) ? $noteType : 'general';

        try {
            $this->db->beginTransaction();
            $noteId = $this->insertNoteInternal($orderId, $actorUserId, $safeType, $cleanBody);

            if (in_array($safeType, ['unavailable', 'store_closed', 'delivery_issue'], true)) {
                $this->db->prepare(
                    "UPDATE customer_orders
                     SET status = CASE WHEN status NOT IN ('Delivered', 'Cancelled') THEN 'Needs Attention' ELSE status END,
                         updated_at = NOW()
                     WHERE order_id = :oid"
                )->execute([':oid' => $orderId]);
            }

            $order = $this->find($orderId);
            $typeLabel = self::NOTE_TYPES[$safeType];
            $this->logEvent($orderId, $actorUserId, 'note_added', $order['status'] ?? 'Received', "[{$typeLabel}] {$cleanBody}");

            $this->db->commit();
            return $noteId;
        } catch (PDOException $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $this->handleDbException($e, 'Failed to add order note.');
        }
    }

    public function recordExpense(
        int $orderId,
        ?int $stopId,
        string $expenseType,
        string $description,
        float $amount,
        string $receiptRef,
        int $actorUserId
    ): int {
        if (!array_key_exists($expenseType, self::EXPENSE_TYPES)) {
            throw new RuntimeException('Invalid expense category.');
        }
        if (trim($description) === '' || $amount < 0) {
            throw new RuntimeException('Description and non-negative expense amount are required.');
        }

        try {
            $this->db->beginTransaction();
            $expId = $this->insertExpenseInternal($orderId, $stopId, $expenseType, trim($description), $amount, $receiptRef, $actorUserId);
            $order = $this->find($orderId);
            $typeLabel = self::EXPENSE_TYPES[$expenseType];
            $this->logEvent(
                $orderId,
                $actorUserId,
                'expense_recorded',
                $order['status'] ?? 'Shopping in Progress',
                "Expense recorded ({$typeLabel}): P" . number_format($amount, 2) . ' — ' . trim($description)
            );
            $this->db->commit();
            return $expId;
        } catch (PDOException $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $this->handleDbException($e, 'Failed to record order expense.');
        }
    }

    public function reviewExpense(int $expenseId, string $policyStatus, string $adminNote, int $adminUserId): int
    {
        if (!in_array($policyStatus, self::EXPENSE_POLICIES, true)) {
            throw new RuntimeException('Invalid expense policy status.');
        }

        try {
            $this->db->beginTransaction();
            $stmt = $this->db->prepare('SELECT order_id, description, amount FROM order_expenses WHERE expense_id = :id LIMIT 1');
            $stmt->execute([':id' => $expenseId]);
            $exp = $stmt->fetch();
            if (!$exp) {
                throw new RuntimeException('Expense record not found.');
            }

            $upd = $this->db->prepare(
                'UPDATE order_expenses
                 SET policy_status = :ps, reviewed_by = :uid, reviewed_at = NOW(), admin_note = :note
                 WHERE expense_id = :id'
            );
            $upd->execute([
                ':ps' => $policyStatus,
                ':uid' => $adminUserId,
                ':note' => trim($adminNote) ?: null,
                ':id' => $expenseId,
            ]);

            $orderId = (int) $exp['order_id'];
            $order = $this->find($orderId);
            $this->logEvent(
                $orderId,
                $adminUserId,
                'expense_reviewed',
                $order['status'] ?? 'Received',
                "Admin policy applied to expense '{$exp['description']}' (P" . number_format((float) $exp['amount'], 2) . "): {$policyStatus}"
            );

            $this->db->commit();
            return $orderId;
        } catch (PDOException $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $this->handleDbException($e, 'Failed to review expense.');
        }
    }

    /**
     * Link or create ONE delivery record in the existing `deliveries` table for this customer order.
     * Prevents creating duplicate deliveries even when an order spans multiple stores/stops.
     */
    public function startDeliveryAndLink(int $orderId, int $actorUserId, string $actorRole, ?int $actorRiderId, bool $suppressNotification = false): int
    {
        $order = $this->findFull($orderId);
        if (!$order) {
            throw new RuntimeException('Order not found.');
        }
        if (in_array($order['status'], ['Delivered', 'Cancelled'], true)) {
            throw new RuntimeException('Finalized or cancelled orders cannot start delivery.');
        }

        $riderId = $order['rider_id'] !== null ? (int) $order['rider_id'] : $actorRiderId;
        if ($riderId === null) {
            throw new RuntimeException('Assign a rider before starting delivery.');
        }

        try {
            $deliveryId = $order['delivery_id'] !== null ? (int) $order['delivery_id'] : null;

            if ($deliveryId === null) {
                // Build concise parcel summary from organized items (or original note)
                $itemNames = array_map(fn(array $i): string => $i['item_name'], array_slice($order['items'], 0, 4));
                $parcelSummary = !empty($itemNames)
                    ? 'Order ' . $order['order_code'] . ': ' . implode(', ', $itemNames) . (count($order['items']) > 4 ? ' (+more)' : '')
                    : 'Order ' . $order['order_code'] . ': ' . mb_substr($order['original_note'], 0, 180);
                $parcelSummary = mb_substr($parcelSummary, 0, 250);

                $delivery = new Delivery();
                $delivery->setTrackingCode('MEM-' . date('Y') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 4)));
                $delivery->setCustomerId((int) $order['customer_id']);
                $delivery->setRiderId($riderId);
                $delivery->setParcelDescription($parcelSummary);
                $delivery->setDeliveryAddress($order['delivery_address']);
                $deliveryId = $delivery->create($actorUserId);

                $this->db->prepare('UPDATE customer_orders SET delivery_id = :did, rider_id = :rid, updated_at = NOW() WHERE order_id = :oid')
                    ->execute([':did' => $deliveryId, ':rid' => $riderId, ':oid' => $orderId]);
            }

            // Transition linked delivery to Out for Delivery if rider is starting it from Assigned
            $deliveryModel = new Delivery();
            $linkedDelivery = $deliveryModel->findDetailed($deliveryId);
            if ($linkedDelivery && $actorRole === 'Rider' && in_array($linkedDelivery['status_name'], ['Assigned', 'Verification Rejected'], true)) {
                $deliveryModel->transitionStatus(
                    $deliveryId,
                    'Out for Delivery',
                    $actorUserId,
                    $actorRole,
                    $actorRiderId,
                    "Started delivery for order {$order['order_code']}"
                );
            }

            $this->db->prepare(
                "UPDATE customer_orders SET status = 'Out for Delivery', progress_percent = 90, updated_at = NOW() WHERE order_id = :oid"
            )->execute([':oid' => $orderId]);

            $this->logEvent(
                $orderId,
                $actorUserId,
                'delivery_started',
                'Out for Delivery',
                "Order moved to Out for Delivery (linked Delivery #{$deliveryId})."
            );

            if (!$suppressNotification && !empty($order['customer_user_id'])) {
                (new OrderConversation())->notifyUser(
                    (int) $order['customer_user_id'],
                    $orderId,
                    'delivery_started',
                    "Out for Delivery ({$order['order_code']})",
                    "Your rider has started delivery for order {$order['order_code']} and is on the way to your destination.",
                    "index.php?page=portal&action=detail&id={$orderId}",
                    ['order_id' => $orderId, 'order_code' => $order['order_code'], 'event_type' => 'delivery_started']
                );
            }

            return $deliveryId;
        } catch (PDOException $e) {
            $this->handleDbException($e, 'Failed to start delivery for this order.');
        }
    }

    /**
     * Confirm customer handoff using either the one-time delivery code OR documented manual fallback.
     * Never triggered by GPS proximity alone. Keeps existing delivery verification workflow intact.
     */
    public function confirmHandoff(
        int $orderId,
        string $method,
        string $enteredCode,
        string $fallbackNote,
        int $actorUserId,
        string $actorRole,
        ?int $actorRiderId
    ): void {
        $order = $this->findFull($orderId);
        if (!$order) {
            throw new RuntimeException('Order not found.');
        }
        if (in_array($order['status'], ['Delivered', 'Cancelled'], true)) {
            throw new RuntimeException('This order is already finalized.');
        }

        if ($method === 'otp_code') {
            $expected = trim((string) ($order['handoff_code'] ?? ''));
            if ($expected === '' || !hash_equals($expected, trim($enteredCode))) {
                throw new RuntimeException('The one-time delivery handoff code does not match. Ask the customer for the 6-digit code or use Manual Fallback with a documented reason.');
            }
            $proofSummary = 'Customer handoff confirmed via one-time code #' . $expected . ($fallbackNote !== '' ? ' — ' . trim($fallbackNote) : '');
        } elseif ($method === 'manual_fallback') {
            if (trim($fallbackNote) === '') {
                throw new RuntimeException('A documented handoff explanation (recipient name, ID, or reason code was unavailable) is required for manual fallback.');
            }
            $proofSummary = 'Manual handoff confirmation: ' . trim($fallbackNote);
        } else {
            throw new RuntimeException('Select a valid customer handoff confirmation method.');
        }

        // If a delivery is linked and currently Out for Delivery, submit proof into the existing 8-state verification queue
        if (!empty($order['delivery_id']) && $actorRole === 'Rider') {
            $deliveryModel = new Delivery();
            $linked = $deliveryModel->findDetailed((int) $order['delivery_id']);
            if ($linked && $linked['status_name'] === 'Out for Delivery') {
                $deliveryModel->transitionStatus(
                    (int) $order['delivery_id'],
                    'Delivered (Pending Verification)',
                    $actorUserId,
                    $actorRole,
                    $actorRiderId,
                    "Customer handoff confirmed for order {$order['order_code']}",
                    $proofSummary
                );
            }
        }

        try {
            $this->db->beginTransaction();

            $this->db->prepare(
                "UPDATE customer_orders
                 SET status = 'Delivered',
                     progress_percent = 100,
                     handoff_confirmed_at = NOW(),
                     handoff_method = :method,
                     handoff_note = :note,
                     updated_at = NOW()
                 WHERE order_id = :oid"
            )->execute([
                ':method' => $method,
                ':note' => $proofSummary,
                ':oid' => $orderId,
            ]);

            $this->logEvent($orderId, $actorUserId, 'handoff_confirmed', 'Delivered', $proofSummary);

            // Apply administrator-configured post-delivery address privacy policy (only if explicitly enabled)
            $policy = (new Setting())->getAddressRetentionPolicy();
            if ($policy === 'auto_anonymize_after_delivery') {
                (new CustomerAddress())->redactOrderAddress($orderId, 'anonymized', $actorUserId, 'Automatic post-delivery anonymization policy');
            } elseif ($policy === 'auto_delete_after_delivery') {
                (new CustomerAddress())->redactOrderAddress($orderId, 'deleted', $actorUserId, 'Automatic post-delivery deletion policy');
            }

            $this->db->commit();

            if (!$suppressNotification && !empty($order['customer_user_id'])) {
                (new OrderConversation())->notifyUser(
                    (int) $order['customer_user_id'],
                    $orderId,
                    'delivery_completed',
                    "Delivery Completed ({$order['order_code']})",
                    "Customer handoff has been confirmed for order {$order['order_code']}. Your final transaction receipt will be available shortly.",
                    "index.php?page=portal&action=detail&id={$orderId}",
                    ['order_id' => $orderId, 'order_code' => $order['order_code'], 'event_type' => 'delivery_completed']
                );
            }
        } catch (PDOException $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $this->handleDbException($e, 'Failed to confirm customer handoff.');
        }
    }

    /**
     * Update the delivery destination and instructions for an active order without overwriting
     * the customer's permanent saved profile address.
     */
    public function updateDestination(int $orderId, array $data, int $actorUserId): void
    {
        $order = $this->find($orderId);
        if (!$order) {
            throw new RuntimeException('Order not found.');
        }
        if (in_array($order['status'], ['Delivered', 'Cancelled'], true)) {
            throw new RuntimeException('Cannot edit delivery destination on a finalized order.');
        }

        $address = trim((string) ($data['delivery_address'] ?? ''));
        if ($address === '') {
            throw new RuntimeException('Delivery address is required.');
        }

        try {
            $this->db->beginTransaction();

            (new CustomerAddress())->upsertOrderAddress($orderId, [
                'saved_address_id' => isset($data['saved_address_id']) && (int) $data['saved_address_id'] > 0 ? (int) $data['saved_address_id'] : null,
                'is_temporary' => empty($data['saved_address_id']),
                'formatted_address' => $address,
                'street_address' => $data['street_address'] ?? null,
                'barangay' => $data['barangay'] ?? null,
                'city_municipality' => $data['city_municipality'] ?? null,
                'province' => $data['province'] ?? null,
                'landmarks_directions' => $data['landmarks_directions'] ?? null,
                'latitude' => $data['delivery_lat'] ?? null,
                'longitude' => $data['delivery_lng'] ?? null,
                'location_precision' => $data['location_precision'] ?? 'manual_text',
                'geocode_provider' => $data['geocode_provider'] ?? 'manual',
            ]);

            if (array_key_exists('additional_instructions', $data)) {
                $this->db->prepare('UPDATE customer_orders SET additional_instructions = :instr, updated_at = NOW() WHERE order_id = :oid')
                    ->execute([
                        ':instr' => trim((string) $data['additional_instructions']) ?: null,
                        ':oid' => $orderId,
                    ]);
            }

            // Keep linked active delivery synced if one exists
            if (!empty($order['delivery_id'])) {
                $this->db->prepare('UPDATE deliveries SET delivery_address = :addr WHERE delivery_id = :did')
                    ->execute([':addr' => $address, ':did' => (int) $order['delivery_id']]);
            }

            // Log event WITHOUT storing raw residential address in permanent event history
            $this->logEvent($orderId, $actorUserId, 'destination_updated', $order['status'], 'Delivery destination details or instructions updated.');

            $this->db->commit();
        } catch (PDOException $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $this->handleDbException($e, 'Failed to update delivery destination.');
        }
    }

    public function updateOrderStatus(int $orderId, string $newStatus, string $reason, int $actorUserId): void
    {
        if (!in_array($newStatus, self::STATUSES, true)) {
            throw new RuntimeException('Invalid order status.');
        }

        try {
            $this->db->beginTransaction();
            $progress = match ($newStatus) {
                'Draft' => 0,
                'Received' => 10,
                'Shopping in Progress' => 40,
                'Ready for Delivery' => 80,
                'Out for Delivery' => 90,
                'Delivered' => 100,
                default => null,
            };

            if ($progress !== null) {
                $this->db->prepare('UPDATE customer_orders SET status = :st, progress_percent = :p, updated_at = NOW() WHERE order_id = :oid')
                    ->execute([':st' => $newStatus, ':p' => $progress, ':oid' => $orderId]);
            } else {
                $this->db->prepare('UPDATE customer_orders SET status = :st, updated_at = NOW() WHERE order_id = :oid')
                    ->execute([':st' => $newStatus, ':oid' => $orderId]);
            }

            if (trim($reason) !== '') {
                $this->insertNoteInternal($orderId, $actorUserId, 'general', "Status changed to {$newStatus}: " . trim($reason));
            }

            $this->logEvent(
                $orderId,
                $actorUserId,
                'status_changed',
                $newStatus,
                "Order status set to {$newStatus}" . (trim($reason) !== '' ? ' — ' . trim($reason) : '')
            );
            $this->db->commit();
        } catch (PDOException $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $this->handleDbException($e, 'Failed to update order status.');
        }
    }

    public function assignRider(int $orderId, ?int $riderId, float $hubRemittance, int $adminUserId): void
    {
        try {
            $this->db->beginTransaction();
            $assignStatus = $riderId !== null ? 'accepted' : 'open_pool';
            $this->db->prepare(
                'UPDATE customer_orders
                 SET rider_id = :rid,
                     assignment_status = :ast,
                     hub_remittance_amount = :remit,
                     updated_at = NOW()
                 WHERE order_id = :oid'
            )->execute([
                ':rid' => $riderId,
                ':ast' => $assignStatus,
                ':remit' => number_format(max(0, $hubRemittance), 2, '.', ''),
                ':oid' => $orderId,
            ]);
            $order = $this->find($orderId);
            if ($riderId !== null) {
                $this->db->prepare(
                    "UPDATE order_assignments SET status = 'Superseded', responded_at = NOW()
                     WHERE order_id = :oid AND status = 'Pending'"
                )->execute([':oid' => $orderId]);
                $this->db->prepare(
                    "INSERT INTO order_assignments (order_id, rider_id, offer_type, status, response_note, responded_at)
                     VALUES (:oid, :rid, 'reassigned', 'Accepted', 'Assigned by Administrator', NOW())"
                )->execute([':oid' => $orderId, ':rid' => $riderId]);
            }
            $this->logEvent(
                $orderId,
                $adminUserId,
                'status_changed',
                $order['status'] ?? 'Received',
                'Administrator updated rider assignment / hub remittance (P' . number_format(max(0, $hubRemittance), 2) . ').'
            );
            $this->db->commit();

            if ($riderId !== null && $order) {
                (new OrderConversation())->openForOrder($orderId, (int) $order['customer_id'], $riderId, $adminUserId);
                $rInfo = (new Rider())->findWithUser($riderId);
                if ($rInfo) {
                    (new OrderConversation())->notifyUser(
                        (int) $rInfo['user_id'],
                        $orderId,
                        'order_assigned',
                        'Order assigned to you',
                        "Administrator assigned order {$order['order_code']} to your workspace.",
                        "index.php?page=workspace&order_id={$orderId}"
                    );
                }
            }
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            if ($e instanceof PDOException) {
                $this->handleDbException($e, 'Failed to update rider assignment.');
            }
            throw $e;
        }
    }

    public function recalculateProgress(int $orderId): void
    {
        $order = $this->find($orderId);
        if (!$order || in_array($order['status'], ['Delivered', 'Cancelled'], true)) {
            return;
        }

        $itemsStmt = $this->db->prepare("SELECT status FROM order_items WHERE order_id = :oid AND status <> 'Cancelled'");
        $itemsStmt->execute([':oid' => $orderId]);
        $itemStatuses = $itemsStmt->fetchAll(PDO::FETCH_COLUMN);

        $stopsStmt = $this->db->prepare('SELECT status FROM order_stops WHERE order_id = :oid');
        $stopsStmt->execute([':oid' => $orderId]);
        $stopStatuses = $stopsStmt->fetchAll(PDO::FETCH_COLUMN);

        $totalItems = count($itemStatuses);
        $hasUnavailable = false;
        $score = 0.0;
        $anyCollected = false;

        foreach ($itemStatuses as $st) {
            if ($st === 'Collected' || $st === 'Substituted') {
                $score += 1.0;
                $anyCollected = true;
            } elseif ($st === 'Partial') {
                $score += 0.5;
                $anyCollected = true;
            } elseif ($st === 'Unavailable') {
                $hasUnavailable = true;
            }
        }

        $status = $order['status'];
        if ($status === 'Out for Delivery') {
            $progress = 90;
        } elseif ($totalItems === 0) {
            $progress = ($status === 'Draft') ? 0 : (empty($stopStatuses) ? 10 : 20);
        } else {
            $ratio = $score / $totalItems;
            if ($ratio >= 1.0) {
                $progress = 80;
                $status = 'Ready for Delivery';
            } elseif ($hasUnavailable) {
                $progress = max(25, (int) round(15 + ($ratio * 60)));
                $status = 'Needs Attention';
            } elseif ($anyCollected || !empty($stopStatuses)) {
                $progress = max(20, (int) round(15 + ($ratio * 60)));
                if (in_array($status, ['Draft', 'Received'], true) && ($anyCollected || in_array('Arrived', $stopStatuses, true))) {
                    $status = 'Shopping in Progress';
                }
            } else {
                $progress = ($status === 'Draft') ? 0 : 10;
            }
        }

        $this->db->prepare('UPDATE customer_orders SET status = :st, progress_percent = :p, updated_at = NOW() WHERE order_id = :oid')
            ->execute([':st' => $status, ':p' => $progress, ':oid' => $orderId]);
    }

    private function syncStopStatusFromItems(int $stopId): void
    {
        $stmt = $this->db->prepare("SELECT status FROM order_items WHERE stop_id = :sid AND status <> 'Cancelled'");
        $stmt->execute([':sid' => $stopId]);
        $statuses = $stmt->fetchAll(PDO::FETCH_COLUMN);
        if (empty($statuses)) {
            return;
        }

        $allCollected = true;
        $anyCollected = false;
        $allUnavailable = true;
        foreach ($statuses as $s) {
            if (!in_array($s, ['Collected', 'Substituted'], true)) {
                $allCollected = false;
            }
            if (in_array($s, ['Collected', 'Partial', 'Substituted'], true)) {
                $anyCollected = true;
            }
            if ($s !== 'Unavailable') {
                $allUnavailable = false;
            }
        }

        $newStopStatus = null;
        if ($allCollected) {
            $newStopStatus = 'Collected';
        } elseif ($allUnavailable) {
            $newStopStatus = 'Unavailable';
        } elseif ($anyCollected) {
            $newStopStatus = 'Partially Collected';
        }

        if ($newStopStatus !== null) {
            $this->db->prepare('UPDATE order_stops SET status = :st, updated_at = NOW() WHERE stop_id = :sid')
                ->execute([':st' => $newStopStatus, ':sid' => $stopId]);
        }
    }

    private function insertNoteInternal(int $orderId, int $actorUserId, string $noteType, string $body): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO order_notes (order_id, author_user_id, note_type, body)
             VALUES (:oid, :uid, :type, :body)
             RETURNING note_id'
        );
        $stmt->execute([
            ':oid' => $orderId,
            ':uid' => $actorUserId,
            ':type' => $noteType,
            ':body' => $body,
        ]);
        return (int) $stmt->fetchColumn();
    }

    private function insertExpenseInternal(
        int $orderId,
        ?int $stopId,
        string $expenseType,
        string $description,
        float $amount,
        string $receiptRef,
        int $actorUserId
    ): int {
        $stmt = $this->db->prepare(
            'INSERT INTO order_expenses (order_id, stop_id, recorded_by, expense_type, description, amount, receipt_ref)
             VALUES (:oid, :sid, :uid, :type, :desc, :amt, :ref)
             RETURNING expense_id'
        );
        $stmt->execute([
            ':oid' => $orderId,
            ':sid' => $stopId,
            ':uid' => $actorUserId,
            ':type' => $expenseType,
            ':desc' => $description,
            ':amt' => number_format(max(0, $amount), 2, '.', ''),
            ':ref' => trim($receiptRef) ?: null,
        ]);
        return (int) $stmt->fetchColumn();
    }

    private function logEvent(int $orderId, int $actorUserId, string $eventType, string $orderStatus, string $summary): void
    {
        $stmt = $this->db->prepare(
            'INSERT INTO order_events (order_id, actor_user_id, event_type, order_status, summary)
             VALUES (:oid, :uid, :etype, :ostatus, :summary)'
        );
        $stmt->execute([
            ':oid' => $orderId,
            ':uid' => $actorUserId,
            ':etype' => $eventType,
            ':ostatus' => $orderStatus,
            ':summary' => $summary,
        ]);
    }

    public function getWorkspaceStats(?int $riderId = null): array
    {
        try {
            $where = $riderId !== null ? 'WHERE rider_id = :rid' : '';
            $params = $riderId !== null ? [':rid' => $riderId] : [];
            $sql = "SELECT
                        COUNT(*) AS total_orders,
                        COUNT(*) FILTER (WHERE status IN ('Received', 'Shopping in Progress', 'Ready for Delivery', 'Out for Delivery')) AS active_orders,
                        COUNT(*) FILTER (WHERE status = 'Needs Attention') AS attention_orders,
                        COUNT(*) FILTER (WHERE status = 'Delivered') AS delivered_orders
                    FROM customer_orders {$where}";
            $stmt = $this->db->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetch() ?: [];
        } catch (PDOException $e) {
            $this->handleDbException($e, 'Failed to load order summary stats.');
        }
    }

    public function getExpenseSummaryReport(?string $dateFrom, ?string $dateTo, ?int $restrictRiderId = null): array
    {
        try {
            $conditions = [];
            $params = [];
            if (!empty($dateFrom)) {
                $conditions[] = 'oe.created_at::date >= :df';
                $params[':df'] = $dateFrom;
            }
            if (!empty($dateTo)) {
                $conditions[] = 'oe.created_at::date <= :dt';
                $params[':dt'] = $dateTo;
            }
            if ($restrictRiderId !== null) {
                $conditions[] = 'co.rider_id = :rid';
                $params[':rid'] = $restrictRiderId;
            }
            $where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';

            $sql = "SELECT
                        COALESCE(SUM(oe.amount) FILTER (WHERE oe.expense_type = 'purchased_products'), 0) AS customer_purchases,
                        COALESCE(SUM(oe.amount) FILTER (WHERE oe.expense_type IN ('transportation', 'authorized_errand')), 0) AS rider_errand_expenses,
                        COALESCE(SUM(oe.amount) FILTER (WHERE oe.expense_type = 'cancellation_expense'), 0) AS cancellation_expenses,
                        COALESCE(SUM(oe.amount) FILTER (WHERE oe.policy_status = 'Pending Review'), 0) AS pending_review_amount,
                        COALESCE(SUM(oe.amount) FILTER (WHERE oe.policy_status = 'Approved Reimbursable'), 0) AS approved_reimbursable,
                        COALESCE(SUM(oe.amount) FILTER (WHERE oe.policy_status = 'Customer Billed'), 0) AS customer_billed,
                        COUNT(oe.expense_id) AS expense_count
                    FROM order_expenses oe
                    JOIN customer_orders co ON co.order_id = oe.order_id
                    {$where}";
            $stmt = $this->db->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetch() ?: [];
        } catch (PDOException $e) {
            $this->handleDbException($e, 'Failed to compute expense summary.');
        }
    }

    /**
     * Customer Portal Order Submission:
     * Saves order, separable delivery address, parsed/edited items, initial payment preference,
     * rider offer (specific available rider OR open pool), issues the Preliminary Order Summary,
     * and notifies eligible rider(s).
     */
    public function createCustomerSubmittedOrder(int $customerId, int $actorUserId, array $data, array $items): int
    {
        $originalNote = trim((string) ($data['original_note'] ?? ''));
        $deliveryAddress = trim((string) ($data['delivery_address'] ?? ''));
        if ($originalNote === '' || $deliveryAddress === '') {
            throw new RuntimeException('Please describe what you need and enter a delivery address.');
        }

        $selectionMode = ($data['rider_selection_mode'] ?? 'any_available') === 'preferred_rider'
            ? 'preferred_rider'
            : 'any_available';
        $preferredRiderId = ($selectionMode === 'preferred_rider' && !empty($data['preferred_rider_id']))
            ? (int) $data['preferred_rider_id']
            : null;
        if ($preferredRiderId === null) {
            $selectionMode = 'any_available';
        } else {
            // Verify preferred rider is currently active and explicitly Available
            $riderModel = new Rider();
            $riderModel->expireStaleAvailability();
            $rInfo = $riderModel->findWithUser($preferredRiderId);
            if (!$rInfo || !$rInfo['is_active'] || ($rInfo['availability_status'] ?? 'Unavailable') !== 'Available') {
                throw new RuntimeException('The selected rider is no longer marked Available. Please select another available rider or choose "Any Available Rider".');
            }
        }

        $paymentMethod = in_array($data['payment_method'] ?? '', ['cash_on_delivery', 'advance_payment'], true)
            ? $data['payment_method']
            : 'cash_on_delivery';
        $paymentRef = trim((string) ($data['payment_reference'] ?? ''));
        $paymentStatus = ($paymentMethod === 'advance_payment' && $paymentRef !== '')
            ? 'Pending Verification'
            : 'Unpaid';

        $settingModel = new Setting();
        $defaultFee = $settingModel->getDeliveryRate();
        $taxCfg = $settingModel->getTaxConfig();
        $offerTimeoutMin = $settingModel->getOrderOfferTimeoutMin();

        $estPurchaseSum = 0.0;
        $pricedItemCount = 0;
        $unpricedItemCount = 0;
        foreach ($items as $it) {
            $name = trim((string) ($it['item_name'] ?? ''));
            if ($name === '') {
                continue;
            }
            if (isset($it['estimated_unit_price']) && $it['estimated_unit_price'] !== '' && $it['estimated_unit_price'] !== null && is_numeric($it['estimated_unit_price'])) {
                $q = (!empty($it['quantity']) && is_numeric($it['quantity']) && (float) $it['quantity'] > 0)
                    ? (float) $it['quantity']
                    : 1.0;
                $estPurchaseSum += max(0.0, (float) $it['estimated_unit_price']) * $q;
                $pricedItemCount++;
            } else {
                $unpricedItemCount++;
            }
        }

        // STRICT UNKNOWN PRICE RULE: Never interpret blank price as P0.00 and never invent a price!
        $manualBudgetProvided = isset($data['estimated_purchase_total'])
            && trim((string) $data['estimated_purchase_total']) !== ''
            && is_numeric($data['estimated_purchase_total'])
            && (float) $data['estimated_purchase_total'] > 0;

        $estPurchase = null;
        $hasUnknownPrices = false;
        if ($pricedItemCount > 0) {
            $estPurchase = round($estPurchaseSum, 2);
            $hasUnknownPrices = ($unpricedItemCount > 0);
        } elseif ($manualBudgetProvided) {
            $estPurchase = round((float) $data['estimated_purchase_total'], 2);
            $hasUnknownPrices = ($unpricedItemCount > 0);
        } else {
            $estPurchase = null;
            $hasUnknownPrices = true;
        }

        $estAdditional = isset($data['estimated_additional_charges']) && is_numeric($data['estimated_additional_charges'])
            ? max(0.0, (float) $data['estimated_additional_charges'])
            : 0.0;
        $taxableBase = ($estPurchase ?? 0.0) + $defaultFee + $estAdditional;
        $estTax = ($taxCfg['enabled'] && !$hasUnknownPrices) ? round($taxableBase * ($taxCfg['rate_percent'] / 100), 2) : 0.0;

        $customerRow = (new Customer())->find($customerId);
        $receiptDisplayName = trim((string) ($data['receipt_display_name'] ?? ''))
            ?: trim((string) ($customerRow['receipt_display_name'] ?? ''))
            ?: trim((string) ($customerRow['full_name'] ?? 'Customer'));

        $orderCode = $this->generateOrderCode();
        $handoffCode = $this->generateHandoffCode();
        $assignmentStatus = $selectionMode === 'preferred_rider' ? 'pending_rider' : 'open_pool';

        try {
            $this->db->beginTransaction();

            $latVal = (isset($data['delivery_lat']) && $data['delivery_lat'] !== '' && is_numeric($data['delivery_lat'])) ? (float) $data['delivery_lat'] : null;
            $lngVal = (isset($data['delivery_lng']) && $data['delivery_lng'] !== '' && is_numeric($data['delivery_lng'])) ? (float) $data['delivery_lng'] : null;
            $precision = (string) ($data['location_precision'] ?? (($latVal !== null && $lngVal !== null) ? 'manual_pin' : 'manual_text'));
            if (!array_key_exists($precision, CustomerAddress::PRECISION_LABELS)) {
                $precision = ($latVal !== null && $lngVal !== null) ? 'manual_pin' : 'manual_text';
            }
            $areaSummary = CustomerAddress::buildAreaSummary(
                $data['city_municipality'] ?? null,
                $data['province'] ?? null,
                $data['barangay'] ?? null,
                $deliveryAddress
            );

            $maxSpending = (isset($data['max_spending_limit']) && $data['max_spending_limit'] !== '' && is_numeric($data['max_spending_limit']) && (float) $data['max_spending_limit'] >= 0)
                ? round((float) $data['max_spending_limit'], 2)
                : null;
            $subPref = in_array($data['substitution_preference'] ?? '', array_keys(self::SUBSTITUTION_PREFERENCES), true)
                ? (string) $data['substitution_preference']
                : 'ask_first';

            $stmt = $this->db->prepare(
                "INSERT INTO customer_orders
                 (order_code, customer_id, rider_id, preferred_rider_id, rider_selection_mode,
                  assignment_status, assignment_expires_at, order_origin, status, original_note,
                  additional_instructions, delivery_address, delivery_lat, delivery_lng,
                  delivery_precision, delivery_area_summary, address_privacy_status, handoff_code,
                  estimated_delivery_fee, estimated_purchase_total, has_unknown_prices, estimated_additional_charges,
                  estimated_tax_amount, max_spending_limit, substitution_preference,
                  payment_method, payment_status, receipt_display_name,
                  progress_percent, created_by)
                 VALUES
                 (:code, :cid, NULL, :prid, :rmode,
                  :astatus, NOW() + (:otime * INTERVAL '1 minute'), 'customer', 'Received', :note,
                  :instr, :addr, :lat, :lng,
                  :prec, :area, 'active', :hcode,
                  :fee, :epurch, :unkp, :eadd,
                  :etax, :maxspend, :subpref,
                  :pmethod, :pstatus, :rname,
                  10, :uid)
                 RETURNING order_id"
            );
            $stmt->execute([
                ':code' => $orderCode,
                ':cid' => $customerId,
                ':prid' => $preferredRiderId,
                ':rmode' => $selectionMode,
                ':astatus' => $assignmentStatus,
                ':otime' => $offerTimeoutMin,
                ':note' => $originalNote,
                ':instr' => trim((string) ($data['additional_instructions'] ?? '')) ?: null,
                ':addr' => $deliveryAddress,
                ':lat' => $latVal,
                ':lng' => $lngVal,
                ':prec' => $precision,
                ':area' => $areaSummary,
                ':hcode' => $handoffCode,
                ':fee' => number_format($defaultFee, 2, '.', ''),
                ':epurch' => $estPurchase !== null ? number_format($estPurchase, 2, '.', '') : null,
                ':unkp' => $hasUnknownPrices ? 'true' : 'false',
                ':eadd' => number_format($estAdditional, 2, '.', ''),
                ':etax' => number_format($estTax, 2, '.', ''),
                ':maxspend' => $maxSpending !== null ? number_format($maxSpending, 2, '.', '') : null,
                ':subpref' => $subPref,
                ':pmethod' => $paymentMethod,
                ':pstatus' => $paymentStatus,
                ':rname' => mb_substr($receiptDisplayName, 0, 120),
                ':uid' => $actorUserId,
            ]);
            $orderId = (int) $stmt->fetchColumn();

            $savedAddressId = isset($data['saved_address_id']) && (int) $data['saved_address_id'] > 0
                ? (int) $data['saved_address_id']
                : null;
            $addrModel = new CustomerAddress();
            if (!empty($data['save_to_customer_profile']) && $savedAddressId === null) {
                $addrModel->setCustomerId($customerId);
                $addrModel->setLabel(trim((string) ($data['address_label'] ?? 'My Address')) ?: 'My Address');
                $addrModel->setFormattedAddress($deliveryAddress);
                $addrModel->setStreetAddress($data['street_address'] ?? null);
                $addrModel->setBarangay($data['barangay'] ?? null);
                $addrModel->setCityMunicipality($data['city_municipality'] ?? null);
                $addrModel->setProvince($data['province'] ?? null);
                $addrModel->setLandmarksDirections($data['landmarks_directions'] ?? null);
                $addrModel->setLatitude($latVal);
                $addrModel->setLongitude($lngVal);
                $addrModel->setLocationPrecision($precision);
                $addrModel->setIsDefault(false);
                $savedAddressId = $addrModel->saveProfileAddress($actorUserId);
            }

            $addrModel->upsertOrderAddress($orderId, [
                'saved_address_id' => $savedAddressId,
                'is_temporary' => $savedAddressId === null,
                'formatted_address' => $deliveryAddress,
                'street_address' => $data['street_address'] ?? null,
                'barangay' => $data['barangay'] ?? null,
                'city_municipality' => $data['city_municipality'] ?? null,
                'province' => $data['province'] ?? null,
                'landmarks_directions' => $data['landmarks_directions'] ?? null,
                'latitude' => $latVal,
                'longitude' => $lngVal,
                'location_precision' => $precision,
                'geocode_provider' => $data['geocode_provider'] ?? ($savedAddressId ? 'saved_profile' : 'manual'),
            ]);

            foreach ($items as $item) {
                $name = trim((string) ($item['item_name'] ?? ''));
                if ($name === '') {
                    continue;
                }
                $qty = (isset($item['quantity']) && $item['quantity'] !== '' && is_numeric($item['quantity']) && (float) $item['quantity'] > 0)
                    ? (float) $item['quantity']
                    : null;
                $estUnit = (isset($item['estimated_unit_price']) && $item['estimated_unit_price'] !== '' && is_numeric($item['estimated_unit_price']))
                    ? max(0.0, (float) $item['estimated_unit_price'])
                    : null;

                $this->db->prepare(
                    'INSERT INTO order_items
                     (order_id, item_name, quantity, unit, specifications, preferred_brand, preferred_store,
                      suggested_category, estimated_unit_price, item_source, is_custom_task)
                     VALUES (:oid, :name, :qty, :unit, :specs, :brand, :pstore, :cat, :eprice, :src, FALSE)'
                )->execute([
                    ':oid' => $orderId,
                    ':name' => $name,
                    ':qty' => $qty,
                    ':unit' => trim((string) ($item['unit'] ?? '')) ?: null,
                    ':specs' => trim((string) ($item['specifications'] ?? '')) ?: null,
                    ':brand' => trim((string) ($item['preferred_brand'] ?? '')) ?: null,
                    ':pstore' => trim((string) ($item['preferred_store'] ?? '')) ?: null,
                    ':cat' => trim((string) ($item['suggested_category'] ?? '')) ?: OrderNoteParser::inferCategory($name),
                    ':eprice' => $estUnit !== null ? number_format($estUnit, 2, '.', '') : null,
                    ':src' => in_array($item['item_source'] ?? '', ['parsed_note', 'manual_entry', 'merchant_catalog'], true) ? $item['item_source'] : 'parsed_note',
                ]);
            }

            // Record initial rider offer
            $this->db->prepare(
                "INSERT INTO order_assignments (order_id, rider_id, offer_type, status, expires_at)
                 VALUES (:oid, :rid, :otype, 'Pending', NOW() + (:otime * INTERVAL '1 minute'))"
            )->execute([
                ':oid' => $orderId,
                ':rid' => $preferredRiderId,
                ':otype' => $preferredRiderId !== null ? 'preferred' : 'open_pool',
                ':otime' => $offerTimeoutMin,
            ]);

            $this->logEvent(
                $orderId,
                $actorUserId,
                'order_created',
                'Received',
                "Customer submitted order {$orderCode} (" . ($preferredRiderId !== null ? 'Preferred Rider requested' : 'Any Available Rider') . ').'
            );

            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            if ($e instanceof PDOException) {
                $this->handleDbException($e, 'Failed to submit customer order.');
            }
            throw $e;
        }

        // Record advance payment reference if provided
        $receiptModel = new OrderReceipt();
        if ($paymentMethod === 'advance_payment' && $paymentRef !== '') {
            $estTotal = round(($estPurchase ?? 0.0) + $defaultFee + $estAdditional + $estTax, 2);
            $receiptModel->recordPayment($orderId, [
                'payment_method' => 'advance_payment',
                'payment_status' => 'Pending Verification',
                'amount_due' => $estTotal,
                'amount_paid' => isset($data['advance_amount_paid']) && is_numeric($data['advance_amount_paid']) ? (float) $data['advance_amount_paid'] : $estTotal,
                'payment_reference' => $paymentRef,
                'notes' => 'Customer submitted advance payment reference at checkout.',
            ], $actorUserId);
        }

        // Issue Preliminary Order Summary (NOT a final receipt; does NOT close any conversation)
        $receiptModel->issuePreliminary($orderId, $actorUserId);

        // Notify preferred rider or all available riders
        $convModel = new OrderConversation();
        $riderModel = new Rider();
        if ($preferredRiderId !== null) {
            $rInfo = $riderModel->findWithUser($preferredRiderId);
            if ($rInfo) {
                $convModel->notifyUser(
                    (int) $rInfo['user_id'],
                    $orderId,
                    'incoming_request',
                    "New Order Request: {$orderCode}",
                    "A customer requested you for order {$orderCode} ({$areaSummary}). Review and accept or decline.",
                    'index.php?page=workspace'
                );
            }
        } else {
            foreach ($riderModel->getAvailableRiderUserIds() as $rUid) {
                $convModel->notifyUser(
                    $rUid,
                    $orderId,
                    'incoming_request',
                    "Open Order Request: {$orderCode}",
                    "New customer order {$orderCode} ({$areaSummary}) is available to accept.",
                    'index.php?page=workspace'
                );
            }
        }

        return $orderId;
    }

    /**
     * Hide or restore a completed/cancelled past order from the customer's My Orders list.
     * Receipts and audit records remain permanently preserved.
     */
    public function setCustomerPastOrderHidden(int $orderId, int $customerId, bool $hide): bool
    {
        try {
            $sql = $hide
                ? "UPDATE customer_orders SET customer_hidden_at = COALESCE(customer_hidden_at, NOW())
                   WHERE order_id = :oid AND customer_id = :cid AND status IN ('Delivered', 'Cancelled')"
                : "UPDATE customer_orders SET customer_hidden_at = NULL
                   WHERE order_id = :oid AND customer_id = :cid";
            $stmt = $this->db->prepare($sql);
            $stmt->execute([':oid' => $orderId, ':cid' => $customerId]);
            return $stmt->rowCount() > 0;
        } catch (PDOException) {
            return false;
        }
    }

    /**
     * Hide all currently visible completed/cancelled past orders for a customer in one click.
     */
    public function hideAllPastOrdersForCustomer(int $customerId): int
    {
        try {
            $stmt = $this->db->prepare(
                "UPDATE customer_orders
                 SET customer_hidden_at = NOW()
                 WHERE customer_id = :cid
                   AND status IN ('Delivered', 'Cancelled')
                   AND customer_hidden_at IS NULL"
            );
            $stmt->execute([':cid' => $customerId]);
            return $stmt->rowCount();
        } catch (PDOException) {
            return 0;
        }
    }

    /**
     * List orders belonging to a specific customer account with unread chat counts and receipt counts.
     */
    public function getForCustomer(int $customerId, bool $activeOnly = false): array
    {
        $this->expireStaleOffers();
        try {
            $activeSql = $activeOnly ? "AND co.status NOT IN ('Delivered', 'Cancelled')" : '';
            $sql = "SELECT co.*,
                           r.rider_code,
                           ru.full_name AS rider_name,
                           pr.rider_code AS preferred_rider_code,
                           pru.full_name AS preferred_rider_name,
                           oc.conversation_id,
                           oc.status AS conversation_status,
                           (SELECT COUNT(*) FROM order_items oi WHERE oi.order_id = co.order_id AND oi.status <> 'Cancelled') AS item_count,
                           (SELECT COUNT(*) FROM order_receipts orec WHERE orec.order_id = co.order_id) AS receipt_count,
                           (SELECT orec.receipt_id FROM order_receipts orec WHERE orec.order_id = co.order_id ORDER BY CASE orec.receipt_type WHEN 'final' THEN 1 WHEN 'cancellation' THEN 2 ELSE 3 END, orec.version_no DESC LIMIT 1) AS latest_receipt_id,
                           (SELECT orec.receipt_type FROM order_receipts orec WHERE orec.order_id = co.order_id ORDER BY CASE orec.receipt_type WHEN 'final' THEN 1 WHEN 'cancellation' THEN 2 ELSE 3 END, orec.version_no DESC LIMIT 1) AS latest_receipt_type,
                           (SELECT COUNT(*) FROM order_messages om
                            WHERE om.conversation_id = oc.conversation_id
                              AND om.sender_role <> 'Customer'
                              AND om.read_at IS NULL) AS unread_messages
                    FROM customer_orders co
                    LEFT JOIN riders r ON r.rider_id = co.rider_id
                    LEFT JOIN users ru ON ru.user_id = r.user_id
                    LEFT JOIN riders pr ON pr.rider_id = co.preferred_rider_id
                    LEFT JOIN users pru ON pru.user_id = pr.user_id
                    LEFT JOIN order_conversations oc ON oc.order_id = co.order_id
                    WHERE co.customer_id = :cid {$activeSql}
                    ORDER BY co.updated_at DESC, co.order_id DESC";
            $stmt = $this->db->prepare($sql);
            $stmt->execute([':cid' => $customerId]);
            return $stmt->fetchAll();
        } catch (PDOException $e) {
            $this->handleDbException($e, 'Failed to load your orders.');
        }
    }

    /**
     * Automatically move timed-out preferred-rider offers into the open pool so customers are not left stranded.
     */
    public function expireStaleOffers(): int
    {
        try {
            $stmt = $this->db->query(
                "SELECT co.order_id, co.order_code, c.user_id AS customer_user_id
                 FROM customer_orders co
                 JOIN customers c ON c.customer_id = co.customer_id
                 WHERE co.rider_id IS NULL
                   AND co.assignment_status = 'pending_rider'
                   AND co.assignment_expires_at IS NOT NULL
                   AND co.assignment_expires_at < NOW()
                   AND co.status NOT IN ('Delivered', 'Cancelled')"
            );
            $expired = $stmt->fetchAll();
            if (empty($expired)) {
                return 0;
            }

            $convModel = new OrderConversation();
            $riderModel = new Rider();
            $availUserIds = $riderModel->getAvailableRiderUserIds();

            foreach ($expired as $row) {
                $oid = (int) $row['order_id'];
                $this->db->prepare(
                    "UPDATE order_assignments SET status = 'Expired', responded_at = NOW()
                     WHERE order_id = :oid AND status = 'Pending'"
                )->execute([':oid' => $oid]);

                $this->db->prepare(
                    "UPDATE customer_orders
                     SET assignment_status = 'open_pool',
                         rider_selection_mode = 'any_available',
                         assignment_expires_at = NULL,
                         updated_at = NOW()
                     WHERE order_id = :oid AND rider_id IS NULL"
                )->execute([':oid' => $oid]);

                if (!empty($row['customer_user_id'])) {
                    $convModel->notifyUser(
                        (int) $row['customer_user_id'],
                        $oid,
                        'offer_reassigned',
                        "Order {$row['order_code']} opened to all riders",
                        'Your preferred rider did not respond in time, so your request was opened to all available riders.',
                        "index.php?page=portal&action=detail&id={$oid}"
                    );
                }
                foreach ($availUserIds as $rUid) {
                    $convModel->notifyUser(
                        $rUid,
                        $oid,
                        'incoming_request',
                        "Open Order Request: {$row['order_code']}",
                        "Order {$row['order_code']} is now available in the open pool.",
                        'index.php?page=workspace'
                    );
                }
            }
            return count($expired);
        } catch (Throwable) {
            return 0;
        }
    }

    /**
     * Load pending incoming customer order requests visible to this rider (preferred or open pool).
     */
    public function getIncomingForRider(int $riderId): array
    {
        $this->expireStaleOffers();
        try {
            $sql = "SELECT co.*,
                           c.full_name AS customer_name,
                           c.customer_code,
                           (SELECT COUNT(*) FROM order_items oi WHERE oi.order_id = co.order_id AND oi.status <> 'Cancelled') AS item_count,
                           (SELECT STRING_AGG(oi.item_name, ', ' ORDER BY oi.item_id)
                            FROM order_items oi WHERE oi.order_id = co.order_id AND oi.status <> 'Cancelled') AS items_preview
                    FROM customer_orders co
                    JOIN customers c ON c.customer_id = co.customer_id
                    WHERE co.rider_id IS NULL
                      AND co.status NOT IN ('Delivered', 'Cancelled')
                      AND (
                          (co.assignment_status = 'pending_rider' AND co.preferred_rider_id = :rid1)
                          OR co.assignment_status = 'open_pool'
                      )
                      AND NOT EXISTS (
                          SELECT 1 FROM order_assignments oa
                          WHERE oa.order_id = co.order_id
                            AND oa.rider_id = :rid2
                            AND oa.status = 'Declined'
                      )
                    ORDER BY CASE WHEN co.preferred_rider_id = :rid3 THEN 0 ELSE 1 END, co.created_at DESC";
            $stmt = $this->db->prepare($sql);
            $stmt->execute([':rid1' => $riderId, ':rid2' => $riderId, ':rid3' => $riderId]);
            return $stmt->fetchAll();
        } catch (PDOException $e) {
            $this->handleDbException($e, 'Failed to load incoming order requests.');
        }
    }

    /**
     * Rider accepts a customer order request:
     * - Atomically assigns the order to the rider (populating the rider's workspace with zero re-entry)
     * - Opens the real-time order-specific customer–rider conversation
     * - Notifies the customer immediately
     */
    public function acceptOrderRequest(int $orderId, int $riderId, int $riderUserId): void
    {
        try {
            $this->db->beginTransaction();

            $stmt = $this->db->prepare(
                'SELECT co.*, c.user_id AS customer_user_id
                 FROM customer_orders co
                 JOIN customers c ON c.customer_id = co.customer_id
                 WHERE co.order_id = :oid
                 FOR UPDATE'
            );
            $stmt->execute([':oid' => $orderId]);
            $order = $stmt->fetch();

            if (!$order) {
                throw new RuntimeException('Order request was not found.');
            }
            if (in_array($order['status'], ['Delivered', 'Cancelled'], true)) {
                throw new RuntimeException('This order is already finalized or cancelled.');
            }
            if ($order['rider_id'] !== null && (int) $order['rider_id'] !== $riderId) {
                throw new RuntimeException('Another rider has already accepted this order.');
            }
            if ($order['assignment_status'] === 'pending_rider' && $order['preferred_rider_id'] !== null && (int) $order['preferred_rider_id'] !== $riderId) {
                throw new RuntimeException('This request is currently offered to a specific rider.');
            }

            $this->db->prepare(
                "UPDATE customer_orders
                 SET rider_id = :rid,
                     assignment_status = 'accepted',
                     assignment_expires_at = NULL,
                     status = CASE WHEN status = 'Draft' THEN 'Received' ELSE status END,
                     updated_at = NOW()
                 WHERE order_id = :oid"
            )->execute([':rid' => $riderId, ':oid' => $orderId]);

            $this->db->prepare(
                "UPDATE order_assignments
                 SET status = 'Superseded', responded_at = NOW()
                 WHERE order_id = :oid AND status = 'Pending' AND (rider_id IS NULL OR rider_id <> :rid)"
            )->execute([':oid' => $orderId, ':rid' => $riderId]);

            $updOwn = $this->db->prepare(
                "UPDATE order_assignments
                 SET status = 'Accepted', responded_at = NOW()
                 WHERE order_id = :oid AND rider_id = :rid AND status = 'Pending'"
            );
            $updOwn->execute([':oid' => $orderId, ':rid' => $riderId]);
            if ($updOwn->rowCount() === 0) {
                $this->db->prepare(
                    "INSERT INTO order_assignments (order_id, rider_id, offer_type, status, responded_at)
                     VALUES (:oid, :rid, :otype, 'Accepted', NOW())"
                )->execute([
                    ':oid' => $orderId,
                    ':rid' => $riderId,
                    ':otype' => ((int) ($order['preferred_rider_id'] ?? 0) === $riderId) ? 'preferred' : 'open_pool',
                ]);
            }

            $riderInfo = (new Rider())->findWithUser($riderId);
            $riderName = $riderInfo['full_name'] ?? 'Rider';
            $riderCode = $riderInfo['rider_code'] ?? '';
            $acceptedAt = date('c');

            $this->logEvent(
                $orderId,
                $riderUserId,
                'order_accepted',
                $order['status'] === 'Draft' ? 'Received' : $order['status'],
                "Rider {$riderName}" . ($riderCode !== '' ? " ({$riderCode})" : '') . " accepted order {$order['order_code']}."
            );

            $this->db->commit();

            // Open real-time order conversation automatically upon persisted acceptance
            $convModel = new OrderConversation();
            $convModel->openForOrder($orderId, (int) $order['customer_id'], $riderId, $riderUserId);

            if (!empty($order['customer_user_id'])) {
                $convModel->notifyUser(
                    (int) $order['customer_user_id'],
                    $orderId,
                    'order_accepted',
                    "Order Accepted · {$order['order_code']}",
                    "Your order has been accepted by {$riderName}. Your rider is now assigned and your order conversation is available.",
                    "index.php?page=portal&action=detail&id={$orderId}",
                    [
                        'event_type' => 'order_accepted',
                        'order_id' => $orderId,
                        'order_code' => $order['order_code'],
                        'rider_name' => $riderName,
                        'rider_code' => $riderCode,
                        'accepted_at' => $acceptedAt,
                    ],
                    true // Strictly prevent duplicate acceptance notifications for this order
                );
            }

            MessageController::pushToOptionalWsRelay($orderId, 'conversation_activated', [
                'order_id' => $orderId,
                'order_code' => $order['order_code'],
                'rider_id' => $riderId,
                'rider_name' => $riderName,
                'rider_code' => $riderCode,
                'accepted_at' => $acceptedAt,
                'status' => 'Active',
            ]);
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            if ($e instanceof PDOException) {
                $this->handleDbException($e, 'Failed to accept order request.');
            }
            throw $e;
        }
    }

    /**
     * Rider declines an incoming order request.
     * Automatically opens preferred-rider requests to the open pool so the customer is not stranded.
     */
    public function declineOrderRequest(int $orderId, int $riderId, int $riderUserId, string $reason = ''): void
    {
        try {
            $this->db->beginTransaction();

            $stmt = $this->db->prepare(
                'SELECT co.*, c.user_id AS customer_user_id
                 FROM customer_orders co
                 JOIN customers c ON c.customer_id = co.customer_id
                 WHERE co.order_id = :oid
                 FOR UPDATE'
            );
            $stmt->execute([':oid' => $orderId]);
            $order = $stmt->fetch();
            if (!$order || $order['rider_id'] !== null) {
                throw new RuntimeException('Order request is no longer pending.');
            }

            $cleanReason = trim($reason) ?: 'Rider unavailable for this request';
            $updOwn = $this->db->prepare(
                "UPDATE order_assignments
                 SET status = 'Declined', response_note = :note, responded_at = NOW()
                 WHERE order_id = :oid AND rider_id = :rid AND status = 'Pending'"
            );
            $updOwn->execute([':note' => $cleanReason, ':oid' => $orderId, ':rid' => $riderId]);
            if ($updOwn->rowCount() === 0) {
                $this->db->prepare(
                    "INSERT INTO order_assignments (order_id, rider_id, offer_type, status, response_note, responded_at)
                     VALUES (:oid, :rid, 'open_pool', 'Declined', :note, NOW())"
                )->execute([':oid' => $orderId, ':rid' => $riderId, ':note' => $cleanReason]);
            }

            $wasPreferred = ($order['assignment_status'] === 'pending_rider' && (int) ($order['preferred_rider_id'] ?? 0) === $riderId);
            if ($wasPreferred) {
                $this->db->prepare(
                    "UPDATE customer_orders
                     SET assignment_status = 'open_pool',
                         rider_selection_mode = 'any_available',
                         assignment_expires_at = NULL,
                         updated_at = NOW()
                     WHERE order_id = :oid"
                )->execute([':oid' => $orderId]);
            }

            $this->logEvent(
                $orderId,
                $riderUserId,
                'order_declined',
                $order['status'],
                "Rider declined order {$order['order_code']}" . ($wasPreferred ? ' — moved to open rider pool.' : '.')
            );

            $this->db->commit();

            if ($wasPreferred) {
                $convModel = new OrderConversation();
                if (!empty($order['customer_user_id'])) {
                    $convModel->notifyUser(
                        (int) $order['customer_user_id'],
                        $orderId,
                        'order_declined',
                        "Reassigning order {$order['order_code']}",
                        'Your preferred rider could not take this order right now, so it has been opened to other available riders.',
                        "index.php?page=portal&action=detail&id={$orderId}"
                    );
                }
                foreach ((new Rider())->getAvailableRiderUserIds($riderId) as $otherUid) {
                    $convModel->notifyUser(
                        $otherUid,
                        $orderId,
                        'incoming_request',
                        "Open Order Request: {$order['order_code']}",
                        "Order {$order['order_code']} is now available in the open pool.",
                        'index.php?page=workspace'
                    );
                }
            }
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            if ($e instanceof PDOException) {
                $this->handleDbException($e, 'Failed to decline order request.');
            }
            throw $e;
        }
    }

    /**
     * Explicitly record rider arrival at the customer's delivery destination
     * (strictly separate from store arrivals and delivery completion/handoff).
     */
    public function recordCustomerArrival(int $orderId, int $actorUserId): void
    {
        $order = $this->findFull($orderId);
        if (!$order) {
            throw new RuntimeException('Order not found.');
        }
        if (in_array($order['status'], ['Delivered', 'Cancelled'], true)) {
            throw new RuntimeException('Order is already finalized.');
        }

        try {
            $this->db->beginTransaction();
            $this->db->prepare(
                'UPDATE customer_orders
                 SET customer_arrived_at = COALESCE(customer_arrived_at, NOW()),
                     updated_at = NOW()
                 WHERE order_id = :oid'
            )->execute([':oid' => $orderId]);

            $this->logEvent(
                $orderId,
                $actorUserId,
                'customer_arrived',
                $order['status'],
                'Rider recorded arrival at customer delivery location (awaiting customer handoff).'
            );
            $this->db->commit();

            if (!$suppressNotification && !empty($order['customer_user_id'])) {
                (new OrderConversation())->notifyUser(
                    (int) $order['customer_user_id'],
                    $orderId,
                    'customer_arrived',
                    "Rider arrived for {$order['order_code']}",
                    'Your rider has arrived at your delivery address. Please prepare your 6-digit handoff code.',
                    "index.php?page=portal&action=detail&id={$orderId}"
                );
            }
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            if ($e instanceof PDOException) {
                $this->handleDbException($e, 'Failed to record arrival at customer location.');
            }
            throw $e;
        }
    }

    /**
     * SINGLE ONE-WAY RIDER DELIVERY COMPLETION:
     * 1. Records delivery completion timestamp & links/advances the existing 8-state delivery record cleanly.
     * 2. Marks remaining pending items as Collected (preserving recorded actual prices).
     * 3. Automatically generates the immutable Final Transaction Receipt.
     * 4. Immediately notifies the customer that delivery is complete and Final Receipt is ready to confirm.
     *
     * Optional delivery verification code may be verified if supplied, but is NOT mandatory.
     * Conversation stays OPEN until the customer clicks "CONFIRM RECEIVED & RECEIPT".
     *
     * @return array{receipt_id: int, receipt_number: string}
     */
    public function markDeliveredAndIssueReceipt(
        int $orderId,
        int $actorUserId,
        string $actorRole,
        ?int $actorRiderId,
        array $options = []
    ): array {
        $order = $this->findFull($orderId);
        if (!$order) {
            throw new RuntimeException('Order not found.');
        }
        if ($order['status'] === 'Cancelled') {
            throw new RuntimeException('Cancelled orders cannot be marked delivered.');
        }
        if ($order['status'] === 'Delivered') {
            $existingFinal = (new OrderReceipt())->getLatestByType($orderId, 'final');
            if ($existingFinal) {
                return [
                    'receipt_id' => (int) $existingFinal['receipt_id'],
                    'receipt_number' => (string) $existingFinal['receipt_number'],
                ];
            }
        }
        if ($actorRole === 'Rider' && (int) ($order['rider_id'] ?? 0) !== (int) $actorRiderId) {
            throw new RuntimeException('Only the assigned rider can mark this order delivered.');
        }

        $optionalCode = trim((string) ($options['handoff_code'] ?? ''));
        $note = trim((string) ($options['handoff_note'] ?? ''));
        $method = 'manual_fallback';
        if ($optionalCode !== '') {
            $expected = trim((string) ($order['handoff_code'] ?? ''));
            if ($expected !== '' && !hash_equals($expected, $optionalCode)) {
                throw new RuntimeException('The optional 6-digit verification code entered does not match. Leave it blank or enter the customer\'s exact code.');
            }
            $method = 'otp_code';
            $proofSummary = 'Delivered and verified with optional code #' . $optionalCode . ($note !== '' ? ' — ' . $note : '');
        } else {
            $proofSummary = 'Marked delivered by ' . $actorRole . ($note !== '' ? ' — ' . $note : ' (awaiting customer receipt confirmation)');
        }

        // Ensure a linked delivery exists in the preserved 8-state lifecycle and move it to Delivered (Pending Verification)
        $deliveryId = !empty($order['delivery_id']) ? (int) $order['delivery_id'] : null;
        if ($deliveryId === null && !empty($order['rider_id'])) {
            $deliveryId = $this->startDeliveryAndLink($orderId, $actorUserId, $actorRole, $actorRiderId, true);
        }
        if ($deliveryId !== null && $actorRole === 'Rider') {
            $deliveryModel = new Delivery();
            $linked = $deliveryModel->findDetailed($deliveryId);
            if ($linked && $linked['status_name'] === 'Assigned') {
                $deliveryModel->transitionStatus($deliveryId, 'Out for Delivery', $actorUserId, $actorRole, $actorRiderId, "Order {$order['order_code']} dispatched for delivery.");
                $linked = $deliveryModel->findDetailed($deliveryId);
            }
            if ($linked && $linked['status_name'] === 'Out for Delivery') {
                $deliveryModel->transitionStatus(
                    $deliveryId,
                    'Delivered (Pending Verification)',
                    $actorUserId,
                    $actorRole,
                    $actorRiderId,
                    "Rider marked order {$order['order_code']} delivered.",
                    $proofSummary
                );
            }
        }

        try {
            $this->db->beginTransaction();

            $this->db->prepare(
                "UPDATE order_items
                 SET status = 'Collected',
                     collected_quantity = COALESCE(collected_quantity, quantity, 1),
                     collected_at = COALESCE(collected_at, NOW()),
                     updated_at = NOW()
                 WHERE order_id = :oid AND status = 'Pending'"
            )->execute([':oid' => $orderId]);

            $this->db->prepare(
                "UPDATE customer_orders
                 SET status = 'Delivered',
                     progress_percent = 100,
                     customer_arrived_at = COALESCE(customer_arrived_at, NOW()),
                     handoff_confirmed_at = COALESCE(handoff_confirmed_at, NOW()),
                     handoff_method = :method,
                     handoff_note = :note,
                     updated_at = NOW()
                 WHERE order_id = :oid"
            )->execute([
                ':method' => $method,
                ':note' => $proofSummary,
                ':oid' => $orderId,
            ]);

            $this->logEvent($orderId, $actorUserId, 'handoff_confirmed', 'Delivered', $proofSummary);

            $policy = (new Setting())->getAddressRetentionPolicy();
            if ($policy === 'auto_anonymize_after_delivery') {
                (new CustomerAddress())->redactOrderAddress($orderId, 'anonymized', $actorUserId, 'Automatic post-delivery anonymization policy');
            } elseif ($policy === 'auto_delete_after_delivery') {
                (new CustomerAddress())->redactOrderAddress($orderId, 'deleted', $actorUserId, 'Automatic post-delivery deletion policy');
            }

            $this->db->commit();
        } catch (PDOException $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $this->handleDbException($e, 'Failed to mark order delivered.');
        }

        // Automatically generate the immutable Final Transaction Receipt in the same step
        $receiptModel = new OrderReceipt();
        $payMethod = trim((string) ($options['payment_method'] ?? ($order['payment_method'] ?? 'cash_on_delivery')));
        $discountAmt = isset($options['discount_amount']) && is_numeric($options['discount_amount'])
            ? max(0.0, (float) $options['discount_amount'])
            : 0.0;

        $receiptId = $receiptModel->issueFinal(
            $orderId,
            $actorUserId,
            [
                'payment_method' => $payMethod,
                'cash_received' => $options['cash_received'] ?? '',
                'amount_paid' => $options['amount_paid'] ?? '',
                'payment_reference' => $options['payment_reference'] ?? '',
                'payment_status' => $options['payment_status'] ?? ($payMethod === 'cash_on_delivery' ? 'Paid' : ''),
                'payment_notes' => $note !== '' ? $note : 'Final receipt generated automatically on delivery completion.',
            ],
            $discountAmt,
            '',
            true
        );
        $issued = $receiptModel->findDetailed($receiptId);
        $receiptNo = (string) ($issued['receipt_number'] ?? ('FIN-' . $receiptId));
        $receiptTotal = isset($issued['grand_total']) ? ' (Total: P' . number_format((float) $issued['grand_total'], 2) . ')' : '';

        if (!empty($order['customer_user_id'])) {
            (new OrderConversation())->notifyUser(
                (int) $order['customer_user_id'],
                $orderId,
                'delivery_completed',
                "Order Delivered — Confirm Receipt ({$order['order_code']})",
                "Your order {$order['order_code']} has been delivered. Final Receipt {$receiptNo}{$receiptTotal} is ready — click CONFIRM RECEIVED & RECEIPT to finalize.",
                "index.php?page=portal&action=detail&id={$orderId}",
                [
                    'order_id' => $orderId,
                    'order_code' => $order['order_code'],
                    'receipt_id' => $receiptId,
                    'receipt_number' => $receiptNo,
                    'grand_total' => (float) ($issued['grand_total'] ?? 0),
                    'event_type' => 'delivery_completed',
                ]
            );
        }

        return [
            'receipt_id' => $receiptId,
            'receipt_number' => $receiptNo,
        ];
    }

    /**
     * Cancel an order cleanly and issue an immutable Cancellation Summary (NEVER a normal final receipt).
     * Cancellation reason is OPTIONAL (supports preset reasons, custom text, or empty).
     *
     * @return array The generated Cancellation Summary receipt record
     */
    public function cancelOrder(
        int $orderId,
        string $reason,
        int $actorUserId,
        string $actorRole,
        float $cancellationCharges = 0.0,
        float $refundAmount = 0.0
    ): array {
        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            $cleanReason = 'No reason provided';
        }

        $order = $this->findFull($orderId);
        if (!$order) {
            throw new RuntimeException('Order not found.');
        }
        if ($order['status'] === 'Delivered') {
            throw new RuntimeException('Delivered orders cannot be cancelled.');
        }

        try {
            $this->db->beginTransaction();

            $this->db->prepare(
                "UPDATE customer_orders
                 SET status = 'Cancelled',
                     cancellation_reason = :reason,
                     cancelled_at = COALESCE(cancelled_at, NOW()),
                     cancelled_by = COALESCE(cancelled_by, :uid),
                     updated_at = NOW()
                 WHERE order_id = :oid"
            )->execute([
                ':reason' => $cleanReason,
                ':uid' => $actorUserId,
                ':oid' => $orderId,
            ]);

            $this->db->prepare(
                "UPDATE order_assignments SET status = 'Superseded', responded_at = NOW()
                 WHERE order_id = :oid AND status = 'Pending'"
            )->execute([':oid' => $orderId]);

            $this->logEvent(
                $orderId,
                $actorUserId,
                'order_cancelled',
                'Cancelled',
                "Order cancelled by {$actorRole}: {$cleanReason}"
            );

            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            if ($e instanceof PDOException) {
                $this->handleDbException($e, 'Failed to cancel order.');
            }
            throw $e;
        }

        // Issue immutable Cancellation Summary document
        $receiptModel = new OrderReceipt();
        $cancelReceiptId = $receiptModel->issueCancellation($orderId, $actorUserId, [
            'reason' => $cleanReason,
            'cancellation_charges' => $cancellationCharges,
            'refund_amount' => $refundAmount,
        ]);
        $cancelSummary = $receiptModel->findDetailed($cancelReceiptId) ?: ['receipt_id' => $cancelReceiptId, 'receipt_number' => 'CNL'];

        // Notify the other party
        $convModel = new OrderConversation();
        if ($actorRole !== 'Customer' && !empty($order['customer_user_id'])) {
            $convModel->notifyUser(
                (int) $order['customer_user_id'],
                $orderId,
                'order_cancelled',
                "Order {$order['order_code']} Cancelled",
                "Reason: {$cleanReason}. Review and confirm the Cancellation Summary.",
                "index.php?page=portal&action=detail&id={$orderId}"
            );
        } elseif ($actorRole === 'Customer' && !empty($order['rider_user_id'])) {
            $convModel->notifyUser(
                (int) $order['rider_user_id'],
                $orderId,
                'order_cancelled',
                "Order {$order['order_code']} Cancelled by Customer",
                "Reason: {$cleanReason}. Cancellation Summary {$cancelSummary['receipt_number']} issued.",
                "index.php?page=workspace&order_id={$orderId}"
            );
        }

        return $cancelSummary;
    }

    public function markAdminOrigin(int $orderId, string $assignmentStatus): void
    {
        try {
            $this->db->prepare(
                "UPDATE customer_orders
                 SET order_origin = 'admin', assignment_status = :ast
                 WHERE order_id = :oid"
            )->execute([
                ':ast' => $assignmentStatus,
                ':oid' => $orderId,
            ]);
        } catch (PDOException $e) {
            $this->handleDbException($e, 'Failed to update admin order origin.');
        }
    }
}
