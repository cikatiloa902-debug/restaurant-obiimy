CREATE TABLE IF NOT EXISTS obi_visit (
 reservation_id INT PRIMARY KEY,
 state ENUM('pending','confirmed','seated','done','cancelled') NOT NULL DEFAULT 'confirmed',
 revision INT NOT NULL DEFAULT 0,
 dishes JSON NULL,
 order_id INT NULL UNIQUE,
 FOREIGN KEY(reservation_id) REFERENCES reservation(reservation_id) ON DELETE CASCADE,
 FOREIGN KEY(order_id) REFERENCES obi_checkout(order_id) ON DELETE SET NULL
) ENGINE=InnoDB;
GRANT SELECT, INSERT, UPDATE ON restaurant_db.obi_visit TO 'restaurant_app'@'%';
GRANT UPDATE (begins,guests) ON restaurant_db.obi_slot TO 'restaurant_app'@'%';
GRANT UPDATE (reserved_date,table_number) ON restaurant_db.reservation TO 'restaurant_app'@'%';
