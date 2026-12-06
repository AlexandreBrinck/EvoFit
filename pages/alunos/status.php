<?php

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/alunos.php';

// Apenas admin e recepcionista ativam/inativam alunos.
exigirPerfil(['admin', 'recepcionista']);

$academiaId = academiaAtualId();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /evfit/pages/alunos/index.php');
    exit;
}

$id = isset($_POST['id']) ? (int) $_POST['id'] : 0;

try {
    $resultado = alternarStatusAluno($id, $academiaId);
} catch (Throwable $e) {
    error_log('Erro ao alternar status do aluno: ' . $e->getMessage());
    $resultado = ['sucesso' => false, 'mensagem' => 'Erro ao atualizar status. Tente novamente mais tarde.'];
}

if ($resultado['sucesso']) {
    $_SESSION['flash_sucesso'] = $resultado['mensagem'];
} else {
    $_SESSION['flash_erro'] = $resultado['mensagem'];
}

header('Location: /evfit/pages/alunos/index.php');
exit;
