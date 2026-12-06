<?php

require_once __DIR__ . '/../../includes/layout.php';
require_once __DIR__ . '/../../includes/planos.php';

// Apenas admin e recepcionista editam planos.
exigirPerfil(['admin', 'recepcionista']);

$academiaId = academiaAtualId();

$usuarioLogado = usuarioAtual();
$id = isset($_GET['id']) ? (int) $_GET['id'] : (isset($_POST['id']) ? (int) $_POST['id'] : 0);

try {
    $plano = buscarPlanoPorId($id, $academiaId);
} catch (Throwable $e) {
    error_log('Erro ao buscar plano: ' . $e->getMessage());
    http_response_code(500);
    die('Erro ao carregar plano. Tente novamente mais tarde.');
}

if (!$plano) {
    http_response_code(404);
    die('Plano não encontrado.');
}

$erros = [];
$valores = [
    'nome' => $plano['nome'],
    'descricao' => (string) $plano['descricao'],
    'valor' => number_format((float) $plano['valor'], 2, ',', ''),
    'duracao_dias' => (string) $plano['duracao_dias'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (array_keys($valores) as $campo) {
        $valores[$campo] = $_POST[$campo] ?? '';
    }

    try {
        $resultado = atualizarPlano($id, $academiaId, $valores);
    } catch (Throwable $e) {
        error_log('Erro ao atualizar plano: ' . $e->getMessage());
        $resultado = ['sucesso' => false, 'erros' => ['Erro ao salvar o plano. Tente novamente mais tarde.']];
    }

    if ($resultado['sucesso']) {
        $_SESSION['flash_sucesso'] = $resultado['mensagem'];
        header('Location: /evfit/pages/planos/index.php');
        exit;
    }

    $erros = $resultado['erros'];
}

iniciarLayout('Editar plano', $usuarioLogado, 'planos');
?>
    <a href="/evfit/pages/planos/index.php" class="link-voltar"><?= icone('arrow-left') ?> Voltar</a>
    <h2>Editar plano</h2>

    <?php if (!empty($erros)): ?>
        <div class="alerta alerta-erro">
            <ul>
                <?php foreach ($erros as $erro): ?>
                    <li><?= htmlspecialchars($erro, ENT_QUOTES, 'UTF-8') ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form method="POST" action="/evfit/pages/planos/editar.php?id=<?= (int) $id ?>" class="form-cadastro" novalidate>
        <?= campoCsrf() ?>
        <input type="hidden" name="id" value="<?= (int) $id ?>">

        <label for="nome">Nome do plano *</label>
        <input type="text" id="nome" name="nome" required
               value="<?= htmlspecialchars($valores['nome'], ENT_QUOTES, 'UTF-8') ?>">

        <label for="descricao">Descrição</label>
        <textarea id="descricao" name="descricao" rows="3"><?= htmlspecialchars($valores['descricao'], ENT_QUOTES, 'UTF-8') ?></textarea>

        <label for="valor">Valor (R$) *</label>
        <input type="text" id="valor" name="valor" required placeholder="150,00"
               value="<?= htmlspecialchars($valores['valor'], ENT_QUOTES, 'UTF-8') ?>">

        <label for="duracao_dias">Duração (dias) *</label>
        <input type="number" id="duracao_dias" name="duracao_dias" required min="1" step="1"
               value="<?= htmlspecialchars($valores['duracao_dias'], ENT_QUOTES, 'UTF-8') ?>">

        <p class="nota">O status (ativo/inativo) e alterado pela acao "Ativar/Inativar" na listagem de planos.</p>

        <div class="acoes-form">
            <button type="submit" class="btn-primario">Salvar alteracoes</button>
        </div>
    </form>
<?php finalizarLayout(); ?>
