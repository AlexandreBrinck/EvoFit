<?php

require_once __DIR__ . '/../../includes/layout.php';
require_once __DIR__ . '/../../includes/planos.php';

// Apenas admin e recepcionista cadastram planos.
exigirPerfil(['admin', 'recepcionista']);

$academiaId = academiaAtualId();

$usuarioLogado = usuarioAtual();
$erros = [];
$valores = ['nome' => '', 'descricao' => '', 'valor' => '', 'duracao_dias' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($valores as $campo => $_) {
        $valores[$campo] = $_POST[$campo] ?? '';
    }

    try {
        $resultado = criarPlano($academiaId, $valores);
    } catch (Throwable $e) {
        error_log('Erro ao criar plano: ' . $e->getMessage());
        $resultado = ['sucesso' => false, 'erros' => ['Erro ao salvar o plano. Tente novamente mais tarde.']];
    }

    if ($resultado['sucesso']) {
        $_SESSION['flash_sucesso'] = $resultado['mensagem'];
        header('Location: /evfit/pages/planos/index.php');
        exit;
    }

    $erros = $resultado['erros'];
}

iniciarLayout('Novo plano', $usuarioLogado, 'planos');
?>
    <a href="/evfit/pages/planos/index.php" class="link-voltar"><?= icone('arrow-left') ?> Voltar</a>
    <h2>Novo plano</h2>

    <?php if (!empty($erros)): ?>
        <div class="alerta alerta-erro">
            <ul>
                <?php foreach ($erros as $erro): ?>
                    <li><?= htmlspecialchars($erro, ENT_QUOTES, 'UTF-8') ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form method="POST" action="/evfit/pages/planos/novo.php" class="form-cadastro" novalidate>
        <?= campoCsrf() ?>
        <label for="nome">Nome do plano *</label>
        <input type="text" id="nome" name="nome" required
               value="<?= htmlspecialchars($valores['nome'], ENT_QUOTES, 'UTF-8') ?>">

        <label for="descricao">Descrição</label>
        <textarea id="descricao" name="descricao" rows="3"><?= htmlspecialchars($valores['descricao'], ENT_QUOTES, 'UTF-8') ?></textarea>

        <label for="valor">Valor (R$) *</label>
        <input type="text" id="valor" name="valor" required placeholder="150,00"
               value="<?= htmlspecialchars($valores['valor'], ENT_QUOTES, 'UTF-8') ?>">

        <label for="duracao_dias">Duração (dias) *</label>
        <input type="number" id="duracao_dias" name="duracao_dias" required min="1" step="1" placeholder="30"
               value="<?= htmlspecialchars($valores['duracao_dias'], ENT_QUOTES, 'UTF-8') ?>">

        <div class="acoes-form">
            <button type="submit" class="btn-primario">Cadastrar</button>
        </div>
    </form>
<?php finalizarLayout(); ?>
