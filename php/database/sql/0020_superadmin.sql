-- Süperadmin rolü (Hocam'ın kararı, 2026-12-28). Bütün yönetim ekranlarını ve Kullanıcılar panelini (K-22) kapsar.
-- Hesap göçle açılmaz ve adres depoya yazılmaz: ilk süperadmin /kurulum ekranından, .env'deki QLM_SUPERADMIN_EMAIL
-- adresiyle açılır; sonrakileri yalnızca bir süperadmin verir.
-- Panelden aynı adla yetkisiz bir rol eklenmişse sahipleri kendiliğinden tam yetki kazanmasın: önce görev ve davetler boşalır.
UPDATE `staff_roles` SET `revoked_at` = UTC_TIMESTAMP(6), `revoke_reason` = 'Süperadmin rolü yetkili hale geldi (göç 0020)'
  WHERE `role` = 'superadmin' AND `revoked_at` IS NULL;
UPDATE `registration_invites` SET `role` = NULL WHERE `role` = 'superadmin';
INSERT INTO `role_definitions` (`code`, `name`, `is_system`, `sort_order`) VALUES ('superadmin', 'Süperadmin', TRUE, 5)
  ON DUPLICATE KEY UPDATE `code` = 'superadmin', `name` = 'Süperadmin', `is_system` = TRUE, `sort_order` = 5;
