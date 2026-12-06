<?php

require_once __DIR__ . '/../../includes/layout.php';
require_once __DIR__ . '/../../includes/exercicios.php';

exigirPerfil(['admin', 'instrutor']);

$academiaId = academiaAtualId();

$usuarioLogado = usuarioAtual();
$id = isset($_GET['id']) ? (int) $_GET['id'] : (isset($_POST['id']) ? (int) $_POST['id'] : 0);

try {
    $exercicio = buscarExercicioPorId($id, $academiaId);
} catch (Throwable $e) {
    error_log('Erro ao buscar exercicio: ' . $e->getMessage());
    http_response_code(500);
    die('Erro ao carregar exercício. Tente novamente mais tarde.');
}

if (!$exercicio) {
    http_response_code(404);
    die('Exercício não encontrado.');
}

$erros = [];
$valores = [
    'nome' => $exercicio['nome'],
    'grupo_muscular' => (string) $exercicio['grupo_muscular'],
    'descricao' => (string) $exercicio['descricao'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (array_keys($valores) as $campo) {
        $valores[$campo] = $_POST[$campo] ?? '';
    }

    try {
        $resultado = atualizarExercicio($id, $academiaId, $valores);
    } catch (Throwable $e) {
        error_log('Erro ao atualizar exercicio: ' . $e->getMessage());
        $resultado = ['sucesso' => false, 'erros' => ['Erro ao salvar o exercício. Tente novamente mais tarde.']];
    }

    if ($resultado['sucesso']) {
        $_SESSION['flash_sucesso'] = $resultado['mensagem'];
        header('Location: /evfit/pages/exercicios/index.php');
        exit;
    }

    $erros = $resultado['erros'];
}

iniciarLayout('Editar exercício', $usuarioLogado, 'exercicios');
?>
    <a href="/evfit/pages/exercicios/index.php" class="link-voltar"><?= icone('arrow-left') ?> Voltar</a>
    <h2>Editar exercício</h2>

    <?php if (!empty($erros)): ?>
        <div class="alerta alerta-erro">
            <ul>
                <?php foreach ($erros as $erro): ?>
                    <li><?= htmlspecialchars($erro, ENT_QUOTES, 'UTF-8') ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form method="POST" action="/evfit/pages/exercicios/editar.php?id=<?= (int) $id ?>" class="form-cadastro" novalidate>
        <?= campoCsrf() ?>
        <input type="hidden" name="id" value="<?= (int) $id ?>">

        <label for="nome">Nome do exercício *</label>
        <input type="text" id="nome" name="nome" required
               value="<?= htmlspecialchars($valores['nome'], ENT_QUOTES, 'UTF-8') ?>">

        <label for="grupo_muscular">Grupo muscular</label>
        <select id="grupo_muscular" name="grupo_muscular">
            <option value="">Selecione...</option>
            <?php foreach (GRUPOS_MUSCULARES_VALIDOS as $grupo): ?>
                <option value="<?= htmlspecialchars($grupo, ENT_QUOTES, 'UTF-8') ?>" <?= $valores['grupo_muscular'] === $grupo ? 'selected' : '' ?>>
                    <?= htmlspecialchars($grupo, ENT_QUOTES, 'UTF-8') ?>
                </option>
            <?php endforeach; ?>
        </select>

        <label for="descricao">Descrição</label>
        <textarea id="descricao" name="descricao" rows="4"><?= htmlspecialchars($valores['descricao'], ENT_QUOTES, 'UTF-8') ?></textarea>

        <div class="acoes-form">
            <button type="submit" class="btn-primario">Salvar alterações</button>
        </div>
    </form>
<?php finalizarLayout(); ?>
