<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/exercicios.php';
require_once __DIR__ . '/alunos.php'; // buscarAlunoPorId()

// Modulo de treinos.
// Controle de acesso e feito nas paginas via exigirLogin()/exigirPerfil()
// (includes/auth.php). Um treino novo NUNCA substitui o anterior: ao
// cadastrar um treino ativo, a aplicacao encerra o treino ativo atual do
// aluno (se houver) e insere uma nova linha, preservando o historico
// completo (mesmo padrao usado no modulo de planos - aluno_planos.php).
//
// A tabela `treinos` nao possui coluna de data de encerramento (nao
// alteramos o schema). Como um treino so e encerrado no exato momento em
// que o proximo treino do aluno e criado, a data de encerramento e
// derivada com dados reais: e a data de criacao do treino seguinte do
// mesmo aluno (subquery em listarTreinosDoAluno). A comparacao usa o id
// (auto-increment, sempre monotonico) em vez de data_criacao, pois
// data_criacao tem precisao de segundos e dois treinos podem ser criados
// dentro do mesmo segundo.
//
// Multi-academia: treinos e treino_exercicios herdam a academia pelo
// aluno (treinos -> alunos.academia_id). O exercicio usado no treino
// precisa ser do catalogo da mesma academia.
function listarTreinosDoAluno(int $alunoId, int $academiaId): array
{
    $pdo = getConexao();
    $stmt = $pdo->prepare(
        'SELECT t.id, t.aluno_id, t.instrutor_id, t.nome, t.objetivo, t.status, t.observacoes, t.data_criacao,
                u.nome AS instrutor_nome,
                (SELECT t2.data_criacao FROM treinos t2
                 WHERE t2.aluno_id = t.aluno_id AND t2.id > t.id
                 ORDER BY t2.id ASC LIMIT 1) AS data_encerramento
         FROM treinos t
         JOIN alunos a ON a.id = t.aluno_id
         JOIN usuarios u ON u.id = t.instrutor_id
         WHERE t.aluno_id = ? AND a.academia_id = ?
         ORDER BY t.id DESC'
    );
    $stmt->execute([$alunoId, $academiaId]);

    return $stmt->fetchAll();
}

function buscarTreinoAtivoDoAluno(int $alunoId, int $academiaId): ?array
{
    $pdo = getConexao();
    $stmt = $pdo->prepare(
        'SELECT t.id, t.aluno_id, t.instrutor_id, t.nome, t.objetivo, t.status, t.observacoes, t.data_criacao,
                u.nome AS instrutor_nome
         FROM treinos t
         JOIN alunos a ON a.id = t.aluno_id
         JOIN usuarios u ON u.id = t.instrutor_id
         WHERE t.aluno_id = ? AND a.academia_id = ? AND t.status = "ativo"
         LIMIT 1'
    );
    $stmt->execute([$alunoId, $academiaId]);
    $treino = $stmt->fetch();

    return $treino ?: null;
}

function buscarTreinoPorId(int $id, int $academiaId): ?array
{
    $pdo = getConexao();
    $stmt = $pdo->prepare(
        'SELECT t.id, t.aluno_id, t.instrutor_id, t.nome, t.objetivo, t.status, t.observacoes, t.data_criacao,
                a.nome_completo AS aluno_nome,
                u.nome AS instrutor_nome
         FROM treinos t
         JOIN alunos a ON a.id = t.aluno_id
         JOIN usuarios u ON u.id = t.instrutor_id
         WHERE t.id = ? AND a.academia_id = ?
         LIMIT 1'
    );
    $stmt->execute([$id, $academiaId]);
    $treino = $stmt->fetch();

    return $treino ?: null;
}

function validarDadosTreino(string $nome, string $objetivo): array
{
    $erros = [];

    if (mb_strlen(trim($nome)) < 3) {
        $erros[] = 'Informe o nome do treino (mínimo 3 caracteres).';
    }

    if (mb_strlen($objetivo) > 150) {
        $erros[] = 'O objetivo deve ter no máximo 150 caracteres.';
    }

    return $erros;
}

// Encerra o treino ativo atual do aluno (se houver) e cria um novo treino
// ativo em uma unica transacao - garante que nunca existam dois treinos
// ativos simultaneos para o mesmo aluno. O aluno precisa ser da academia
// informada; o instrutor e sempre o usuario logado (passado pela pagina).
function criarTreino(int $alunoId, int $academiaId, int $instrutorId, array $dados): array
{
    if (!buscarAlunoPorId($alunoId, $academiaId)) {
        return ['sucesso' => false, 'erros' => ['Aluno não encontrado.']];
    }

    $nome = trim($dados['nome'] ?? '');
    $objetivo = trim($dados['objetivo'] ?? '');
    $observacoes = trim($dados['observacoes'] ?? '');

    $erros = validarDadosTreino($nome, $objetivo);
    if (!empty($erros)) {
        return ['sucesso' => false, 'erros' => $erros];
    }

    $pdo = getConexao();
    $pdo->beginTransaction();
    try {
        $stmtEncerra = $pdo->prepare("UPDATE treinos SET status = 'encerrado' WHERE aluno_id = ? AND status = 'ativo'");
        $stmtEncerra->execute([$alunoId]);

        $stmtInsere = $pdo->prepare(
            "INSERT INTO treinos (aluno_id, instrutor_id, nome, objetivo, status, observacoes) VALUES (?, ?, ?, ?, 'ativo', ?)"
        );
        $stmtInsere->execute([
            $alunoId,
            $instrutorId,
            $nome,
            $objetivo !== '' ? $objetivo : null,
            $observacoes !== '' ? $observacoes : null,
        ]);
        $novoId = (int) $pdo->lastInsertId();

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    return ['sucesso' => true, 'mensagem' => 'Treino cadastrado com sucesso.', 'id' => $novoId];
}

// Edita apenas nome/objetivo/observacoes. Nao altera status nem
// instrutor_id (preserva quem efetivamente criou aquela versao do
// treino, mesmo que outro instrutor corrija um dado depois).
function atualizarTreino(int $id, int $academiaId, array $dados): array
{
    $treinoExistente = buscarTreinoPorId($id, $academiaId);
    if (!$treinoExistente) {
        return ['sucesso' => false, 'erros' => ['Treino não encontrado.']];
    }

    $nome = trim($dados['nome'] ?? '');
    $objetivo = trim($dados['objetivo'] ?? '');
    $observacoes = trim($dados['observacoes'] ?? '');

    $erros = validarDadosTreino($nome, $objetivo);
    if (!empty($erros)) {
        return ['sucesso' => false, 'erros' => $erros];
    }

    $pdo = getConexao();
    $stmt = $pdo->prepare('UPDATE treinos SET nome = ?, objetivo = ?, observacoes = ? WHERE id = ?');
    $stmt->execute([
        $nome,
        $objetivo !== '' ? $objetivo : null,
        $observacoes !== '' ? $observacoes : null,
        $id,
    ]);

    return ['sucesso' => true, 'mensagem' => 'Treino atualizado com sucesso.'];
}

// ============================================================
// Exercicios do treino (treino_exercicios)
// ============================================================
// Lista estruturada de exercicios de um treino, em substituicao ao uso
// do campo "observacoes" do treino para esse fim. A ordem cadastrada
// (coluna `ordem`) e sempre preservada nas consultas abaixo.

function listarExerciciosDoTreino(int $treinoId, int $academiaId): array
{
    $pdo = getConexao();
    $stmt = $pdo->prepare(
        'SELECT te.id, te.treino_id, te.exercicio_id, te.series, te.repeticoes, te.carga, te.descanso, te.ordem, te.observacoes,
                e.nome AS exercicio_nome, e.grupo_muscular AS exercicio_grupo_muscular
         FROM treino_exercicios te
         JOIN exercicios e ON e.id = te.exercicio_id
         JOIN treinos t ON t.id = te.treino_id
         JOIN alunos a ON a.id = t.aluno_id
         WHERE te.treino_id = ? AND a.academia_id = ?
         ORDER BY te.ordem ASC, te.id ASC'
    );
    $stmt->execute([$treinoId, $academiaId]);

    return $stmt->fetchAll();
}

function buscarTreinoExercicioPorId(int $id, int $academiaId): ?array
{
    $pdo = getConexao();
    $stmt = $pdo->prepare(
        'SELECT te.id, te.treino_id, te.exercicio_id, te.series, te.repeticoes, te.carga, te.descanso, te.ordem, te.observacoes,
                e.nome AS exercicio_nome, e.grupo_muscular AS exercicio_grupo_muscular,
                t.aluno_id
         FROM treino_exercicios te
         JOIN exercicios e ON e.id = te.exercicio_id
         JOIN treinos t ON t.id = te.treino_id
         JOIN alunos a ON a.id = t.aluno_id
         WHERE te.id = ? AND a.academia_id = ?
         LIMIT 1'
    );
    $stmt->execute([$id, $academiaId]);
    $registro = $stmt->fetch();

    return $registro ?: null;
}

function proximaOrdemTreino(int $treinoId): int
{
    $pdo = getConexao();
    $stmt = $pdo->prepare('SELECT COALESCE(MAX(ordem), 0) + 1 FROM treino_exercicios WHERE treino_id = ?');
    $stmt->execute([$treinoId]);

    return (int) $stmt->fetchColumn();
}

function validarDadosTreinoExercicio(int $exercicioId, string $series, string $repeticoes, string $ordem): array
{
    $erros = [];

    if ($exercicioId <= 0) {
        $erros[] = 'Selecione um exercício.';
    }

    $series = trim($series);
    if (!ctype_digit($series) || (int) $series <= 0) {
        $erros[] = 'Informe um número de séries válido (inteiro maior que zero).';
    }

    if (mb_strlen(trim($repeticoes)) < 1 || mb_strlen($repeticoes) > 20) {
        $erros[] = 'Informe as repetições (ex: 8-12).';
    }

    $ordem = trim($ordem);
    if ($ordem !== '' && (!ctype_digit($ordem) || (int) $ordem <= 0)) {
        $erros[] = 'A ordem deve ser um número inteiro maior que zero.';
    }

    return $erros;
}

// Adiciona um exercicio ao treino. Nao remove/substitui os demais
// exercicios ja cadastrados (o treino pode ter varios).
function adicionarExercicioAoTreino(int $treinoId, int $academiaId, array $dados): array
{
    if (!buscarTreinoPorId($treinoId, $academiaId)) {
        return ['sucesso' => false, 'erros' => ['Treino não encontrado.']];
    }

    $exercicioId = (int) ($dados['exercicio_id'] ?? 0);
    $series = trim($dados['series'] ?? '');
    $repeticoes = trim($dados['repeticoes'] ?? '');
    $carga = trim($dados['carga'] ?? '');
    $descanso = trim($dados['descanso'] ?? '');
    $ordem = trim($dados['ordem'] ?? '');
    $observacoes = trim($dados['observacoes'] ?? '');

    $erros = validarDadosTreinoExercicio($exercicioId, $series, $repeticoes, $ordem);
    if (!empty($erros)) {
        return ['sucesso' => false, 'erros' => $erros];
    }

    $pdo = getConexao();

    if (!buscarExercicioPorId($exercicioId, $academiaId)) {
        return ['sucesso' => false, 'erros' => ['Exercício não encontrado.']];
    }

    $ordemFinal = $ordem !== '' ? (int) $ordem : proximaOrdemTreino($treinoId);

    $stmt = $pdo->prepare(
        'INSERT INTO treino_exercicios (treino_id, exercicio_id, series, repeticoes, carga, descanso, ordem, observacoes)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $treinoId,
        $exercicioId,
        (int) $series,
        $repeticoes,
        $carga !== '' ? $carga : null,
        $descanso !== '' ? $descanso : null,
        $ordemFinal,
        $observacoes !== '' ? $observacoes : null,
    ]);

    return ['sucesso' => true, 'mensagem' => 'Exercício adicionado ao treino com sucesso.', 'id' => (int) $pdo->lastInsertId()];
}

function atualizarExercicioDoTreino(int $id, int $academiaId, array $dados): array
{
    $registroExistente = buscarTreinoExercicioPorId($id, $academiaId);
    if (!$registroExistente) {
        return ['sucesso' => false, 'erros' => ['Associação de exercício não encontrada.']];
    }

    $exercicioId = (int) ($dados['exercicio_id'] ?? 0);
    $series = trim($dados['series'] ?? '');
    $repeticoes = trim($dados['repeticoes'] ?? '');
    $carga = trim($dados['carga'] ?? '');
    $descanso = trim($dados['descanso'] ?? '');
    $ordem = trim($dados['ordem'] ?? '');
    $observacoes = trim($dados['observacoes'] ?? '');

    $erros = validarDadosTreinoExercicio($exercicioId, $series, $repeticoes, $ordem);
    if (!empty($erros)) {
        return ['sucesso' => false, 'erros' => $erros];
    }

    if (!buscarExercicioPorId($exercicioId, $academiaId)) {
        return ['sucesso' => false, 'erros' => ['Exercício não encontrado.']];
    }

    $ordemFinal = $ordem !== '' ? (int) $ordem : $registroExistente['ordem'];

    $pdo = getConexao();
    $stmt = $pdo->prepare(
        'UPDATE treino_exercicios
         SET exercicio_id = ?, series = ?, repeticoes = ?, carga = ?, descanso = ?, ordem = ?, observacoes = ?
         WHERE id = ?'
    );
    $stmt->execute([
        $exercicioId,
        (int) $series,
        $repeticoes,
        $carga !== '' ? $carga : null,
        $descanso !== '' ? $descanso : null,
        $ordemFinal,
        $observacoes !== '' ? $observacoes : null,
        $id,
    ]);

    return ['sucesso' => true, 'mensagem' => 'Exercício do treino atualizado com sucesso.'];
}

// Remove apenas a associacao (linha de treino_exercicios). O exercicio
// permanece intacto no catalogo `exercicios`.
function removerExercicioDoTreino(int $id, int $academiaId): array
{
    $registroExistente = buscarTreinoExercicioPorId($id, $academiaId);
    if (!$registroExistente) {
        return ['sucesso' => false, 'mensagem' => 'Associação de exercício não encontrada.'];
    }

    $pdo = getConexao();
    $stmt = $pdo->prepare('DELETE FROM treino_exercicios WHERE id = ?');
    $stmt->execute([$id]);

    return [
        'sucesso' => true,
        'mensagem' => 'Exercício removido do treino com sucesso.',
        'treino_id' => $registroExistente['treino_id'],
    ];
}

function classeBadgeTreino(string $status): string
{
    return $status === 'ativo' ? 'badge-ativo' : 'badge-neutro';
}

function rotuloTreino(string $status): string
{
    return $status === 'ativo' ? 'Ativo' : 'Encerrado';
}
