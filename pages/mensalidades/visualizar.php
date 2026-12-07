<?php

require_once __DIR__ . '/../../includes/layout.php';
require_once __DIR__ . '/../../includes/mensalidades.php';
require_once __DIR__ . '/../../includes/pagamentos.php';

// Financeiro e visivel apenas a admin/recepcionista.
exigirPerfil(['admin', 'recepcionista']);

$academiaId = academiaAtualId();

$usuarioLogado = usuarioAtual();
$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;

try {
    $mensalidade = buscarMensalidadePorId($id, $academiaId);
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
    $totalPago = totalPagoMensalidade($id, $academiaId);
    $pagamentos = listarPagamentosPorMensalidade($id, $academiaId);
} catch (Throwable $e) {
    error_log('Erro ao carregar pagamentos da mensalidade: ' . $e->getMessage());
    $totalPago = 0.0;
    $pagamentos = [];
}

$valorRestante = round((float) $mensalidade['valor'] - $totalPago, 2);
$cancelada = $mensalidade['status'] === 'cancelada';
$podePagar = !$cancelada && $valorRestante > 0;
// So mensalidade sem nenhum pagamento pode ser cancelada.
$podeCancelar = !$cancelada && $totalPago <= 0;

$mensagemSucesso = $_SESSION['flash_sucesso'] ?? null;
unset($_SESSION['flash_sucesso']);
$mensagemErro = $_SESSION['flash_erro'] ?? null;
unset($_SESSION['flash_erro']);

iniciarLayout('Mensalidade', $usuarioLogado, 'mensalidades');
?>
    <a href="<?= htmlspecialchars(urlVoltar('/evfit/pages/mensalidades/index.php'), ENT_QUOTES, 'UTF-8') ?>" class="link-voltar"><?= icone('arrow-left') ?> Voltar</a>
    <div class="cabecalho-pagina" style="margin-top:8px;">
        <h2>Mensalidade - <?= htmlspecialchars(formatarCompetencia($mensalidade['competencia']), ENT_QUOTES, 'UTF-8') ?></h2>
        <?php if ($podePagar): ?>
            <a href="/evfit/pages/pagamentos/novo.php?mensalidade_id=<?= (int) $mensalidade['id'] ?>" class="btn-primario">Registrar pagamento</a>
        <?php endif; ?>
    </div>

    <?php if ($mensagemSucesso): ?>
        <div class="alerta alerta-sucesso"><?= htmlspecialchars($mensagemSucesso, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>
    <?php if ($mensagemErro): ?>
        <div class="alerta alerta-erro"><?= htmlspecialchars($mensagemErro, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <?php if ($cancelada): ?>
        <div class="alerta alerta-aviso">
            <strong>Mensalidade cancelada</strong>
            em <?= htmlspecialchars(formatarDataHora($mensalidade['data_cancelamento']), ENT_QUOTES, 'UTF-8') ?>
            por <?= htmlspecialchars($mensalidade['cancelado_por_nome'] ?? '-', ENT_QUOTES, 'UTF-8') ?>.
            Motivo: <?= htmlspecialchars($mensalidade['motivo_cancelamento'] ?? '-', ENT_QUOTES, 'UTF-8') ?>
        </div>
    <?php endif; ?>

    <div class="detalhes-card">
        <span class="badge <?= classeBadgeMensalidade($mensalidade['status']) ?>"><?= rotuloMensalidade($mensalidade['status']) ?></span>

        <div class="detalhes-grid">
            <div>
                <div class="campo-label">Aluno</div>
                <div class="campo-valor">
                    <a href="/evfit/pages/alunos/visualizar.php?id=<?= (int) $mensalidade['aluno_id'] ?>" class="link-acao">
                        <?= htmlspecialchars($mensalidade['aluno_nome'], ENT_QUOTES, 'UTF-8') ?>
                    </a>
                </div>
            </div>
            <div>
                <div class="campo-label">Plano</div>
                <div class="campo-valor"><?= htmlspecialchars($mensalidade['plano_nome'], ENT_QUOTES, 'UTF-8') ?></div>
            </div>
            <div>
                <div class="campo-label">Valor</div>
                <div class="campo-valor">R$ <?= number_format((float) $mensalidade['valor'], 2, ',', '.') ?></div>
            </div>
            <div>
                <div class="campo-label">Vencimento</div>
                <div class="campo-valor"><?= htmlspecialchars(formatarData($mensalidade['data_vencimento']), ENT_QUOTES, 'UTF-8') ?></div>
            </div>
            <div>
                <div class="campo-label">Competência</div>
                <div class="campo-valor"><?= htmlspecialchars(formatarCompetencia($mensalidade['competencia']), ENT_QUOTES, 'UTF-8') ?></div>
            </div>
            <div>
                <div class="campo-label">Gerada em</div>
                <div class="campo-valor"><?= htmlspecialchars(formatarDataHora($mensalidade['data_criacao']), ENT_QUOTES, 'UTF-8') ?></div>
            </div>
            <div>
                <div class="campo-label">Origem</div>
                <div class="campo-valor">
                    <?= htmlspecialchars(origemMensalidade($mensalidade), ENT_QUOTES, 'UTF-8') ?>
                    <?php if (!empty($mensalidade['ciclo_inicio'])): ?>
                        (ciclo iniciado em <?= htmlspecialchars(formatarData($mensalidade['ciclo_inicio']), ENT_QUOTES, 'UTF-8') ?>)
                    <?php endif; ?>
                </div>
            </div>
            <div>
                <div class="campo-label">Valor pago</div>
                <div class="campo-valor">R$ <?= number_format($totalPago, 2, ',', '.') ?></div>
            </div>
            <div>
                <div class="campo-label">Saldo em aberto</div>
                <div class="campo-valor"><?= $cancelada ? 'R$ 0,00 (cancelada)' : formatarMoeda(max($valorRestante, 0)) ?></div>
            </div>
        </div>
    </div>

    <?php if ($podeCancelar): ?>
        <div class="detalhes-card" style="margin-top:16px;">
            <h3 style="margin-top:0;">Cancelar mensalidade</h3>
            <p class="nota">Use quando a cobrança não deve mais ser feita (por exemplo, lançada por engano). A mensalidade cancelada deixa de aparecer nos alertas e na inadimplência, não aceita pagamento e o ciclo não é gerado de novo.</p>
            <form method="POST" action="/evfit/pages/mensalidades/cancelar.php" class="form-cadastro"
                  data-confirmar data-mensagem="Cancelar esta mensalidade? Esta ação não pode ser desfeita.">
                <?= campoCsrf() ?>
                <input type="hidden" name="id" value="<?= (int) $mensalidade['id'] ?>">
                <label for="motivo_cancelamento">Motivo do cancelamento *</label>
                <textarea id="motivo_cancelamento" name="motivo_cancelamento" rows="2" required maxlength="<?= MOTIVO_CANCELAMENTO_MAXIMO ?>"></textarea>
                <div class="acoes-form">
                    <button type="submit" class="btn-perigo">Cancelar mensalidade</button>
                </div>
            </form>
        </div>
    <?php endif; ?>

    <div class="tabela-wrapper" style="margin-top:16px;">
        <h3>Pagamentos registrados</h3>
        <table class="tabela">
            <thead>
            <tr>
                <th>Data</th>
                <th>Forma</th>
                <th>Valor pago</th>
                <th>Registrado por</th>
                <th>Observações</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($pagamentos as $pg): ?>
                <tr>
                    <td><?= htmlspecialchars(formatarData($pg['data_pagamento']), ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= htmlspecialchars($pg['forma_pagamento'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td>R$ <?= number_format((float) $pg['valor_pago'], 2, ',', '.') ?></td>
                    <td><?= htmlspecialchars($pg['registrado_por_nome'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= $pg['observacoes'] ? htmlspecialchars($pg['observacoes'], ENT_QUOTES, 'UTF-8') : '-' ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (empty($pagamentos)): ?>
                <tr><td colspan="5">Nenhum pagamento registrado para esta mensalidade.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
<?php finalizarLayout(); ?>
