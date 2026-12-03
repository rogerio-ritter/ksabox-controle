-- Selecione o banco da aplicação no phpMyAdmin antes de importar.
-- A migração pode ser repetida e preserva valores já cadastrados.

SET @ksabox_sql = IF(
    EXISTS(SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios' AND COLUMN_NAME = 'telefone'),
    'SELECT 1',
    'ALTER TABLE usuarios ADD COLUMN telefone VARCHAR(30) NULL AFTER email'
);
PREPARE ksabox_alteracao FROM @ksabox_sql;
EXECUTE ksabox_alteracao;
DEALLOCATE PREPARE ksabox_alteracao;

SET @ksabox_sql = IF(
    EXISTS(SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'produtos' AND COLUMN_NAME = 'tipo_produto'),
    'SELECT 1',
    'ALTER TABLE produtos ADD COLUMN tipo_produto ENUM(''material'',''servico'') NOT NULL DEFAULT ''material'' AFTER especificacoes'
);
PREPARE ksabox_alteracao FROM @ksabox_sql;
EXECUTE ksabox_alteracao;
DEALLOCATE PREPARE ksabox_alteracao;

SET @ksabox_sql = IF(
    EXISTS(SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'produtos' AND COLUMN_NAME = 'disponivel_comercial'),
    'SELECT 1',
    'ALTER TABLE produtos ADD COLUMN disponivel_comercial TINYINT(1) NOT NULL DEFAULT 0 AFTER tipo_produto'
);
PREPARE ksabox_alteracao FROM @ksabox_sql;
EXECUTE ksabox_alteracao;
DEALLOCATE PREPARE ksabox_alteracao;

SET @ksabox_sql = IF(
    EXISTS(SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orcamentos' AND COLUMN_NAME = 'usuario_id'),
    'SELECT 1',
    'ALTER TABLE orcamentos ADD COLUMN usuario_id INT NULL AFTER tabela_preco_id'
);
PREPARE ksabox_alteracao FROM @ksabox_sql;
EXECUTE ksabox_alteracao;
DEALLOCATE PREPARE ksabox_alteracao;

SET @ksabox_sql = IF(
    EXISTS(SELECT 1 FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orcamentos' AND COLUMN_NAME = 'usuario_id'
             AND REFERENCED_TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME = 'usuarios'
             AND REFERENCED_COLUMN_NAME = 'id'),
    'SELECT 1',
    'ALTER TABLE orcamentos ADD CONSTRAINT fk_orcamentos_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE RESTRICT'
);
PREPARE ksabox_alteracao FROM @ksabox_sql;
EXECUTE ksabox_alteracao;
DEALLOCATE PREPARE ksabox_alteracao;

SET @ksabox_sql = NULL;
