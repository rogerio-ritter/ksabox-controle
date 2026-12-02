-- Alternativa manual no phpMyAdmin. Selecione primeiro o banco da aplicação.
-- Compatível com MySQL 8.0 e MariaDB; pode ser repetido sem apagar dados.
-- A página orcamento/migracao.php faz a mesma verificação por PHP.
SET NAMES utf8mb4;
SET @ksabox_sql = IF(EXISTS(SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='pre_orcamento_contatos' AND COLUMN_NAME='cidade'), 'SELECT 1', 'ALTER TABLE pre_orcamento_contatos ADD COLUMN cidade VARCHAR(100) NULL');
PREPARE ksabox_coluna FROM @ksabox_sql;
EXECUTE ksabox_coluna;
DEALLOCATE PREPARE ksabox_coluna;
SET @ksabox_sql = IF(EXISTS(SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='pre_orcamento_contatos' AND COLUMN_NAME='uf'), 'SELECT 1', 'ALTER TABLE pre_orcamento_contatos ADD COLUMN uf CHAR(2) NULL');
PREPARE ksabox_coluna FROM @ksabox_sql;
EXECUTE ksabox_coluna;
DEALLOCATE PREPARE ksabox_coluna;
SET @ksabox_sql = IF(EXISTS(SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='pre_orcamento_contatos' AND COLUMN_NAME='como_conheceu'), 'SELECT 1', 'ALTER TABLE pre_orcamento_contatos ADD COLUMN como_conheceu VARCHAR(40) NULL');
PREPARE ksabox_coluna FROM @ksabox_sql;
EXECUTE ksabox_coluna;
DEALLOCATE PREPARE ksabox_coluna;
