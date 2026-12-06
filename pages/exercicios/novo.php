<?php

require_once __DIR__ . '/../../includes/layout.php';
require_once __DIR__ . '/../../includes/exercicios.php';

exigirPerfil(['admin', 'instrutor']);

$academiaId = academiaAtualId();

$usuarioLogado = usuarioAtual();

$erros = [];
$valores = ['nome' => '', 'grupo_muscular' => '', 'descricao' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($valores as $campo => $_) {
        $valores[$campo] = $_POST[$campo] ?? '';
    }

    try {
        $resultado = criarExercicio($academiaId, $valores);
    } catch (Throwable $e) {
        error_log('Erro ao criar exercicio: ' . $e->getMessage());
        $resultado = ['sucesso' => false, 'erros' => ['Erro ao salvar o exercício. Tente novamente mais tarde.']];
    }

    if ($resultado['sucesso']) {
        $_SESSION['flash_sucesso'] = $resultado['mensagem'];
        header('Location: /evfit/pages/exercicios/index.php');
        exit;
    }

    $erros = $resultado['erros'];
}

iniciarLayout('Novo exercício', $usuarioLogado, 'exercicios');
?>
    <a href="/evfit/pages/exercicios/index.php" class="link-voltar"><?= icone('arrow-left') ?> Voltar</a>
    <h2>Novo exercício</h2>

    <?php if (!empty($erros)): ?>
        <div class="alerta alerta-erro">
            <ul>
                <?php foreach ($erros as $erro): ?>
                    <li><?= htmlspecialchars($erro, ENT_QUOTES, 'UTF-8') ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form method="POST" action="/evfit/pages/exercicios/novo.php" class="form-cadastro" novalidate>
        <?= campoCsrf() ?>
        <label for="nome">Nome do exercício *</label>
        <input type="text" id="nome" name="nome" required placeholder="Ex: Supino reto"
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
            <button type="submit" class="btn-primario">Cadastrar exercício</button>
        </div>
    </form>
<?php finalizarLayout(); ?>
