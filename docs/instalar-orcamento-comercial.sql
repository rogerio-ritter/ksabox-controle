-- Selecione no phpMyAdmin o banco usado pelo sistema.
ALTER TABLE usuarios
    MODIFY COLUMN tipo ENUM('administrador','colaborador','comercial') NOT NULL DEFAULT 'administrador';

CREATE TABLE IF NOT EXISTS pre_orcamento_propostas_comerciais (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT NOT NULL,
    referencia CHAR(32) NOT NULL,
    dados JSON NOT NULL,
    total_centavos BIGINT UNSIGNED NOT NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    email_tentativa_em DATETIME NULL,
    email_enviado_em DATETIME NULL,
    UNIQUE KEY usuario_referencia (usuario_id, referencia),
    INDEX usuario_proposta (usuario_id, id),
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
