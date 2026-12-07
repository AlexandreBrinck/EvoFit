<?php

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/layout.php'; // destinoMantendoVoltar()
require_once __DIR__ . '/../../includes/treinos.php';

exigirPerfil(['admin', 'instrutor']);

$academiaId = academiaAtualId();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /evfit/pages/home.php');
    exit;
}

$id = isset($_POST['id']) ? (int) $_POST['id'] : 0;

try {
    $treinoExercicio = buscarTreinoExercicioPorId($id, $academiaId);
    $treinoId = $treinoExercicio['treino_id'] ?? null;
    $resultado = removerExercicioDoTreino($id, $academiaId);
} catch (Throwable $e) {
    error_log('Erro ao remover exercicio do treino: ' . $e->getMessage());
    $resultado = ['sucesso' => false, 'mensagem' => 'Erro ao remover o exercício. Tente novamente mais tarde.'];
}

if ($resultado['sucesso']) {
    $_SESSION['flash_sucesso'] = $resultado['mensagem'];
    $treinoId = $resultado['treino_id'];
} else {
    $_SESSION['flash_erro'] = $resultado['mensagem'];
}

if (empty($treinoId)) {
    header('Location: /evfit/pages/home.php');
    exit;
}

header('Location: ' . destinoMantendoVoltar('/evfit/pages/treinos/editar.php?id=' . (int) $treinoId));
exit;
