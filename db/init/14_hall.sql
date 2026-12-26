CREATE TABLE IF NOT EXISTS obi_hall (
 table_no INT PRIMARY KEY
) ENGINE=InnoDB;
INSERT IGNORE INTO obi_hall VALUES (1),(2),(3),(4),(5),(6),(7),(8),(9),(10),(11),(12),(13),(14),(15),(16);
CREATE TABLE IF NOT EXISTS obi_slot (
 reservation_id INT PRIMARY KEY,
 begins BIGINT NOT NULL,
 guests INT NOT NULL CHECK (guests BETWEEN 1 AND 4),
 FOREIGN KEY (reservation_id) REFERENCES reservation(reservation_id) ON DELETE CASCADE
) ENGINE=InnoDB;
GRANT SELECT, UPDATE ON restaurant_db.obi_hall TO 'restaurant_app'@'%';
GRANT SELECT, INSERT ON restaurant_db.obi_slot TO 'restaurant_app'@'%';
