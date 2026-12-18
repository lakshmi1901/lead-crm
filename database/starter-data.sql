-- Lead CRM: starter rows. Run this AFTER schema.sql, on the same database.
-- No sample data: there are no places, platforms, courses, editors, CTA options, campaigns or leads.
-- Add your own from Settings after you sign in.
-- Only the first sign-in account is created, because without it nobody can log in.

-- First sign-in: admin@vebbox.in / admin123
-- Importing this again resets that account's password to admin123.
-- CHANGE THIS PASSWORD the moment you sign in (menu > Change password).
INSERT INTO users (name, email, phone, password_hash, role, is_active, created_at) VALUES
  ('Super admin', 'admin@vebbox.in', NULL, '$2y$10$MHuswPvb3iE87rKiH56TG.F/zzLLdajsirUCd69FnpNs5Itx4GPZy', 'super_admin', 1, NOW())
ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash), role = 'super_admin', is_active = 1;
-- Clear any sign-in lock left from earlier wrong tries
DELETE FROM login_attempts;
