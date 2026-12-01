-- Garante itens_pedido.observacao VARCHAR(255) em bancos já existentes.
-- Pode ser executado mais de uma vez no MySQL/MariaDB.
DELIMITER //
DROP PROCEDURE IF EXISTS migrar_observacao_item//
CREATE PROCEDURE migrar_observacao_item()
BEGIN
    IF NOT EXISTS (
        SELECT 1
        FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'itens_pedido'
          AND COLUMN_NAME = 'observacao'
    ) THEN
        ALTER TABLE itens_pedido
            ADD COLUMN observacao VARCHAR(255) NULL DEFAULT NULL AFTER preco_unitario;
    ELSE
        ALTER TABLE itens_pedido
            MODIFY COLUMN observacao VARCHAR(255) NULL DEFAULT NULL;
    END IF;
END//
DELIMITER ;

CALL migrar_observacao_item();
DROP PROCEDURE migrar_observacao_item;
