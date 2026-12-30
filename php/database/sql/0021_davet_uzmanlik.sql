-- Davette uzmanlık alanı (Hocam'ın kararı, 2026-12-30): görevli davete (göç 0008) uzmanlık etiketleri de yazılır; görev
-- verilirken staff_roles.specialties'e geçer. Değer, specialty_tags kodlarının JSON dizisidir; NULL = uzmanlık yok.
ALTER TABLE `registration_invites` ADD COLUMN `role_specialties` JSON NULL;
