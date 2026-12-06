<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/mensalidades.php';
require_once __DIR__ . '/planos.php'; // reutiliza parseValorMonetario()

// Modulo de pagamentos.
// Controle de acesso: admin e recepcionista (instrutor nao
// possui nenhuma permissao financeira).
//
// Suporta pagamentos parciais: uma mensalidade pode ter varias linhas
// em `pagamentos` (schema.sql); a soma delas determina se foi quitada.
// Edicao/exclusao de pagamento, notificacoes e gateway ainda nao
// estao implementados - aqui o pagamento e somente registrado e consultado.

const FORMAS_PAGAMENTO_VALIDAS = [
    'Dinheiro',
    'PIX',
    'Cartão de débito',
    'Cartão de crédito',
    'Transferência',
];

function totalPagoMensalidade(int $mensalidadeId): float
{
    $pdo = getConexao();
    $stmt = $pdo->prepare('SELECT COALESCE(SUM(valor_pago), 0) AS total FROM pagamentos WHERE mensalidade_id = ?');
    $stmt->execute([$mensalidadeId]);
    $resultado = $stmt->fetch();

    return round((float) $resultado['total'], 2);
}

// $mensalidade precisa conter pelo menos as chaves 'id' e 'valor'
// (formato retornado por buscarMensalidadePorId()).
function valorRestanteMensalidade(array $mensalidade): float
{
    $totalPago = totalPagoMensalidade((int) $mensalidade['id']);

    return round((float) $mensalidade['valor'] - $totalPago, 2);
}

function listarPagamentosPorMensalidade(int $mensalidadeId): array
{
    $pdo = getConexao();
    $stmt = $pdo->prepare(
        'SELECT pg.id, pg.mensalidade_id, pg.valor_pago, pg.data_pagamento, pg.forma_pagamento, pg.observacoes,
                u.nome AS registrado_por_nome
         FROM pagamentos pg
         JOIN usuarios u ON u.id = pg.registrado_por
         WHERE pg.mensalidade_id = ?
         ORDER BY pg.data_pagamento DESC, pg.id DESC'
    );
    $stmt->execute([$mensalidadeId]);

    return $stmt->fetchAll();
}

function listarPagamentos(?string $busca): array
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
            WHERE 1 = 1';
    $params = [];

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
function registrarPagamento(int $mensalidadeId, array $dados, int $usuarioId): array
{
    $mensalidade = buscarMensalidadePorId($mensalidadeId);
    if (!$mensalidade) {
        return ['sucesso' => false, 'erros' => ['Mensalidade não encontrada.']];
    }

    if ($mensalidade['status'] === 'cancelada') {
        return ['sucesso' => false, 'erros' => ['Esta mensalidade está cancelada e não aceita pagamentos.']];
    }

    $valorMensalidade = round((float) $mensalidade['valor'], 2);
    $totalPago = totalPagoMensalidade($mensalidadeId);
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

        $novoTotalPago = round($totalPago + $valorPago, 2);
        $novoStatus = $novoTotalPago >= $valorMensalidade ? 'em_dia' : 'pendente';

        $stmtStatus = $pdo->prepare('UPDATE mensalidades SET status = ? WHERE id = ?');
        $stmtStatus->execute([$novoStatus, $mensalidadeId]);

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    return ['sucesso' => true, 'mensagem' => 'Pagamento registrado com sucesso.', 'id' => $novoId];
}
