<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/catalogo.php';

$pdo = db();
$pdo->exec('CREATE TABLE IF NOT EXISTS pre_orcamento_catalogo (
    id TINYINT UNSIGNED PRIMARY KEY,
    dados JSON NOT NULL,
    versao INT UNSIGNED NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');

$pdo->exec('CREATE TABLE IF NOT EXISTS pre_orcamento_contatos (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(254) NOT NULL UNIQUE,
    nome VARCHAR(100) NOT NULL,
    telefone VARCHAR(20) NOT NULL,
    consentimento_em DATETIME NOT NULL,
    consentimento_versao VARCHAR(20) NOT NULL,
    origem VARCHAR(20) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');

$pdo->exec('CREATE TABLE IF NOT EXISTS pre_orcamento_propostas (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    contato_id BIGINT UNSIGNED NOT NULL,
    sessao CHAR(32) NOT NULL,
    referencia CHAR(32) NOT NULL UNIQUE,
    dados JSON NOT NULL,
    total_centavos BIGINT UNSIGNED NOT NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    email_tentativa_em DATETIME NULL,
    email_enviado_em DATETIME NULL,
    FOREIGN KEY (contato_id) REFERENCES pre_orcamento_contatos(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');

$pdo->exec('CREATE TABLE IF NOT EXISTS pre_orcamento_limites (
    chave CHAR(64) PRIMARY KEY,
    total INT UNSIGNED NOT NULL,
    expira_em BIGINT UNSIGNED NOT NULL,
    INDEX (expira_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');

$stmt = $pdo->prepare('INSERT INTO pre_orcamento_catalogo (id, dados) VALUES (1, ?)
    ON DUPLICATE KEY UPDATE id = 1');
$stmt->execute([json_encode(atualizarFormatoPreOrcamento([]), JSON_THROW_ON_ERROR)]);

$registro = $pdo->query('SELECT dados, versao FROM pre_orcamento_catalogo WHERE id = 1')->fetch();
$catalogo = json_decode($registro['dados'], true, 512, JSON_THROW_ON_ERROR);
$atualizado = atualizarFormatoPreOrcamento($catalogo);
if ($atualizado !== $catalogo) {
    $stmt=$pdo->prepare('UPDATE pre_orcamento_catalogo SET dados=?, versao=versao+1 WHERE id=1 AND versao=?');
    $stmt->execute([json_encode($atualizado,JSON_THROW_ON_ERROR),(int)$registro['versao']]);
    if (!$stmt->rowCount()) { fwrite(STDERR,"O catálogo mudou. Execute novamente.\n"); exit(1); }
}
require_once __DIR__.'/migrar-contatos.php';
preOrcMigrarContatos($pdo);
require_once __DIR__.'/migrar-modulos.php';
preOrcMigrarModulos($pdo);
$pdo->exec(file_get_contents(__DIR__.'/../docs/instalar-orcamento-comercial.sql'));

echo "Catálogo do pré-orçamento disponível. Preços já cadastrados foram preservados.\n";
