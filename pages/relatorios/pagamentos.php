<?php

require_once __DIR__ . '/../../includes/layout.php';
require_once __DIR__ . '/../../includes/relatorios.php';
require_once __DIR__ . '/../../includes/pagamentos.php'; // FORMAS_PAGAMENTO_VALIDAS
require_once __DIR__ . '/../../includes/csv.php';

// Financeiro e visivel apenas a admin/recepcionista (mesma regra de
// pagamentos/index.php).
exigirPerfil(['admin', 'recepcionista']);

$academiaId = academiaAtualId();

$usuarioLogado = usuarioAtual();

$dataInicio = trim($_GET['data_inicio'] ?? '');
$dataFim = trim($_GET['data_fim'] ?? '');
$formaPagamento = trim($_GET['forma_pagamento'] ?? '');
$alunoBusca = trim($_GET['aluno'] ?? '');

$erros = validarIntervaloDatas($dataInicio, $dataFim);

$pagamentos = [];
$total = 0.0;
$erroCarregamento = null;

if (empty($erros)) {
    try {
        $pagamentos = relatorioPagamentos($academiaId, $dataInicio, $dataFim, $formaPagamento !== '' ? $formaPagamento : null, $alunoBusca !== '' ? $alunoBusca : null);
        $total = totalPagamentos($pagamentos);
    } catch (Throwable $e) {
        error_log('Erro ao gerar relatorio de pagamentos: ' . $e->getMessage());
        $erroCarregamento = 'Não foi possível carregar o relatório. Tente novamente mais tarde.';
    }
}

// Filtros em texto, para o cabecalho de impressao.
$filtrosImpressao = [
    'Período' => descreverPeriodo($dataInicio, $dataFim),
    'Forma de pagamento' => $formaPagamento,
    'Aluno contém' => $alunoBusca,
];

// Exportacao CSV: mesmos filtros, permissoes e academia da tela.
if (exportacaoCsvSolicitada() && empty($erros) && $erroCarregamento === null) {
    try {
        $registros = relatorioPagamentos($academiaId, $dataInicio, $dataFim, $formaPagamento !== '' ? $formaPagamento : null, $alunoBusca !== '' ? $alunoBusca : null, LIMITE_EXPORTACAO_CSV);
        $linhas = array_map(fn ($p) => [
            csvTexto($p['aluno_nome']), formatarCompetencia($p['competencia']), csvData($p['data_pagamento']), csvNumero($p['valor_pago']),
            $p['forma_pagamento'], csvTexto($p['registrado_por_nome']), csvTexto($p['observacoes']),
        ], $registros);
        enviarCsv('pagamentos', ['Aluno', 'Competência', 'Data do pagamento', 'Valor pago (R$)', 'Forma de pagamento', 'Registrado por', 'Observações'], $linhas);
    } catch (Throwable $e) {
        error_log('Erro ao exportar relatorio de pagamentos: ' . $e->getMessage());
        $erroCarregamento = 'Não foi possível exportar o relatório. Tente novamente mais tarde.';
    }
}

iniciarLayout('Relatório de Pagamentos', $usuarioLogado, 'relatorios', 'conteudo conteudo-larga');
?>
    <a href="/evfit/pages/relatorios/index.php" class="link-voltar"><?= icone('arrow-left') ?> Relatórios</a>
    <div class="cabecalho-pagina" style="margin-top:8px;">
        <h2>Relatório de Pagamentos</h2>
        <?php botoesRelatorio(urlExportacaoCsv()); ?>
    </div>
    <?php cabecalhoImpressao('Relatório de Pagamentos', $filtrosImpressao); ?>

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

    <div class="dashboard-cards" style="margin-bottom:16px;">
        <div class="stat-card">
            <div class="stat-valor">R$ <?= number_format($total, 2, ',', '.') ?></div>
            <div class="stat-rotulo">Total recebido no período filtrado (<?= count($pagamentos) ?> pagamentos)</div>
        </div>
    </div>
    <p class="nota">Período e demais filtros aplicados sobre a <strong>data do pagamento</strong> (data em que o valor foi efetivamente recebido).</p>

    <form method="GET" action="/evfit/pages/relatorios/pagamentos.php" class="form-busca">
        <div class="campo">
            <label for="data_inicio">Data inicial</label>
            <input type="date" id="data_inicio" name="data_inicio" value="<?= htmlspecialchars($dataInicio, ENT_QUOTES, 'UTF-8') ?>">
        </div>
        <div class="campo">
            <label for="data_fim">Data final</label>
            <input type="date" id="data_fim" name="data_fim" value="<?= htmlspecialchars($dataFim, ENT_QUOTES, 'UTF-8') ?>">
        </div>
        <div class="campo">
            <label for="forma_pagamento">Forma de pagamento</label>
            <select id="forma_pagamento" name="forma_pagamento">
                <option value="">Todas</option>
                <?php foreach (FORMAS_PAGAMENTO_VALIDAS as $forma): ?>
                    <option value="<?= htmlspecialchars($forma, ENT_QUOTES, 'UTF-8') ?>" <?= $formaPagamento === $forma ? 'selected' : '' ?>>
                        <?= htmlspecialchars($forma, ENT_QUOTES, 'UTF-8') ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="campo">
            <label for="aluno">Aluno</label>
            <input type="text" id="aluno" name="aluno" value="<?= htmlspecialchars($alunoBusca, ENT_QUOTES, 'UTF-8') ?>" placeholder="Nome do aluno">
        </div>
        <div class="campo">
            <button type="submit" class="btn-primario">Filtrar</button>
        </div>
        <?php if ($dataInicio !== '' || $dataFim !== '' || $formaPagamento !== '' || $alunoBusca !== ''): ?>
            <div class="campo">
                <a href="/evfit/pages/relatorios/pagamentos.php" class="link-acao">Limpar filtros</a>
            </div>
        <?php endif; ?>
    </form>

    <?php if (empty($pagamentos)): ?>
        <div class="estado-vazio">
            <div class="estado-vazio-icone"><?= icone('dollar') ?></div>
            <h3>Nenhum registro encontrado</h3>
            <p>Ajuste os filtros para ver outros pagamentos.</p>
        </div>
    <?php else: ?>
    <div class="tabela-wrapper">
        <table class="tabela">
            <thead>
            <tr>
                <th>Aluno</th>
                <th>Competência</th>
                <th>Valor pago</th>
                <th>Data do pagamento</th>
                <th>Forma</th>
                <th>Registrado por</th>
                <th>Observações</th>
                <th class="acoes">Ações</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($pagamentos as $p): ?>
                <tr>
                    <td><?= htmlspecialchars($p['aluno_nome'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= htmlspecialchars(formatarCompetencia($p['competencia']), ENT_QUOTES, 'UTF-8') ?></td>
                    <td>R$ <?= number_format((float) $p['valor_pago'], 2, ',', '.') ?></td>
                    <td><?= htmlspecialchars(formatarData($p['data_pagamento']), ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= htmlspecialchars($p['forma_pagamento'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= htmlspecialchars($p['registrado_por_nome'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= $p['observacoes'] ? htmlspecialchars($p['observacoes'], ENT_QUOTES, 'UTF-8') : '-' ?></td>
                    <td class="acoes">
                        <a href="/evfit/pages/mensalidades/visualizar.php?id=<?= (int) $p['mensalidade_id'] ?>" class="link-acao">Ver mensalidade</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
    <?php if (count($pagamentos) >= LIMITE_RELATORIO): ?>
        <p class="nota">Exibindo os <?= LIMITE_RELATORIO ?> registros mais recentes que correspondem ao filtro. Refine os filtros para ver um conjunto mais específico. A exportação em CSV inclui até <?= number_format(LIMITE_EXPORTACAO_CSV, 0, ',', '.') ?> registros.</p>'
    <?php endif; ?>
<?php finalizarLayout(); ?>
