<?php

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/usuarios.php';

exigirPerfil(['admin']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /evfit/pages/usuarios/index.php');
    exit;
}

$usuarioLogado = usuarioAtual();
$id = isset($_POST['id']) ? (int) $_POST['id'] : 0;

try {
    $resultado = alternarStatusUsuario($id, academiaAtualId(), (int) $usuarioLogado['id']);
} catch (Throwable $e) {
    error_log('Erro ao alternar status do usuario: ' . $e->getMessage());
    $resultado = ['sucesso' => false, 'mensagem' => 'Erro ao atualizar status. Tente novamente mais tarde.'];
}

if ($resultado['sucesso']) {
    $_SESSION['flash_sucesso'] = $resultado['mensagem'];
} else {
    $_SESSION['flash_erro'] = $resultado['mensagem'];
}

header('Location: /evfit/pages/usuarios/index.php');
exit;
