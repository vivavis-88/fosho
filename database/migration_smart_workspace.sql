-- MEMOLOG Non-Destructive Migration: Smart Rider Workspace, Order Notebook, Store Discovery & Expenses
-- Safe to run multiple times (idempotent). Preserves all 11 existing tables and all 8 delivery states.

CREATE TABLE IF NOT EXISTS establishments (
    establishment_id SERIAL PRIMARY KEY,
    name VARCHAR(160) NOT NULL,
    category VARCHAR(60) NOT NULL DEFAULT 'Other' CHECK (category IN (
        'Bakery',
        'Restaurant',
        'Fast Food',
        'Grocery Store',
        'Convenience Store',
        'Public Market',
        'Local Stall',
        'General Merchandise',
        'Pharmacy',
        'Other'
    )),
    address TEXT NOT NULL,
    locality VARCHAR(120) NULL,
    latitude DECIMAL(9,6) NULL CHECK (latitude IS NULL OR (latitude >= -90 AND latitude <= 90)),
    longitude DECIMAL(9,6) NULL CHECK (longitude IS NULL OR (longitude >= -180 AND longitude <= 180)),
    contact_no VARCHAR(50) NULL,
    info_source VARCHAR(30) NOT NULL DEFAULT 'rider_manual' CHECK (info_source IN (
        'merchant_catalog',
        'rider_reported',
        'rider_manual',
        'map_provider',
        'unverified'
    )),
    external_place_id VARCHAR(120) NULL UNIQUE,
    notes TEXT NULL,
    created_by INT NULL REFERENCES users(user_id) ON DELETE SET NULL,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS establishment_products (
    product_id SERIAL PRIMARY KEY,
    establishment_id INT NOT NULL REFERENCES establishments(establishment_id) ON DELETE CASCADE,
    product_name VARCHAR(160) NOT NULL,
    category VARCHAR(60) NULL,
    description TEXT NULL,
    unit_label VARCHAR(40) NULL,
    reference_price DECIMAL(10,2) NULL CHECK (reference_price IS NULL OR reference_price >= 0),
    info_source VARCHAR(30) NOT NULL DEFAULT 'rider_reported' CHECK (info_source IN (
        'merchant_catalog',
        'rider_reported',
        'manual_entry',
        'unverified'
    )),
    availability_status VARCHAR(30) NOT NULL DEFAULT 'unverified' CHECK (availability_status IN (
        'confirmed_available',
        'reported_available',
        'reported_unavailable',
        'unverified'
    )),
    created_by INT NULL REFERENCES users(user_id) ON DELETE SET NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS customer_orders (
    order_id SERIAL PRIMARY KEY,
    order_code VARCHAR(40) NOT NULL UNIQUE,
    customer_id INT NOT NULL REFERENCES customers(customer_id) ON DELETE RESTRICT,
    rider_id INT NULL REFERENCES riders(rider_id) ON DELETE RESTRICT,
    delivery_id INT NULL UNIQUE REFERENCES deliveries(delivery_id) ON DELETE SET NULL,
    status VARCHAR(32) NOT NULL DEFAULT 'Received' CHECK (status IN (
        'Draft',
        'Received',
        'Shopping in Progress',
        'Ready for Delivery',
        'Out for Delivery',
        'Delivered',
        'Cancelled',
        'Needs Attention'
    )),
    original_note TEXT NOT NULL,
    additional_instructions TEXT NULL,
    delivery_address TEXT NOT NULL,
    delivery_lat DECIMAL(9,6) NULL CHECK (delivery_lat IS NULL OR (delivery_lat >= -90 AND delivery_lat <= 90)),
    delivery_lng DECIMAL(9,6) NULL CHECK (delivery_lng IS NULL OR (delivery_lng >= -180 AND delivery_lng <= 180)),
    handoff_code VARCHAR(12) NULL,
    handoff_confirmed_at TIMESTAMPTZ NULL,
    handoff_method VARCHAR(30) NULL CHECK (handoff_method IS NULL OR handoff_method IN ('otp_code', 'manual_fallback')),
    handoff_note TEXT NULL,
    estimated_delivery_fee DECIMAL(10,2) NOT NULL DEFAULT 0 CHECK (estimated_delivery_fee >= 0),
    hub_remittance_amount DECIMAL(10,2) NOT NULL DEFAULT 0 CHECK (hub_remittance_amount >= 0),
    progress_percent INT NOT NULL DEFAULT 0 CHECK (progress_percent >= 0 AND progress_percent <= 100),
    created_by INT NOT NULL REFERENCES users(user_id) ON DELETE RESTRICT,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS order_stops (
    stop_id SERIAL PRIMARY KEY,
    order_id INT NOT NULL REFERENCES customer_orders(order_id) ON DELETE CASCADE,
    establishment_id INT NULL REFERENCES establishments(establishment_id) ON DELETE SET NULL,
    custom_store_name VARCHAR(160) NULL,
    custom_store_address TEXT NULL,
    stop_order INT NOT NULL DEFAULT 1,
    status VARCHAR(30) NOT NULL DEFAULT 'Planned' CHECK (status IN (
        'Planned',
        'Arrived',
        'Partially Collected',
        'Collected',
        'Unavailable',
        'Skipped'
    )),
    arrived_at TIMESTAMPTZ NULL,
    arrival_method VARCHAR(20) NULL CHECK (arrival_method IS NULL OR arrival_method IN ('gps_assisted', 'manual')),
    completed_at TIMESTAMPTZ NULL,
    confirmed_by INT NULL REFERENCES users(user_id) ON DELETE SET NULL,
    notes TEXT NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS order_items (
    item_id SERIAL PRIMARY KEY,
    order_id INT NOT NULL REFERENCES customer_orders(order_id) ON DELETE CASCADE,
    stop_id INT NULL REFERENCES order_stops(stop_id) ON DELETE SET NULL,
    establishment_id INT NULL REFERENCES establishments(establishment_id) ON DELETE SET NULL,
    product_id INT NULL REFERENCES establishment_products(product_id) ON DELETE SET NULL,
    item_name VARCHAR(180) NOT NULL,
    quantity DECIMAL(10,2) NULL CHECK (quantity IS NULL OR quantity > 0),
    unit VARCHAR(40) NULL,
    specifications TEXT NULL,
    suggested_category VARCHAR(60) NULL,
    item_source VARCHAR(30) NOT NULL DEFAULT 'parsed_note' CHECK (item_source IN (
        'parsed_note',
        'manual_entry',
        'merchant_catalog',
        'rider_reported',
        'custom_errand'
    )),
    status VARCHAR(30) NOT NULL DEFAULT 'Pending' CHECK (status IN (
        'Pending',
        'Collected',
        'Partial',
        'Unavailable',
        'Substituted',
        'Cancelled'
    )),
    collected_quantity DECIMAL(10,2) NULL CHECK (collected_quantity IS NULL OR collected_quantity >= 0),
    actual_price DECIMAL(10,2) NULL CHECK (actual_price IS NULL OR actual_price >= 0),
    substitute_note TEXT NULL,
    is_custom_task BOOLEAN NOT NULL DEFAULT FALSE,
    collected_at TIMESTAMPTZ NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS order_notes (
    note_id SERIAL PRIMARY KEY,
    order_id INT NOT NULL REFERENCES customer_orders(order_id) ON DELETE CASCADE,
    author_user_id INT NOT NULL REFERENCES users(user_id) ON DELETE RESTRICT,
    note_type VARCHAR(30) NOT NULL DEFAULT 'general' CHECK (note_type IN (
        'general',
        'unavailable',
        'substitute',
        'store_closed',
        'partial_purchase',
        'customer_change',
        'expense',
        'delivery_issue'
    )),
    body TEXT NOT NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS order_expenses (
    expense_id SERIAL PRIMARY KEY,
    order_id INT NOT NULL REFERENCES customer_orders(order_id) ON DELETE CASCADE,
    stop_id INT NULL REFERENCES order_stops(stop_id) ON DELETE SET NULL,
    recorded_by INT NOT NULL REFERENCES users(user_id) ON DELETE RESTRICT,
    expense_type VARCHAR(35) NOT NULL CHECK (expense_type IN (
        'purchased_products',
        'transportation',
        'authorized_errand',
        'cancellation_expense'
    )),
    description VARCHAR(255) NOT NULL,
    amount DECIMAL(10,2) NOT NULL CHECK (amount >= 0),
    receipt_ref VARCHAR(120) NULL,
    policy_status VARCHAR(30) NOT NULL DEFAULT 'Pending Review' CHECK (policy_status IN (
        'Pending Review',
        'Approved Reimbursable',
        'Customer Billed',
        'Hub Absorbed',
        'Rejected'
    )),
    reviewed_by INT NULL REFERENCES users(user_id) ON DELETE SET NULL,
    reviewed_at TIMESTAMPTZ NULL,
    admin_note TEXT NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS order_events (
    order_event_id SERIAL PRIMARY KEY,
    order_id INT NOT NULL REFERENCES customer_orders(order_id) ON DELETE CASCADE,
    actor_user_id INT NOT NULL REFERENCES users(user_id) ON DELETE RESTRICT,
    event_type VARCHAR(40) NOT NULL,
    order_status VARCHAR(32) NOT NULL,
    summary TEXT NOT NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE INDEX IF NOT EXISTS idx_establishments_category ON establishments(category);
CREATE INDEX IF NOT EXISTS idx_establishments_locality ON establishments(locality);
CREATE INDEX IF NOT EXISTS idx_establishments_coords ON establishments(latitude, longitude);
CREATE INDEX IF NOT EXISTS idx_est_products_est_id ON establishment_products(establishment_id);
CREATE INDEX IF NOT EXISTS idx_est_products_name ON establishment_products(LOWER(product_name));
CREATE INDEX IF NOT EXISTS idx_customer_orders_customer_id ON customer_orders(customer_id);
CREATE INDEX IF NOT EXISTS idx_customer_orders_rider_id ON customer_orders(rider_id);
CREATE INDEX IF NOT EXISTS idx_customer_orders_status ON customer_orders(status);
CREATE INDEX IF NOT EXISTS idx_customer_orders_created_at ON customer_orders(created_at);
CREATE INDEX IF NOT EXISTS idx_order_stops_order_id ON order_stops(order_id);
CREATE INDEX IF NOT EXISTS idx_order_items_order_id ON order_items(order_id);
CREATE INDEX IF NOT EXISTS idx_order_items_stop_id ON order_items(stop_id);
CREATE INDEX IF NOT EXISTS idx_order_notes_order_id ON order_notes(order_id);
CREATE INDEX IF NOT EXISTS idx_order_expenses_order_id ON order_expenses(order_id);
CREATE INDEX IF NOT EXISTS idx_order_expenses_policy ON order_expenses(policy_status);
CREATE INDEX IF NOT EXISTS idx_order_events_order_id ON order_events(order_id);
