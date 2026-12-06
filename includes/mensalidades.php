<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/aluno_planos.php';
require_once __DIR__ . '/planos.php'; // reutiliza parseValorMonetario()

// Modulo de mensalidades.
// Controle de acesso: admin e recepcionista (instrutor nao
// possui nenhuma permissao financeira).
//
// Geracao automatica recorrente e cancelamento de mensalidade ficam
// para a proxima etapa (junto com pagamentos) - aqui a mensalidade e
// criada manualmente para um aluno_plano ja associado.
//
// Multi-academia: mensalidades herdam a academia pelo aluno
// (mensalidades -> aluno_planos -> alunos.academia_id). Consultas e
// gravacoes recebem a academia atual e fazem esse JOIN.

// Marca como vencida qualquer mensalidade pendente cujo vencimento ja
// passou. Mantem o campo `status` coerente com a data atual sem exigir
// job externo (schema.sql documenta essa necessidade de recalculo).
//
// Exclui mensalidades que ja possuem algum pagamento registrado: a
// partir do primeiro pagamento, o status passa a ser controlado pela
// logica de pagamentos (Pendente/Em dia), que tem precedencia sobre o
// recalculo automatico por data - senao um pagamento parcial registrado
// numa mensalidade vencida seria imediatamente revertido para "Vencida"
// na proxima consulta (module de pagamentos - registrarPagamento()).
//
// Atua no banco inteiro de proposito: a regra e a mesma para todas as
// academias e e uma unica UPDATE, sem expor dados de ninguem.
function atualizarMensalidadesVencidas(): void
{
    $pdo = getConexao();
    $stmt = $pdo->prepare(
        "UPDATE mensalidades m
         SET status = 'vencida'
         WHERE status = 'pendente'
           AND data_vencimento < CURDATE()
           AND NOT EXISTS (SELECT 1 FROM pagamentos pg WHERE pg.mensalidade_id = m.id)"
    );
    $stmt->execute();
}

function listarMensalidades(int $academiaId, ?int $alunoId, ?string $status): array
{
    atualizarMensalidadesVencidas();

    $sql = 'SELECT m.id, m.aluno_plano_id, m.valor, m.competencia, m.data_vencimento, m.status, m.data_criacao,
                   a.id AS aluno_id, a.nome_completo AS aluno_nome, p.nome AS plano_nome
            FROM mensalidades m
            JOIN aluno_planos ap ON ap.id = m.aluno_plano_id
            JOIN alunos a ON a.id = ap.aluno_id
            JOIN planos p ON p.id = ap.plano_id
            WHERE a.academia_id = ?';
    $params = [$academiaId];

    if ($alunoId !== null) {
        $sql .= ' AND a.id = ?';
        $params[] = $alunoId;
    }

    if ($status !== null && $status !== '') {
        $sql .= ' AND m.status = ?';
        $params[] = $status;
    }

    $sql .= ' ORDER BY m.data_vencimento DESC';

    $pdo = getConexao();
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchAll();
}

function buscarMensalidadePorId(int $id, int $academiaId): ?array
{
    atualizarMensalidadesVencidas();

    $pdo = getConexao();
    $stmt = $pdo->prepare(
        'SELECT m.*, a.id AS aluno_id, a.nome_completo AS aluno_nome, p.nome AS plano_nome
         FROM mensalidades m
         JOIN aluno_planos ap ON ap.id = m.aluno_plano_id
         JOIN alunos a ON a.id = ap.aluno_id
         JOIN planos p ON p.id = ap.plano_id
         WHERE m.id = ? AND a.academia_id = ?
         LIMIT 1'
    );
    $stmt->execute([$id, $academiaId]);
    $mensalidade = $stmt->fetch();

    return $mensalidade ?: null;
}

function validarDadosMensalidade(?float $valor, string $competencia, string $dataVencimento): array
{
    $erros = [];

    if ($valor === null || $valor <= 0) {
        $erros[] = 'Informe um valor monetário válido (maior que zero).';
    }

    $competenciaData = DateTime::createFromFormat('Y-m', $competencia);
    if (!$competenciaData || $competenciaData->format('Y-m') !== $competencia) {
        $erros[] = 'Informe a competência (mês/ano).';
    }

    $vencimentoData = DateTime::createFromFormat('Y-m-d', $dataVencimento);
    if (!$vencimentoData || $vencimentoData->format('Y-m-d') !== $dataVencimento) {
        $erros[] = 'Data de vencimento inválida.';
    }

    return $erros;
}

function criarMensalidade(int $alunoPlanoId, int $academiaId, array $dados): array
{
    $alunoPlano = buscarAlunoPlanoPorId($alunoPlanoId, $academiaId);
    if (!$alunoPlano) {
        return ['sucesso' => false, 'erros' => ['Associação aluno/plano não encontrada.']];
    }

    $competencia = trim($dados['competencia'] ?? '');
    $dataVencimento = trim($dados['data_vencimento'] ?? '');
    $valor = parseValorMonetario($dados['valor'] ?? '');

    $erros = validarDadosMensalidade($valor, $competencia, $dataVencimento);
    if (!empty($erros)) {
        return ['sucesso' => false, 'erros' => $erros];
    }

    $competenciaSql = $competencia . '-01';

    $pdo = getConexao();

    $stmtExiste = $pdo->prepare('SELECT id FROM mensalidades WHERE aluno_plano_id = ? AND competencia = ? LIMIT 1');
    $stmtExiste->execute([$alunoPlanoId, $competenciaSql]);
    if ($stmtExiste->fetch()) {
        return ['sucesso' => false, 'erros' => ['Já existe uma mensalidade gerada para esta competência.']];
    }

    $stmt = $pdo->prepare('INSERT INTO mensalidades (aluno_plano_id, valor, competencia, data_vencimento, status) VALUES (?, ?, ?, ?, ?)');
    $stmt->execute([$alunoPlanoId, $valor, $competenciaSql, $dataVencimento, 'pendente']);

    return ['sucesso' => true, 'mensagem' => 'Mensalidade gerada com sucesso.', 'id' => (int) $pdo->lastInsertId()];
}

function classeBadgeMensalidade(string $status): string
{
    return match ($status) {
        'em_dia' => 'badge-ativo',
        'vencida' => 'badge-inativo',
        'pendente' => 'badge-pendente',
        default => 'badge-neutro',
    };
}

function rotuloMensalidade(string $status): string
{
    return match ($status) {
        'em_dia' => 'Em dia',
        'vencida' => 'Vencida',
        'pendente' => 'Pendente',
        'cancelada' => 'Cancelada',
        default => ucfirst($status),
    };
}
