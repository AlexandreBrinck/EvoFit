<?php

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/mensalidades.php';

// Cancelamento de mensalidade (formulario com confirmacao na tela da
// mensalidade). Financeiro: admin e recepcionista.
exigirPerfil(['admin', 'recepcionista']);

$academiaId = academiaAtualId();
$usuarioLogado = usuarioAtual();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /evfit/pages/mensalidades/index.php');
    exit;
}

$id = isset($_POST['id']) ? (int) $_POST['id'] : 0;

try {
    $resultado = cancelarMensalidade($id, $academiaId, (int) $usuarioLogado['id'], (string) ($_POST['motivo_cancelamento'] ?? ''));
} catch (Throwable $e) {
    error_log('Erro ao cancelar mensalidade: ' . $e->getMessage());
    $resultado = ['sucesso' => false, 'erros' => ['Não foi possível cancelar a mensalidade. Tente novamente mais tarde.']];
}

if ($resultado['sucesso']) {
    $_SESSION['flash_sucesso'] = $resultado['mensagem'];
} else {
    $_SESSION['flash_erro'] = implode(' ', $resultado['erros']);
}

// Mensalidade de outra academia (ou inexistente): volta para a lista, sem
// revelar nada sobre ela.
$destino = $resultado['sucesso'] || ($resultado['erros'][0] ?? '') !== 'Mensalidade não encontrada.'
    ? '/evfit/pages/mensalidades/visualizar.php?id=' . $id
    : '/evfit/pages/mensalidades/index.php';

header('Location: ' . $destino);
exit;
