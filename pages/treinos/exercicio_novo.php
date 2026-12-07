<?php

require_once __DIR__ . '/../../includes/layout.php';
require_once __DIR__ . '/../../includes/treinos.php';
require_once __DIR__ . '/../../includes/exercicios.php';

// Apenas admin e instrutor gerenciam exercicios do treino.
exigirPerfil(['admin', 'instrutor']);

$academiaId = academiaAtualId();

$usuarioLogado = usuarioAtual();
$treinoId = isset($_GET['treino_id']) ? (int) $_GET['treino_id']
    : (isset($_POST['treino_id']) ? (int) $_POST['treino_id'] : 0);

try {
    $treino = buscarTreinoPorId($treinoId, $academiaId);
} catch (Throwable $e) {
    error_log('Erro ao buscar treino: ' . $e->getMessage());
    http_response_code(500);
    die('Erro ao carregar treino. Tente novamente mais tarde.');
}

if (!$treino) {
    http_response_code(404);
    die('Treino não encontrado.');
}

try {
    $exerciciosDisponiveis = listarExercicios($academiaId);
} catch (Throwable $e) {
    error_log('Erro ao listar exercicios: ' . $e->getMessage());
    $exerciciosDisponiveis = [];
}

$erros = [];
$valores = [
    'exercicio_id' => '',
    'series' => '',
    'repeticoes' => '',
    'carga' => '',
    'descanso' => '',
    'ordem' => '',
    'observacoes' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($valores as $campo => $_) {
        $valores[$campo] = $_POST[$campo] ?? '';
    }

    try {
        $resultado = adicionarExercicioAoTreino($treinoId, $academiaId, $valores);
    } catch (Throwable $e) {
        error_log('Erro ao adicionar exercicio ao treino: ' . $e->getMessage());
        $resultado = ['sucesso' => false, 'erros' => ['Erro ao adicionar o exercício. Tente novamente mais tarde.']];
    }

    if ($resultado['sucesso']) {
        $_SESSION['flash_sucesso'] = $resultado['mensagem'];
        header('Location: ' . destinoMantendoVoltar('/evfit/pages/treinos/editar.php?id=' . $treinoId));
        exit;
    }

    $erros = $resultado['erros'];
}

iniciarLayout('Adicionar exercício', $usuarioLogado, 'treinos');
?>
    <a href="<?= htmlspecialchars(urlVoltar('/evfit/pages/treinos/editar.php?id=' . (int) $treinoId), ENT_QUOTES, 'UTF-8') ?>" class="link-voltar"><?= icone('arrow-left') ?> Voltar</a>
    <h2>Adicionar exercício</h2>
    <p class="nota">Treino: <strong><?= htmlspecialchars($treino['nome'], ENT_QUOTES, 'UTF-8') ?></strong></p>

    <?php if (empty($exerciciosDisponiveis)): ?>
        <div class="alerta alerta-erro">
            Nenhum exercício cadastrado no catálogo ainda.
            <a href="/evfit/pages/exercicios/novo.php" class="link-acao">Cadastrar um exercício</a> antes de adicioná-lo ao treino.
        </div>
    <?php else: ?>
        <?php if (!empty($erros)): ?>
            <div class="alerta alerta-erro">
                <ul>
                    <?php foreach ($erros as $erro): ?>
                        <li><?= htmlspecialchars($erro, ENT_QUOTES, 'UTF-8') ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="POST" action="<?= htmlspecialchars(mantendoVoltar('/evfit/pages/treinos/exercicio_novo.php?treino_id=' . (int) $treinoId), ENT_QUOTES, 'UTF-8') ?>" class="form-cadastro largo form-grid" novalidate>
            <?= campoCsrf() ?>
            <input type="hidden" name="treino_id" value="<?= (int) $treinoId ?>">

            <div class="campo-grid campo-largo">
                <label for="exercicio_id">Exercício *</label>
                <select id="exercicio_id" name="exercicio_id" required>
                    <option value="">Selecione...</option>
                    <?php foreach ($exerciciosDisponiveis as $ex): ?>
                        <option value="<?= (int) $ex['id'] ?>" <?= $valores['exercicio_id'] == $ex['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($ex['nome'], ENT_QUOTES, 'UTF-8') ?><?= $ex['grupo_muscular'] ? ' (' . htmlspecialchars($ex['grupo_muscular'], ENT_QUOTES, 'UTF-8') . ')' : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="campo-grid">
                <label for="series">Séries *</label>
                <input type="number" id="series" name="series" required min="1" step="1"
                       value="<?= htmlspecialchars($valores['series'], ENT_QUOTES, 'UTF-8') ?>">
            </div>

            <div class="campo-grid">
                <label for="repeticoes">Repetições *</label>
                <input type="text" id="repeticoes" name="repeticoes" required maxlength="20" placeholder="Ex: 8-12 ou 10"
                       value="<?= htmlspecialchars($valores['repeticoes'], ENT_QUOTES, 'UTF-8') ?>">
            </div>

            <div class="campo-grid">
                <label for="carga">Carga</label>
                <input type="text" id="carga" name="carga" maxlength="20" placeholder="Ex: 60 kg"
                       value="<?= htmlspecialchars($valores['carga'], ENT_QUOTES, 'UTF-8') ?>">
            </div>

            <div class="campo-grid">
                <label for="descanso">Descanso</label>
                <input type="text" id="descanso" name="descanso" maxlength="20" placeholder="Ex: 60s"
                       value="<?= htmlspecialchars($valores['descanso'], ENT_QUOTES, 'UTF-8') ?>">
            </div>

            <div class="campo-grid">
                <label for="ordem">Ordem</label>
                <input type="number" id="ordem" name="ordem" min="1" step="1" placeholder="Deixe em branco para adicionar ao final"
                       value="<?= htmlspecialchars($valores['ordem'], ENT_QUOTES, 'UTF-8') ?>">
            </div>

            <div class="campo-grid campo-largo">
                <label for="observacoes">Observações</label>
                <textarea id="observacoes" name="observacoes" rows="3"><?= htmlspecialchars($valores['observacoes'], ENT_QUOTES, 'UTF-8') ?></textarea>
            </div>

            <div class="campo-grid campo-largo acoes-form">
                <button type="submit" class="btn-primario">Adicionar exercício</button>
            </div>
        </form>
    <?php endif; ?>
<?php finalizarLayout(); ?>
