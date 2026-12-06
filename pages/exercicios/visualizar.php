<?php

require_once __DIR__ . '/../../includes/layout.php';
require_once __DIR__ . '/../../includes/exercicios.php';

exigirPerfil(['admin', 'instrutor']);

$academiaId = academiaAtualId();

$usuarioLogado = usuarioAtual();
$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;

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

iniciarLayout($exercicio['nome'], $usuarioLogado, 'exercicios');
?>
    <a href="/evfit/pages/exercicios/index.php" class="link-voltar"><?= icone('arrow-left') ?> Voltar</a>
    <div class="cabecalho-pagina" style="margin-top:8px;">
        <h2><?= htmlspecialchars($exercicio['nome'], ENT_QUOTES, 'UTF-8') ?></h2>
        <a href="/evfit/pages/exercicios/editar.php?id=<?= (int) $exercicio['id'] ?>" class="btn-primario">Editar</a>
    </div>

    <div class="detalhes-card">
        <div class="detalhes-grid">
            <div>
                <div class="campo-label">Grupo muscular</div>
                <div class="campo-valor"><?= $exercicio['grupo_muscular'] ? htmlspecialchars($exercicio['grupo_muscular'], ENT_QUOTES, 'UTF-8') : '-' ?></div>
            </div>
        </div>

        <?php if (!empty($exercicio['descricao'])): ?>
            <div style="margin-top: 16px;">
                <div class="campo-label">Descrição</div>
                <div class="campo-valor"><?= nl2br(htmlspecialchars($exercicio['descricao'], ENT_QUOTES, 'UTF-8')) ?></div>
            </div>
        <?php endif; ?>
    </div>
<?php finalizarLayout(); ?>
