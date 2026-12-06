<?php

// ============================================================
// EvoFit - Gerador do database/demo.sql (dados de demonstracao)
// ============================================================
// Le do banco "evfit" as academias "Academia Teste A" e "Academia Teste B"
// com todos os seus dados e grava database/demo.sql, que recria essas
// academias em qualquer banco (ver o cabecalho do demo.sql e o README).
//
// Use quando os dados de teste mudarem e o demo.sql precisar refletir o
// estado atual. O script SO LE o banco; nada e alterado nele.
//
// COMO USAR (na pasta do projeto, pela linha de comando):
//   C:\xampp\php\php.exe database\scripts\gerar_demo.php
//
// Opcionalmente, informe outro arquivo de saida:
//   C:\xampp\php\php.exe database\scripts\gerar_demo.php C:\caminho\outro.sql
//
// Depois de gerar, confira as diferencas (git diff database/demo.sql) e
// teste a importacao em um banco vazio (schema.sql + demo.sql) antes de
// fazer o commit.
//
// Por seguranca, o script so roda pela linha de comando: acessado pelo
// navegador, responde "nao encontrado" (ele exporta hashes de senha e
// sobrescreveria o demo.sql).
// ============================================================

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../../config/database.php';

$saida = $argv[1] ?? __DIR__ . '/../demo.sql';
$pdo = getConexao();

const NOMES = ['Academia Teste A', 'Academia Teste B'];

// Ordem de insercao (pais antes dos filhos) e como selecionar as linhas
// das academias de teste. 'var' = prefixo da variavel SQL que guarda o
// novo id (so para tabelas referenciadas por outras).
$tabelas = [
    'academias' => ['var' => 'acad', 'filtro' => 'x.id IN (%ACADS%)'],
    'usuarios' => ['var' => 'usu', 'filtro' => 'x.academia_id IN (%ACADS%)'],
    'alunos' => ['var' => 'aluno', 'filtro' => 'x.academia_id IN (%ACADS%)'],
    'planos' => ['var' => 'plano', 'filtro' => 'x.academia_id IN (%ACADS%)'],
    'exercicios' => ['var' => 'exer', 'filtro' => 'x.academia_id IN (%ACADS%)'],
    'aluno_planos' => ['var' => 'ap', 'filtro' => 'x.aluno_id IN (SELECT id FROM alunos WHERE academia_id IN (%ACADS%))'],
    'mensalidades' => ['var' => 'mens', 'filtro' => 'x.aluno_plano_id IN (SELECT ap.id FROM aluno_planos ap JOIN alunos a ON a.id = ap.aluno_id WHERE a.academia_id IN (%ACADS%))'],
    'pagamentos' => ['var' => null, 'filtro' => 'x.mensalidade_id IN (SELECT m.id FROM mensalidades m JOIN aluno_planos ap ON ap.id = m.aluno_plano_id JOIN alunos a ON a.id = ap.aluno_id WHERE a.academia_id IN (%ACADS%))'],
    'treinos' => ['var' => 'treino', 'filtro' => 'x.aluno_id IN (SELECT id FROM alunos WHERE academia_id IN (%ACADS%))'],
    'treino_exercicios' => ['var' => null, 'filtro' => 'x.treino_id IN (SELECT t.id FROM treinos t JOIN alunos a ON a.id = t.aluno_id WHERE a.academia_id IN (%ACADS%))'],
    'avaliacoes_fisicas' => ['var' => 'aval', 'filtro' => 'x.aluno_id IN (SELECT id FROM alunos WHERE academia_id IN (%ACADS%))'],
    'avaliacao_medidas' => ['var' => null, 'filtro' => 'x.avaliacao_id IN (SELECT v.id FROM avaliacoes_fisicas v JOIN alunos a ON a.id = v.aluno_id WHERE a.academia_id IN (%ACADS%))'],
    'frequencia' => ['var' => null, 'filtro' => 'x.aluno_id IN (SELECT id FROM alunos WHERE academia_id IN (%ACADS%))'],
];

// Coluna de chave estrangeira -> tabela referenciada.
$chaves = [
    'academia_id' => 'academias', 'cadastrado_por' => 'usuarios', 'registrado_por' => 'usuarios',
    'instrutor_id' => 'usuarios', 'avaliador_id' => 'usuarios', 'cancelado_por' => 'usuarios',
    'aluno_id' => 'alunos', 'plano_id' => 'planos', 'aluno_plano_id' => 'aluno_planos',
    'mensalidade_id' => 'mensalidades', 'exercicio_id' => 'exercicios', 'treino_id' => 'treinos',
    'avaliacao_id' => 'avaliacoes_fisicas',
];

$marcadores = implode(',', array_fill(0, count(NOMES), '?'));
$stmt = $pdo->prepare("SELECT id FROM academias WHERE nome IN ($marcadores) ORDER BY id");
$stmt->execute(NOMES);
$academias = $stmt->fetchAll(PDO::FETCH_COLUMN);
if (count($academias) !== count(NOMES)) {
    fwrite(STDERR, "As academias de teste nao foram encontradas no banco evfit.\n");
    exit(1);
}
$listaAcads = implode(',', array_map('intval', $academias));

$exportados = []; // tabela => [id antigo => true]
$sql = [];
$contagem = [];

foreach ($tabelas as $tabela => $cfg) {
    $filtro = str_replace('%ACADS%', $listaAcads, $cfg['filtro']);
    $linhas = $pdo->query("SELECT x.* FROM $tabela x WHERE $filtro ORDER BY x.id")->fetchAll();
    $contagem[$tabela] = count($linhas);
    $exportados[$tabela] = [];
    $sql[] = "-- $tabela (" . count($linhas) . ")";

    foreach ($linhas as $linha) {
        $idAntigo = (int) $linha['id'];
        unset($linha['id']);
        $colunas = [];
        $valores = [];
        foreach ($linha as $coluna => $valor) {
            $colunas[] = $coluna;
            if ($valor === null) {
                $valores[] = 'NULL';
            } elseif (isset($chaves[$coluna])) {
                // Referencia a outro registro: usa a variavel com o novo id.
                $ref = $chaves[$coluna];
                if (!isset($exportados[$ref][(int) $valor])) {
                    fwrite(STDERR, "$tabela.$coluna = $valor aponta para um registro fora das academias de teste.\n");
                    exit(1);
                }
                $valores[] = '@' . $tabelas[$ref]['var'] . '_' . (int) $valor;
            } else {
                $valores[] = $pdo->quote((string) $valor);
            }
        }
        $sql[] = "INSERT INTO $tabela (" . implode(', ', $colunas) . ') VALUES (' . implode(', ', $valores) . ');';
        if ($cfg['var'] !== null) {
            $sql[] = 'SET @' . $cfg['var'] . '_' . $idAntigo . ' = LAST_INSERT_ID();';
        }
        $exportados[$tabela][$idAntigo] = true;
    }
    $sql[] = '';
}

$hoje = date('d/m/Y');
$listaNomes = "'" . implode("', '", NOMES) . "'";
$resumo = implode("\n", array_map(fn ($t, $n) => sprintf('--   %-20s %3d', $t, $n), array_keys($contagem), $contagem));

$cabecalho = <<<SQL
-- ============================================================
-- EvoFit - Dados de demonstracao (Academia Teste A e Academia Teste B)
-- ============================================================
-- Duas academias completas para testes e apresentacao: usuarios, alunos,
-- planos, mensalidades (em dia, pendentes, vencidas e uma cancelada),
-- pagamentos (inclusive parciais), exercicios, treinos com historico,
-- avaliacoes com medidas e frequencia. Gerado em $hoje a partir do banco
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
--     C:\\xampp\\mysql\\bin\\mysql.exe -uroot --default-character-set=utf8mb4 < database\\demo.sql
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
$resumo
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
SELECT COUNT(*) FROM academias WHERE nome IN ($listaNomes);
DROP TEMPORARY TABLE verificacao_demo;

START TRANSACTION;


SQL;

$rodape = <<<SQL
COMMIT;

SELECT 'Dados de demonstracao importados com sucesso.' AS resultado;

SQL;

file_put_contents($saida, $cabecalho . implode("\n", $sql) . "\n" . $rodape);
echo 'Arquivo gerado: ' . realpath($saida) . "\n";
foreach ($contagem as $t => $n) {
    echo "  $t: $n\n";
}
