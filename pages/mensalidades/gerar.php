<?php

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/mensalidades.php';

// Botao "Gerar mensalidades pendentes" da lista de mensalidades. Mesma
// funcao executada automaticamente ao abrir o dashboard, a lista de
// mensalidades e os alertas. Financeiro: admin e recepcionista.
exigirPerfil(['admin', 'recepcionista']);

$academiaId = academiaAtualId();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /evfit/pages/mensalidades/index.php');
    exit;
}

try {
    $geradas = gerarMensalidadesPendentes($academiaId);
    $_SESSION['flash_sucesso'] = match (true) {
        $geradas === 0 => 'Nenhuma mensalidade pendente de geração. Todas as cobranças estão em dia.',
        $geradas === 1 => '1 mensalidade gerada.',
        default => $geradas . ' mensalidades geradas.',
    };
} catch (Throwable $e) {
    error_log('Erro ao gerar mensalidades pendentes: ' . $e->getMessage());
    $_SESSION['flash_erro'] = 'Não foi possível gerar as mensalidades. Tente novamente mais tarde.';
}

header('Location: /evfit/pages/mensalidades/index.php');
exit;
