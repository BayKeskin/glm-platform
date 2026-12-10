-- Görevli davet (Hocam'ın kararı, 2026-12-10): K-06'daki ekip davetine isteğe bağlı bir görev eklenir. Davet edilen
-- kişi hesabını açıp onayları verince (hesap etkin olunca) görev, daveti gönderenin adına ve RolesService'in bütün
-- kurallarıyla (18 yaş, editör/hakem çakışması, Üstad ve koordinatörü yalnız koordinatör verir) kendiliğinden verilir.
-- Verilemezse neden role_error'a yazılır ve K-06'da görünür; görev elle verilir.
ALTER TABLE `registration_invites`
  ADD COLUMN `role` VARCHAR(40) NULL,
  ADD COLUMN `role_language_code` VARCHAR(8) NULL,
  ADD COLUMN `role_season_scoped` BOOLEAN NOT NULL DEFAULT TRUE,
  ADD COLUMN `role_granted_at` DATETIME(6) NULL,
  ADD COLUMN `role_error` VARCHAR(500) NULL;
