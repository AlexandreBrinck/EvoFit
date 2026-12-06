<?php

require_once __DIR__ . '/../../includes/layout.php';
require_once __DIR__ . '/../../includes/relatorios.php';
require_once __DIR__ . '/../../includes/alunos.php';
require_once __DIR__ . '/../../includes/treinos.php'; // classeBadgeTreino(), rotuloTreino()
require_once __DIR__ . '/../../includes/csv.php';

// Consulta de treinos e liberada aos tres perfis (mesma regra de
// treinos/index.php). Este relatorio e somente
// leitura: nao altera a regra de treino ativo unico por aluno nem o
// historico (reutiliza apenas consultas novas, de leitura).
exigirLogin();

$academiaId = academiaAtualId();

$usuarioLogado = usuarioAtual();

$alunoId = isset($_GET['aluno_id']) && $_GET['aluno_id'] !== '' ? (int) $_GET['aluno_id'] : null;
$statusFiltro = $_GET['status'] ?? '';
$dataInicio = trim($_GET['data_inicio'] ?? '');
$dataFim = trim($_GET['data_fim'] ?? '');

$erros = validarIntervaloDatas($dataInicio, $dataFim);

$treinos = [];
$erroCarregamento = null;

try {
    $alunos = listarAlunos($academiaId, null, null);
} catch (Throwable $e) {
    error_log('Erro ao listar alunos para filtro: ' . $e->getMessage());
    $alunos = [];
}

if (empty($erros)) {
    try {
        $treinos = relatorioTreinos($academiaId, $alunoId, $statusFiltro !== '' ? $statusFiltro : null, $dataInicio, $dataFim);
    } catch (Throwable $e) {
        error_log('Erro ao gerar relatorio de treinos: ' . $e->getMessage());
        $erroCarregamento = 'Não foi possível carregar o relatório. Tente novamente mais tarde.';
    }
}

// Filtros em texto, para o cabecalho de impressao.
$filtrosImpressao = [
    'Aluno' => nomeNaLista($alunos, $alunoId, 'nome_completo'),
    'Status' => $statusFiltro !== '' ? rotuloTreino($statusFiltro) : null,
    'Criados' => descreverPeriodo($dataInicio, $dataFim),
];

// Exportacao CSV: mesmos filtros, permissoes e academia da tela.
if (exportacaoCsvSolicitada() && empty($erros) && $erroCarregamento === null) {
    try {
        $registros = relatorioTreinos($academiaId, $alunoId, $statusFiltro !== '' ? $statusFiltro : null, $dataInicio, $dataFim, null, LIMITE_EXPORTACAO_CSV);
        $linhas = array_map(fn ($t) => [
            csvTexto($t['nome']), csvTexto($t['objetivo']), csvTexto($t['aluno_nome']), csvTexto($t['instrutor_nome']),
            rotuloTreino($t['status']), (int) $t['total_exercicios'], csvDataHora($t['data_criacao']),
        ], $registros);
        enviarCsv('treinos', ['Treino', 'Objetivo', 'Aluno', 'Instrutor', 'Status', 'Exercícios', 'Criado em'], $linhas);
    } catch (Throwable $e) {
        error_log('Erro ao exportar relatorio de treinos: ' . $e->getMessage());
        $erroCarregamento = 'Não foi possível exportar o relatório. Tente novamente mais tarde.';
    }
}

iniciarLayout('Relatório de Treinos', $usuarioLogado, 'relatorios', 'conteudo conteudo-larga');
?>
    <a href="/evfit/pages/relatorios/index.php" class="link-voltar"><?= icone('arrow-left') ?> Relatórios</a>
    <div class="cabecalho-pagina" style="margin-top:8px;">
        <h2>Relatório de Treinos</h2>
        <?php botoesRelatorio(urlExportacaoCsv()); ?>
    </div>
    <?php cabecalhoImpressao('Relatório de Treinos', $filtrosImpressao); ?>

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

    <form method="GET" action="/evfit/pages/relatorios/treinos.php" class="form-busca">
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
                <option value="ativo" <?= $statusFiltro === 'ativo' ? 'selected' : '' ?>>Ativo</option>
                <option value="encerrado" <?= $statusFiltro === 'encerrado' ? 'selected' : '' ?>>Encerrado</option>
            </select>
        </div>
        <div class="campo">
            <label for="data_inicio">Criado de</label>
            <input type="date" id="data_inicio" name="data_inicio" value="<?= htmlspecialchars($dataInicio, ENT_QUOTES, 'UTF-8') ?>">
        </div>
        <div class="campo">
            <label for="data_fim">Criado até</label>
            <input type="date" id="data_fim" name="data_fim" value="<?= htmlspecialchars($dataFim, ENT_QUOTES, 'UTF-8') ?>">
        </div>
        <div class="campo">
            <button type="submit" class="btn-primario">Filtrar</button>
        </div>
        <?php if ($alunoId !== null || $statusFiltro !== '' || $dataInicio !== '' || $dataFim !== ''): ?>
            <div class="campo">
                <a href="/evfit/pages/relatorios/treinos.php" class="link-acao">Limpar filtros</a>
            </div>
        <?php endif; ?>
    </form>

    <?php if (empty($treinos)): ?>
        <div class="estado-vazio">
            <div class="estado-vazio-icone"><?= icone('activity') ?></div>
            <h3>Nenhum registro encontrado</h3>
            <p>Ajuste os filtros para ver outros treinos.</p>
        </div>
    <?php else: ?>
    <div class="tabela-wrapper">
        <table class="tabela">
            <thead>
            <tr>
                <th>Treino</th>
                <th>Aluno</th>
                <th>Instrutor</th>
                <th>Status</th>
                <th>Exercícios</th>
                <th>Criado em</th>
                <th class="acoes">Ações</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($treinos as $t): ?>
                <tr>
                    <td><?= htmlspecialchars($t['nome'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= htmlspecialchars($t['aluno_nome'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= htmlspecialchars($t['instrutor_nome'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td><span class="badge <?= classeBadgeTreino($t['status']) ?>"><?= rotuloTreino($t['status']) ?></span></td>
                    <td><?= (int) $t['total_exercicios'] ?></td>
                    <td><?= htmlspecialchars(formatarDataHora($t['data_criacao']), ENT_QUOTES, 'UTF-8') ?></td>
                    <td class="acoes">
                        <a href="/evfit/pages/treinos/visualizar.php?id=<?= (int) $t['id'] ?>" class="link-acao">Ver</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
    <?php if (count($treinos) >= LIMITE_RELATORIO): ?>
        <p class="nota">Exibindo os <?= LIMITE_RELATORIO ?> registros mais recentes que correspondem ao filtro. Refine os filtros para ver um conjunto mais específico. A exportação em CSV inclui até <?= number_format(LIMITE_EXPORTACAO_CSV, 0, ',', '.') ?> registros.</p>'
    <?php endif; ?>
<?php finalizarLayout(); ?>
