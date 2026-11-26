-- Primeira instalacao do pre-orcamento Ksabox.
-- No phpMyAdmin, selecione o banco ja usado pela aplicacao antes de importar.
-- Cria as tabelas do modulo e preserva o catalogo se ele ja existir.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS pre_orcamento_catalogo (
    id TINYINT UNSIGNED PRIMARY KEY,
    dados JSON NOT NULL,
    versao INT UNSIGNED NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS pre_orcamento_contatos (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(254) NOT NULL UNIQUE,
    nome VARCHAR(100) NOT NULL,
    telefone VARCHAR(20) NOT NULL,
    consentimento_em DATETIME NOT NULL,
    consentimento_versao VARCHAR(20) NOT NULL,
    origem VARCHAR(20) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS pre_orcamento_propostas (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS pre_orcamento_limites (
    chave CHAR(64) PRIMARY KEY,
    total INT UNSIGNED NOT NULL,
    expira_em BIGINT UNSIGNED NOT NULL,
    INDEX (expira_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO pre_orcamento_catalogo (id, dados) VALUES (1,
    '{"itens":{"la":{"grupo":"parede","nome":"Isopainel de lã de rocha 75 mm","ativo":true,"precos":{"18":[38100,36800,35500,34200],"27":[38100,36800,35500,34200]}},"pir":{"grupo":"parede","nome":"Isopainel PIR 50 mm","ativo":true,"precos":{"18":[19812,19136,18460,17784],"27":[19812,19136,18460,17784]}},"piso":{"grupo":"piso","nome":"Piso SPC 4 mm + manta IXPE 1 mm","ativo":true,"precos":{"18":[12800,12467,12133,11800],"27":[12800,12467,12133,11800]}},"forro":{"grupo":"forro","nome":"Forro PVC amadeirado","ativo":true,"precos":{"18":[5060,4913,4767,4620],"27":[5060,4913,4767,4620]}},"esquadrias":{"grupo":"esquadrias","nome":"Esquadrias de vidro instaladas","ativo":true,"precos":{"18":[590000,547333,504667,462000],"27":[730000,684000,638000,592000]}},"montagem":{"grupo":"montagem","nome":"Montagem da estrutura e içamento","ativo":true,"precos":{"18":[795000,761667,728333,695000],"27":[1192500,1142500,1092500,1042500]}},"eletrica":{"grupo":"eletrica","nome":"Elétrica instalada","ativo":true,"precos":{"18":[160000,146667,133333,120000],"27":[160000,146667,133333,120000]}},"hidraulica":{"grupo":"hidraulica","nome":"Hidráulica instalada","ativo":true,"precos":{"18":[120000,110000,100000,90000],"27":[120000,110000,100000,90000]}},"banheiro":{"grupo":"banheiro","nome":"Banheiro instalado","ativo":true,"precos":{"18":[345200,317967,290733,263500],"27":[345200,317967,290733,263500]}}},"fretes":{"SC":{"tipo":"modulo","precos":[100000,75000,50000,25000]},"outros":{"tipo":"cotar","precos":null}},"chassis":{"padrao":{"nome":"Chassi padrão","ativo":true,"precos":{"18":[2551900,2501000,2450100,2399200],"27":[4090908,4009311,3927714,3846118]}}},"nome_tabela":"11-2026"}'
) ON DUPLICATE KEY UPDATE id = 1;
