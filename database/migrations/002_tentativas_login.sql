-- ============================================================
-- EvoFit - Migracao 002: limite de tentativas de login e cadastro
-- ============================================================
-- Cria a tabela tentativas_login (mesma definicao de schema.sql).
-- Nao altera nenhuma tabela existente. Pode ser executado mais de uma vez.
-- ============================================================

USE evfit;

-- Tentativas de login e de cadastro de academia, usadas para limitar
-- ataques de forca bruta e criacao de contas em massa
-- (includes/limite_tentativas.php). Nao tem academia_id: a tentativa
-- acontece antes de existir uma sessao. O e-mail e o informado no
-- formulario (pode nem existir no sistema). Registros com mais de um dia
-- sao apagados automaticamente pela aplicacao.
CREATE TABLE IF NOT EXISTS tentativas_login (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tipo            ENUM('login', 'cadastro') NOT NULL,
    email           VARCHAR(150) NULL,
    ip              VARCHAR(45) NOT NULL COMMENT 'IPv4 ou IPv6 (REMOTE_ADDR)',
    data_hora       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    sucesso         TINYINT(1) NOT NULL DEFAULT 0,

    KEY idx_tentativas_email (tipo, email, data_hora),
    KEY idx_tentativas_ip (tipo, ip, data_hora),
    KEY idx_tentativas_data (data_hora)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
