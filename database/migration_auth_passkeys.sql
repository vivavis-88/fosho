-- MEMOLOG Idempotent Migration: Optional Rider Email, Usernames, Email-Code / Admin 2FA, Passkeys

ALTER TABLE users ADD COLUMN IF NOT EXISTS username VARCHAR(80) UNIQUE;
ALTER TABLE users ALTER COLUMN email DROP NOT NULL;

ALTER TABLE rider_applications ADD COLUMN IF NOT EXISTS username VARCHAR(80) UNIQUE;
ALTER TABLE rider_applications ALTER COLUMN email DROP NOT NULL;

CREATE TABLE IF NOT EXISTS auth_codes (
    code_id SERIAL PRIMARY KEY,
    user_id INT NOT NULL REFERENCES users(user_id) ON DELETE CASCADE,
    purpose VARCHAR(30) NOT NULL CHECK (purpose IN ('email_login', 'admin_2fa')),
    target_email VARCHAR(150) NOT NULL,
    code_hash VARCHAR(255) NOT NULL,
    attempts INT NOT NULL DEFAULT 0,
    expires_at TIMESTAMPTZ NOT NULL,
    used_at TIMESTAMPTZ NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS user_passkeys (
    passkey_id SERIAL PRIMARY KEY,
    user_id INT NOT NULL REFERENCES users(user_id) ON DELETE CASCADE,
    credential_id TEXT NOT NULL UNIQUE,
    public_key_pem TEXT NOT NULL,
    cose_alg INT NOT NULL DEFAULT -7,
    sign_count BIGINT NOT NULL DEFAULT 0,
    device_name VARCHAR(100) NOT NULL DEFAULT 'Passkey',
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    last_used_at TIMESTAMPTZ NULL
);

CREATE INDEX IF NOT EXISTS idx_auth_codes_user_purpose ON auth_codes(user_id, purpose);
CREATE INDEX IF NOT EXISTS idx_user_passkeys_user_id ON user_passkeys(user_id);
