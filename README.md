# MEMOLOG - Integrated Delivery Auditing and Rider Earnings Management System

## 1. Project Information
- **Project Title:** MEMOLOG - Integrated Delivery Auditing and Rider Earnings Management System
- **Members:** [Member 1], [Member 2], [Member 3]
- **Tech Stack:** PHP 8.2 (OOP + MVC), PostgreSQL, HTML5, CSS3, JavaScript, Bootstrap 5 (Modals), DataTables

## 2. Objectives
- Record deliveries and track every status change in a permanent audit trail (`delivery_events`).
- Provide secure role-based access for **Administrator** and **Rider** accounts.
- Enforce controlled delivery status transitions and proof verification before payout.
- Compute rider earnings strictly from **Verified** deliveries using a rate snapshot (`deliveries.rate_applied`).
- Provide search, filtering, and summary reports for operations and rider payouts.

## 3. How the Three-Role System Works (Administrator, Rider & Customer)

MEMOLOG connects three distinct account roles enforced by `BaseController`, `User` polymorphism (`AdministratorUser`, `RiderUser`, and `CustomerUser`), and `Delivery::transitionStatus()`:

### Administrator (Owner / Operations Manager)
1. **Master Data Management:** Creates and manages **Rider** accounts (login + rider profile), **Customer** records, and the per-delivery **Rate** in Settings.
2. **Delivery Registration & Assignment:** Registers new parcels (`Registered`) and assigns them to an active rider (`Assigned`). Can edit parcel details or reassign riders before a delivery is finalized.
3. **Proof Auditing & Verification:** Reviews deliveries marked `Delivered (Pending Verification)` by riders:
   - **Approve & Verify:** Sets status to `Verified`, records `verified_by` and `verified_at`, and snapshots the current `delivery_rate` from `settings` into `deliveries.rate_applied`. Later rate changes do not alter past earnings.
   - **Reject Proof:** Sets status to `Verification Rejected` with a mandatory rejection reason logged in `delivery_events`. The rider must re-deliver (`Out for Delivery`) and resubmit proof.
4. **Cancellation & Deletion:** Can hard-delete a delivery only while its status is `Registered`. Once assigned, deliveries can only be `Cancelled` (preserving audit history). Riders and customers with existing deliveries are deactivated (`is_active = FALSE`) instead of hard-deleted.
5. **Full Visibility:** Views all deliveries, all riders' earnings, status summary reports, and the global audit trail.

### Rider (Delivery Personnel)
1. **Explicit Availability:** Riders manually toggle `Available`, `Busy`, or `Unavailable` (with configurable automatic stale-session expiry — availability is never inferred from login alone).
2. **Incoming Customer Order Requests:** Riders receive requests targeted directly to them or open to the local pool and can **Accept** (which automatically populates all order details, items, and live chat into their workspace with zero manual re-entry) or **Decline** (which automatically releases preferred requests to the open rider pool).
3. **Scoped Access & Execution Workflow:**
   - Can only view and manage orders/deliveries assigned to their own `rider_id`.
   - Tracks store arrivals, grouped stop collection, customer destination arrival (separate from store arrival and delivery completion), customer handoff confirmation, and Final Transaction Receipt generation.
   - Moves linked deliveries through the preserved 8-state lifecycle (`Assigned` → `Out for Delivery` → `Delivered (Pending Verification)` / `Failed`).
4. **Earnings Visibility:** Views their own dashboard and `My Earnings` report showing only `Verified` deliveries and their summed `rate_applied` totals.

### Customer (Ordering Portal)
1. **Self-Service Registration & Profile:** Customers register accounts linked cleanly into `users` and `customers`, customize their **Receipt Display Name**, set default payment preferences, and manage reusable saved addresses.
2. **Simplified 5-Step Ordering Flow:** *1. What do you need? → 2. Delivery address (PH & operating-city restricted) → 3. Select an Available Rider (specific rider or Any Available Rider, showing safe initials/service area/completed count with NO photos and NO private rider phone/GPS) → 4. Review estimated summary & payment preference → 5. Submit.*
3. **Real-Time Order Conversation & Automatic Closure:** Once a rider accepts an order, the customer's Waiting screen automatically transitions to an active order-specific conversation without refreshing, accompanied by an instant clickable Order Acceptance notification popup. Conversations feature a simplified composer (text input + Send button only), Messenger-style ephemeral typing indicators inside the message stream, delivered/read status, and live order-progress/receipt synchronization. **Confirming the Final Transaction Receipt (or Cancellation Summary) automatically closes and archives the conversation as read-only on both interfaces.** Post-closure issues use the separate **Report an Issue / Support Request** workflow without reopening closed chats.
4. **Minimalist POS Transaction Receipts & PDFs:** Every order generates an immutable Preliminary Order Summary (*"PRELIMINARY ORDER SUMMARY – NOT A FINAL RECEIPT"*), Final Transaction Receipt (supporting COD cash/change OR advance payment reference without inventing cash/change, configurable tax, versioned corrections/reissues, printable POS layout, and downloadable PDF), or Cancellation Summary.

## 4. Features & Guideline Compliance
- **MVC Structure:** Strict separation of `app/models/Name.php`, `app/controllers/NameController.php`, and `app/views/name_view.php`. Controllers contain no HTML and no raw SQL; views contain display markup only.
- **OOP Principles:** Encapsulation (private fields with typed getters/setters), Inheritance (`BaseModel`, `BaseController`, `User`), and Polymorphism (`AdministratorUser`, `RiderUser`, and `CustomerUser` override `getDashboardData()` and `getMenuItems()`).
- **Three-Level Validation & Security:** Client-side JS (`public/assets/js/app.js`), server-side PHP (`app/core/Validator.php` + model rules + CSRF protection across all POST forms), Bootstrap confirmation modals on save/update/delete/cancel actions, and PostgreSQL constraints (`NOT NULL`, `UNIQUE`, `CHECK`, foreign keys).
- **Normalized PostgreSQL Schema (28 Tables):**
  - *Core Operations & Auth (11):* `roles`, `users`, `riders`, `customers`, `delivery_statuses`, `deliveries`, `delivery_events`, `settings`, `rider_applications`, `auth_codes`, `user_passkeys`.
  - *Smart Workspace & Address Privacy (10):* `establishments`, `establishment_products`, `customer_orders`, `order_stops`, `order_items`, `order_notes`, `order_expenses`, `order_events`, `customer_addresses`, `order_delivery_addresses`.
  - *Customer Portal, Messaging & Receipts (7):* `order_assignments`, `order_conversations`, `order_messages`, `order_payments`, `order_receipts`, `order_support_requests`, `order_notifications`.

## 5. Setup & Migrations (Laragon + PostgreSQL)
1. Ensure PostgreSQL is running in Laragon on `127.0.0.1:5432`.
2. Create a database named `memolog`.
3. For a fresh install, run in order:
   - `database/schema.sql`
   - `database/seed.sql`
   - `database/migration_smart_workspace.sql`
   - `database/migration_workspace_overhaul.sql`
   - `database/migration_service_area.sql`
   - `database/migration_customer_portal_v3.sql`
   - `database/migration_customer_v3_1.sql`
   - `database/migration_v4_overhaul.sql`
   - `database/migration_v4_1_realtime.sql`
   - `database/migration_v4_2_simplified_tx.sql`
   - `database/migration_v4_3_inbox_cleanup.sql`
   - `database/migration_v4_4_past_order_archive.sql`
   - `database/seed_establishments.sql` (optional sample local establishments & catalog entries)
4. For an existing MEMOLOG database, run ONLY the idempotent non-destructive migrations:
   - `database/migration_smart_workspace.sql`
   - `database/migration_workspace_overhaul.sql`
   - `database/migration_service_area.sql`
   - `database/migration_customer_portal_v3.sql`
   - `database/migration_customer_v3_1.sql`
   - `database/migration_v4_overhaul.sql`
   - `database/migration_v4_1_realtime.sql`
   - `database/migration_v4_2_simplified_tx.sql`
   - `database/migration_v4_3_inbox_cleanup.sql`
   - `database/migration_v4_4_past_order_archive.sql`
   - `database/seed_establishments.sql` (optional)
5. Update `config/database.php` and `config/app.php` (see `config/app.example.php` for `APP_ENV`, `ADMIN_2FA_EMAIL`, `MAP_TILE_URL`, `MAP_DEFAULT_LAT/LNG`, `MAP_OVERPASS_ENABLED`). Never hardcode paid API keys in source files.
6. Open `http://localhost/Endterm/public/` in your browser.

### Operating Service Area & Location Search Restrictions
- Administrators configure the active operating area in **Settings → Operating Service Area** (Country = Philippines / `ph`, Province, Municipality/City such as `Cadiz City`, optional Barangay coverage, center coordinates, search radius in km, and strict bounds enforcement).
- All store, product-location, and customer-address queries enforce provider-level `countrycodes=ph` + `bounded=1` viewbox restrictions AND server-side country + service-area validation so unrelated results from outside the Philippines (e.g., India or Spain) or outside the configured city are excluded.
- Rider GPS (used only for sorting nearby stores), store locations, and customer delivery destinations are stored and handled as strictly separate geographic contexts.
- **Known limitation:** External OpenStreetMap (Nominatim/Overpass) coverage varies in smaller Philippine municipalities and does not provide real-time merchant inventory. Whenever a local shop or street is unmapped, riders can use manual establishment entry, manual address typing, and draggable map-pin placement without requiring merchant registration or paid APIs.

### Real-Time Messaging & Notifications Setup (SSE Default + Optional WebSocket Relay)
- Real-time order messaging (`index.php?page=messages&action=stream`) and global user notifications (`index.php?page=messages&action=userStream`) work out of the box with zero extra daemons via authenticated Server-Sent Events (using `session_write_close()` to avoid PHP session locking).
- An optional zero-dependency Node.js RFC 6455 WebSocket relay is provided at `realtime/ws_server.mjs`. To run it alongside Laragon:
  ```bash
  node realtime/ws_server.mjs
  ```
  and set `MEMOLOG_WS_INTERNAL_URL=http://127.0.0.1:8091` if desired. If the relay is not running, MEMOLOG automatically uses real-time SSE with automatic reconnection and PostgreSQL message persistence.

### Rollback Procedures (Non-Destructive)
- To revert only the v4.4 customer past-order hide/archive column, run `database/rollback_v4_4_past_order_archive.sql`.
- To revert only the v4.3 per-user inbox archive/delete columns & cleanup index, run `database/rollback_v4_3_inbox_cleanup.sql`.
- To revert only the v4.2 optional spending limit, substitution preference, and transaction finalization columns, run `database/rollback_v4_2_simplified_tx.sql`.
- To revert only the v4.1 real-time notification metadata column & duplicate-acceptance unique index, run `database/rollback_v4_1_realtime.sql`.
- To revert only the v4.0 Gmail-style inbox metadata columns & performance indexes, run `database/rollback_v4_overhaul.sql`.
- To revert only the v3.1 optional-email recovery & nullable unknown-price columns, run `database/rollback_customer_v3_1.sql`.
- To revert only the v3 Customer Portal, Conversations, Payments, and Receipts extension while preserving all earlier tables and data, run `database/rollback_customer_portal_v3.sql`.
- To revert only the Service Area configuration settings, run `database/rollback_service_area.sql`.
- To revert only the Workspace Overhaul & Address Privacy extension while keeping all original MEMOLOG and Smart Workspace tables intact, run `database/rollback_workspace_overhaul.sql`.
- To revert the Smart Workspace tables while keeping all 11 original MEMOLOG tables intact, run `database/rollback_smart_workspace.sql`.

### Address Privacy & Retention Policy
- Customer master profiles (`customers`), saved profile addresses (`customer_addresses`), and order-specific delivery addresses (`order_delivery_addresses`) are stored separately so temporary order addresses never overwrite a customer's permanent profile.
- Administrators configure post-delivery address retention in **Settings → Customer Delivery Address Retention Policy** (`retain`, `auto_anonymize_after_delivery`, `auto_delete_after_delivery`, or `retain_days`) and can apply redaction per completed order in **Customer Orders → Review**.
- Redacting a precise residential address scrubs street details and GPS coordinates from active order views, search results, and linked completed deliveries while preserving `deliveries.rate_applied`, rider earnings, expenses, and audit records. Raw residential addresses are never written into permanent event history logs.

### Demo Accounts
- **Administrator:** `admin@memolog.local` / `Password123!` (requires Admin 2FA code; logged in `storage/mail_log.txt` when SMTP is in local log mode)
- **Rider 1:** `marco@memolog.local` / `Password123!`
- **Rider 2:** `elena@memolog.local` / `Password123!`
- **Customer:** `customer@memolog.local` / `Password123!` (or register a new Customer account via Sign In → Customer Sign Up)
