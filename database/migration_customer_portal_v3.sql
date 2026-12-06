-- MEMOLOG Non-Destructive Migration v3:
-- Customer Ordering Portal, Rider Availability & Request Acceptance, Real-Time Order Conversations,
-- Payments, Immutable POS Receipt Snapshots, Support Requests & Notifications.
-- Safe to run multiple times (idempotent). Preserves all existing tables, 8 delivery states, and all records.

BEGIN;

-- 1. Add Customer role cleanly into existing roles table
INSERT INTO roles (role_name) VALUES ('Customer')
ON CONFLICT (role_name) DO NOTHING;

-- 2. Extend customers table cleanly to link Customer user accounts & customizable receipt display name
ALTER TABLE customers
    ADD COLUMN IF NOT EXISTS user_id INT NULL UNIQUE REFERENCES users(user_id) ON DELETE SET NULL,
    ADD COLUMN IF NOT EXISTS customer_code VARCHAR(30) NULL UNIQUE,
    ADD COLUMN IF NOT EXISTS receipt_display_name VARCHAR(120) NULL,
    ADD COLUMN IF NOT EXISTS default_payment_method VARCHAR(30) NOT NULL DEFAULT 'cash_on_delivery';

UPDATE customers
SET customer_code = 'CUS-' || LPAD(customer_id::TEXT, 4, '0')
WHERE customer_code IS NULL;

UPDATE customers
SET receipt_display_name = full_name
WHERE receipt_display_name IS NULL;

-- 3. Extend riders table with explicit availability & timeout tracking (never inferred from login alone)
ALTER TABLE riders
    ADD COLUMN IF NOT EXISTS availability_status VARCHAR(20) NOT NULL DEFAULT 'Unavailable',
    ADD COLUMN IF NOT EXISTS availability_updated_at TIMESTAMPTZ NULL,
    ADD COLUMN IF NOT EXISTS availability_expires_at TIMESTAMPTZ NULL,
    ADD COLUMN IF NOT EXISTS service_area_label VARCHAR(160) NULL;

DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM pg_constraint WHERE conname = 'chk_riders_availability_status'
    ) THEN
        ALTER TABLE riders
            ADD CONSTRAINT chk_riders_availability_status
            CHECK (availability_status IN ('Available', 'Busy', 'Unavailable'));
    END IF;
END $$;

-- 4. Extend customer_orders for customer portal submission, rider acceptance, pricing, payments, receipts & cancellation
ALTER TABLE customer_orders
    ADD COLUMN IF NOT EXISTS order_origin VARCHAR(20) NOT NULL DEFAULT 'rider',
    ADD COLUMN IF NOT EXISTS preferred_rider_id INT NULL REFERENCES riders(rider_id) ON DELETE SET NULL,
    ADD COLUMN IF NOT EXISTS rider_selection_mode VARCHAR(20) NOT NULL DEFAULT 'any_available',
    ADD COLUMN IF NOT EXISTS assignment_status VARCHAR(30) NOT NULL DEFAULT 'accepted',
    ADD COLUMN IF NOT EXISTS assignment_expires_at TIMESTAMPTZ NULL,
    ADD COLUMN IF NOT EXISTS estimated_purchase_total DECIMAL(10,2) NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS estimated_additional_charges DECIMAL(10,2) NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS estimated_tax_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS payment_method VARCHAR(30) NOT NULL DEFAULT 'cash_on_delivery',
    ADD COLUMN IF NOT EXISTS payment_status VARCHAR(30) NOT NULL DEFAULT 'Unpaid',
    ADD COLUMN IF NOT EXISTS receipt_display_name VARCHAR(120) NULL,
    ADD COLUMN IF NOT EXISTS customer_arrived_at TIMESTAMPTZ NULL,
    ADD COLUMN IF NOT EXISTS cancellation_reason TEXT NULL,
    ADD COLUMN IF NOT EXISTS cancelled_at TIMESTAMPTZ NULL,
    ADD COLUMN IF NOT EXISTS cancelled_by INT NULL REFERENCES users(user_id) ON DELETE SET NULL,
    ADD COLUMN IF NOT EXISTS cancellation_resolved_at TIMESTAMPTZ NULL,
    ADD COLUMN IF NOT EXISTS receipt_confirmed_at TIMESTAMPTZ NULL,
    ADD COLUMN IF NOT EXISTS receipt_confirmed_by INT NULL REFERENCES users(user_id) ON DELETE SET NULL;

ALTER TABLE order_items
    ADD COLUMN IF NOT EXISTS estimated_unit_price DECIMAL(10,2) NULL;

-- 5. Order assignment offers (Accept / Decline / Expire / Reassign history)
CREATE TABLE IF NOT EXISTS order_assignments (
    assignment_id SERIAL PRIMARY KEY,
    order_id INT NOT NULL REFERENCES customer_orders(order_id) ON DELETE CASCADE,
    rider_id INT NULL REFERENCES riders(rider_id) ON DELETE SET NULL,
    offer_type VARCHAR(20) NOT NULL DEFAULT 'preferred' CHECK (offer_type IN ('preferred', 'open_pool', 'reassigned')),
    status VARCHAR(20) NOT NULL DEFAULT 'Pending' CHECK (status IN ('Pending', 'Accepted', 'Declined', 'Expired', 'Superseded')),
    response_note TEXT NULL,
    expires_at TIMESTAMPTZ NULL,
    responded_at TIMESTAMPTZ NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

-- 6. Order-specific temporary customer-rider conversations (auto-closed on final receipt confirmation)
CREATE TABLE IF NOT EXISTS order_conversations (
    conversation_id SERIAL PRIMARY KEY,
    order_id INT NOT NULL UNIQUE REFERENCES customer_orders(order_id) ON DELETE CASCADE,
    customer_id INT NOT NULL REFERENCES customers(customer_id) ON DELETE RESTRICT,
    rider_id INT NULL REFERENCES riders(rider_id) ON DELETE SET NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'Active' CHECK (status IN ('Active', 'Closed')),
    opened_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    closed_at TIMESTAMPTZ NULL,
    closed_reason VARCHAR(220) NULL,
    closed_by INT NULL REFERENCES users(user_id) ON DELETE SET NULL
);

-- 7. Order conversation messages (persisted real-time chat + delivered/read receipts + approvals)
CREATE TABLE IF NOT EXISTS order_messages (
    message_id SERIAL PRIMARY KEY,
    conversation_id INT NOT NULL REFERENCES order_conversations(conversation_id) ON DELETE CASCADE,
    order_id INT NOT NULL REFERENCES customer_orders(order_id) ON DELETE CASCADE,
    sender_user_id INT NOT NULL REFERENCES users(user_id) ON DELETE RESTRICT,
    sender_role VARCHAR(30) NOT NULL,
    message_type VARCHAR(30) NOT NULL DEFAULT 'text' CHECK (message_type IN (
        'text',
        'quick_reply',
        'substitution_request',
        'price_change_request',
        'approval_response',
        'system'
    )),
    body TEXT NOT NULL,
    meta_json JSONB NULL,
    delivered_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    read_at TIMESTAMPTZ NULL,
    read_by INT NULL REFERENCES users(user_id) ON DELETE SET NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

-- 8. Auditable payment records (COD cash/change, advance payment verification, refunds)
CREATE TABLE IF NOT EXISTS order_payments (
    payment_id SERIAL PRIMARY KEY,
    order_id INT NOT NULL REFERENCES customer_orders(order_id) ON DELETE CASCADE,
    payment_method VARCHAR(30) NOT NULL CHECK (payment_method IN ('cash_on_delivery', 'advance_payment')),
    payment_status VARCHAR(30) NOT NULL DEFAULT 'Pending' CHECK (payment_status IN (
        'Pending',
        'Pending Verification',
        'Verified',
        'Refund Pending',
        'Refunded',
        'Void'
    )),
    amount_due DECIMAL(10,2) NOT NULL DEFAULT 0 CHECK (amount_due >= 0),
    amount_paid DECIMAL(10,2) NOT NULL DEFAULT 0 CHECK (amount_paid >= 0),
    cash_received DECIMAL(10,2) NULL CHECK (cash_received IS NULL OR cash_received >= 0),
    change_given DECIMAL(10,2) NULL CHECK (change_given IS NULL OR change_given >= 0),
    refund_amount DECIMAL(10,2) NOT NULL DEFAULT 0 CHECK (refund_amount >= 0),
    payment_reference VARCHAR(120) NULL,
    recorded_by INT NOT NULL REFERENCES users(user_id) ON DELETE RESTRICT,
    verified_by INT NULL REFERENCES users(user_id) ON DELETE SET NULL,
    verified_at TIMESTAMPTZ NULL,
    notes TEXT NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

-- 9. Immutable POS Receipt & Document Snapshots (Preliminary, Final, Corrected/Reissued, Cancellation)
CREATE TABLE IF NOT EXISTS order_receipts (
    receipt_id SERIAL PRIMARY KEY,
    receipt_number VARCHAR(40) NOT NULL UNIQUE,
    order_id INT NOT NULL REFERENCES customer_orders(order_id) ON DELETE CASCADE,
    receipt_type VARCHAR(25) NOT NULL CHECK (receipt_type IN ('preliminary', 'final', 'cancellation')),
    version_no INT NOT NULL DEFAULT 1,
    supersedes_receipt_id INT NULL REFERENCES order_receipts(receipt_id) ON DELETE SET NULL,
    correction_reason TEXT NULL,
    verification_hash VARCHAR(64) NOT NULL,
    snapshot_json JSONB NOT NULL,
    subtotal_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
    delivery_fee DECIMAL(10,2) NOT NULL DEFAULT 0,
    additional_charges DECIMAL(10,2) NOT NULL DEFAULT 0,
    discount_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
    tax_rate DECIMAL(5,2) NOT NULL DEFAULT 0,
    tax_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
    grand_total DECIMAL(10,2) NOT NULL DEFAULT 0,
    issued_by INT NOT NULL REFERENCES users(user_id) ON DELETE RESTRICT,
    issued_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    confirmed_by INT NULL REFERENCES users(user_id) ON DELETE SET NULL,
    confirmed_at TIMESTAMPTZ NULL
);

-- 10. Separate post-closure support / dispute requests (never automatically reopens closed chat)
CREATE TABLE IF NOT EXISTS order_support_requests (
    support_id SERIAL PRIMARY KEY,
    order_id INT NOT NULL REFERENCES customer_orders(order_id) ON DELETE CASCADE,
    submitted_by INT NOT NULL REFERENCES users(user_id) ON DELETE RESTRICT,
    category VARCHAR(40) NOT NULL DEFAULT 'order_issue',
    subject VARCHAR(160) NOT NULL,
    description TEXT NOT NULL,
    status VARCHAR(25) NOT NULL DEFAULT 'Open' CHECK (status IN ('Open', 'Under Review', 'Resolved', 'Closed')),
    admin_response TEXT NULL,
    reviewed_by INT NULL REFERENCES users(user_id) ON DELETE SET NULL,
    reviewed_at TIMESTAMPTZ NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

-- 11. Persistent user notifications (new request, rider accepted/declined, message, approval, receipt)
CREATE TABLE IF NOT EXISTS order_notifications (
    notification_id SERIAL PRIMARY KEY,
    user_id INT NOT NULL REFERENCES users(user_id) ON DELETE CASCADE,
    order_id INT NULL REFERENCES customer_orders(order_id) ON DELETE CASCADE,
    notif_type VARCHAR(35) NOT NULL,
    title VARCHAR(140) NOT NULL,
    body TEXT NOT NULL,
    link_url VARCHAR(255) NULL,
    is_read BOOLEAN NOT NULL DEFAULT FALSE,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

-- 12. Configurable tax, remittance, and timeout defaults (idempotent)
INSERT INTO settings (setting_key, setting_value) VALUES
    ('tax_enabled', '0'),
    ('tax_rate_percent', '0.00'),
    ('tax_label', 'VAT'),
    ('hub_remittance_percent', '10.00'),
    ('rider_availability_timeout_min', '120'),
    ('order_offer_timeout_min', '15')
ON CONFLICT (setting_key) DO NOTHING;

-- 13. Optional seeded Demo Customer account (password: Password123!, linked to Juan Dela Cruz if unlinked)
INSERT INTO users (role_id, full_name, username, email, password_hash, is_active)
SELECT
    (SELECT role_id FROM roles WHERE role_name = 'Customer' LIMIT 1),
    'Juan Dela Cruz',
    'juan.customer',
    'customer@memolog.local',
    '$2y$10$8Snvcb/W6wsXCVgMDdt4YOiKLfTM42ieR1/qqnyw2SP3xcaeepL2.',
    TRUE
WHERE NOT EXISTS (SELECT 1 FROM users WHERE LOWER(COALESCE(email, '')) = 'customer@memolog.local');

UPDATE customers
SET user_id = (SELECT user_id FROM users WHERE email = 'customer@memolog.local' LIMIT 1)
WHERE customer_id = (SELECT customer_id FROM customers WHERE full_name = 'Juan Dela Cruz' AND user_id IS NULL ORDER BY customer_id ASC LIMIT 1)
  AND NOT EXISTS (SELECT 1 FROM customers WHERE user_id = (SELECT user_id FROM users WHERE email = 'customer@memolog.local' LIMIT 1));

-- 14. Performance indexes
CREATE INDEX IF NOT EXISTS idx_customers_user_id ON customers(user_id);
CREATE INDEX IF NOT EXISTS idx_riders_availability ON riders(availability_status, is_active);
CREATE INDEX IF NOT EXISTS idx_customer_orders_assignment ON customer_orders(assignment_status, preferred_rider_id);
CREATE INDEX IF NOT EXISTS idx_order_assignments_order ON order_assignments(order_id, status);
CREATE INDEX IF NOT EXISTS idx_order_assignments_rider ON order_assignments(rider_id, status);
CREATE INDEX IF NOT EXISTS idx_order_messages_conv ON order_messages(conversation_id, message_id);
CREATE INDEX IF NOT EXISTS idx_order_messages_unread ON order_messages(conversation_id, read_at) WHERE read_at IS NULL;
CREATE INDEX IF NOT EXISTS idx_order_payments_order ON order_payments(order_id);
CREATE INDEX IF NOT EXISTS idx_order_receipts_order ON order_receipts(order_id, receipt_type, version_no);
CREATE INDEX IF NOT EXISTS idx_order_support_order ON order_support_requests(order_id, status);
CREATE INDEX IF NOT EXISTS idx_order_notifications_user ON order_notifications(user_id, is_read, created_at DESC);

COMMIT;
