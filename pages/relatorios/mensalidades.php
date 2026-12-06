<?php

require_once __DIR__ . '/../../includes/layout.php';
require_once __DIR__ . '/../../includes/relatorios.php';
require_once __DIR__ . '/../../includes/alunos.php';
require_once __DIR__ . '/../../includes/csv.php';

// Financeiro e visivel apenas a admin/recepcionista (mesma regra de
// mensalidades/index.php).
exigirPerfil(['admin', 'recepcionista']);

$academiaId = academiaAtualId();

$usuarioLogado = usuarioAtual();

$alunoId = isset($_GET['aluno_id']) && $_GET['aluno_id'] !== '' ? (int) $_GET['aluno_id'] : null;
$statusFiltro = $_GET['status'] ?? '';
$competenciaInicio = trim($_GET['competencia_inicio'] ?? '');
$competenciaFim = trim($_GET['competencia_fim'] ?? '');

$erros = [];
foreach (['competencia_inicio' => $competenciaInicio, 'competencia_fim' => $competenciaFim] as $campo => $valor) {
    if ($valor !== '' && !DateTime::createFromFormat('Y-m', $valor)) {
        $erros[] = 'Competência inválida.';
    }
}
if (empty($erros) && $competenciaInicio !== '' && $competenciaFim !== '' && $competenciaInicio > $competenciaFim) {
    $erros[] = 'A competência inicial não pode ser posterior à final.';
}

$mensalidades = [];
$resumoStatus = ['em_dia' => 0, 'pendente' => 0, 'vencida' => 0, 'cancelada' => 0, 'saldo_aberto' => 0.0];
$erroCarregamento = null;

try {
    $alunos = listarAlunos($academiaId, null, null);
} catch (Throwable $e) {
    error_log('Erro ao listar alunos para filtro: ' . $e->getMessage());
    $alunos = [];
}

if (empty($erros)) {
    try {
        $mensalidades = relatorioMensalidades($academiaId, $alunoId, $statusFiltro !== '' ? $statusFiltro : null, $competenciaInicio, $competenciaFim);
        $resumoStatus = resumoStatusMensalidades($mensalidades);
    } catch (Throwable $e) {
        error_log('Erro ao gerar relatorio de mensalidades: ' . $e->getMessage());
        $mensalidades = [];
        $erroCarregamento = 'Não foi possível carregar o relatório. Tente novamente mais tarde.';
    }
}

// Filtros em texto, para o cabecalho de impressao.
$filtrosImpressao = [
    'Aluno' => nomeNaLista($alunos, $alunoId, 'nome_completo'),
    'Status' => $statusFiltro !== '' ? rotuloMensalidade($statusFiltro) : null,
    'Competência' => descreverPeriodo($competenciaInicio, $competenciaFim, fn ($c) => formatarCompetencia($c . '-01')),
];

// Exportacao CSV: mesmos filtros, permissoes e academia da tela.
if (exportacaoCsvSolicitada() && empty($erros) && $erroCarregamento === null) {
    try {
        $registros = relatorioMensalidades($academiaId, $alunoId, $statusFiltro !== '' ? $statusFiltro : null, $competenciaInicio, $competenciaFim, LIMITE_EXPORTACAO_CSV);
        $linhas = array_map(fn ($m) => [
            csvTexto($m['aluno_nome']), csvTexto($m['plano_nome']), formatarCompetencia($m['competencia']), csvData($m['data_vencimento']),
            csvNumero($m['valor']), csvNumero($m['total_pago']), csvNumero(saldoEmAbertoMensalidade($m)), rotuloMensalidade($m['status']),
        ], $registros);
        enviarCsv('mensalidades', ['Aluno', 'Plano', 'Competência', 'Vencimento', 'Valor (R$)', 'Pago (R$)', 'Saldo em aberto (R$)', 'Status'], $linhas);
    } catch (Throwable $e) {
        error_log('Erro ao exportar relatorio de mensalidades: ' . $e->getMessage());
        $erroCarregamento = 'Não foi possível exportar o relatório. Tente novamente mais tarde.';
    }
}

iniciarLayout('Relatório de Mensalidades', $usuarioLogado, 'relatorios', 'conteudo conteudo-larga');
?>
    <a href="/evfit/pages/relatorios/index.php" class="link-voltar"><?= icone('arrow-left') ?> Relatórios</a>
    <div class="cabecalho-pagina" style="margin-top:8px;">
        <h2>Relatório de Mensalidades</h2>
        <?php botoesRelatorio(urlExportacaoCsv()); ?>
    </div>
    <?php cabecalhoImpressao('Relatório de Mensalidades', $filtrosImpressao); ?>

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
            <div class="stat-valor"><?= (int) $resumoStatus['em_dia'] ?></div>
            <div class="stat-rotulo">Em dia</div>
        </div>
        <div class="stat-card stat-card-alerta">
            <div class="stat-valor"><?= (int) $resumoStatus['pendente'] ?></div>
            <div class="stat-rotulo">Pendentes</div>
        </div>
        <div class="stat-card stat-card-alerta">
            <div class="stat-valor"><?= (int) $resumoStatus['vencida'] ?></div>
            <div class="stat-rotulo">Vencidas</div>
        </div>
        <div class="stat-card">
            <div class="stat-valor"><?= (int) $resumoStatus['cancelada'] ?></div>
            <div class="stat-rotulo">Canceladas</div>
        </div>
        <div class="stat-card stat-card-alerta">
            <div class="stat-valor"><?= formatarMoeda((float) $resumoStatus['saldo_aberto']) ?></div>
            <div class="stat-rotulo">Saldo em aberto</div>
        </div>
    </div>
    <p class="nota">Resumo calculado sobre os registros exibidos abaixo (já considerando os filtros aplicados).</p>

    <form method="GET" action="/evfit/pages/relatorios/mensalidades.php" class="form-busca">
        <div class="campo">
            <label for="aluno_id">Aluno</label>
            <select id="aluno_id" name="aluno_id">
                <option value="">Todos</option>
                <?php foreach ($alunos as $a): ?>
                    <option value="<?= (int) $a['id'] ?>" <?= $alunoId === (int) $a['id'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($a['nome_completo'], ENT_QUOTES, 'UTF-8') ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="campo">
            <label for="status">Status</label>
            <select id="status" name="status">
                <option value="">Todos</option>
                <option value="em_dia" <?= $statusFiltro === 'em_dia' ? 'selected' : '' ?>>Em dia</option>
                <option value="pendente" <?= $statusFiltro === 'pendente' ? 'selected' : '' ?>>Pendente</option>
                <option value="vencida" <?= $statusFiltro === 'vencida' ? 'selected' : '' ?>>Vencida</option>
                <option value="cancelada" <?= $statusFiltro === 'cancelada' ? 'selected' : '' ?>>Cancelada</option>
            </select>
        </div>
        <div class="campo">
            <label for="competencia_inicio">Competência de</label>
            <input type="month" id="competencia_inicio" name="competencia_inicio" value="<?= htmlspecialchars($competenciaInicio, ENT_QUOTES, 'UTF-8') ?>">
        </div>
        <div class="campo">
            <label for="competencia_fim">Competência até</label>
            <input type="month" id="competencia_fim" name="competencia_fim" value="<?= htmlspecialchars($competenciaFim, ENT_QUOTES, 'UTF-8') ?>">
        </div>
        <div class="campo">
            <button type="submit" class="btn-primario">Filtrar</button>
        </div>
        <?php if ($alunoId !== null || $statusFiltro !== '' || $competenciaInicio !== '' || $competenciaFim !== ''): ?>
            <div class="campo">
                <a href="/evfit/pages/relatorios/mensalidades.php" class="link-acao">Limpar filtros</a>
            </div>
        <?php endif; ?>
    </form>

    <?php if (empty($mensalidades)): ?>
        <div class="estado-vazio">
            <div class="estado-vazio-icone"><?= icone('card') ?></div>
            <h3>Nenhum registro encontrado</h3>
            <p>Ajuste os filtros para ver outras mensalidades.</p>
        </div>
    <?php else: ?>
    <div class="tabela-wrapper">
        <table class="tabela">
            <thead>
            <tr>
                <th>Aluno</th>
                <th>Plano</th>
                <th>Competência</th>
                <th>Valor</th>
                <th>Saldo em aberto</th>
                <th>Vencimento</th>
                <th>Status</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($mensalidades as $m): ?>
                <tr>
                    <td><?= htmlspecialchars($m['aluno_nome'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= htmlspecialchars($m['plano_nome'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= htmlspecialchars(formatarCompetencia($m['competencia']), ENT_QUOTES, 'UTF-8') ?></td>
                    <td>R$ <?= number_format((float) $m['valor'], 2, ',', '.') ?></td>
                    <td><?= formatarMoeda(saldoEmAbertoMensalidade($m)) ?></td>
                    <td><?= htmlspecialchars(formatarData($m['data_vencimento']), ENT_QUOTES, 'UTF-8') ?></td>
                    <td><span class="badge <?= classeBadgeMensalidade($m['status']) ?>"><?= rotuloMensalidade($m['status']) ?></span></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
    <?php if (count($mensalidades) >= LIMITE_RELATORIO): ?>
        <p class="nota">Exibindo os <?= LIMITE_RELATORIO ?> registros mais recentes que correspondem ao filtro. Refine os filtros para ver um conjunto mais específico. A exportação em CSV inclui até <?= number_format(LIMITE_EXPORTACAO_CSV, 0, ',', '.') ?> registros.</p>'
    <?php endif; ?>
<?php finalizarLayout(); ?>
