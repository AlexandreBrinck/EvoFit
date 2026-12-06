<?php

require_once __DIR__ . '/../../includes/layout.php';
require_once __DIR__ . '/../../includes/usuarios.php';

exigirPerfil(['admin']);

$usuarioLogado = usuarioAtual();
$erros = [];
$valores = ['nome' => '', 'email' => '', 'perfil' => 'recepcionista'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $valores['nome'] = $_POST['nome'] ?? '';
    $valores['email'] = $_POST['email'] ?? '';
    $valores['perfil'] = $_POST['perfil'] ?? '';
    $senha = $_POST['senha'] ?? '';
    $confirmarSenha = $_POST['confirmar_senha'] ?? '';

    if ($senha === '' || $confirmarSenha === '') {
        $erros[] = 'Informe a senha e a confirmação.';
    } elseif ($senha !== $confirmarSenha) {
        $erros[] = 'A confirmação de senha não confere.';
    }

    if (empty($erros)) {
        try {
            $resultado = criarUsuario(academiaAtualId(), $valores['nome'], $valores['email'], $senha, $valores['perfil']);
        } catch (Throwable $e) {
            error_log('Erro ao criar usuario: ' . $e->getMessage());
            $resultado = ['sucesso' => false, 'erros' => ['Erro ao salvar o usuário. Tente novamente mais tarde.']];
        }

        if ($resultado['sucesso']) {
            $_SESSION['flash_sucesso'] = $resultado['mensagem'];
            header('Location: /evfit/pages/usuarios/index.php');
            exit;
        }

        $erros = array_merge($erros, $resultado['erros']);
    }
}

iniciarLayout('Novo usuário', $usuarioLogado, 'usuarios');
?>
    <a href="/evfit/pages/usuarios/index.php" class="link-voltar"><?= icone('arrow-left') ?> Voltar</a>
    <h2>Novo usuário</h2>

    <?php if (!empty($erros)): ?>
        <div class="alerta alerta-erro">
            <ul>
                <?php foreach ($erros as $erro): ?>
                    <li><?= htmlspecialchars($erro, ENT_QUOTES, 'UTF-8') ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form method="POST" action="/evfit/pages/usuarios/novo.php" class="form-cadastro" novalidate>
        <?= campoCsrf() ?>
        <label for="nome">Nome completo</label>
        <input type="text" id="nome" name="nome" required value="<?= htmlspecialchars($valores['nome'], ENT_QUOTES, 'UTF-8') ?>">

        <label for="email">E-mail</label>
        <input type="email" id="email" name="email" required value="<?= htmlspecialchars($valores['email'], ENT_QUOTES, 'UTF-8') ?>">

        <label for="perfil">Perfil</label>
        <select id="perfil" name="perfil" required>
            <?php foreach (['admin' => 'Administrador', 'recepcionista' => 'Recepcionista', 'instrutor' => 'Instrutor'] as $valor => $rotulo): ?>
                <option value="<?= $valor ?>" <?= $valores['perfil'] === $valor ? 'selected' : '' ?>><?= $rotulo ?></option>
            <?php endforeach; ?>
        </select>

        <label for="senha">Senha (mínimo <?= SENHA_TAMANHO_MINIMO ?> caracteres)</label>
        <input type="password" id="senha" name="senha" required minlength="<?= SENHA_TAMANHO_MINIMO ?>">

        <label for="confirmar_senha">Confirmar senha</label>
        <input type="password" id="confirmar_senha" name="confirmar_senha" required minlength="<?= SENHA_TAMANHO_MINIMO ?>">

        <div class="acoes-form">
            <button type="submit" class="btn-primario">Cadastrar</button>
        </div>
    </form>
<?php finalizarLayout(); ?>
