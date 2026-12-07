<?php

require_once __DIR__ . '/../../includes/layout.php';
require_once __DIR__ . '/../../includes/relatorios.php';
require_once __DIR__ . '/../../includes/csv.php';

// Financeiro e visivel apenas a admin/recepcionista (mesma regra de
// mensalidades/index.php e pagamentos/index.php; instrutor nao possui
// nenhuma permissao financeira).
exigirPerfil(['admin', 'recepcionista']);

$academiaId = academiaAtualId();

$usuarioLogado = usuarioAtual();

$dataInicio = trim($_GET['data_inicio'] ?? '');
$dataFim = trim($_GET['data_fim'] ?? '');
$periodoPadrao = false;

// Sem filtro informado: usa o mes atual como periodo padrao.
if ($dataInicio === '' && $dataFim === '') {
    $dataInicio = date('Y-m-01');
    $dataFim = date('Y-m-t');
    $periodoPadrao = true;
}

$erros = validarIntervaloDatas($dataInicio, $dataFim);
if (empty($erros) && ($dataInicio === '' || $dataFim === '')) {
    $erros[] = 'Informe as duas datas do período (inicial e final).';
}

$resumo = [
    'previsto_total' => 0.0, 'previsto_qtd' => 0,
    'em_dia_total' => 0.0, 'em_dia_qtd' => 0,
    'pendente_total' => 0.0, 'pendente_qtd' => 0,
    'vencido_total' => 0.0, 'vencido_qtd' => 0,
    'cancelado_total' => 0.0, 'cancelado_qtd' => 0,
    'recebido_total' => 0.0, 'recebido_qtd' => 0,
];

if (empty($erros)) {
    try {
        $resumo = resumoFinanceiroPeriodo($academiaId, $dataInicio, $dataFim);
        $erroCarregamento = null;
    } catch (Throwable $e) {
        error_log('Erro ao gerar relatorio financeiro: ' . $e->getMessage());
        $erroCarregamento = 'Não foi possível carregar o relatório. Tente novamente mais tarde.';
    }
} else {
    $erroCarregamento = null;
}

// Filtros em texto, para o cabecalho de impressao.
$filtrosImpressao = [
    'Período' => descreverPeriodo($dataInicio, $dataFim) . ($periodoPadrao ? ' (mês atual)' : ''),
];

// Exportacao CSV: mesmos filtros, permissoes e academia da tela.
if (exportacaoCsvSolicitada() && empty($erros) && $erroCarregamento === null) {
    try {
        $linhas = [];
        foreach ([
            ['Previsto (vencimento no período)', 'previsto'], ['Recebido (pagamentos no período)', 'recebido'],
            ['Em dia', 'em_dia'], ['Pendente', 'pendente'], ['Vencido', 'vencido'], ['Cancelado', 'cancelado'],
        ] as [$rotulo, $chave]) {
            $linhas[] = [$rotulo, (int) $resumo[$chave . '_qtd'], csvNumero($resumo[$chave . '_total'])];
        }
        enviarCsv('financeiro', ['Indicador', 'Quantidade', 'Valor (R$)'], $linhas);
    } catch (Throwable $e) {
        error_log('Erro ao exportar relatorio de financeiro: ' . $e->getMessage());
        $erroCarregamento = 'Não foi possível exportar o relatório. Tente novamente mais tarde.';
    }
}

iniciarLayout('Relatório Financeiro', $usuarioLogado, 'relatorios', 'conteudo conteudo-larga');
?>
    <a href="/evfit/pages/relatorios/index.php" class="link-voltar"><?= icone('arrow-left') ?> Relatórios</a>
    <div class="cabecalho-pagina" style="margin-top:8px;">
        <h2>Relatório Financeiro</h2>
        <?php botoesRelatorio(urlExportacaoCsv()); ?>
    </div>
    <?php cabecalhoImpressao('Relatório Financeiro', $filtrosImpressao); ?>

    <?php if ($erroCarregamento): ?>
        <div class="alerta alerta-erro"><?= htmlspecialchars($erroCarregamento, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>
    <?php if (!empty($erros)): ?>
        <div class="alerta alerta-erro">
            <ul>
                <?php foreach ($erros as $erro): ?>
                    <li><?= htmlspecialchars($erro, ENT_QUOTES, 'UTF-8') ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form method="GET" action="/evfit/pages/relatorios/financeiro.php" class="form-busca">
        <div class="campo">
            <label for="data_inicio">Data inicial</label>
            <input type="date" id="data_inicio" name="data_inicio" value="<?= htmlspecialchars($dataInicio, ENT_QUOTES, 'UTF-8') ?>">
        </div>
        <div class="campo">
            <label for="data_fim">Data final</label>
            <input type="date" id="data_fim" name="data_fim" value="<?= htmlspecialchars($dataFim, ENT_QUOTES, 'UTF-8') ?>">
        </div>
        <div class="campo">
            <button type="submit" class="btn-primario">Filtrar</button>
        </div>
        <div class="campo">
            <a href="/evfit/pages/relatorios/financeiro.php" class="link-acao">Limpar (mês atual)</a>
        </div>
    </form>

    <?php if ($periodoPadrao): ?>
        <p class="nota">Nenhum período informado - exibindo o mês atual (<?= htmlspecialchars(formatarData($dataInicio), ENT_QUOTES, 'UTF-8') ?> a <?= htmlspecialchars(formatarData($dataFim), ENT_QUOTES, 'UTF-8') ?>).</p>
    <?php endif; ?>

    <p class="nota">
        "Previsto", "em dia", "pendente", "vencido" e "cancelado" consideram mensalidades cujo <strong>vencimento</strong> está no período acima.
        "Recebido" considera pagamentos cuja <strong>data de pagamento</strong> está no período acima (pode incluir pagamentos de mensalidades de outra competência).
    </p>

    <h3 class="dashboard-secao-titulo">Resumo do período</h3>
    <div class="dashboard-cards">
        <div class="stat-card">
            <div class="stat-valor">R$ <?= number_format($resumo['previsto_total'], 2, ',', '.') ?></div>
            <div class="stat-rotulo">Valor previsto (<?= (int) $resumo['previsto_qtd'] ?> mensalidades)</div>
        </div>
        <div class="stat-card">
            <div class="stat-valor">R$ <?= number_format($resumo['recebido_total'], 2, ',', '.') ?></div>
            <div class="stat-rotulo">Valor recebido (<?= (int) $resumo['recebido_qtd'] ?> pagamentos)</div>
        </div>
        <div class="stat-card stat-card-alerta">
            <div class="stat-valor">R$ <?= number_format($resumo['pendente_total'], 2, ',', '.') ?></div>
            <div class="stat-rotulo">Pendente (<?= (int) $resumo['pendente_qtd'] ?> mensalidades)</div>
        </div>
        <div class="stat-card stat-card-alerta">
            <div class="stat-valor">R$ <?= number_format($resumo['vencido_total'], 2, ',', '.') ?></div>
            <div class="stat-rotulo">Vencido (<?= (int) $resumo['vencido_qtd'] ?> mensalidades)</div>
        </div>
        <div class="stat-card">
            <div class="stat-valor">R$ <?= number_format($resumo['em_dia_total'], 2, ',', '.') ?></div>
            <div class="stat-rotulo">Em dia (<?= (int) $resumo['em_dia_qtd'] ?> mensalidades)</div>
        </div>
        <div class="stat-card">
            <div class="stat-valor">R$ <?= number_format($resumo['cancelado_total'], 2, ',', '.') ?></div>
            <div class="stat-rotulo">Cancelado (<?= (int) $resumo['cancelado_qtd'] ?> mensalidades)</div>
        </div>
    </div>

    <p class="nota nao-imprimir" style="margin-top:16px;">
        Para o detalhamento linha a linha, consulte o
        <a href="/evfit/pages/relatorios/mensalidades.php" class="link-acao">Relatório de Mensalidades</a>
        ou o <a href="/evfit/pages/relatorios/pagamentos.php" class="link-acao">Relatório de Pagamentos</a>.
    </p>
<?php finalizarLayout(); ?>
