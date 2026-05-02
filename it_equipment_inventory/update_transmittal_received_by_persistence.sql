ALTER TABLE transmittals ADD COLUMN received_by VARCHAR(150) DEFAULT NULL AFTER prepared_by;
ALTER TABLE transmittals ADD COLUMN from_site VARCHAR(100) DEFAULT NULL AFTER received_by;
