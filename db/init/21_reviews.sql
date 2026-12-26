CREATE TABLE IF NOT EXISTS obi_review (
 client_id INT NOT NULL,
 item_id INT NOT NULL,
 stars TINYINT NOT NULL CHECK (stars BETWEEN 1 AND 5),
 body VARCHAR(1000) NOT NULL,
 state ENUM('pending','published','hidden') NOT NULL DEFAULT 'pending',
 revision BIGINT UNSIGNED NOT NULL DEFAULT 1,
 changed TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(client_id,item_id),
 KEY by_item(item_id,state,stars),
 FOREIGN KEY(client_id) REFERENCES `user`(user_id) ON DELETE CASCADE,
 FOREIGN KEY(item_id) REFERENCES obi_item(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
GRANT SELECT,INSERT,UPDATE ON restaurant_db.obi_review TO 'restaurant_app'@'%';
