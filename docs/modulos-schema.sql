CREATE TABLE IF NOT EXISTS pre_orcamento_migracoes (
    versao VARCHAR(40) PRIMARY KEY, aplicado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS pre_orcamento_tipos_modulo (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, nome VARCHAR(100) NOT NULL,
    piso INT UNSIGNED NOT NULL, parede INT UNSIGNED NOT NULL,
    ordem INT NOT NULL DEFAULT 0, ativo TINYINT(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS pre_orcamento_unidades_preco (
    id VARCHAR(32) PRIMARY KEY, nome VARCHAR(100) NOT NULL, sigla VARCHAR(20) NOT NULL,
    base ENUM('modulo','piso','parede') NOT NULL, ativo TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS pre_orcamento_categorias (
    id VARCHAR(32) PRIMARY KEY, nome VARCHAR(100) NOT NULL, unidade_id VARCHAR(32) NOT NULL,
    selecao ENUM('unica','multipla') NOT NULL DEFAULT 'unica', ordem INT NOT NULL DEFAULT 0,
    ativo TINYINT(1) NOT NULL DEFAULT 1,
    FOREIGN KEY (unidade_id) REFERENCES pre_orcamento_unidades_preco(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS pre_orcamento_itens (
    id VARCHAR(32) PRIMARY KEY, nome VARCHAR(160) NOT NULL, categoria_id VARCHAR(32) NOT NULL,
    ativo TINYINT(1) NOT NULL DEFAULT 1,
    FOREIGN KEY (categoria_id) REFERENCES pre_orcamento_categorias(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS pre_orcamento_chassis (
    id VARCHAR(32) PRIMARY KEY, nome VARCHAR(160) NOT NULL, ativo TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
ALTER TABLE pre_orcamento_itens MODIFY COLUMN nome VARCHAR(160) NOT NULL;
ALTER TABLE pre_orcamento_chassis MODIFY COLUMN nome VARCHAR(160) NOT NULL;
CREATE TABLE IF NOT EXISTS pre_orcamento_item_precos (
    componente_id VARCHAR(32) NOT NULL, tipo_id INT UNSIGNED NOT NULL, faixa TINYINT UNSIGNED NOT NULL,
    centavos BIGINT UNSIGNED NOT NULL, PRIMARY KEY(componente_id,tipo_id,faixa),
    FOREIGN KEY (componente_id) REFERENCES pre_orcamento_itens(id),
    FOREIGN KEY (tipo_id) REFERENCES pre_orcamento_tipos_modulo(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS pre_orcamento_chassi_precos (
    componente_id VARCHAR(32) NOT NULL, tipo_id INT UNSIGNED NOT NULL, faixa TINYINT UNSIGNED NOT NULL,
    centavos BIGINT UNSIGNED NOT NULL, PRIMARY KEY(componente_id,tipo_id,faixa),
    FOREIGN KEY (componente_id) REFERENCES pre_orcamento_chassis(id),
    FOREIGN KEY (tipo_id) REFERENCES pre_orcamento_tipos_modulo(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
