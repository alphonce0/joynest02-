DROP TRIGGER IF EXISTS tr_bookings_before_insert_sync_user;
DROP TRIGGER IF EXISTS tr_bookings_before_update_sync_user;
DELIMITER $$
CREATE TRIGGER tr_bookings_before_insert_sync_user
BEFORE INSERT ON bookings
FOR EACH ROW
BEGIN
  IF NEW.tenant_id IS NULL AND NEW.tenant_id IS NOT NULL THEN
    SET NEW.tenant_id = NEW.tenant_id;
  END IF;
  IF NEW.tenant_id IS NULL AND NEW.tenant_id IS NOT NULL THEN
    SET NEW.tenant_id = NEW.tenant_id;
  END IF;
  IF NEW.user_id IS NULL AND NEW.tenant_id IS NOT NULL THEN
    SET NEW.user_id = NEW.tenant_id;
  END IF;
  IF NEW.tenant_id IS NULL AND NEW.user_id IS NOT NULL THEN
    SET NEW.tenant_id = NEW.user_id;
  END IF;
  IF NEW.tenant_id IS NULL AND NEW.user_id IS NOT NULL THEN
    SET NEW.tenant_id = NEW.user_id;
  END IF;
END$$
CREATE TRIGGER tr_bookings_before_update_sync_user
BEFORE UPDATE ON bookings
FOR EACH ROW
BEGIN
  IF NEW.tenant_id IS NULL AND NEW.tenant_id IS NOT NULL THEN
    SET NEW.tenant_id = NEW.tenant_id;
  END IF;
  IF NEW.tenant_id IS NULL AND NEW.tenant_id IS NOT NULL THEN
    SET NEW.tenant_id = NEW.tenant_id;
  END IF;
  IF NEW.user_id IS NULL AND NEW.tenant_id IS NOT NULL THEN
    SET NEW.user_id = NEW.tenant_id;
  END IF;
  IF NEW.tenant_id IS NULL AND NEW.user_id IS NOT NULL THEN
    SET NEW.tenant_id = NEW.user_id;
  END IF;
  IF NEW.tenant_id IS NULL AND NEW.user_id IS NOT NULL THEN
    SET NEW.tenant_id = NEW.user_id;
  END IF;
END$$
DELIMITER ;

