-- ============================================================
-- EvoFit - Migracao 001: modelo multi-academia
-- ============================================================
-- Para bancos criados ANTES do modelo multi-academia (instalacao nova
-- usa apenas database/schema.sql).
--
-- O que faz:
--   1. cria a tabela `academias`;
--   2. cria a academia padrao "Academia Principal" (somente se ainda
--      nao existir nenhuma academia);
--   3. adiciona academia_id (inicialmente NULL) em usuarios, alunos,
--      planos e exercicios e preenche os registros existentes com a
--      academia padrao;
--   4. so entao aplica NOT NULL, indices e chaves estrangeiras;
--   5. troca a unicidade do CPF (global -> por academia).
--
-- Nenhum dado e apagado. O script pode ser executado mais de uma vez
-- (usa IF NOT EXISTS / IF EXISTS do MariaDB).
--
-- ATENCAO: comandos de estrutura (ALTER TABLE) nao sao transacionais
-- no MySQL/MariaDB. Faca um backup do banco antes de executar:
--   mysqldump -uroot --databases evfit > evfit_backup.sql
-- ============================================================

USE evfit;

-- 1. Tabela de academias (mesma definicao de schema.sql)
CREATE TABLE IF NOT EXISTS academias (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nome            VARCHAR(150) NOT NULL,
    cnpj            VARCHAR(18) NULL,
    email           VARCHAR(150) NULL,
    telefone        VARCHAR(20) NULL,
    endereco        VARCHAR(255) NULL,
    status          ENUM('ativa', 'inativa') NOT NULL DEFAULT 'ativa',
    data_cadastro   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    UNIQUE KEY uq_academias_cnpj (cnpj)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Academia padrao para os dados ja existentes
INSERT INTO academias (nome, status)
SELECT 'Academia Principal', 'ativa'
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM academias);

SET @academia_padrao = (SELECT MIN(id) FROM academias);

-- 3. Colunas academia_id (NULL ate o preenchimento)
ALTER TABLE usuarios   ADD COLUMN IF NOT EXISTS academia_id INT UNSIGNED NULL AFTER id;
ALTER TABLE alunos     ADD COLUMN IF NOT EXISTS academia_id INT UNSIGNED NULL AFTER id;
ALTER TABLE planos     ADD COLUMN IF NOT EXISTS academia_id INT UNSIGNED NULL AFTER id;
ALTER TABLE exercicios ADD COLUMN IF NOT EXISTS academia_id INT UNSIGNED NULL AFTER id;

UPDATE usuarios   SET academia_id = @academia_padrao WHERE academia_id IS NULL;
UPDATE alunos     SET academia_id = @academia_padrao WHERE academia_id IS NULL;
UPDATE planos     SET academia_id = @academia_padrao WHERE academia_id IS NULL;
UPDATE exercicios SET academia_id = @academia_padrao WHERE academia_id IS NULL;

-- 4. NOT NULL, indices e chaves estrangeiras
ALTER TABLE usuarios
    MODIFY academia_id INT UNSIGNED NOT NULL,
    ADD INDEX IF NOT EXISTS idx_usuarios_academia (academia_id, perfil, status),
    ADD CONSTRAINT fk_usuarios_academia
        FOREIGN KEY IF NOT EXISTS (academia_id) REFERENCES academias(id)
        ON DELETE RESTRICT ON UPDATE CASCADE;

ALTER TABLE planos
    MODIFY academia_id INT UNSIGNED NOT NULL,
    ADD INDEX IF NOT EXISTS idx_planos_academia (academia_id, status),
    ADD CONSTRAINT fk_planos_academia
        FOREIGN KEY IF NOT EXISTS (academia_id) REFERENCES academias(id)
        ON DELETE RESTRICT ON UPDATE CASCADE;

ALTER TABLE exercicios
    MODIFY academia_id INT UNSIGNED NOT NULL,
    ADD INDEX IF NOT EXISTS idx_exercicios_academia (academia_id),
    ADD CONSTRAINT fk_exercicios_academia
        FOREIGN KEY IF NOT EXISTS (academia_id) REFERENCES academias(id)
        ON DELETE RESTRICT ON UPDATE CASCADE;

-- 5. Alunos: CPF passa a ser unico por academia. O novo indice unico e
-- criado antes de remover o antigo, para o CPF nunca ficar sem
-- protecao de unicidade durante a migracao.
ALTER TABLE alunos
    MODIFY academia_id INT UNSIGNED NOT NULL,
    ADD UNIQUE INDEX IF NOT EXISTS uq_alunos_academia_cpf (academia_id, cpf),
    ADD INDEX IF NOT EXISTS idx_alunos_academia_status (academia_id, status),
    ADD CONSTRAINT fk_alunos_academia
        FOREIGN KEY IF NOT EXISTS (academia_id) REFERENCES academias(id)
        ON DELETE RESTRICT ON UPDATE CASCADE;

ALTER TABLE alunos DROP INDEX IF EXISTS uq_alunos_cpf;
