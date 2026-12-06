<?php

require_once __DIR__ . '/../../includes/layout.php';
require_once __DIR__ . '/../../includes/planos.php';

// Todos os perfis podem consultar planos.
exigirLogin();

$academiaId = academiaAtualId();

$usuarioLogado = usuarioAtual();
$podeGerenciar = in_array($usuarioLogado['perfil'], ['admin', 'recepcionista'], true);
$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;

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

iniciarLayout($plano['nome'], $usuarioLogado, 'planos');
?>
    <a href="/evfit/pages/planos/index.php" class="link-voltar"><?= icone('arrow-left') ?> Voltar</a>
    <div class="cabecalho-pagina" style="margin-top:8px;">
        <h2><?= htmlspecialchars($plano['nome'], ENT_QUOTES, 'UTF-8') ?></h2>
        <?php if ($podeGerenciar): ?>
            <a href="/evfit/pages/planos/editar.php?id=<?= (int) $plano['id'] ?>" class="btn-primario">Editar</a>
        <?php endif; ?>
    </div>

    <div class="detalhes-card">
        <span class="badge badge-<?= $plano['status'] === 'ativo' ? 'ativo' : 'inativo' ?>">
            <?= $plano['status'] === 'ativo' ? 'Ativo' : 'Inativo' ?>
        </span>

        <div class="detalhes-grid">
            <div>
                <div class="campo-label">Valor</div>
                <div class="campo-valor">R$ <?= number_format((float) $plano['valor'], 2, ',', '.') ?></div>
            </div>
            <div>
                <div class="campo-label">Duração</div>
                <div class="campo-valor"><?= (int) $plano['duracao_dias'] ?> dias</div>
            </div>
        </div>

        <?php if (!empty($plano['descricao'])): ?>
            <div style="margin-top: 16px;">
                <div class="campo-label">Descrição</div>
                <div class="campo-valor"><?= nl2br(htmlspecialchars($plano['descricao'], ENT_QUOTES, 'UTF-8')) ?></div>
            </div>
        <?php endif; ?>
    </div>
<?php finalizarLayout(); ?>
