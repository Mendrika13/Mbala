UPDATE audit_logs
SET details = 'Demande de réinitialisation enregistrée.'
WHERE action = 'PASSWORD_RESET_REQUEST';

UPDATE users
SET reset_token = NULL, reset_expires_at = NULL
WHERE reset_token IS NOT NULL;

CREATE TABLE IF NOT EXISTS password_reset_requests (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    email_hash TEXT NOT NULL,
    ip_hash TEXT NOT NULL,
    requested_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_password_reset_email_time
    ON password_reset_requests(email_hash, requested_at);

CREATE INDEX IF NOT EXISTS idx_password_reset_ip_time
    ON password_reset_requests(ip_hash, requested_at);