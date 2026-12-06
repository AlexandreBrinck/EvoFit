-- ============================================================
-- EvoFit - Migracao 003: geracao automatica e cancelamento de mensalidades
-- ============================================================
-- Adiciona em `mensalidades`:
--   - ciclo_inicio: inicio do ciclo do plano coberto por uma cobranca
--     gerada automaticamente (NULL nas cobrancas lancadas manualmente).
--     O indice unico (aluno_plano_id, ciclo_inicio) impede que a geracao
--     automatica crie a mesma cobranca duas vezes;
--   - motivo_cancelamento, data_cancelamento e cancelado_por: registro do
--     cancelamento (motivo obrigatorio na aplicacao).
-- As mensalidades ja existentes ficam como manuais (ciclo_inicio NULL).
-- Nenhum dado e apagado. Pode ser executado mais de uma vez.
--
-- Faca um backup antes de executar:
--   mysqldump -uroot --databases evfit > evfit_backup.sql
-- ============================================================

USE evfit;

ALTER TABLE mensalidades
    ADD COLUMN IF NOT EXISTS ciclo_inicio DATE NULL
        COMMENT 'Inicio do ciclo do plano (somente cobrancas geradas automaticamente)' AFTER data_vencimento,
    ADD COLUMN IF NOT EXISTS motivo_cancelamento VARCHAR(255) NULL AFTER data_criacao,
    ADD COLUMN IF NOT EXISTS data_cancelamento DATETIME NULL AFTER motivo_cancelamento,
    ADD COLUMN IF NOT EXISTS cancelado_por INT UNSIGNED NULL AFTER data_cancelamento,
    ADD UNIQUE INDEX IF NOT EXISTS uq_mensalidades_ciclo (aluno_plano_id, ciclo_inicio),
    ADD INDEX IF NOT EXISTS idx_mensalidades_cancelado_por (cancelado_por),
    ADD CONSTRAINT fk_mensalidades_cancelado_por
        FOREIGN KEY IF NOT EXISTS (cancelado_por) REFERENCES usuarios(id)
        ON DELETE SET NULL ON UPDATE CASCADE;
