<?php

require_once __DIR__ . '/../../includes/layout.php';
require_once __DIR__ . '/../../includes/usuarios.php';

exigirPerfil(['admin']);

$usuarioLogado = usuarioAtual();
$id = isset($_GET['id']) ? (int) $_GET['id'] : (isset($_POST['id']) ? (int) $_POST['id'] : 0);

try {
    $usuario = buscarUsuarioPorId($id, academiaAtualId());
} catch (Throwable $e) {
    error_log('Erro ao buscar usuario: ' . $e->getMessage());
    http_response_code(500);
    die('Erro ao carregar usuário. Tente novamente mais tarde.');
}

if (!$usuario) {
    http_response_code(404);
    die('Usuário não encontrado.');
}

$erros = [];
$valores = [
    'nome' => $usuario['nome'],
    'email' => $usuario['email'],
    'perfil' => $usuario['perfil'],
    'status' => $usuario['status'],
];

$ehProprioUsuario = $id === (int) $usuarioLogado['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $valores['nome'] = $_POST['nome'] ?? '';
    $valores['email'] = $_POST['email'] ?? '';
    $valores['perfil'] = $_POST['perfil'] ?? $usuario['perfil'];
    $valores['status'] = $_POST['status'] ?? $usuario['status'];
    $novaSenha = $_POST['senha'] ?? '';
    $confirmarSenha = $_POST['confirmar_senha'] ?? '';

    if ($novaSenha !== '' && $novaSenha !== $confirmarSenha) {
        $erros[] = 'A confirmação de senha não confere.';
    }

    if (empty($erros)) {
        try {
            $resultado = atualizarUsuario(
                $id,
                academiaAtualId(),
                $valores['nome'],
                $valores['email'],
                $valores['perfil'],
                $valores['status'],
                $novaSenha,
                (int) $usuarioLogado['id']
            );
        } catch (Throwable $e) {
            error_log('Erro ao atualizar usuario: ' . $e->getMessage());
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

iniciarLayout('Editar usuário', $usuarioLogado, 'usuarios');
?>
    <a href="/evfit/pages/usuarios/index.php" class="link-voltar"><?= icone('arrow-left') ?> Voltar</a>
    <h2>Editar usuário</h2>

    <?php if (!empty($erros)): ?>
        <div class="alerta alerta-erro">
            <ul>
                <?php foreach ($erros as $erro): ?>
                    <li><?= htmlspecialchars($erro, ENT_QUOTES, 'UTF-8') ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form method="POST" action="/evfit/pages/usuarios/editar.php?id=<?= (int) $id ?>" class="form-cadastro" novalidate>
        <?= campoCsrf() ?>
        <input type="hidden" name="id" value="<?= (int) $id ?>">

        <label for="nome">Nome completo</label>
        <input type="text" id="nome" name="nome" required value="<?= htmlspecialchars($valores['nome'], ENT_QUOTES, 'UTF-8') ?>">

        <label for="email">E-mail</label>
        <input type="email" id="email" name="email" required value="<?= htmlspecialchars($valores['email'], ENT_QUOTES, 'UTF-8') ?>">

        <?php if ($ehProprioUsuario): ?>
            <p class="nota">Perfil atual: <strong><?= htmlspecialchars($usuario['perfil'], ENT_QUOTES, 'UTF-8') ?></strong> (você não pode alterar seu próprio perfil)</p>
            <input type="hidden" name="perfil" value="<?= htmlspecialchars($usuario['perfil'], ENT_QUOTES, 'UTF-8') ?>">

            <p class="nota">Status atual: <strong><?= $usuario['status'] === 'ativo' ? 'Ativo' : 'Inativo' ?></strong> (você não pode alterar seu próprio status)</p>
            <input type="hidden" name="status" value="<?= htmlspecialchars($usuario['status'], ENT_QUOTES, 'UTF-8') ?>">
        <?php else: ?>
            <label for="perfil">Perfil</label>
            <select id="perfil" name="perfil" required>
                <?php foreach (['admin' => 'Administrador', 'recepcionista' => 'Recepcionista', 'instrutor' => 'Instrutor'] as $valor => $rotulo): ?>
                    <option value="<?= $valor ?>" <?= $valores['perfil'] === $valor ? 'selected' : '' ?>><?= $rotulo ?></option>
                <?php endforeach; ?>
            </select>

            <label for="status">Status</label>
            <select id="status" name="status" required>
                <option value="ativo" <?= $valores['status'] === 'ativo' ? 'selected' : '' ?>>Ativo</option>
                <option value="inativo" <?= $valores['status'] === 'inativo' ? 'selected' : '' ?>>Inativo</option>
            </select>
        <?php endif; ?>

        <label for="senha">Nova senha (deixe em branco para manter a atual)</label>
        <input type="password" id="senha" name="senha" minlength="<?= SENHA_TAMANHO_MINIMO ?>">

        <label for="confirmar_senha">Confirmar nova senha</label>
        <input type="password" id="confirmar_senha" name="confirmar_senha" minlength="<?= SENHA_TAMANHO_MINIMO ?>">

        <div class="acoes-form">
            <button type="submit" class="btn-primario">Salvar alterações</button>
        </div>
    </form>
<?php finalizarLayout(); ?>
