ALTER TABLE orders ADD COLUMN request_key TEXT NULL;
CREATE UNIQUE INDEX idx_orders_request_key ON orders (request_key);
