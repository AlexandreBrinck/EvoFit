<?php

require_once __DIR__ . '/../../includes/layout.php';
require_once __DIR__ . '/../../includes/alunos.php';
require_once __DIR__ . '/../../includes/avaliacoes.php';
require_once __DIR__ . '/../../includes/alertas.php';
require_once __DIR__ . '/../../includes/relatorios.php';

// Visao geral das avaliacoes fisicas da academia. Consulta liberada aos
// tres perfis (mesma regra de avaliacoes/index.php); nova avaliacao
// continua restrita a admin e instrutor, verificado em avaliacoes/nova.php.
exigirLogin();

$academiaId = academiaAtualId();

$usuarioLogado = usuarioAtual();
$podeGerenciar = in_array($usuarioLogado['perfil'], ['admin', 'instrutor'], true);

$alunoFiltro = isset($_GET['aluno_id']) && $_GET['aluno_id'] !== '' ? (int) $_GET['aluno_id'] : null;
$dataInicio = trim((string) ($_GET['data_inicio'] ?? ''));
$dataFim = trim((string) ($_GET['data_fim'] ?? ''));
$filtrosAplicados = $alunoFiltro !== null || $dataInicio !== '' || $dataFim !== '';

$erros = validarIntervaloDatas($dataInicio, $dataFim);
$erroCarregamento = null;
$avaliacoes = [];

try {
    $alunos = listarAlunos($academiaId, null, null);
    $alunosAtivos = array_values(array_filter($alunos, fn ($a) => $a['status'] === 'ativo'));
    if (empty($erros)) {
        $avaliacoes = relatorioAvaliacoes($academiaId, $alunoFiltro, $dataInicio, $dataFim, 'recentes');
    }
    $nuncaAvaliados = buscarAlunosAtivosNuncaAvaliados($academiaId);
    $reavaliacaoAtrasada = buscarAlunosComReavaliacaoAtrasada($academiaId);
} catch (Throwable $e) {
    error_log('Erro ao carregar visao geral de avaliacoes: ' . $e->getMessage());
    $alunos = $alunosAtivos = $avaliacoes = $nuncaAvaliados = $reavaliacaoAtrasada = [];
    $erroCarregamento = 'Não foi possível carregar as avaliações. Tente novamente mais tarde.';
}

$itensNuncaAvaliados = array_map(fn ($a) => [
    'texto' => $a['aluno_nome'],
    'href' => comOrigem('/evfit/pages/avaliacoes/index.php?aluno_id=' . (int) $a['aluno_id']),
    'detalhe' => 'aluno desde ' . formatarData($a['data_cadastro']),
], $nuncaAvaliados);

$itensReavaliacao = array_map(fn ($a) => [
    'texto' => $a['aluno_nome'],
    'href' => comOrigem('/evfit/pages/avaliacoes/index.php?aluno_id=' . (int) $a['aluno_id']),
    'detalhe' => formatarData($a['ultima_avaliacao']) . ' (' . (int) $a['dias_desde_ultima'] . ' dias)',
], $reavaliacaoAtrasada);

iniciarLayout('Avaliações', $usuarioLogado, 'avaliacoes', 'conteudo conteudo-larga');
?>
    <div class="cabecalho-pagina">
        <h2>Avaliações físicas</h2>
        <?php if ($podeGerenciar && !empty($alunosAtivos)): ?>
            <?php formularioNovoComAluno('/evfit/pages/avaliacoes/nova.php', $alunosAtivos, '+ Nova avaliação'); ?>
        <?php endif; ?>
    </div>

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

    <div class="atencao-grid">
        <?php blocoAtencao('Alunos ativos nunca avaliados', $itensNuncaAvaliados, 'Todos os alunos ativos já têm avaliação.'); ?>
        <?php blocoAtencao('Última avaliação há mais de ' . DIAS_ALERTA_REAVALIACAO . ' dias', $itensReavaliacao, 'Nenhuma reavaliação atrasada.'); ?>
    </div>

    <form method="GET" action="/evfit/pages/avaliacoes/geral.php" class="form-busca">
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
            <label for="data_inicio">De</label>
            <input type="date" id="data_inicio" name="data_inicio" value="<?= htmlspecialchars($dataInicio, ENT_QUOTES, 'UTF-8') ?>">
        </div>
        <div class="campo">
            <label for="data_fim">Até</label>
            <input type="date" id="data_fim" name="data_fim" value="<?= htmlspecialchars($dataFim, ENT_QUOTES, 'UTF-8') ?>">
        </div>
        <div class="campo">
            <button type="submit" class="btn-primario">Filtrar</button>
        </div>
        <?php if ($filtrosAplicados): ?>
            <div class="campo">
                <a href="/evfit/pages/avaliacoes/geral.php" class="link-acao">Limpar filtros</a>
            </div>
        <?php endif; ?>
    </form>

    <?php if (empty($avaliacoes)): ?>
        <div class="estado-vazio">
            <div class="estado-vazio-icone"><?= icone('bar-chart') ?></div>
            <h3>Nenhuma avaliação encontrada</h3>
            <p><?= $filtrosAplicados ? 'Ajuste os filtros para ver outras avaliações.' : 'As avaliações físicas registradas aparecerão aqui.' ?></p>
        </div>
    <?php else: ?>
    <div class="tabela-wrapper">
        <table class="tabela">
            <thead>
            <tr>
                <th>Aluno</th>
                <th>Data</th>
                <th>Peso</th>
                <th>IMC</th>
                <th>Avaliador</th>
                <th>Ações</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($avaliacoes as $av): ?>
                <tr>
                    <td><?= htmlspecialchars($av['aluno_nome'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= htmlspecialchars(formatarData($av['data_avaliacao']), ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= number_format((float) $av['peso'], 2, ',', '.') ?> kg</td>
                    <td><?= number_format((float) $av['imc'], 2, ',', '.') ?></td>
                    <td><?= htmlspecialchars($av['avaliador_nome'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td class="acoes">
                        <a href="<?= htmlspecialchars(comOrigem('/evfit/pages/avaliacoes/visualizar.php?id=' . (int) $av['id']), ENT_QUOTES, 'UTF-8') ?>" class="link-acao">Ver</a>
                        <a href="<?= htmlspecialchars(comOrigem('/evfit/pages/avaliacoes/index.php?aluno_id=' . (int) $av['aluno_id']), ENT_QUOTES, 'UTF-8') ?>" class="link-acao">Histórico</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php if (count($avaliacoes) >= LIMITE_RELATORIO): ?>
        <p class="nota">Exibindo as <?= LIMITE_RELATORIO ?> avaliações mais recentes que correspondem ao filtro. Refine os filtros para ver um conjunto mais específico.</p>
    <?php endif; ?>
    <?php endif; ?>
<?php finalizarLayout(); ?>
