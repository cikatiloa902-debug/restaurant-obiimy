CREATE TABLE IF NOT EXISTS obi_favorite (
 client_id INT NOT NULL,
 item_id INT NOT NULL,
 saved_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 PRIMARY KEY(client_id,item_id),
 FOREIGN KEY(client_id) REFERENCES `user`(user_id) ON DELETE CASCADE,
 FOREIGN KEY(item_id) REFERENCES obi_item(id) ON DELETE CASCADE
) ENGINE=InnoDB;
GRANT SELECT,INSERT,DELETE ON restaurant_db.obi_favorite TO 'restaurant_app'@'%';
