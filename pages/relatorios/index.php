<?php

require_once __DIR__ . '/../../includes/layout.php';

// Area de relatorios: acessivel a qualquer usuario autenticado. Os links
// para relatorios financeiros (que exigem admin/recepcionista, mesma
// regra do modulo financeiro) sao ocultados para instrutor - mas cada
// pagina de relatorio tambem reforca a mesma verificacao no servidor
// (exigirPerfil), nao dependendo apenas desta ocultacao de link.
exigirLogin();

$usuarioLogado = usuarioAtual();
$podeVerFinanceiro = in_array($usuarioLogado['perfil'], ['admin', 'recepcionista'], true);

iniciarLayout('Relatórios', $usuarioLogado, 'relatorios', 'conteudo conteudo-larga');
?>
    <div class="cabecalho-pagina">
        <h2>Relatórios</h2>
    </div>
    <p class="nota mt-0">Central de análise com dados reais do sistema.</p>

    <div class="relatorios-grid">
        <a href="/evfit/pages/relatorios/alunos.php" class="relatorio-card">
            <div class="relatorio-card-icone"><?= icone('users') ?></div>
            <h3>Relatório de Alunos</h3>
            <p>Lista de alunos com filtros por nome e status, e resumo de ativos/inativos.</p>
        </a>

        <?php if ($podeVerFinanceiro): ?>
        <a href="/evfit/pages/relatorios/financeiro.php" class="relatorio-card">
            <div class="relatorio-card-icone"><?= icone('dollar') ?></div>
            <h3>Relatório Financeiro</h3>
            <p>Resumo de valores previstos, recebidos, pendentes e vencidos por período.</p>
        </a>

        <a href="/evfit/pages/relatorios/mensalidades.php" class="relatorio-card">
            <div class="relatorio-card-icone"><?= icone('card') ?></div>
            <h3>Relatório de Mensalidades</h3>
            <p>Mensalidades detalhadas, com filtros por aluno, status e competência.</p>
        </a>

        <a href="/evfit/pages/relatorios/pagamentos.php" class="relatorio-card">
            <div class="relatorio-card-icone"><?= icone('dollar') ?></div>
            <h3>Relatório de Pagamentos</h3>
            <p>Pagamentos registrados, com filtros por período, forma de pagamento e aluno.</p>
        </a>
        <?php endif; ?>

        <a href="/evfit/pages/relatorios/frequencia.php" class="relatorio-card">
            <div class="relatorio-card-icone"><?= icone('clock') ?></div>
            <h3>Relatório de Frequência</h3>
            <p>Registros de frequência por período e aluno, com resumo de totais.</p>
        </a>

        <a href="/evfit/pages/relatorios/treinos.php" class="relatorio-card">
            <div class="relatorio-card-icone"><?= icone('activity') ?></div>
            <h3>Relatório de Treinos</h3>
            <p>Treinos cadastrados de todos os alunos, com filtros por aluno, status e período.</p>
        </a>

        <a href="/evfit/pages/relatorios/avaliacoes.php" class="relatorio-card">
            <div class="relatorio-card-icone"><?= icone('bar-chart') ?></div>
            <h3>Relatório de Avaliações / Evolução</h3>
            <p>Avaliações físicas com evolução cronológica por aluno.</p>
        </a>
    </div>
<?php finalizarLayout(); ?>
