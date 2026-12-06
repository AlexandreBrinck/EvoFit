<?php

require_once __DIR__ . '/../../includes/layout.php';
require_once __DIR__ . '/../../includes/aluno_planos.php';
require_once __DIR__ . '/../../includes/mensalidades.php';

// Financeiro e visivel apenas a admin/recepcionista.
exigirPerfil(['admin', 'recepcionista']);

$academiaId = academiaAtualId();

$usuarioLogado = usuarioAtual();
$alunoPlanoId = isset($_GET['aluno_plano_id']) ? (int) $_GET['aluno_plano_id']
    : (isset($_POST['aluno_plano_id']) ? (int) $_POST['aluno_plano_id'] : 0);

try {
    $alunoPlano = buscarAlunoPlanoPorId($alunoPlanoId, $academiaId);
} catch (Throwable $e) {
    error_log('Erro ao buscar aluno_plano: ' . $e->getMessage());
    http_response_code(500);
    die('Erro ao carregar dados. Tente novamente mais tarde.');
}

if (!$alunoPlano) {
    http_response_code(404);
    die('Associação aluno/plano não encontrada.');
}

$erros = [];
$valores = [
    'competencia' => date('Y-m'),
    'data_vencimento' => date('Y-m-d'),
    'valor' => number_format((float) $alunoPlano['plano_valor'], 2, ',', ''),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (array_keys($valores) as $campo) {
        $valores[$campo] = $_POST[$campo] ?? '';
    }

    try {
        $resultado = criarMensalidade($alunoPlanoId, $academiaId, $valores);
    } catch (Throwable $e) {
        error_log('Erro ao criar mensalidade: ' . $e->getMessage());
        $resultado = ['sucesso' => false, 'erros' => ['Erro ao gerar a mensalidade. Tente novamente mais tarde.']];
    }

    if ($resultado['sucesso']) {
        $_SESSION['flash_sucesso'] = $resultado['mensagem'];
        header('Location: /evfit/pages/alunos/plano.php?id=' . (int) $alunoPlano['aluno_id']);
        exit;
    }

    $erros = $resultado['erros'];
}

iniciarLayout('Gerar mensalidade', $usuarioLogado, 'mensalidades');
?>
    <a href="/evfit/pages/alunos/plano.php?id=<?= (int) $alunoPlano['aluno_id'] ?>" class="link-voltar"><?= icone('arrow-left') ?> Voltar</a>
    <h2>Gerar mensalidade</h2>
    <p class="nota">
        Aluno: <strong><?= htmlspecialchars($alunoPlano['aluno_nome'], ENT_QUOTES, 'UTF-8') ?></strong> -
        Plano: <strong><?= htmlspecialchars($alunoPlano['plano_nome'], ENT_QUOTES, 'UTF-8') ?></strong>
    </p>

    <?php if (!empty($erros)): ?>
        <div class="alerta alerta-erro">
            <ul>
                <?php foreach ($erros as $erro): ?>
                    <li><?= htmlspecialchars($erro, ENT_QUOTES, 'UTF-8') ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form method="POST" action="/evfit/pages/mensalidades/nova.php?aluno_plano_id=<?= (int) $alunoPlanoId ?>" class="form-cadastro" novalidate>
        <?= campoCsrf() ?>
        <input type="hidden" name="aluno_plano_id" value="<?= (int) $alunoPlanoId ?>">

        <label for="competencia">Competência (mês/ano) *</label>
        <input type="month" id="competencia" name="competencia" required value="<?= htmlspecialchars($valores['competencia'], ENT_QUOTES, 'UTF-8') ?>">

        <label for="data_vencimento">Data de vencimento *</label>
        <input type="date" id="data_vencimento" name="data_vencimento" required value="<?= htmlspecialchars($valores['data_vencimento'], ENT_QUOTES, 'UTF-8') ?>">

        <label for="valor">Valor (R$) *</label>
        <input type="text" id="valor" name="valor" required placeholder="150,00" value="<?= htmlspecialchars($valores['valor'], ENT_QUOTES, 'UTF-8') ?>">

        <div class="acoes-form">
            <button type="submit" class="btn-primario">Gerar mensalidade</button>
        </div>
    </form>
<?php finalizarLayout(); ?>
