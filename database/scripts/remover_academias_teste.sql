-- ============================================================
-- EvoFit - Remocao das academias de teste
-- ============================================================
-- Apaga as academias "Academia Teste A" e "Academia Teste B" e TODOS os
-- dados ligados a elas (usuarios, alunos, planos, mensalidades,
-- pagamentos, treinos, exercicios, avaliacoes, frequencia e tentativas de
-- login dos seus usuarios). Nenhuma outra academia e alterada.
--
-- NAO e executado automaticamente. Use so quando quiser limpar o banco
-- local depois dos testes/apresentacao:
--
--   1. faca um backup:
--      C:\xampp\mysql\bin\mysqldump.exe -uroot --databases evfit > evfit_backup.sql
--   2. execute:
--      C:\xampp\mysql\bin\mysql.exe -uroot --default-character-set=utf8mb4 < database\scripts\remover_academias_teste.sql
--
-- As academias sao identificadas pelo NOME. Se alguma delas tiver sido
-- renomeada em "Minha academia", ajuste a lista abaixo antes de executar.
--
-- A remocao segue a ordem das chaves estrangeiras (dos registros filhos
-- para os pais) e roda em uma unica transacao: se qualquer comando falhar,
-- nada e apagado.
-- ============================================================

USE evfit;

DROP TEMPORARY TABLE IF EXISTS tmp_academias_teste;
CREATE TEMPORARY TABLE tmp_academias_teste (id INT UNSIGNED PRIMARY KEY);
INSERT INTO tmp_academias_teste (id)
SELECT id FROM academias WHERE nome IN ('Academia Teste A', 'Academia Teste B');

-- Conferencia antes de apagar.
SELECT a.id, a.nome,
       (SELECT COUNT(*) FROM usuarios u WHERE u.academia_id = a.id) AS usuarios,
       (SELECT COUNT(*) FROM alunos al WHERE al.academia_id = a.id) AS alunos,
       (SELECT COUNT(*) FROM planos p WHERE p.academia_id = a.id) AS planos
FROM academias a
JOIN tmp_academias_teste t ON t.id = a.id;

START TRANSACTION;

-- Avaliacoes e medidas
DELETE m FROM avaliacao_medidas m
JOIN avaliacoes_fisicas av ON av.id = m.avaliacao_id
JOIN alunos al ON al.id = av.aluno_id
JOIN tmp_academias_teste t ON t.id = al.academia_id;

DELETE av FROM avaliacoes_fisicas av
JOIN alunos al ON al.id = av.aluno_id
JOIN tmp_academias_teste t ON t.id = al.academia_id;

-- Treinos e exercicios dos treinos
DELETE te FROM treino_exercicios te
JOIN treinos tr ON tr.id = te.treino_id
JOIN alunos al ON al.id = tr.aluno_id
JOIN tmp_academias_teste t ON t.id = al.academia_id;

DELETE tr FROM treinos tr
JOIN alunos al ON al.id = tr.aluno_id
JOIN tmp_academias_teste t ON t.id = al.academia_id;

-- Financeiro: pagamentos -> mensalidades -> planos dos alunos
DELETE pg FROM pagamentos pg
JOIN mensalidades me ON me.id = pg.mensalidade_id
JOIN aluno_planos ap ON ap.id = me.aluno_plano_id
JOIN alunos al ON al.id = ap.aluno_id
JOIN tmp_academias_teste t ON t.id = al.academia_id;

DELETE me FROM mensalidades me
JOIN aluno_planos ap ON ap.id = me.aluno_plano_id
JOIN alunos al ON al.id = ap.aluno_id
JOIN tmp_academias_teste t ON t.id = al.academia_id;

DELETE ap FROM aluno_planos ap
JOIN alunos al ON al.id = ap.aluno_id
JOIN tmp_academias_teste t ON t.id = al.academia_id;

-- Frequencia
DELETE f FROM frequencia f
JOIN alunos al ON al.id = f.aluno_id
JOIN tmp_academias_teste t ON t.id = al.academia_id;

-- Tabelas raiz da academia
DELETE al FROM alunos al JOIN tmp_academias_teste t ON t.id = al.academia_id;
DELETE p FROM planos p JOIN tmp_academias_teste t ON t.id = p.academia_id;
DELETE e FROM exercicios e JOIN tmp_academias_teste t ON t.id = e.academia_id;

-- Tentativas de login/cadastro com os e-mails dos usuarios de teste
DELETE tl FROM tentativas_login tl
JOIN usuarios u ON u.email = tl.email
JOIN tmp_academias_teste t ON t.id = u.academia_id;

DELETE u FROM usuarios u JOIN tmp_academias_teste t ON t.id = u.academia_id;

DELETE a FROM academias a JOIN tmp_academias_teste t ON t.id = a.id;

COMMIT;

-- Conferencia depois: deve retornar zero linhas.
SELECT id, nome FROM academias WHERE nome IN ('Academia Teste A', 'Academia Teste B');

DROP TEMPORARY TABLE IF EXISTS tmp_academias_teste;
