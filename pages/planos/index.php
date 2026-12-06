<?php

require_once __DIR__ . '/../../includes/layout.php';
require_once __DIR__ . '/../../includes/planos.php';

// Todos os perfis podem consultar planos (instrutor
// apenas consulta; admin/recepcionista gerenciam).
exigirLogin();

$academiaId = academiaAtualId();

$usuarioLogado = usuarioAtual();
$podeGerenciar = in_array($usuarioLogado['perfil'], ['admin', 'recepcionista'], true);

try {
    $planos = listarPlanos($academiaId);
    $erroCarregamento = null;
} catch (Throwable $e) {
    error_log('Erro ao listar planos: ' . $e->getMessage());
    $planos = [];
    $erroCarregamento = 'Não foi possível carregar a lista de planos. Tente novamente mais tarde.';
}

$mensagemSucesso = $_SESSION['flash_sucesso'] ?? null;
unset($_SESSION['flash_sucesso']);

$mensagemErro = $_SESSION['flash_erro'] ?? null;
unset($_SESSION['flash_erro']);

iniciarLayout('Planos', $usuarioLogado, 'planos', 'conteudo conteudo-larga');
?>
    <div class="cabecalho-pagina">
        <h2>Planos</h2>
        <?php if ($podeGerenciar): ?>
            <a href="/evfit/pages/planos/novo.php" class="btn-primario">+ Novo plano</a>
        <?php endif; ?>
    </div>

    <?php if ($mensagemSucesso): ?>
        <div class="alerta alerta-sucesso"><?= htmlspecialchars($mensagemSucesso, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>
    <?php if ($mensagemErro): ?>
        <div class="alerta alerta-erro"><?= htmlspecialchars($mensagemErro, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>
    <?php if ($erroCarregamento): ?>
        <div class="alerta alerta-erro"><?= htmlspecialchars($erroCarregamento, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <div class="tabela-wrapper">
        <table class="tabela">
            <thead>
            <tr>
                <th>Nome</th>
                <th>Valor</th>
                <th>Duração</th>
                <th>Status</th>
                <th>Ações</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($planos as $p): ?>
                <tr>
                    <td><?= htmlspecialchars($p['nome'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td>R$ <?= number_format((float) $p['valor'], 2, ',', '.') ?></td>
                    <td><?= (int) $p['duracao_dias'] ?> dias</td>
                    <td>
                        <span class="badge badge-<?= $p['status'] === 'ativo' ? 'ativo' : 'inativo' ?>">
                            <?= $p['status'] === 'ativo' ? 'Ativo' : 'Inativo' ?>
                        </span>
                    </td>
                    <td class="acoes">
                        <a href="/evfit/pages/planos/visualizar.php?id=<?= (int) $p['id'] ?>" class="link-acao">Ver</a>
                        <?php if ($podeGerenciar): ?>
                            <a href="/evfit/pages/planos/editar.php?id=<?= (int) $p['id'] ?>" class="link-acao">Editar</a>
                            <form method="POST" action="/evfit/pages/planos/status.php" class="form-inline"
                                  data-confirmar data-mensagem="<?= htmlspecialchars(($p['status'] === 'ativo' ? 'Inativar' : 'Ativar') . ' este plano?', ENT_QUOTES, 'UTF-8') ?>">
                                <?= campoCsrf() ?>
                                <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                                <button type="submit" class="link-acao link-acao-botao">
                                    <?= $p['status'] === 'ativo' ? 'Inativar' : 'Ativar' ?>
                                </button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (empty($planos)): ?>
                <tr><td colspan="5">Nenhum plano cadastrado.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
<?php finalizarLayout(); ?>
