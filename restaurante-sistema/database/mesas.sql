USE restaurante_db;

-- Compatível com instalações existentes: conserva mesas.id e pedidos.id_mesa.
CREATE TABLE IF NOT EXISTS mesas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    numero VARCHAR(20) NOT NULL UNIQUE,
    status ENUM('livre','ocupada','fechamento') NOT NULL DEFAULT 'livre',
    ativa TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE mesas MODIFY numero VARCHAR(20) NOT NULL;
UPDATE mesas SET status='livre' WHERE status IS NULL;
ALTER TABLE mesas MODIFY status ENUM('livre','ocupada','fechamento') NOT NULL DEFAULT 'livre';
SET @coluna_ativa_existe := (SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema=DATABASE() AND table_name='mesas' AND column_name='ativa');
SET @sql_ativa := IF(@coluna_ativa_existe=0,
    'ALTER TABLE mesas ADD COLUMN ativa TINYINT(1) NOT NULL DEFAULT 1 AFTER status',
    'SELECT 1');
PREPARE stmt_ativa FROM @sql_ativa;
EXECUTE stmt_ativa;
DEALLOCATE PREPARE stmt_ativa;

-- Normaliza mesas numéricas antigas (1 -> 01) antes de inserir os exemplos.
UPDATE mesas SET numero=LPAD(numero,2,'0') WHERE numero REGEXP '^[0-9]{1,2}$';

CREATE TABLE IF NOT EXISTS tablet_dispositivos (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    token_hash CHAR(64) NOT NULL UNIQUE,
    mesa_id INT NOT NULL,
    expira_em DATETIME NOT NULL,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_tablet_dispositivo_mesa (mesa_id),
    INDEX idx_tablet_dispositivo_expira (expira_em),
    CONSTRAINT fk_tablet_dispositivo_mesa FOREIGN KEY (mesa_id) REFERENCES mesas(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A instalação atual já possui pedidos.id_mesa. Adiciona o vínculo apenas em schemas antigos que não o tenham.
SET @coluna_mesa_pedido_existe := (SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema=DATABASE() AND table_name='pedidos' AND column_name='id_mesa');
SET @sql_id_mesa := IF(@coluna_mesa_pedido_existe=0,
    'ALTER TABLE pedidos ADD COLUMN id_mesa INT NULL',
    'SELECT 1');
PREPARE stmt_id_mesa FROM @sql_id_mesa;
EXECUTE stmt_id_mesa;
DEALLOCATE PREPARE stmt_id_mesa;

SET @fk_mesa_pedido_existe := (SELECT COUNT(*) FROM information_schema.key_column_usage
    WHERE constraint_schema=DATABASE() AND table_name='pedidos' AND column_name='id_mesa'
      AND referenced_table_name='mesas' AND referenced_column_name='id');
SET @sql_fk_mesa_pedido := IF(@fk_mesa_pedido_existe=0,
    'ALTER TABLE pedidos ADD CONSTRAINT fk_pedido_mesa_dispositivo FOREIGN KEY (id_mesa) REFERENCES mesas(id) ON DELETE SET NULL',
    'SELECT 1');
PREPARE stmt_fk_mesa_pedido FROM @sql_fk_mesa_pedido;
EXECUTE stmt_fk_mesa_pedido;
DEALLOCATE PREPARE stmt_fk_mesa_pedido;

INSERT IGNORE INTO mesas (numero,status,ativa) VALUES
('01','livre',1),('02','livre',1),('03','livre',1),('04','livre',1),('05','livre',1),
('06','livre',1),('07','livre',1),('08','livre',1),('09','livre',1),('10','livre',1);

-- pedidos.id_mesa é a FK usada pelo sistema para manter os itens ligados à mesa configurada.
