<?php

require_once __DIR__ . '/../../includes/layout.php';
require_once __DIR__ . '/../../includes/alunos.php';
require_once __DIR__ . '/../../includes/frequencia.php';

// Consulta geral de frequencia e liberada aos tres perfis.
exigirLogin();

$academiaId = academiaAtualId();

$usuarioLogado = usuarioAtual();
$podeRegistrar = in_array($usuarioLogado['perfil'], ['admin', 'recepcionista'], true);

$alunoFiltro = isset($_GET['aluno_id']) && $_GET['aluno_id'] !== '' ? (int) $_GET['aluno_id'] : null;
$dataInicio = trim($_GET['data_inicio'] ?? '');
$dataFim = trim($_GET['data_fim'] ?? '');

try {
    $alunos = listarAlunos($academiaId, null, null);
} catch (Throwable $e) {
    error_log('Erro ao listar alunos: ' . $e->getMessage());
    $alunos = [];
}

try {
    $registros = listarFrequenciaGeral($academiaId, $alunoFiltro, $dataInicio !== '' ? $dataInicio : null, $dataFim !== '' ? $dataFim : null);
    $erroCarregamento = null;
} catch (Throwable $e) {
    error_log('Erro ao listar frequência: ' . $e->getMessage());
    $registros = [];
    $erroCarregamento = 'Não foi possível carregar os registros de frequência. Tente novamente mais tarde.';
}

$mensagemSucesso = $_SESSION['flash_sucesso'] ?? null;
unset($_SESSION['flash_sucesso']);

iniciarLayout('Frequência', $usuarioLogado, 'frequencia', 'conteudo conteudo-larga');
?>
    <div class="cabecalho-pagina">
        <h2>Frequência</h2>
        <?php if ($podeRegistrar): ?>
            <a href="<?= htmlspecialchars(comOrigem('/evfit/pages/frequencia/nova.php'), ENT_QUOTES, 'UTF-8') ?>" class="btn-primario">+ Registrar entrada</a>
        <?php endif; ?>
    </div>

    <?php if ($mensagemSucesso): ?>
        <div class="alerta alerta-sucesso"><?= htmlspecialchars($mensagemSucesso, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>
    <?php if ($erroCarregamento): ?>
        <div class="alerta alerta-erro"><?= htmlspecialchars($erroCarregamento, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <form method="GET" action="/evfit/pages/frequencia/geral.php" class="form-busca">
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
        <?php if ($alunoFiltro !== null || $dataInicio !== '' || $dataFim !== ''): ?>
            <div class="campo">
                <a href="/evfit/pages/frequencia/geral.php" class="link-acao">Limpar filtros</a>
            </div>
        <?php endif; ?>
    </form>

    <?php if (empty($registros)): ?>
        <div class="estado-vazio">
            <div class="estado-vazio-icone"><?= icone('clock') ?></div>
            <h3>Nenhum registro de frequência</h3>
            <p><?= ($alunoFiltro !== null || $dataInicio !== '' || $dataFim !== '') ? 'Ajuste os filtros para ver outros registros.' : 'Registros de entrada aparecerão aqui.' ?></p>
            <?php if ($podeRegistrar): ?>
                <a href="<?= htmlspecialchars(comOrigem('/evfit/pages/frequencia/nova.php'), ENT_QUOTES, 'UTF-8') ?>" class="btn-primario">+ Registrar entrada</a>
            <?php endif; ?>
        </div>
    <?php else: ?>
    <div class="tabela-wrapper">
        <table class="tabela">
            <thead>
            <tr>
                <th>Aluno</th>
                <th>Data</th>
                <th>Horário</th>
                <th>Registrado por</th>
                <th>Observações</th>
                <th>Ações</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($registros as $f): ?>
                <?php [$dataParte, $horaParte] = explode(' ', $f['data_hora_entrada']); ?>
                <tr>
                    <td><?= htmlspecialchars($f['aluno_nome'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= htmlspecialchars(formatarData($dataParte), ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= htmlspecialchars(substr($horaParte, 0, 5), ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= htmlspecialchars($f['registrado_por_nome'] ?? '-', ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= htmlspecialchars($f['observacoes'] ?? '-', ENT_QUOTES, 'UTF-8') ?></td>
                    <td class="acoes">
                        <a href="<?= htmlspecialchars(comOrigem('/evfit/pages/frequencia/visualizar.php?id=' . (int) $f['id']), ENT_QUOTES, 'UTF-8') ?>" class="link-acao">Ver</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
<?php finalizarLayout(); ?>
