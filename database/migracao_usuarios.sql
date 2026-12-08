USE restaurante_db;

CREATE TABLE IF NOT EXISTS usuarios (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(100) NOT NULL,
    login VARCHAR(60) NOT NULL UNIQUE,
    senha VARCHAR(255) NOT NULL,
    funcao ENUM('gerente', 'caixa', 'atendente') NOT NULL DEFAULT 'atendente',
    ativo TINYINT(1) NOT NULL DEFAULT 1,
    criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    atualizado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A senha inicial é TroqueEstaSenha@123. Altere-a após o primeiro acesso.
INSERT IGNORE INTO usuarios (nome, login, senha, funcao, ativo)
VALUES ('Gerente', 'gerente', '$2y$10$oY4x/BBTmRFYCgmlLvC.A.BZyfX2iHbZXJXuWnSUg08VBpO9kV/be', 'gerente', 1);
