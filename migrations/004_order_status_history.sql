CREATE TABLE IF NOT EXISTS order_status_history (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    order_id INTEGER NOT NULL,
    from_status TEXT NULL CHECK (from_status IS NULL OR from_status IN ('en_attente', 'confirmee', 'preparee', 'livree', 'annulee')),
    to_status TEXT NOT NULL CHECK (to_status IN ('en_attente', 'confirmee', 'preparee', 'livree', 'annulee')),
    changed_by INTEGER NULL,
    changed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
    FOREIGN KEY (changed_by) REFERENCES users(id) ON DELETE SET NULL
);

CREATE INDEX IF NOT EXISTS idx_order_status_history_order
    ON order_status_history(order_id, changed_at);
CREATE INDEX IF NOT EXISTS idx_order_status_history_user
    ON order_status_history(changed_by);
CREATE UNIQUE INDEX IF NOT EXISTS idx_order_status_history_transition
    ON order_status_history(order_id, to_status);
