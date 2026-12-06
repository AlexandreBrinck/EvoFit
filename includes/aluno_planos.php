<?php

require_once __DIR__ . '/../config/database.php';

// Associacao de plano ao aluno.
// Um aluno possui no maximo um aluno_plano com status 'ativo' por vez;
// trocar de plano encerra o anterior e cria um novo, preservando o
// historico (mesmo padrao usado no modulo de treinos).
// Controle de acesso: admin e recepcionista (instrutor nao
// possui nenhuma permissao financeira).

function listarPlanosDoAluno(int $alunoId): array
{
    $pdo = getConexao();
    $stmt = $pdo->prepare(
        'SELECT ap.id, ap.aluno_id, ap.plano_id, ap.data_inicio, ap.data_fim, ap.status,
                p.nome AS plano_nome, p.valor AS plano_valor, p.duracao_dias AS plano_duracao_dias
         FROM aluno_planos ap
         JOIN planos p ON p.id = ap.plano_id
         WHERE ap.aluno_id = ?
         ORDER BY ap.data_inicio DESC'
    );
    $stmt->execute([$alunoId]);

    return $stmt->fetchAll();
}

function buscarAlunoPlanoAtivo(int $alunoId): ?array
{
    $pdo = getConexao();
    $stmt = $pdo->prepare(
        'SELECT ap.id, ap.aluno_id, ap.plano_id, ap.data_inicio, ap.data_fim, ap.status,
                p.nome AS plano_nome, p.valor AS plano_valor, p.duracao_dias AS plano_duracao_dias, p.status AS plano_status
         FROM aluno_planos ap
         JOIN planos p ON p.id = ap.plano_id
         WHERE ap.aluno_id = ? AND ap.status = "ativo"
         LIMIT 1'
    );
    $stmt->execute([$alunoId]);
    $registro = $stmt->fetch();

    return $registro ?: null;
}

function buscarAlunoPlanoPorId(int $id): ?array
{
    $pdo = getConexao();
    $stmt = $pdo->prepare(
        'SELECT ap.id, ap.aluno_id, ap.plano_id, ap.data_inicio, ap.data_fim, ap.status,
                a.nome_completo AS aluno_nome,
                p.nome AS plano_nome, p.valor AS plano_valor, p.duracao_dias AS plano_duracao_dias
         FROM aluno_planos ap
         JOIN alunos a ON a.id = ap.aluno_id
         JOIN planos p ON p.id = ap.plano_id
         WHERE ap.id = ?
         LIMIT 1'
    );
    $stmt->execute([$id]);
    $registro = $stmt->fetch();

    return $registro ?: null;
}

function validarAssociacaoPlano(int $planoId, string $dataInicio): array
{
    $erros = [];

    if ($planoId <= 0) {
        $erros[] = 'Selecione um plano.';
    }

    $data = DateTime::createFromFormat('Y-m-d', $dataInicio);
    if (!$data || $data->format('Y-m-d') !== $dataInicio) {
        $erros[] = 'Data de início inválida.';
    }

    return $erros;
}

// Encerra o aluno_plano ativo atual (se houver) e cria uma nova
// associacao ativa - preserva o historico em vez de sobrescrever.
function associarPlano(int $alunoId, int $planoId, string $dataInicio): array
{
    $erros = validarAssociacaoPlano($planoId, $dataInicio);
    if (!empty($erros)) {
        return ['sucesso' => false, 'erros' => $erros];
    }

    $pdo = getConexao();

    $stmtPlano = $pdo->prepare('SELECT id, status FROM planos WHERE id = ? LIMIT 1');
    $stmtPlano->execute([$planoId]);
    $plano = $stmtPlano->fetch();

    if (!$plano) {
        return ['sucesso' => false, 'erros' => ['Plano não encontrado.']];
    }

    if ($plano['status'] !== 'ativo') {
        return ['sucesso' => false, 'erros' => ['Não é possível associar um plano inativo.']];
    }

    $pdo->beginTransaction();
    try {
        $ativoAtual = buscarAlunoPlanoAtivo($alunoId);
        if ($ativoAtual) {
            $stmtEncerra = $pdo->prepare("UPDATE aluno_planos SET status = 'encerrado', data_fim = ? WHERE id = ?");
            $stmtEncerra->execute([$dataInicio, $ativoAtual['id']]);
        }

        $stmtInsere = $pdo->prepare("INSERT INTO aluno_planos (aluno_id, plano_id, data_inicio, status) VALUES (?, ?, ?, 'ativo')");
        $stmtInsere->execute([$alunoId, $planoId, $dataInicio]);
        $novoId = (int) $pdo->lastInsertId();

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    return ['sucesso' => true, 'mensagem' => 'Plano associado ao aluno com sucesso.', 'id' => $novoId];
}

function classeBadgeAlunoPlano(string $status): string
{
    return $status === 'ativo' ? 'badge-ativo' : 'badge-neutro';
}

function rotuloAlunoPlano(string $status): string
{
    return $status === 'ativo' ? 'Ativo' : 'Encerrado';
}
