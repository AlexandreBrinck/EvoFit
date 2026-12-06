<?php

// Protecao contra CSRF (requisicoes forjadas a partir de outro site).
// Todo formulario POST do sistema leva um campo oculto com um token
// aleatorio guardado na sessao; o servidor so processa o POST se o token
// enviado for igual ao da sessao.
//
// Onde e validado:
// - paginas internas: automaticamente em exigirLogin() (includes/auth.php),
//   que toda pagina protegida chama antes de processar qualquer dado;
// - paginas publicas (login, cadastro) e logout: chamada explicita a
//   validarCsrf() no inicio do processamento do POST.

const CSRF_CAMPO = 'csrf_token';

function tokenCsrf(): string
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }

    if (empty($_SESSION[CSRF_CAMPO]) || !is_string($_SESSION[CSRF_CAMPO])) {
        $_SESSION[CSRF_CAMPO] = bin2hex(random_bytes(32));
    }

    return $_SESSION[CSRF_CAMPO];
}

// Gera um token novo (chamada apos o login e o cadastro, junto com a
// troca do id da sessao).
function regenerarTokenCsrf(): void
{
    $_SESSION[CSRF_CAMPO] = bin2hex(random_bytes(32));
}

function campoCsrf(): string
{
    return '<input type="hidden" name="' . CSRF_CAMPO . '" value="' . htmlspecialchars(tokenCsrf(), ENT_QUOTES, 'UTF-8') . '">';
}

function csrfValido(): bool
{
    $enviado = $_POST[CSRF_CAMPO] ?? '';
    $esperado = $_SESSION[CSRF_CAMPO] ?? '';

    return is_string($enviado) && is_string($esperado) && $esperado !== '' && hash_equals($esperado, $enviado);
}

// Encerra a requisicao com HTTP 403 se o POST nao trouxer um token valido.
// Nada e processado. Requisicoes GET passam direto.
function validarCsrf(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        return;
    }

    tokenCsrf();

    if (csrfValido()) {
        return;
    }

    http_response_code(403);
    $versaoCss = @filemtime(__DIR__ . '/../css/auth.css') ?: time();
    ?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>EvoFit - Requisição não autorizada</title>
    <link rel="stylesheet" href="/evfit/css/auth.css?v=<?= $versaoCss ?>">
</head>
<body>
    <div class="auth-container">
        <div class="auth-box">
            <h1 class="logo">Evo<span>Fit</span></h1>
            <p class="subtitulo">Não foi possível concluir a ação</p>
            <div class="alerta alerta-erro">
                O formulário expirou ou não foi enviado por esta página. Nenhuma alteração foi feita.
            </div>
            <p class="nota">Volte, recarregue a página e tente novamente.</p>
            <p class="auth-rodape"><a href="/evfit/index.php">Ir para o início</a></p>
        </div>
    </div>
</body>
</html>
    <?php
    exit;
}
