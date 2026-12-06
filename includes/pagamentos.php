<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/mensalidades.php';
require_once __DIR__ . '/planos.php'; // reutiliza parseValorMonetario()
require_once __DIR__ . '/alertas.php'; // DIAS_ALERTA_VENCIMENTO_PROXIMO

// Modulo de pagamentos.
// Controle de acesso: admin e recepcionista (instrutor nao possui
// nenhuma permissao financeira).
//
// Suporta pagamentos parciais: uma mensalidade pode ter varias linhas
// em `pagamentos` (schema.sql); a soma delas determina se foi quitada.
// Pagamentos sao apenas registrados e consultados: nao ha edicao nem
// exclusao.
//
// Multi-academia: pagamentos herdam a academia pela mensalidade
// (pagamentos -> mensalidades -> aluno_planos -> alunos.academia_id).

const FORMAS_PAGAMENTO_VALIDAS = [
    'Dinheiro',
    'PIX',
    'Cartão de débito',
    'Cartão de crédito',
    'Transferência',
];

function totalPagoMensalidade(int $mensalidadeId, int $academiaId): float
{
    $pdo = getConexao();
    $stmt = $pdo->prepare(
        'SELECT COALESCE(SUM(pg.valor_pago), 0) AS total
         FROM pagamentos pg
         JOIN mensalidades m ON m.id = pg.mensalidade_id
         JOIN aluno_planos ap ON ap.id = m.aluno_plano_id
         JOIN alunos a ON a.id = ap.aluno_id
         WHERE pg.mensalidade_id = ? AND a.academia_id = ?'
    );
    $stmt->execute([$mensalidadeId, $academiaId]);
    $resultado = $stmt->fetch();

    return round((float) $resultado['total'], 2);
}

// $mensalidade precisa conter pelo menos as chaves 'id' e 'valor'
// (formato retornado por buscarMensalidadePorId()).
function valorRestanteMensalidade(array $mensalidade, int $academiaId): float
{
    $totalPago = totalPagoMensalidade((int) $mensalidade['id'], $academiaId);

    return round((float) $mensalidade['valor'] - $totalPago, 2);
}

function listarPagamentosPorMensalidade(int $mensalidadeId, int $academiaId): array
{
    $pdo = getConexao();
    $stmt = $pdo->prepare(
        'SELECT pg.id, pg.mensalidade_id, pg.valor_pago, pg.data_pagamento, pg.forma_pagamento, pg.observacoes,
                u.nome AS registrado_por_nome
         FROM pagamentos pg
         JOIN usuarios u ON u.id = pg.registrado_por
         JOIN mensalidades m ON m.id = pg.mensalidade_id
         JOIN aluno_planos ap ON ap.id = m.aluno_plano_id
         JOIN alunos a ON a.id = ap.aluno_id
         WHERE pg.mensalidade_id = ? AND a.academia_id = ?
         ORDER BY pg.data_pagamento DESC, pg.id DESC'
    );
    $stmt->execute([$mensalidadeId, $academiaId]);

    return $stmt->fetchAll();
}

function listarPagamentos(int $academiaId, ?string $busca): array
{
    $sql = 'SELECT pg.id, pg.mensalidade_id, pg.valor_pago, pg.data_pagamento, pg.forma_pagamento, pg.observacoes,
                   m.competencia, m.valor AS mensalidade_valor,
                   a.id AS aluno_id, a.nome_completo AS aluno_nome,
                   u.nome AS registrado_por_nome
            FROM pagamentos pg
            JOIN mensalidades m ON m.id = pg.mensalidade_id
            JOIN aluno_planos ap ON ap.id = m.aluno_plano_id
            JOIN alunos a ON a.id = ap.aluno_id
            JOIN usuarios u ON u.id = pg.registrado_por
            WHERE a.academia_id = ?';
    $params = [$academiaId];

    if ($busca !== null && $busca !== '') {
        $sql .= ' AND a.nome_completo LIKE ?';
        $params[] = '%' . $busca . '%';
    }

    $sql .= ' ORDER BY pg.data_pagamento DESC, pg.id DESC';

    $pdo = getConexao();
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchAll();
}

function validarDadosPagamento(?float $valorPago, float $valorRestante, string $dataPagamento, string $formaPagamento): array
{
    $erros = [];

    if ($valorPago === null || $valorPago <= 0) {
        $erros[] = 'Informe um valor pago válido (maior que zero).';
    } elseif ($valorPago > $valorRestante + 0.005) {
        $erros[] = 'O valor pago não pode ultrapassar o valor restante da mensalidade (R$ ' . number_format($valorRestante, 2, ',', '.') . ').';
    }

    $data = DateTime::createFromFormat('Y-m-d', $dataPagamento);
    if (!$data || $data->format('Y-m-d') !== $dataPagamento) {
        $erros[] = 'Data de pagamento inválida.';
    }

    if (!in_array($formaPagamento, FORMAS_PAGAMENTO_VALIDAS, true)) {
        $erros[] = 'Selecione uma forma de pagamento válida.';
    }

    return $erros;
}

// Registra o pagamento e recalcula o status da mensalidade a partir da
// soma de TODOS os pagamentos vinculados (nao apenas o ultimo).
function registrarPagamento(int $mensalidadeId, int $academiaId, array $dados, int $usuarioId): array
{
    $mensalidade = buscarMensalidadePorId($mensalidadeId, $academiaId);
    if (!$mensalidade) {
        return ['sucesso' => false, 'erros' => ['Mensalidade não encontrada.']];
    }

    if ($mensalidade['status'] === 'cancelada') {
        return ['sucesso' => false, 'erros' => ['Esta mensalidade está cancelada e não aceita pagamentos.']];
    }

    $valorMensalidade = round((float) $mensalidade['valor'], 2);
    $totalPago = totalPagoMensalidade($mensalidadeId, $academiaId);
    $valorRestante = round($valorMensalidade - $totalPago, 2);

    if ($valorRestante <= 0) {
        return ['sucesso' => false, 'erros' => ['Esta mensalidade já está totalmente paga.']];
    }

    $dataPagamento = trim($dados['data_pagamento'] ?? '');
    $formaPagamento = trim($dados['forma_pagamento'] ?? '');
    $observacoes = trim($dados['observacoes'] ?? '');
    $valorPago = parseValorMonetario($dados['valor_pago'] ?? '');

    $erros = validarDadosPagamento($valorPago, $valorRestante, $dataPagamento, $formaPagamento);
    if (!empty($erros)) {
        return ['sucesso' => false, 'erros' => $erros];
    }

    $pdo = getConexao();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare(
            'INSERT INTO pagamentos (mensalidade_id, valor_pago, data_pagamento, forma_pagamento, registrado_por, observacoes)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $mensalidadeId,
            $valorPago,
            $dataPagamento,
            $formaPagamento,
            $usuarioId,
            $observacoes !== '' ? $observacoes : null,
        ]);
        $novoId = (int) $pdo->lastInsertId();

        // Mesma regra da atualizacao em lote (includes/mensalidades.php):
        // quitada -> em_dia; parcial e vencida -> continua vencida;
        // parcial e no prazo -> pendente.
        recalcularStatusMensalidades($mensalidadeId);

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    return ['sucesso' => true, 'mensagem' => 'Pagamento registrado com sucesso.', 'id' => $novoId];
}

// ============================================================
// Resumo financeiro do aluno (ficha do aluno)
// ============================================================

// Mensalidades em aberto (pendentes ou vencidas) do aluno, com o total ja
// pago e o saldo de cada uma. Retorna:
// [
//   'vencidas' => int, 'pendentes' => int,
//   'saldo_aberto' => float (soma de valor - pago das mensalidades em aberto),
//   'saldo_vencido' => float (a mesma soma, so das vencidas),
//   'proxima' => array|null (a em aberto de vencimento mais antigo, com
//                'pago', 'saldo' e 'dias_para_vencer'),
// ]
function resumoFinanceiroDoAluno(int $alunoId, int $academiaId): array
{
    atualizarMensalidadesVencidas();

    $pdo = getConexao();
    $stmt = $pdo->prepare(
        "SELECT m.id, m.valor, m.competencia, m.data_vencimento, m.status,
                " . SQL_TOTAL_PAGO_MENSALIDADE . " AS pago,
                DATEDIFF(m.data_vencimento, CURDATE()) AS dias_para_vencer
         FROM mensalidades m
         JOIN aluno_planos ap ON ap.id = m.aluno_plano_id
         JOIN alunos a ON a.id = ap.aluno_id
         WHERE ap.aluno_id = ? AND a.academia_id = ? AND m.status IN ('pendente', 'vencida')
         ORDER BY m.data_vencimento ASC, m.id ASC"
    );
    $stmt->execute([$alunoId, $academiaId]);

    $resumo = ['vencidas' => 0, 'pendentes' => 0, 'saldo_aberto' => 0.0, 'saldo_vencido' => 0.0, 'proxima' => null];

    foreach ($stmt->fetchAll() as $m) {
        $m['pago'] = round((float) $m['pago'], 2);
        $m['saldo'] = round(max((float) $m['valor'] - $m['pago'], 0), 2);
        $m['dias_para_vencer'] = (int) $m['dias_para_vencer'];

        $resumo[$m['status'] === 'vencida' ? 'vencidas' : 'pendentes']++;
        $resumo['saldo_aberto'] = round($resumo['saldo_aberto'] + $m['saldo'], 2);
        if ($m['status'] === 'vencida') {
            $resumo['saldo_vencido'] = round($resumo['saldo_vencido'] + $m['saldo'], 2);
        }
        $resumo['proxima'] ??= $m;
    }

    return $resumo;
}

// Situacao financeira do aluno, na ordem de prioridade:
// Vencida > Pendente > Em dia > Sem plano.
// "Pendente" so recebe a cor de atencao quando a proxima a pagar vence
// dentro da mesma janela usada pelos alertas (DIAS_ALERTA_VENCIMENTO_PROXIMO);
// fora dela e a situacao normal de uma mensalidade no prazo (cor neutra).
// Retorna ['rotulo' => string, 'classe' => classe CSS do badge].
function situacaoFinanceiraAluno(array $resumoFinanceiro, bool $temPlanoAtivo): array
{
    if ($resumoFinanceiro['vencidas'] > 0) {
        return ['rotulo' => 'Vencida', 'classe' => 'badge-inativo'];
    }

    if ($resumoFinanceiro['pendentes'] > 0) {
        $proxima = $resumoFinanceiro['proxima'];
        $dentroDaJanela = $proxima !== null && $proxima['dias_para_vencer'] <= DIAS_ALERTA_VENCIMENTO_PROXIMO;

        return ['rotulo' => 'Pendente', 'classe' => $dentroDaJanela ? 'badge-pendente' : 'badge-neutro'];
    }

    if ($temPlanoAtivo) {
        return ['rotulo' => 'Em dia', 'classe' => 'badge-ativo'];
    }

    return ['rotulo' => 'Sem plano', 'classe' => 'badge-neutro'];
}
