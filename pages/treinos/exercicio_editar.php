<?php

require_once __DIR__ . '/../../includes/layout.php';
require_once __DIR__ . '/../../includes/treinos.php';
require_once __DIR__ . '/../../includes/exercicios.php';

exigirPerfil(['admin', 'instrutor']);

$academiaId = academiaAtualId();

$usuarioLogado = usuarioAtual();
$id = isset($_GET['id']) ? (int) $_GET['id'] : (isset($_POST['id']) ? (int) $_POST['id'] : 0);

try {
    $treinoExercicio = buscarTreinoExercicioPorId($id, $academiaId);
} catch (Throwable $e) {
    error_log('Erro ao buscar exercicio do treino: ' . $e->getMessage());
    http_response_code(500);
    die('Erro ao carregar exercício do treino. Tente novamente mais tarde.');
}

if (!$treinoExercicio) {
    http_response_code(404);
    die('Exercício do treino não encontrado.');
}

$treinoId = (int) $treinoExercicio['treino_id'];

try {
    $treino = buscarTreinoPorId($treinoId, $academiaId);
    $exerciciosDisponiveis = listarExercicios($academiaId);
} catch (Throwable $e) {
    error_log('Erro ao carregar dados de apoio: ' . $e->getMessage());
    $treino = null;
    $exerciciosDisponiveis = [];
}

$erros = [];
$valores = [
    'exercicio_id' => (string) $treinoExercicio['exercicio_id'],
    'series' => (string) $treinoExercicio['series'],
    'repeticoes' => (string) $treinoExercicio['repeticoes'],
    'carga' => (string) $treinoExercicio['carga'],
    'descanso' => (string) $treinoExercicio['descanso'],
    'ordem' => (string) $treinoExercicio['ordem'],
    'observacoes' => (string) $treinoExercicio['observacoes'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (array_keys($valores) as $campo) {
        $valores[$campo] = $_POST[$campo] ?? '';
    }

    try {
        $resultado = atualizarExercicioDoTreino($id, $academiaId, $valores);
    } catch (Throwable $e) {
        error_log('Erro ao atualizar exercicio do treino: ' . $e->getMessage());
        $resultado = ['sucesso' => false, 'erros' => ['Erro ao salvar. Tente novamente mais tarde.']];
    }

    if ($resultado['sucesso']) {
        $_SESSION['flash_sucesso'] = $resultado['mensagem'];
        header('Location: ' . destinoMantendoVoltar('/evfit/pages/treinos/editar.php?id=' . $treinoId));
        exit;
    }

    $erros = $resultado['erros'];
}

iniciarLayout('Editar exercício do treino', $usuarioLogado, 'treinos');
?>
    <a href="<?= htmlspecialchars(urlVoltar('/evfit/pages/treinos/editar.php?id=' . (int) $treinoId), ENT_QUOTES, 'UTF-8') ?>" class="link-voltar"><?= icone('arrow-left') ?> Voltar</a>
    <h2>Editar exercício do treino</h2>
    <?php if ($treino): ?>
        <p class="nota">Treino: <strong><?= htmlspecialchars($treino['nome'], ENT_QUOTES, 'UTF-8') ?></strong></p>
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

    <form method="POST" action="<?= htmlspecialchars(mantendoVoltar('/evfit/pages/treinos/exercicio_editar.php?id=' . (int) $id), ENT_QUOTES, 'UTF-8') ?>" class="form-cadastro largo form-grid" novalidate>
        <?= campoCsrf() ?>
        <input type="hidden" name="id" value="<?= (int) $id ?>">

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
            <input type="text" id="repeticoes" name="repeticoes" required maxlength="20"
                   value="<?= htmlspecialchars($valores['repeticoes'], ENT_QUOTES, 'UTF-8') ?>">
        </div>

        <div class="campo-grid">
            <label for="carga">Carga</label>
            <input type="text" id="carga" name="carga" maxlength="20"
                   value="<?= htmlspecialchars($valores['carga'], ENT_QUOTES, 'UTF-8') ?>">
        </div>

        <div class="campo-grid">
            <label for="descanso">Descanso</label>
            <input type="text" id="descanso" name="descanso" maxlength="20"
                   value="<?= htmlspecialchars($valores['descanso'], ENT_QUOTES, 'UTF-8') ?>">
        </div>

        <div class="campo-grid">
            <label for="ordem">Ordem *</label>
            <input type="number" id="ordem" name="ordem" required min="1" step="1"
                   value="<?= htmlspecialchars($valores['ordem'], ENT_QUOTES, 'UTF-8') ?>">
        </div>

        <div class="campo-grid campo-largo">
            <label for="observacoes">Observações</label>
            <textarea id="observacoes" name="observacoes" rows="3"><?= htmlspecialchars($valores['observacoes'], ENT_QUOTES, 'UTF-8') ?></textarea>
        </div>

        <div class="campo-grid campo-largo acoes-form">
            <button type="submit" class="btn-primario">Salvar alterações</button>
        </div>
    </form>
<?php finalizarLayout(); ?>
