<?php

require_once __DIR__ . '/../includes/auth.php';

// Logout so por POST com token CSRF: um link ou imagem em outro site nao
// consegue encerrar a sessao do usuario.
iniciarSessao();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /evfit/index.php');
    exit;
}

validarCsrf();

encerrarSessao();

header('Location: /evfit/pages/login.php');
exit;
