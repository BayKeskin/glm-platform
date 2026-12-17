-- Tefrika önerisi §11: Serbest Yol'da her düzey için bir "Keşif Ödülü". Ödül türleri kümesine 'discovery' eklenir.
ALTER TABLE `awards` DROP CONSTRAINT `awards_kind_check`;
ALTER TABLE `awards` ADD CONSTRAINT `awards_kind_check` CHECK ((`kind` IN ('first', 'second', 'third', 'readers_choice', 'discovery')));
