-- ============================================================
-- EvoFit - Dados de demonstracao (Academia Teste A e Academia Teste B)
-- ============================================================
-- Duas academias completas para testes e apresentacao: usuarios, alunos,
-- planos, mensalidades (em dia, pendentes, vencidas e uma cancelada),
-- pagamentos (inclusive parciais), exercicios, treinos com historico,
-- avaliacoes com medidas e frequencia. Gerado em 05/12/2026 a partir do banco
-- de desenvolvimento por database/scripts/gerar_demo.php (rode o script de
-- novo para atualizar este arquivo; nao edite os INSERTs a mao).
--
-- PRE-REQUISITO: o banco ja deve ter a estrutura atual - importe antes o
-- database/schema.sql (banco novo) ou aplique as migracoes (banco antigo).
--
-- COMO IMPORTAR
--   phpMyAdmin: selecione o banco "evfit" na lista da esquerda, aba
--     "Importar", escolha este arquivo (database/demo.sql) e clique em
--     "Importar"/"Executar".
--   Linha de comando (na pasta do projeto):
--     C:\xampp\mysql\bin\mysql.exe -uroot --default-character-set=utf8mb4 < database\demo.sql
--
-- CONTAS DE TESTE (todas com a senha TesteEvo2026)
--   admin@academia-teste-a.example       recepcao@academia-teste-a.example
--   instrutor@academia-teste-a.example   (e as mesmas com academia-teste-b)
--
-- SEGURANCA DA IMPORTACAO
--   - Se o banco ja tiver uma academia chamada "Academia Teste A" ou
--     "Academia Teste B", a importacao para logo no inicio com o erro
--     "CONSTRAINT `ERRO_academias_de_teste_ja_existem` failed" e nada e
--     gravado.
--   - Todos os registros sao gravados em uma unica transacao: se qualquer
--     comando falhar, nada fica gravado.
--   - Os ids nao sao fixos: cada registro recebe um id novo e as ligacoes
--     entre tabelas sao refeitas por variaveis. Assim o arquivo pode ser
--     importado tambem em um banco que ja tenha outras academias.
--   - Os e-mails dos usuarios sao unicos no sistema: se algum ja existir,
--     a importacao falha e nada e gravado.
--   - Para remover estes dados depois: database/scripts/remover_academias_teste.sql
--
-- Registros incluidos:
--   academias              2
--   usuarios               6
--   alunos                 7
--   planos                 3
--   exercicios             3
--   aluno_planos           5
--   mensalidades           9
--   pagamentos             8
--   treinos                4
--   treino_exercicios      5
--   avaliacoes_fisicas     5
--   avaliacao_medidas      9
--   frequencia             9
-- ============================================================

USE evfit;

-- Verificacao: interrompe a importacao (erro de CONSTRAINT, com a mensagem
-- abaixo) se as academias de teste ja existirem.
DROP TEMPORARY TABLE IF EXISTS verificacao_demo;
CREATE TEMPORARY TABLE verificacao_demo (
    academias_de_teste_existentes INT NOT NULL,
    CONSTRAINT `ERRO_academias_de_teste_ja_existem`
        CHECK (academias_de_teste_existentes = 0)
);
INSERT INTO verificacao_demo
SELECT COUNT(*) FROM academias WHERE nome IN ('Academia Teste A', 'Academia Teste B');
DROP TEMPORARY TABLE verificacao_demo;

START TRANSACTION;

-- academias (2)
INSERT INTO academias (nome, cnpj, email, telefone, endereco, status, data_cadastro) VALUES ('Academia Teste A', '11.222.333/0001-81', 'contato@academia-teste-a.example', '(51) 3333-1111', 'Rua de Teste A, 100', 'ativa', '2026-12-04 00:20:47');
SET @acad_2 = LAST_INSERT_ID();
INSERT INTO academias (nome, cnpj, email, telefone, endereco, status, data_cadastro) VALUES ('Academia Teste B', '12.ABC.345/01DE-35', 'contato@academia-teste-b.example', '(51) 3333-2222', 'Rua de Teste B, 200', 'ativa', '2026-12-04 00:20:48');
SET @acad_3 = LAST_INSERT_ID();

-- usuarios (6)
INSERT INTO usuarios (academia_id, nome, email, senha_hash, perfil, status, data_cadastro, ultimo_login) VALUES (@acad_2, 'Admin Teste A', 'admin@academia-teste-a.example', '$2y$10$RxCg/PmsErpwi1Ltu22PZ.FAMzqM2.iHpJKM/yjddd86R/i80bXP2', 'admin', 'ativo', '2026-12-04 00:20:47', '2026-12-05 20:05:25');
SET @usu_7 = LAST_INSERT_ID();
INSERT INTO usuarios (academia_id, nome, email, senha_hash, perfil, status, data_cadastro, ultimo_login) VALUES (@acad_3, 'Admin Teste B', 'admin@academia-teste-b.example', '$2y$10$r/BArIHQc4QlxTJK3fxrd.2djwxs60Ha6jcu/QeQmC1rz9ChkgEKu', 'admin', 'ativo', '2026-12-04 00:20:48', '2026-12-05 20:00:55');
SET @usu_8 = LAST_INSERT_ID();
INSERT INTO usuarios (academia_id, nome, email, senha_hash, perfil, status, data_cadastro, ultimo_login) VALUES (@acad_2, 'Recepcionista Teste A', 'recepcao@academia-teste-a.example', '$2y$10$4gaWuOVA3Uh13ED5tDPYw.LipVkHSrgxHnYOf2cd.d9CfPhrie10C', 'recepcionista', 'ativo', '2026-12-04 00:21:22', '2026-12-05 20:00:54');
SET @usu_9 = LAST_INSERT_ID();
INSERT INTO usuarios (academia_id, nome, email, senha_hash, perfil, status, data_cadastro, ultimo_login) VALUES (@acad_2, 'Instrutor Teste A', 'instrutor@academia-teste-a.example', '$2y$10$eUQon5T3v23GyrUZS5TWQOUrMtr2iHBrZhXNxYNAHpcRTb6omOQiS', 'instrutor', 'ativo', '2026-12-04 00:21:22', '2026-12-05 20:00:54');
SET @usu_10 = LAST_INSERT_ID();
INSERT INTO usuarios (academia_id, nome, email, senha_hash, perfil, status, data_cadastro, ultimo_login) VALUES (@acad_3, 'Recepcionista Teste B', 'recepcao@academia-teste-b.example', '$2y$10$Faarx8AWVqZE7DjIf9V9S.eAeIoFPvVKEeqdUY4YJOBedGzsF8qjy', 'recepcionista', 'ativo', '2026-12-04 00:21:22', '2026-12-05 20:00:56');
SET @usu_11 = LAST_INSERT_ID();
INSERT INTO usuarios (academia_id, nome, email, senha_hash, perfil, status, data_cadastro, ultimo_login) VALUES (@acad_3, 'Instrutor Teste B', 'instrutor@academia-teste-b.example', '$2y$10$44cU0BZ2cYFUyMscBrnhJOnOhAOo8hGQJXq090cAlBquft7DkHGdO', 'instrutor', 'ativo', '2026-12-04 00:21:22', '2026-12-05 20:00:56');
SET @usu_12 = LAST_INSERT_ID();

-- alunos (7)
INSERT INTO alunos (academia_id, nome_completo, cpf, telefone, email, data_nascimento, endereco, foto, contato_emergencia_nome, contato_emergencia_telefone, status, observacoes, data_cadastro, cadastrado_por) VALUES (@acad_2, 'Aluno Teste A1 - Bruno Lima', '548.617.700-33', '(51) 99999-1001', 'bruno.a1@teste.example', '1995-03-10', NULL, NULL, NULL, NULL, 'ativo', 'Cadastro de teste', '2026-12-04 23:50:55', @usu_9);
SET @aluno_3 = LAST_INSERT_ID();
INSERT INTO alunos (academia_id, nome_completo, cpf, telefone, email, data_nascimento, endereco, foto, contato_emergencia_nome, contato_emergencia_telefone, status, observacoes, data_cadastro, cadastrado_por) VALUES (@acad_2, 'Aluno Teste A2 - Carla Souza', '973.442.873-07', '(51) 99999-1002', 'carla.a2@teste.example', '1990-07-22', NULL, NULL, NULL, NULL, 'ativo', 'Cadastro de teste', '2026-12-04 23:50:55', @usu_9);
SET @aluno_4 = LAST_INSERT_ID();
INSERT INTO alunos (academia_id, nome_completo, cpf, telefone, email, data_nascimento, endereco, foto, contato_emergencia_nome, contato_emergencia_telefone, status, observacoes, data_cadastro, cadastrado_por) VALUES (@acad_2, 'Aluno Teste A3 - Diego Rocha', '111.444.777-35', '(51) 99999-1033', 'diego.a3@teste.example', '1988-11-05', NULL, NULL, NULL, NULL, 'inativo', 'Cadastro de teste', '2026-12-04 23:50:55', @usu_9);
SET @aluno_5 = LAST_INSERT_ID();
INSERT INTO alunos (academia_id, nome_completo, cpf, telefone, email, data_nascimento, endereco, foto, contato_emergencia_nome, contato_emergencia_telefone, status, observacoes, data_cadastro, cadastrado_por) VALUES (@acad_3, 'Aluno Teste B1 - Elisa Prado', '548.617.700-33', '(51) 98888-2001', 'elisa.b1@teste.example', '1999-01-15', NULL, NULL, NULL, NULL, 'ativo', 'Cadastro de teste', '2026-12-04 23:50:55', @usu_11);
SET @aluno_6 = LAST_INSERT_ID();
INSERT INTO alunos (academia_id, nome_completo, cpf, telefone, email, data_nascimento, endereco, foto, contato_emergencia_nome, contato_emergencia_telefone, status, observacoes, data_cadastro, cadastrado_por) VALUES (@acad_3, 'Aluno Teste B2 - Fabio Nunes', '897.691.038-96', '(51) 98888-2002', 'fabio.b2@teste.example', '1985-09-30', NULL, NULL, NULL, NULL, 'ativo', 'Cadastro de teste', '2026-12-04 23:50:55', @usu_11);
SET @aluno_7 = LAST_INSERT_ID();
INSERT INTO alunos (academia_id, nome_completo, cpf, telefone, email, data_nascimento, endereco, foto, contato_emergencia_nome, contato_emergencia_telefone, status, observacoes, data_cadastro, cadastrado_por) VALUES (@acad_2, 'Aluno Teste A4 - Gabriel Martins', '697.143.558-34', '(51) 99999-1004', 'gabriel.a4@teste.example', '1998-04-12', NULL, NULL, NULL, NULL, 'ativo', 'Cadastro de teste (fluxo financeiro)', '2026-12-05 01:21:47', @usu_9);
SET @aluno_8 = LAST_INSERT_ID();
INSERT INTO alunos (academia_id, nome_completo, cpf, telefone, email, data_nascimento, endereco, foto, contato_emergencia_nome, contato_emergencia_telefone, status, observacoes, data_cadastro, cadastrado_por) VALUES (@acad_2, 'Aluno Teste A5 - Helena Costa', '890.340.781-40', '(51) 99999-1005', 'helena.a5@teste.example', '1993-08-30', NULL, NULL, NULL, NULL, 'ativo', 'Cadastro de teste (geracao automatica)', '2026-12-05 01:22:58', @usu_9);
SET @aluno_9 = LAST_INSERT_ID();

-- planos (3)
INSERT INTO planos (academia_id, nome, descricao, valor, duracao_dias, status) VALUES (@acad_2, 'Plano Mensal Teste A', 'Plano de teste', '120.00', '30', 'ativo');
SET @plano_4 = LAST_INSERT_ID();
INSERT INTO planos (academia_id, nome, descricao, valor, duracao_dias, status) VALUES (@acad_2, 'Plano Trimestral Teste A', 'Plano de teste', '330.00', '90', 'ativo');
SET @plano_5 = LAST_INSERT_ID();
INSERT INTO planos (academia_id, nome, descricao, valor, duracao_dias, status) VALUES (@acad_3, 'Plano Mensal Teste B', 'Plano de teste', '99.90', '30', 'ativo');
SET @plano_6 = LAST_INSERT_ID();

-- exercicios (3)
INSERT INTO exercicios (academia_id, nome, grupo_muscular, descricao) VALUES (@acad_2, 'Supino reto (Teste A)', 'Peito', 'Barra livre');
SET @exer_14 = LAST_INSERT_ID();
INSERT INTO exercicios (academia_id, nome, grupo_muscular, descricao) VALUES (@acad_2, 'Agachamento livre (Teste A)', 'Pernas', NULL);
SET @exer_15 = LAST_INSERT_ID();
INSERT INTO exercicios (academia_id, nome, grupo_muscular, descricao) VALUES (@acad_3, 'Remada curvada (Teste B)', 'Costas', NULL);
SET @exer_16 = LAST_INSERT_ID();

-- aluno_planos (5)
INSERT INTO aluno_planos (aluno_id, plano_id, data_inicio, data_fim, status) VALUES (@aluno_3, @plano_4, '2026-10-05', NULL, 'ativo');
SET @ap_4 = LAST_INSERT_ID();
INSERT INTO aluno_planos (aluno_id, plano_id, data_inicio, data_fim, status) VALUES (@aluno_4, @plano_5, '2026-11-01', NULL, 'ativo');
SET @ap_5 = LAST_INSERT_ID();
INSERT INTO aluno_planos (aluno_id, plano_id, data_inicio, data_fim, status) VALUES (@aluno_6, @plano_6, '2026-11-10', NULL, 'ativo');
SET @ap_6 = LAST_INSERT_ID();
INSERT INTO aluno_planos (aluno_id, plano_id, data_inicio, data_fim, status) VALUES (@aluno_8, @plano_4, '2026-11-20', NULL, 'ativo');
SET @ap_7 = LAST_INSERT_ID();
INSERT INTO aluno_planos (aluno_id, plano_id, data_inicio, data_fim, status) VALUES (@aluno_9, @plano_5, '2026-10-01', NULL, 'ativo');
SET @ap_8 = LAST_INSERT_ID();

-- mensalidades (9)
INSERT INTO mensalidades (aluno_plano_id, valor, competencia, data_vencimento, ciclo_inicio, status, data_criacao, motivo_cancelamento, data_cancelamento, cancelado_por) VALUES (@ap_4, '120.00', '2026-10-01', '2026-10-05', NULL, 'em_dia', '2026-12-04 23:50:57', NULL, NULL, NULL);
SET @mens_24 = LAST_INSERT_ID();
INSERT INTO mensalidades (aluno_plano_id, valor, competencia, data_vencimento, ciclo_inicio, status, data_criacao, motivo_cancelamento, data_cancelamento, cancelado_por) VALUES (@ap_4, '120.00', '2026-11-01', '2026-11-04', NULL, 'vencida', '2026-12-04 23:50:57', NULL, NULL, NULL);
SET @mens_25 = LAST_INSERT_ID();
INSERT INTO mensalidades (aluno_plano_id, valor, competencia, data_vencimento, ciclo_inicio, status, data_criacao, motivo_cancelamento, data_cancelamento, cancelado_por) VALUES (@ap_4, '120.00', '2026-12-01', '2026-12-06', NULL, 'pendente', '2026-12-04 23:50:57', NULL, NULL, NULL);
SET @mens_26 = LAST_INSERT_ID();
INSERT INTO mensalidades (aluno_plano_id, valor, competencia, data_vencimento, ciclo_inicio, status, data_criacao, motivo_cancelamento, data_cancelamento, cancelado_por) VALUES (@ap_5, '330.00', '2026-11-01', '2026-11-01', NULL, 'em_dia', '2026-12-04 23:50:57', NULL, NULL, NULL);
SET @mens_27 = LAST_INSERT_ID();
INSERT INTO mensalidades (aluno_plano_id, valor, competencia, data_vencimento, ciclo_inicio, status, data_criacao, motivo_cancelamento, data_cancelamento, cancelado_por) VALUES (@ap_6, '99.90', '2026-11-01', '2026-11-10', NULL, 'em_dia', '2026-12-04 23:50:57', NULL, NULL, NULL);
SET @mens_28 = LAST_INSERT_ID();
INSERT INTO mensalidades (aluno_plano_id, valor, competencia, data_vencimento, ciclo_inicio, status, data_criacao, motivo_cancelamento, data_cancelamento, cancelado_por) VALUES (@ap_6, '99.90', '2026-12-01', '2026-12-10', NULL, 'pendente', '2026-12-04 23:50:57', NULL, NULL, NULL);
SET @mens_29 = LAST_INSERT_ID();
INSERT INTO mensalidades (aluno_plano_id, valor, competencia, data_vencimento, ciclo_inicio, status, data_criacao, motivo_cancelamento, data_cancelamento, cancelado_por) VALUES (@ap_7, '120.00', '2026-11-01', '2026-11-20', '2026-11-20', 'em_dia', '2026-12-05 01:21:48', NULL, NULL, NULL);
SET @mens_37 = LAST_INSERT_ID();
INSERT INTO mensalidades (aluno_plano_id, valor, competencia, data_vencimento, ciclo_inicio, status, data_criacao, motivo_cancelamento, data_cancelamento, cancelado_por) VALUES (@ap_7, '120.00', '2027-01-01', '2027-01-20', NULL, 'cancelada', '2026-12-05 01:21:49', 'Lançada em duplicidade (teste)', '2026-12-05 01:23:44', @usu_9);
SET @mens_39 = LAST_INSERT_ID();
INSERT INTO mensalidades (aluno_plano_id, valor, competencia, data_vencimento, ciclo_inicio, status, data_criacao, motivo_cancelamento, data_cancelamento, cancelado_por) VALUES (@ap_8, '330.00', '2026-10-01', '2026-10-01', '2026-10-01', 'vencida', '2026-12-05 01:23:42', NULL, NULL, NULL);
SET @mens_50 = LAST_INSERT_ID();

-- pagamentos (8)
INSERT INTO pagamentos (mensalidade_id, valor_pago, data_pagamento, forma_pagamento, registrado_por, observacoes) VALUES (@mens_24, '120.00', '2026-10-05 00:00:00', 'PIX', @usu_9, 'Pagamento de teste');
INSERT INTO pagamentos (mensalidade_id, valor_pago, data_pagamento, forma_pagamento, registrado_por, observacoes) VALUES (@mens_25, '50.00', '2026-11-04 00:00:00', 'Dinheiro', @usu_9, 'Pagamento de teste');
INSERT INTO pagamentos (mensalidade_id, valor_pago, data_pagamento, forma_pagamento, registrado_por, observacoes) VALUES (@mens_28, '99.90', '2026-11-10 00:00:00', 'PIX', @usu_11, 'Pagamento de teste');
INSERT INTO pagamentos (mensalidade_id, valor_pago, data_pagamento, forma_pagamento, registrado_por, observacoes) VALUES (@mens_27, '330.00', '2026-12-02 00:00:00', 'Cartão de crédito', @usu_9, 'Pagamento de teste');
INSERT INTO pagamentos (mensalidade_id, valor_pago, data_pagamento, forma_pagamento, registrado_por, observacoes) VALUES (@mens_25, '30.00', '2026-12-05 00:00:00', 'PIX', @usu_9, 'Pagamento de teste (parcial)');
INSERT INTO pagamentos (mensalidade_id, valor_pago, data_pagamento, forma_pagamento, registrado_por, observacoes) VALUES (@mens_26, '40.00', '2026-12-05 00:00:00', 'Dinheiro', @usu_9, 'Pagamento de teste (parcial)');
INSERT INTO pagamentos (mensalidade_id, valor_pago, data_pagamento, forma_pagamento, registrado_por, observacoes) VALUES (@mens_37, '50.00', '2026-12-05 00:00:00', 'PIX', @usu_9, 'Pagamento de teste (parcial)');
INSERT INTO pagamentos (mensalidade_id, valor_pago, data_pagamento, forma_pagamento, registrado_por, observacoes) VALUES (@mens_37, '70.00', '2026-12-05 00:00:00', 'Dinheiro', @usu_9, 'Pagamento de teste (restante)');

-- treinos (4)
INSERT INTO treinos (aluno_id, instrutor_id, nome, objetivo, status, observacoes, data_criacao) VALUES (@aluno_3, @usu_10, 'Treino A - Hipertrofia (Teste)', 'Hipertrofia e resistencia', 'encerrado', NULL, '2026-12-04 23:50:59');
SET @treino_12 = LAST_INSERT_ID();
INSERT INTO treinos (aluno_id, instrutor_id, nome, objetivo, status, observacoes, data_criacao) VALUES (@aluno_4, @usu_10, 'Treino A - Adaptacao (Teste)', 'Adaptacao', 'ativo', NULL, '2026-12-04 23:50:59');
SET @treino_13 = LAST_INSERT_ID();
INSERT INTO treinos (aluno_id, instrutor_id, nome, objetivo, status, observacoes, data_criacao) VALUES (@aluno_6, @usu_12, 'Treino B - Forca (Teste)', 'Forca', 'ativo', NULL, '2026-12-04 23:50:59');
SET @treino_14 = LAST_INSERT_ID();
INSERT INTO treinos (aluno_id, instrutor_id, nome, objetivo, status, observacoes, data_criacao) VALUES (@aluno_3, @usu_10, 'Treino A - Hipertrofia fase 2 (Teste)', 'Hipertrofia', 'ativo', 'Progressao de carga', '2026-12-05 00:14:26');
SET @treino_15 = LAST_INSERT_ID();

-- treino_exercicios (5)
INSERT INTO treino_exercicios (treino_id, exercicio_id, series, repeticoes, carga, descanso, ordem, observacoes) VALUES (@treino_12, @exer_14, '5', '6-8', '45kg', '90s', '1', NULL);
INSERT INTO treino_exercicios (treino_id, exercicio_id, series, repeticoes, carga, descanso, ordem, observacoes) VALUES (@treino_12, @exer_15, '4', '8-12', '60kg', '60s', '2', NULL);
INSERT INTO treino_exercicios (treino_id, exercicio_id, series, repeticoes, carga, descanso, ordem, observacoes) VALUES (@treino_14, @exer_16, '4', '8-12', '30kg', '60s', '1', NULL);
INSERT INTO treino_exercicios (treino_id, exercicio_id, series, repeticoes, carga, descanso, ordem, observacoes) VALUES (@treino_15, @exer_14, '4', '6-10', '50kg', '90s', '1', NULL);
INSERT INTO treino_exercicios (treino_id, exercicio_id, series, repeticoes, carga, descanso, ordem, observacoes) VALUES (@treino_15, @exer_15, '4', '6-10', '70kg', '90s', '2', NULL);

-- avaliacoes_fisicas (5)
INSERT INTO avaliacoes_fisicas (aluno_id, avaliador_id, data_avaliacao, peso, altura, imc, percentual_gordura, observacoes) VALUES (@aluno_3, @usu_10, '2026-08-10', '84.50', '1.78', '26.67', '22.00', 'Avaliacao de teste');
SET @aval_7 = LAST_INSERT_ID();
INSERT INTO avaliacoes_fisicas (aluno_id, avaliador_id, data_avaliacao, peso, altura, imc, percentual_gordura, observacoes) VALUES (@aluno_3, @usu_10, '2026-10-10', '82.00', '1.78', '25.88', '20.50', 'Avaliacao de teste');
SET @aval_8 = LAST_INSERT_ID();
INSERT INTO avaliacoes_fisicas (aluno_id, avaliador_id, data_avaliacao, peso, altura, imc, percentual_gordura, observacoes) VALUES (@aluno_3, @usu_10, '2026-12-01', '80.20', '1.78', '25.31', '19.10', 'Avaliacao de teste (revisada)');
SET @aval_9 = LAST_INSERT_ID();
INSERT INTO avaliacoes_fisicas (aluno_id, avaliador_id, data_avaliacao, peso, altura, imc, percentual_gordura, observacoes) VALUES (@aluno_6, @usu_12, '2026-11-15', '61.00', '1.65', '22.41', '24.00', 'Avaliacao de teste');
SET @aval_10 = LAST_INSERT_ID();
INSERT INTO avaliacoes_fisicas (aluno_id, avaliador_id, data_avaliacao, peso, altura, imc, percentual_gordura, observacoes) VALUES (@aluno_4, @usu_10, '2026-07-01', '68.40', '1.63', '25.74', '27.50', 'Avaliacao de teste');
SET @aval_11 = LAST_INSERT_ID();

-- avaliacao_medidas (9)
INSERT INTO avaliacao_medidas (avaliacao_id, tipo_medida, valor_cm) VALUES (@aval_7, 'Braço', '35.00');
INSERT INTO avaliacao_medidas (avaliacao_id, tipo_medida, valor_cm) VALUES (@aval_7, 'Cintura', '92.00');
INSERT INTO avaliacao_medidas (avaliacao_id, tipo_medida, valor_cm) VALUES (@aval_8, 'Braço', '35.50');
INSERT INTO avaliacao_medidas (avaliacao_id, tipo_medida, valor_cm) VALUES (@aval_8, 'Cintura', '89.00');
INSERT INTO avaliacao_medidas (avaliacao_id, tipo_medida, valor_cm) VALUES (@aval_10, 'Braço', '27.00');
INSERT INTO avaliacao_medidas (avaliacao_id, tipo_medida, valor_cm) VALUES (@aval_10, 'Cintura', '70.00');
INSERT INTO avaliacao_medidas (avaliacao_id, tipo_medida, valor_cm) VALUES (@aval_9, 'Braço', '36.00');
INSERT INTO avaliacao_medidas (avaliacao_id, tipo_medida, valor_cm) VALUES (@aval_9, 'Cintura', '86.00');
INSERT INTO avaliacao_medidas (avaliacao_id, tipo_medida, valor_cm) VALUES (@aval_11, 'Cintura', '74.00');

-- frequencia (9)
INSERT INTO frequencia (aluno_id, data_hora_entrada, registrado_por, observacoes) VALUES (@aluno_3, '2026-11-20 07:30:00', @usu_9, NULL);
INSERT INTO frequencia (aluno_id, data_hora_entrada, registrado_por, observacoes) VALUES (@aluno_3, '2026-12-02 07:40:00', @usu_9, NULL);
INSERT INTO frequencia (aluno_id, data_hora_entrada, registrado_por, observacoes) VALUES (@aluno_4, '2026-12-03 18:10:00', @usu_9, NULL);
INSERT INTO frequencia (aluno_id, data_hora_entrada, registrado_por, observacoes) VALUES (@aluno_3, '2026-12-04 07:35:00', @usu_9, NULL);
INSERT INTO frequencia (aluno_id, data_hora_entrada, registrado_por, observacoes) VALUES (@aluno_6, '2026-12-01 19:00:00', @usu_11, NULL);
INSERT INTO frequencia (aluno_id, data_hora_entrada, registrado_por, observacoes) VALUES (@aluno_3, '2026-12-04 18:10:00', @usu_9, 'Voltou para o treino da noite');
INSERT INTO frequencia (aluno_id, data_hora_entrada, registrado_por, observacoes) VALUES (@aluno_4, '2026-12-05 01:30:00', @usu_9, NULL);
INSERT INTO frequencia (aluno_id, data_hora_entrada, registrado_por, observacoes) VALUES (@aluno_3, '2026-12-05 01:25:00', @usu_9, NULL);
INSERT INTO frequencia (aluno_id, data_hora_entrada, registrado_por, observacoes) VALUES (@aluno_3, '2026-12-04 01:50:00', @usu_9, NULL);

COMMIT;

SELECT 'Dados de demonstracao importados com sucesso.' AS resultado;
