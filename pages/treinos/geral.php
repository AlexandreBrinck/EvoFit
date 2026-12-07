<?php

require_once __DIR__ . '/../../includes/layout.php';
require_once __DIR__ . '/../../includes/alunos.php';
require_once __DIR__ . '/../../includes/usuarios.php';
require_once __DIR__ . '/../../includes/treinos.php';
require_once __DIR__ . '/../../includes/alertas.php';
require_once __DIR__ . '/../../includes/relatorios.php';

// Visao geral dos treinos da academia. Consulta liberada aos tres perfis
// (mesma regra de treinos/index.php); criar treino continua restrito a
// admin e instrutor, verificado em treinos/novo.php.
exigirLogin();

$academiaId = academiaAtualId();

$usuarioLogado = usuarioAtual();
$podeGerenciar = in_array($usuarioLogado['perfil'], ['admin', 'instrutor'], true);

const STATUS_FILTRO_TREINOS = ['ativo' => 'Ativos', 'encerrado' => 'Encerrados', 'todos' => 'Todos'];

$alunoFiltro = isset($_GET['aluno_id']) && $_GET['aluno_id'] !== '' ? (int) $_GET['aluno_id'] : null;
$instrutorFiltro = isset($_GET['instrutor_id']) && $_GET['instrutor_id'] !== '' ? (int) $_GET['instrutor_id'] : null;
$statusFiltro = (string) ($_GET['status'] ?? 'ativo');
if (!array_key_exists($statusFiltro, STATUS_FILTRO_TREINOS)) {
    $statusFiltro = 'ativo';
}
$filtrosAplicados = $alunoFiltro !== null || $instrutorFiltro !== null || $statusFiltro !== 'ativo';

$erroCarregamento = null;
try {
    $alunos = listarAlunos($academiaId, null, null);
    $alunosAtivos = array_values(array_filter($alunos, fn ($a) => $a['status'] === 'ativo'));
    $instrutores = listarUsuariosPorPerfil($academiaId, ['admin', 'instrutor']);
    $treinos = relatorioTreinos(
        $academiaId,
        $alunoFiltro,
        $statusFiltro === 'todos' ? null : $statusFiltro,
        '',
        '',
        $instrutorFiltro
    );
    $alunosSemTreino = buscarAlunosAtivosSemTreino($academiaId);
    $treinosSemExercicios = buscarTreinosAtivosSemExercicios($academiaId);
} catch (Throwable $e) {
    error_log('Erro ao carregar visao geral de treinos: ' . $e->getMessage());
    $alunos = $alunosAtivos = $instrutores = $treinos = $alunosSemTreino = $treinosSemExercicios = [];
    $erroCarregamento = 'Não foi possível carregar os treinos. Tente novamente mais tarde.';
}

$itensSemTreino = array_map(fn ($a) => [
    'texto' => $a['aluno_nome'],
    'href' => comOrigem('/evfit/pages/treinos/index.php?aluno_id=' . (int) $a['aluno_id']),
    'detalhe' => 'aluno desde ' . formatarData($a['data_cadastro']),
], $alunosSemTreino);

$itensSemExercicios = array_map(fn ($t) => [
    'texto' => $t['nome'] . ' - ' . $t['aluno_nome'],
    'href' => comOrigem('/evfit/pages/treinos/visualizar.php?id=' . (int) $t['id']),
    'detalhe' => formatarData($t['data_criacao']),
], $treinosSemExercicios);

iniciarLayout('Treinos', $usuarioLogado, 'treinos', 'conteudo conteudo-larga');
?>
    <div class="cabecalho-pagina">
        <h2>Treinos</h2>
        <?php if ($podeGerenciar && !empty($alunosAtivos)): ?>
            <?php formularioNovoComAluno('/evfit/pages/treinos/novo.php', $alunosAtivos, '+ Novo treino'); ?>
        <?php endif; ?>
    </div>

    <?php if ($erroCarregamento): ?>
        <div class="alerta alerta-erro"><?= htmlspecialchars($erroCarregamento, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <div class="atencao-grid">
        <?php blocoAtencao('Alunos ativos sem treino', $itensSemTreino, 'Todos os alunos ativos têm um treino ativo.'); ?>
        <?php blocoAtencao('Treinos ativos sem exercícios', $itensSemExercicios, 'Todos os treinos ativos têm exercícios cadastrados.'); ?>
    </div>

    <form method="GET" action="/evfit/pages/treinos/geral.php" class="form-busca">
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
            <label for="instrutor_id">Instrutor</label>
            <select id="instrutor_id" name="instrutor_id">
                <option value="">Todos</option>
                <?php foreach ($instrutores as $i): ?>
                    <option value="<?= (int) $i['id'] ?>" <?= $instrutorFiltro === (int) $i['id'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($i['nome'] . ($i['status'] === 'inativo' ? ' (inativo)' : ''), ENT_QUOTES, 'UTF-8') ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="campo">
            <label for="status">Status</label>
            <select id="status" name="status">
                <?php foreach (STATUS_FILTRO_TREINOS as $valor => $rotulo): ?>
                    <option value="<?= $valor ?>" <?= $statusFiltro === $valor ? 'selected' : '' ?>><?= $rotulo ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="campo">
            <button type="submit" class="btn-primario">Filtrar</button>
        </div>
        <?php if ($filtrosAplicados): ?>
            <div class="campo">
                <a href="/evfit/pages/treinos/geral.php" class="link-acao">Limpar filtros</a>
            </div>
        <?php endif; ?>
    </form>

    <?php if (empty($treinos)): ?>
        <div class="estado-vazio">
            <div class="estado-vazio-icone"><?= icone('activity') ?></div>
            <h3>Nenhum treino encontrado</h3>
            <p><?= $filtrosAplicados ? 'Ajuste os filtros para ver outros treinos.' : 'Os treinos ativos dos alunos aparecerão aqui.' ?></p>
        </div>
    <?php else: ?>
    <div class="tabela-wrapper">
        <table class="tabela">
            <thead>
            <tr>
                <th>Aluno</th>
                <th>Treino</th>
                <th>Instrutor</th>
                <th>Criado em</th>
                <th>Exercícios</th>
                <th>Status</th>
                <th>Ações</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($treinos as $t): ?>
                <tr>
                    <td><?= htmlspecialchars($t['aluno_nome'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= htmlspecialchars($t['nome'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= htmlspecialchars($t['instrutor_nome'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= htmlspecialchars(formatarDataHora($t['data_criacao']), ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= (int) $t['total_exercicios'] ?></td>
                    <td><span class="badge <?= classeBadgeTreino($t['status']) ?>"><?= rotuloTreino($t['status']) ?></span></td>
                    <td class="acoes">
                        <a href="<?= htmlspecialchars(comOrigem('/evfit/pages/treinos/visualizar.php?id=' . (int) $t['id']), ENT_QUOTES, 'UTF-8') ?>" class="link-acao">Ver</a>
                        <a href="<?= htmlspecialchars(comOrigem('/evfit/pages/treinos/index.php?aluno_id=' . (int) $t['aluno_id']), ENT_QUOTES, 'UTF-8') ?>" class="link-acao">Histórico</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php if (count($treinos) >= LIMITE_RELATORIO): ?>
        <p class="nota">Exibindo os <?= LIMITE_RELATORIO ?> treinos mais recentes que correspondem ao filtro. Refine os filtros para ver um conjunto mais específico.</p>
    <?php endif; ?>
    <?php endif; ?>
<?php finalizarLayout(); ?>
