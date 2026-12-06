<?php

require_once __DIR__ . '/../../includes/layout.php';
require_once __DIR__ . '/../../includes/mensalidades.php';
require_once __DIR__ . '/../../includes/pagamentos.php';

// Financeiro e visivel apenas a admin/recepcionista.
exigirPerfil(['admin', 'recepcionista']);

$academiaId = academiaAtualId();

$usuarioLogado = usuarioAtual();
$mensalidadeId = isset($_GET['mensalidade_id']) ? (int) $_GET['mensalidade_id']
    : (isset($_POST['mensalidade_id']) ? (int) $_POST['mensalidade_id'] : 0);

try {
    $mensalidade = buscarMensalidadePorId($mensalidadeId, $academiaId);
} catch (Throwable $e) {
    error_log('Erro ao buscar mensalidade: ' . $e->getMessage());
    http_response_code(500);
    die('Erro ao carregar mensalidade. Tente novamente mais tarde.');
}

if (!$mensalidade) {
    http_response_code(404);
    die('Mensalidade não encontrada.');
}

try {
    $totalPago = totalPagoMensalidade($mensalidadeId, $academiaId);
} catch (Throwable $e) {
    error_log('Erro ao calcular total pago: ' . $e->getMessage());
    $totalPago = 0.0;
}

$valorRestante = round((float) $mensalidade['valor'] - $totalPago, 2);

$erros = [];
$valores = [
    'valor_pago' => $valorRestante > 0 ? number_format($valorRestante, 2, ',', '') : '',
    'data_pagamento' => date('Y-m-d'),
    'forma_pagamento' => '',
    'observacoes' => '',
];

$cancelada = $mensalidade['status'] === 'cancelada';

if (!$cancelada && $valorRestante > 0 && $_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (array_keys($valores) as $campo) {
        $valores[$campo] = $_POST[$campo] ?? '';
    }

    try {
        $resultado = registrarPagamento($mensalidadeId, $academiaId, $valores, (int) $usuarioLogado['id']);
    } catch (Throwable $e) {
        error_log('Erro ao registrar pagamento: ' . $e->getMessage());
        $resultado = ['sucesso' => false, 'erros' => ['Erro ao registrar o pagamento. Tente novamente mais tarde.']];
    }

    if ($resultado['sucesso']) {
        $_SESSION['flash_sucesso'] = $resultado['mensagem'];
        header('Location: /evfit/pages/mensalidades/visualizar.php?id=' . $mensalidadeId);
        exit;
    }

    $erros = $resultado['erros'];
}

iniciarLayout('Registrar pagamento', $usuarioLogado, 'pagamentos');
?>
    <a href="/evfit/pages/mensalidades/visualizar.php?id=<?= (int) $mensalidadeId ?>" class="link-voltar"><?= icone('arrow-left') ?> Voltar</a>
    <h2>Registrar pagamento</h2>
    <p class="nota">
        Aluno: <strong><?= htmlspecialchars($mensalidade['aluno_nome'], ENT_QUOTES, 'UTF-8') ?></strong> -
        Competência: <strong><?= htmlspecialchars(formatarCompetencia($mensalidade['competencia']), ENT_QUOTES, 'UTF-8') ?></strong><br>
        Valor da mensalidade: <strong>R$ <?= number_format((float) $mensalidade['valor'], 2, ',', '.') ?></strong> -
        Já pago: <strong>R$ <?= number_format($totalPago, 2, ',', '.') ?></strong> -
        Restante: <strong>R$ <?= number_format(max($valorRestante, 0), 2, ',', '.') ?></strong>
    </p>

    <?php if (!empty($erros)): ?>
        <div class="alerta alerta-erro">
            <ul>
                <?php foreach ($erros as $erro): ?>
                    <li><?= htmlspecialchars($erro, ENT_QUOTES, 'UTF-8') ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php if ($cancelada): ?>
        <div class="alerta alerta-aviso">Esta mensalidade está cancelada e não aceita pagamentos.</div>
        <a href="/evfit/pages/mensalidades/visualizar.php?id=<?= (int) $mensalidadeId ?>" class="link-acao">Voltar para a mensalidade</a>
    <?php elseif ($valorRestante <= 0): ?>
        <div class="alerta alerta-sucesso">Esta mensalidade já está totalmente paga.</div>
        <a href="/evfit/pages/mensalidades/visualizar.php?id=<?= (int) $mensalidadeId ?>" class="link-acao">Voltar para a mensalidade</a>
    <?php else: ?>
        <form method="POST" action="/evfit/pages/pagamentos/novo.php?mensalidade_id=<?= (int) $mensalidadeId ?>" class="form-cadastro" novalidate>
            <?= campoCsrf() ?>
            <input type="hidden" name="mensalidade_id" value="<?= (int) $mensalidadeId ?>">

            <label for="valor_pago">Valor pago (R$) *</label>
            <input type="text" id="valor_pago" name="valor_pago" required placeholder="150,00"
                   value="<?= htmlspecialchars($valores['valor_pago'], ENT_QUOTES, 'UTF-8') ?>">

            <label for="data_pagamento">Data do pagamento *</label>
            <input type="date" id="data_pagamento" name="data_pagamento" required
                   value="<?= htmlspecialchars($valores['data_pagamento'], ENT_QUOTES, 'UTF-8') ?>">

            <label for="forma_pagamento">Forma de pagamento *</label>
            <select id="forma_pagamento" name="forma_pagamento" required>
                <option value="">Selecione...</option>
                <?php foreach (FORMAS_PAGAMENTO_VALIDAS as $forma): ?>
                    <option value="<?= htmlspecialchars($forma, ENT_QUOTES, 'UTF-8') ?>" <?= $valores['forma_pagamento'] === $forma ? 'selected' : '' ?>>
                        <?= htmlspecialchars($forma, ENT_QUOTES, 'UTF-8') ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <label for="observacoes">Observações</label>
            <textarea id="observacoes" name="observacoes" rows="3"><?= htmlspecialchars($valores['observacoes'], ENT_QUOTES, 'UTF-8') ?></textarea>

            <div class="acoes-form">
                <button type="submit" class="btn-primario">Registrar pagamento</button>
            </div>
        </form>
    <?php endif; ?>
<?php finalizarLayout(); ?>
