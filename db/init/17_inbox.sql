CREATE TABLE IF NOT EXISTS obi_inbox (
 id BIGINT AUTO_INCREMENT PRIMARY KEY,
 client_id INT NOT NULL,
 topic VARCHAR(12) NOT NULL,
 ref_id INT NOT NULL,
 event_code VARCHAR(24) NOT NULL,
 earned BIGINT NOT NULL DEFAULT 0,
 spent BIGINT NOT NULL DEFAULT 0,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 seen_at TIMESTAMP NULL DEFAULT NULL,
 INDEX ix_inbox_client(client_id,id),
 FOREIGN KEY(client_id) REFERENCES `user`(user_id) ON DELETE CASCADE
) ENGINE=InnoDB;
GRANT SELECT, UPDATE(seen_at) ON restaurant_db.obi_inbox TO 'restaurant_app'@'%';

DROP TRIGGER IF EXISTS obi_inbox_order;
CREATE TRIGGER obi_inbox_order AFTER UPDATE ON `order` FOR EACH ROW
 INSERT INTO obi_inbox(client_id,topic,ref_id,event_code)
 SELECT NEW.user_id,'order',NEW.order_id,NEW.order_status
 WHERE NEW.order_status <> OLD.order_status;

DROP TRIGGER IF EXISTS obi_inbox_ready;
CREATE TRIGGER obi_inbox_ready AFTER INSERT ON obi_ready FOR EACH ROW
 INSERT INTO obi_inbox(client_id,topic,ref_id,event_code)
 SELECT user_id,'order',NEW.order_id,'ready' FROM `order` WHERE order_id=NEW.order_id;

DROP TRIGGER IF EXISTS obi_inbox_slot;
CREATE TRIGGER obi_inbox_slot AFTER INSERT ON obi_slot FOR EACH ROW
 INSERT INTO obi_inbox(client_id,topic,ref_id,event_code)
 SELECT user_id,'visit',NEW.reservation_id,'confirmed' FROM reservation WHERE reservation_id=NEW.reservation_id;

DROP TRIGGER IF EXISTS obi_inbox_visit;
CREATE TRIGGER obi_inbox_visit AFTER INSERT ON obi_visit FOR EACH ROW
 INSERT INTO obi_inbox(client_id,topic,ref_id,event_code)
 SELECT user_id,'visit',NEW.reservation_id,IF(NEW.state='confirmed','menu',NEW.state)
 FROM reservation WHERE reservation_id=NEW.reservation_id;

DROP TRIGGER IF EXISTS obi_inbox_change;
CREATE TRIGGER obi_inbox_change AFTER UPDATE ON obi_visit FOR EACH ROW
 INSERT INTO obi_inbox(client_id,topic,ref_id,event_code)
 SELECT user_id,'visit',NEW.reservation_id,IF(NEW.state=OLD.state AND NEW.state='confirmed','menu',NEW.state)
 FROM reservation WHERE reservation_id=NEW.reservation_id AND NEW.revision<>OLD.revision;

DROP TRIGGER IF EXISTS obi_inbox_bill;
CREATE TRIGGER obi_inbox_bill AFTER INSERT ON obi_bill FOR EACH ROW
 INSERT INTO obi_inbox(client_id,topic,ref_id,event_code,earned,spent)
 VALUES(NEW.client_id,'bill',NEW.transaction_id,'paid',NEW.earned,NEW.spent);
