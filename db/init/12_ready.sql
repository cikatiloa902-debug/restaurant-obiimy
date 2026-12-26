CREATE TABLE IF NOT EXISTS obi_ready (
 order_id INT PRIMARY KEY,
 ready_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY (order_id) REFERENCES obi_checkout(order_id) ON DELETE CASCADE
) ENGINE=InnoDB;
GRANT SELECT, INSERT ON restaurant_db.obi_ready TO 'restaurant_app'@'%';
