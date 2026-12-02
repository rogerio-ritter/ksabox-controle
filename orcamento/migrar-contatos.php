<?php
// INFORMATION_SCHEMA + ADD COLUMN funciona tanto no MySQL 8 quanto no MariaDB.
function preOrcMigrarContatos(PDO $pdo): void
{
    $colunas=$pdo->query("SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='pre_orcamento_contatos'")->fetchAll(PDO::FETCH_COLUMN);
    if (!$colunas) throw new RuntimeException('Instale as tabelas do pré-orçamento antes de atualizar os contatos.');
    foreach (['cidade'=>'VARCHAR(100) NULL','uf'=>'CHAR(2) NULL','como_conheceu'=>'VARCHAR(40) NULL'] as $nome=>$definicao) {
        if (!in_array($nome,$colunas,true)) $pdo->exec('ALTER TABLE pre_orcamento_contatos ADD COLUMN '.$nome.' '.$definicao);
    }
}
