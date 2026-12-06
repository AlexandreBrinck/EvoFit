<?php

require_once __DIR__ . '/../../includes/layout.php';
require_once __DIR__ . '/../../includes/usuarios.php';

// Apenas administradores gerenciam usuarios.
exigirPerfil(['admin']);

$usuarioLogado = usuarioAtual();

try {
    $usuarios = listarUsuarios(academiaAtualId());
    $erroCarregamento = null;
} catch (Throwable $e) {
    error_log('Erro ao listar usuarios: ' . $e->getMessage());
    $usuarios = [];
    $erroCarregamento = 'Não foi possível carregar a lista de usuários. Tente novamente mais tarde.';
}

$mensagemSucesso = $_SESSION['flash_sucesso'] ?? null;
unset($_SESSION['flash_sucesso']);

$mensagemErro = $_SESSION['flash_erro'] ?? null;
unset($_SESSION['flash_erro']);

iniciarLayout('Usuários', $usuarioLogado, 'usuarios', 'conteudo conteudo-larga');
?>
    <div class="cabecalho-pagina">
        <h2>Usuários do sistema</h2>
        <a href="/evfit/pages/usuarios/novo.php" class="btn-primario">+ Novo usuário</a>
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

    <table class="tabela">
        <thead>
        <tr>
            <th>Nome</th>
            <th>E-mail</th>
            <th>Perfil</th>
            <th>Status</th>
            <th>Último login</th>
            <th>Ações</th>
        </tr>
        </thead>
        <tbody>
        <?php foreach ($usuarios as $u): ?>
            <tr>
                <td><?= htmlspecialchars($u['nome'], ENT_QUOTES, 'UTF-8') ?></td>
                <td><?= htmlspecialchars($u['email'], ENT_QUOTES, 'UTF-8') ?></td>
                <td><?= htmlspecialchars($u['perfil'], ENT_QUOTES, 'UTF-8') ?></td>
                <td>
                    <span class="badge badge-<?= $u['status'] === 'ativo' ? 'ativo' : 'inativo' ?>">
                        <?= $u['status'] === 'ativo' ? 'Ativo' : 'Inativo' ?>
                    </span>
                </td>
                <td><?= $u['ultimo_login'] ? htmlspecialchars(formatarDataHora($u['ultimo_login']), ENT_QUOTES, 'UTF-8') : '-' ?></td>
                <td class="acoes">
                    <a href="/evfit/pages/usuarios/editar.php?id=<?= (int) $u['id'] ?>" class="link-acao">Editar</a>
                    <?php if ((int) $u['id'] !== (int) $usuarioLogado['id']): ?>
                        <form method="POST" action="/evfit/pages/usuarios/status.php" class="form-inline"
                              data-confirmar data-mensagem="<?= htmlspecialchars(($u['status'] === 'ativo' ? 'Inativar' : 'Ativar') . ' este usuário?', ENT_QUOTES, 'UTF-8') ?>">
                            <?= campoCsrf() ?>
                            <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                            <button type="submit" class="link-acao link-acao-botao">
                                <?= $u['status'] === 'ativo' ? 'Inativar' : 'Ativar' ?>
                            </button>
                        </form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (empty($usuarios)): ?>
            <tr><td colspan="6">Nenhum usuário cadastrado.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
<?php finalizarLayout(); ?>
