-- Add passport column to supervisors table
ALTER TABLE supervisors
ADD COLUMN passport VARCHAR(255) DEFAULT NULL AFTER email,
ADD COLUMN phone VARCHAR(20) DEFAULT NULL AFTER passport,
ADD COLUMN department VARCHAR(100) DEFAULT NULL AFTER phone;
