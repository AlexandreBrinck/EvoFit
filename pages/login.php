<?php

require_once __DIR__ . '/../includes/auth.php';

iniciarSessao();

if (estaLogado()) {
    header('Location: /evfit/pages/home.php');
    exit;
}

$erro = null;
$aviso = isset($_GET['sessao']) && $_GET['sessao'] === 'encerrada'
    ? 'Sua sessão foi encerrada. Entre novamente para continuar.'
    : null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validarCsrf();

    $email = $_POST['email'] ?? '';
    $senha = $_POST['senha'] ?? '';

    $resultado = autenticar($email, $senha);

    if ($resultado['sucesso']) {
        header('Location: /evfit/pages/home.php');
        exit;
    }

    $erro = $resultado['mensagem'];
}

// Versao do CSS/JS anexada como query string para evitar que o navegador
// sirva uma copia antiga do arquivo a partir do cache.
$versaoCss = @filemtime(__DIR__ . '/../css/auth.css') ?: time();
$versaoInteracoes = @filemtime(__DIR__ . '/../js/interacoes.js') ?: time();
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>EvoFit - Login</title>
    <link rel="stylesheet" href="/evfit/css/auth.css?v=<?= $versaoCss ?>">
</head>
<body>
    <div class="auth-pagina">
        <div class="auth-ilustracao">
            <h1 class="logo">Evo<span>Fit</span></h1>
            <div class="auth-ilustracao-texto">
                <h2>Gestão completa para a sua academia</h2>
                <p>Alunos, planos, mensalidades, treinos, avaliações e frequência em um único sistema.</p>
            </div>
            <p class="auth-ilustracao-rodape">EvoFit &middot; Sistema de Gestão para Academias</p>
        </div>
        <div class="auth-container">
            <div class="auth-box">
                <h1 class="logo">Evo<span>Fit</span></h1>
                <p class="subtitulo">Acesse sua conta</p>

                <?php if ($aviso && !$erro): ?>
                    <div class="alerta alerta-info"><?= htmlspecialchars($aviso, ENT_QUOTES, 'UTF-8') ?></div>
                <?php endif; ?>
                <?php if ($erro): ?>
                    <div class="alerta alerta-erro"><?= htmlspecialchars($erro, ENT_QUOTES, 'UTF-8') ?></div>
                <?php endif; ?>

                <form method="POST" action="/evfit/pages/login.php" novalidate>
                    <?= campoCsrf() ?>
                    <label for="email">E-mail</label>
                    <input type="email" id="email" name="email" required autofocus
                           value="<?= htmlspecialchars($_POST['email'] ?? '', ENT_QUOTES, 'UTF-8') ?>">

                    <label for="senha">Senha</label>
                    <input type="password" id="senha" name="senha" required>

                    <button type="submit">Entrar</button>
                </form>

                <p class="auth-rodape">
                    Sua academia ainda não usa o EvoFit?
                    <a href="/evfit/pages/cadastro.php">Cadastrar minha academia</a>
                </p>
            </div>
        </div>
    </div>
    <script src="/evfit/js/interacoes.js?v=<?= $versaoInteracoes ?>"></script>
</body>
</html>
