<?php

require_once __DIR__ . '/../../includes/layout.php';
require_once __DIR__ . '/../../includes/exercicios.php';

// Catalogo de exercicios: gerenciamento restrito a admin/instrutor
// (recepcionista nao possui
// permissao sobre este modulo).
exigirPerfil(['admin', 'instrutor']);

$academiaId = academiaAtualId();

$usuarioLogado = usuarioAtual();

try {
    $exercicios = listarExercicios($academiaId);
    $erroCarregamento = null;
} catch (Throwable $e) {
    error_log('Erro ao listar exercicios: ' . $e->getMessage());
    $exercicios = [];
    $erroCarregamento = 'Não foi possível carregar a lista de exercícios. Tente novamente mais tarde.';
}

$mensagemSucesso = $_SESSION['flash_sucesso'] ?? null;
unset($_SESSION['flash_sucesso']);

iniciarLayout('Exercícios', $usuarioLogado, 'exercicios', 'conteudo conteudo-larga');
?>
    <div class="cabecalho-pagina">
        <h2>Exercícios</h2>
        <a href="/evfit/pages/exercicios/novo.php" class="btn-primario">+ Novo exercício</a>
    </div>

    <?php if ($mensagemSucesso): ?>
        <div class="alerta alerta-sucesso"><?= htmlspecialchars($mensagemSucesso, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>
    <?php if ($erroCarregamento): ?>
        <div class="alerta alerta-erro"><?= htmlspecialchars($erroCarregamento, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <div class="tabela-wrapper">
        <table class="tabela">
            <thead>
            <tr>
                <th>Nome</th>
                <th>Grupo muscular</th>
                <th>Ações</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($exercicios as $ex): ?>
                <tr>
                    <td><?= htmlspecialchars($ex['nome'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= $ex['grupo_muscular'] ? htmlspecialchars($ex['grupo_muscular'], ENT_QUOTES, 'UTF-8') : '-' ?></td>
                    <td class="acoes">
                        <a href="/evfit/pages/exercicios/visualizar.php?id=<?= (int) $ex['id'] ?>" class="link-acao">Ver</a>
                        <a href="/evfit/pages/exercicios/editar.php?id=<?= (int) $ex['id'] ?>" class="link-acao">Editar</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (empty($exercicios)): ?>
                <tr><td colspan="3">Nenhum exercício cadastrado.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
<?php finalizarLayout(); ?>
