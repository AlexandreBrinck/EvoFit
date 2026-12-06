<?php

require_once __DIR__ . '/../../includes/layout.php';
require_once __DIR__ . '/../../includes/frequencia.php';
require_once __DIR__ . '/../../includes/alunos.php';
require_once __DIR__ . '/../../includes/relatorios.php'; // validarIntervaloDatas(), contarRegistrosEAlunosDistintos()
require_once __DIR__ . '/../../includes/csv.php';

// Consulta geral de frequencia e liberada aos tres perfis (mesma regra
// de frequencia/geral.php).
exigirLogin();

$academiaId = academiaAtualId();

$usuarioLogado = usuarioAtual();

$alunoFiltro = isset($_GET['aluno_id']) && $_GET['aluno_id'] !== '' ? (int) $_GET['aluno_id'] : null;
$dataInicio = trim($_GET['data_inicio'] ?? '');
$dataFim = trim($_GET['data_fim'] ?? '');

$erros = validarIntervaloDatas($dataInicio, $dataFim);

$registros = [];
$resumo = ['total_registros' => 0, 'total_alunos' => 0];
$erroCarregamento = null;

try {
    $alunos = listarAlunos($academiaId, null, null);
} catch (Throwable $e) {
    error_log('Erro ao listar alunos para filtro: ' . $e->getMessage());
    $alunos = [];
}

if (empty($erros)) {
    try {
        // listarFrequenciaGeral() ja existe em includes/frequencia.php e
        // usada por pages/frequencia/geral.php - reaproveitada aqui sem
        // alteracoes (mesmos filtros: aluno + periodo).
        $registros = listarFrequenciaGeral($academiaId, $alunoFiltro, $dataInicio !== '' ? $dataInicio : null, $dataFim !== '' ? $dataFim : null);
        $resumo = contarRegistrosEAlunosDistintos($registros);
    } catch (Throwable $e) {
        error_log('Erro ao gerar relatorio de frequencia: ' . $e->getMessage());
        $erroCarregamento = 'Não foi possível carregar o relatório. Tente novamente mais tarde.';
    }
}

// Filtros em texto, para o cabecalho de impressao.
$filtrosImpressao = [
    'Aluno' => nomeNaLista($alunos, $alunoFiltro, 'nome_completo'),
    'Período' => descreverPeriodo($dataInicio, $dataFim),
];

// Exportacao CSV: mesmos filtros, permissoes e academia da tela.
if (exportacaoCsvSolicitada() && empty($erros) && $erroCarregamento === null) {
    try {
        $linhas = array_map(fn ($r) => [
            csvTexto($r['aluno_nome']), csvData($r['data_hora_entrada']), formatarHora($r['data_hora_entrada']),
            csvTexto($r['registrado_por_nome']), csvTexto($r['observacoes']),
        ], $registros);
        enviarCsv('frequencia', ['Aluno', 'Data', 'Horário', 'Registrado por', 'Observações'], $linhas);
    } catch (Throwable $e) {
        error_log('Erro ao exportar relatorio de frequencia: ' . $e->getMessage());
        $erroCarregamento = 'Não foi possível exportar o relatório. Tente novamente mais tarde.';
    }
}

iniciarLayout('Relatório de Frequência', $usuarioLogado, 'relatorios', 'conteudo conteudo-larga');
?>
    <a href="/evfit/pages/relatorios/index.php" class="link-voltar"><?= icone('arrow-left') ?> Relatórios</a>
    <div class="cabecalho-pagina" style="margin-top:8px;">
        <h2>Relatório de Frequência</h2>
        <?php botoesRelatorio(urlExportacaoCsv()); ?>
    </div>
    <?php cabecalhoImpressao('Relatório de Frequência', $filtrosImpressao); ?>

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
            <div class="stat-valor"><?= (int) $resumo['total_registros'] ?></div>
            <div class="stat-rotulo">Registros no período filtrado</div>
        </div>
        <div class="stat-card">
            <div class="stat-valor"><?= (int) $resumo['total_alunos'] ?></div>
            <div class="stat-rotulo">Alunos com frequência registrada</div>
        </div>
    </div>

    <form method="GET" action="/evfit/pages/relatorios/frequencia.php" class="form-busca">
        <div class="campo">
            <label for="aluno_id">Aluno</label>
            <select id="aluno_id" name="aluno_id">
                <option value="">Todos</option>
                <?php foreach ($alunos as $a): ?>
                    <option value="<?= (int) $a['id'] ?>" <?= $alunoFiltro === (int) $a['id'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($a['nome_completo'], ENT_QUOTES, 'UTF-8') ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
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
        <?php if ($alunoFiltro !== null || $dataInicio !== '' || $dataFim !== ''): ?>
            <div class="campo">
                <a href="/evfit/pages/relatorios/frequencia.php" class="link-acao">Limpar filtros</a>
            </div>
        <?php endif; ?>
    </form>

    <?php if (empty($registros)): ?>
        <div class="estado-vazio">
            <div class="estado-vazio-icone"><?= icone('clock') ?></div>
            <h3>Nenhum registro encontrado</h3>
            <p>Ajuste os filtros para ver outros registros de frequência.</p>
        </div>
    <?php else: ?>
    <div class="tabela-wrapper">
        <table class="tabela">
            <thead>
            <tr>
                <th>Aluno</th>
                <th>Data/hora</th>
                <th>Registrado por</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($registros as $r): ?>
                <tr>
                    <td><?= htmlspecialchars($r['aluno_nome'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= htmlspecialchars(formatarDataHora($r['data_hora_entrada']), ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= $r['registrado_por_nome'] ? htmlspecialchars($r['registrado_por_nome'], ENT_QUOTES, 'UTF-8') : '-' ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
<?php finalizarLayout(); ?>
