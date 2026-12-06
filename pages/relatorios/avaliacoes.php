<?php

require_once __DIR__ . '/../../includes/layout.php';
require_once __DIR__ . '/../../includes/relatorios.php';
require_once __DIR__ . '/../../includes/alunos.php';
require_once __DIR__ . '/../../includes/csv.php';

// Consulta de avaliacoes e liberada aos tres perfis (mesma regra de
// avaliacoes/index.php).
exigirLogin();

$academiaId = academiaAtualId();

$usuarioLogado = usuarioAtual();

$alunoId = isset($_GET['aluno_id']) && $_GET['aluno_id'] !== '' ? (int) $_GET['aluno_id'] : null;
$dataInicio = trim($_GET['data_inicio'] ?? '');
$dataFim = trim($_GET['data_fim'] ?? '');

$erros = validarIntervaloDatas($dataInicio, $dataFim);

$avaliacoes = [];
$erroCarregamento = null;

try {
    $alunos = listarAlunos($academiaId, null, null);
} catch (Throwable $e) {
    error_log('Erro ao listar alunos para filtro: ' . $e->getMessage());
    $alunos = [];
}

if (empty($erros)) {
    try {
        $avaliacoes = relatorioAvaliacoes($academiaId, $alunoId, $dataInicio, $dataFim);
    } catch (Throwable $e) {
        error_log('Erro ao gerar relatorio de avaliacoes: ' . $e->getMessage());
        $erroCarregamento = 'Não foi possível carregar o relatório. Tente novamente mais tarde.';
    }
}

// Agrupamento apenas para exibicao (a consulta ja vem ordenada por aluno
// e depois por data crescente, em ordem cronologica). Nenhuma logica de calculo e feita aqui.
$porAluno = [];
foreach ($avaliacoes as $av) {
    $porAluno[$av['aluno_id']]['nome'] = $av['aluno_nome'];
    $porAluno[$av['aluno_id']]['itens'][] = $av;
}

// Filtros em texto, para o cabecalho de impressao.
$filtrosImpressao = [
    'Aluno' => nomeNaLista($alunos, $alunoId, 'nome_completo'),
    'Período' => descreverPeriodo($dataInicio, $dataFim),
];

// Exportacao CSV: mesmos filtros, permissoes e academia da tela.
if (exportacaoCsvSolicitada() && empty($erros) && $erroCarregamento === null) {
    try {
        $registros = relatorioAvaliacoes($academiaId, $alunoId, $dataInicio, $dataFim, 'aluno', LIMITE_EXPORTACAO_CSV);
        $linhas = array_map(fn ($av) => [
            csvTexto($av['aluno_nome']), csvData($av['data_avaliacao']), csvNumero($av['peso']), csvNumero($av['altura']),
            csvNumero($av['imc']), csvNumero($av['percentual_gordura']), csvTexto($av['avaliador_nome']),
        ], $registros);
        enviarCsv('avaliacoes', ['Aluno', 'Data', 'Peso (kg)', 'Altura (m)', 'IMC', '% de gordura', 'Avaliador'], $linhas);
    } catch (Throwable $e) {
        error_log('Erro ao exportar relatorio de avaliacoes: ' . $e->getMessage());
        $erroCarregamento = 'Não foi possível exportar o relatório. Tente novamente mais tarde.';
    }
}

iniciarLayout('Relatório de Avaliações', $usuarioLogado, 'relatorios', 'conteudo conteudo-larga');
?>
    <a href="/evfit/pages/relatorios/index.php" class="link-voltar"><?= icone('arrow-left') ?> Relatórios</a>
    <div class="cabecalho-pagina" style="margin-top:8px;">
        <h2>Relatório de Avaliações / Evolução</h2>
        <?php botoesRelatorio(urlExportacaoCsv()); ?>
    </div>
    <?php cabecalhoImpressao('Relatório de Avaliações / Evolução', $filtrosImpressao); ?>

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

    <form method="GET" action="/evfit/pages/relatorios/avaliacoes.php" class="form-busca">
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
        <?php if ($alunoId !== null || $dataInicio !== '' || $dataFim !== ''): ?>
            <div class="campo">
                <a href="/evfit/pages/relatorios/avaliacoes.php" class="link-acao">Limpar filtros</a>
            </div>
        <?php endif; ?>
    </form>

    <?php if (empty($avaliacoes)): ?>
        <p class="dashboard-lista-vazia">Nenhum registro encontrado.</p>
    <?php else: ?>
        <?php foreach ($porAluno as $alunoIdChave => $grupo): ?>
            <h3 class="dashboard-secao-titulo"><?= htmlspecialchars($grupo['nome'], ENT_QUOTES, 'UTF-8') ?></h3>
            <div class="tabela-wrapper" style="margin-bottom:16px;">
                <table class="tabela">
                    <thead>
                    <tr>
                        <th>Data</th>
                        <th>Peso</th>
                        <th>Altura</th>
                        <th>% Gordura</th>
                        <th>IMC</th>
                        <th class="acoes">Ações</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($grupo['itens'] as $av): ?>
                        <tr>
                            <td><?= htmlspecialchars(formatarData($av['data_avaliacao']), ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= number_format((float) $av['peso'], 2, ',', '.') ?> kg</td>
                            <td><?= number_format((float) $av['altura'], 2, ',', '.') ?> m</td>
                            <td><?= $av['percentual_gordura'] !== null ? number_format((float) $av['percentual_gordura'], 2, ',', '.') . '%' : '-' ?></td>
                            <td><?= number_format((float) $av['imc'], 2, ',', '.') ?></td>
                            <td class="acoes">
                                <a href="/evfit/pages/avaliacoes/visualizar.php?id=<?= (int) $av['id'] ?>" class="link-acao">Ver</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endforeach; ?>
        <?php if (count($avaliacoes) >= LIMITE_RELATORIO): ?>
            <p class="nota">Exibindo os <?= LIMITE_RELATORIO ?> registros mais antigos que correspondem ao filtro. Refine os filtros para ver um conjunto mais específico. A exportação em CSV inclui até <?= number_format(LIMITE_EXPORTACAO_CSV, 0, ',', '.') ?> registros.</p>'
        <?php endif; ?>
    <?php endif; ?>
<?php finalizarLayout(); ?>
