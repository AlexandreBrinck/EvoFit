<?php

require_once __DIR__ . '/../../includes/layout.php';
require_once __DIR__ . '/../../includes/alunos.php';
require_once __DIR__ . '/../../includes/treinos.php';

// Apenas admin e instrutor cadastram treinos
// (recepcionista apenas consulta).
exigirPerfil(['admin', 'instrutor']);

$academiaId = academiaAtualId();

$usuarioLogado = usuarioAtual();
$alunoId = isset($_GET['aluno_id']) ? (int) $_GET['aluno_id']
    : (isset($_POST['aluno_id']) ? (int) $_POST['aluno_id'] : 0);

try {
    $aluno = buscarAlunoPorId($alunoId, $academiaId);
} catch (Throwable $e) {
    error_log('Erro ao buscar aluno: ' . $e->getMessage());
    http_response_code(500);
    die('Erro ao carregar aluno. Tente novamente mais tarde.');
}

if (!$aluno) {
    http_response_code(404);
    die('Aluno não encontrado.');
}

try {
    $treinoAtivo = buscarTreinoAtivoDoAluno($alunoId, $academiaId);
} catch (Throwable $e) {
    error_log('Erro ao buscar treino ativo: ' . $e->getMessage());
    $treinoAtivo = null;
}

$erros = [];
$valores = ['nome' => '', 'objetivo' => '', 'observacoes' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($valores as $campo => $_) {
        $valores[$campo] = $_POST[$campo] ?? '';
    }

    try {
        $resultado = criarTreino($alunoId, $academiaId, (int) $usuarioLogado['id'], $valores);
    } catch (Throwable $e) {
        error_log('Erro ao criar treino: ' . $e->getMessage());
        $resultado = ['sucesso' => false, 'erros' => ['Erro ao salvar o treino. Tente novamente mais tarde.']];
    }

    if ($resultado['sucesso']) {
        $_SESSION['flash_sucesso'] = $resultado['mensagem'] . ' Agora adicione os exercícios do treino.';
        header('Location: ' . destinoMantendoVoltar('/evfit/pages/treinos/editar.php?id=' . $resultado['id']));
        exit;
    }

    $erros = $resultado['erros'];
}

iniciarLayout('Novo treino', $usuarioLogado, 'treinos');
?>
    <a href="<?= htmlspecialchars(urlVoltar('/evfit/pages/treinos/index.php?aluno_id=' . (int) $alunoId), ENT_QUOTES, 'UTF-8') ?>" class="link-voltar"><?= icone('arrow-left') ?> Voltar</a>
    <h2>Novo treino</h2>
    <p class="nota">Aluno: <strong><?= htmlspecialchars($aluno['nome_completo'], ENT_QUOTES, 'UTF-8') ?></strong></p>

    <?php if ($treinoAtivo): ?>
        <div class="alerta alerta-erro" style="background-color:#fff4e5;color:#9a5b00;border-color:#ffe0b2;">
            Este aluno já possui o treino ativo "<?= htmlspecialchars($treinoAtivo['nome'], ENT_QUOTES, 'UTF-8') ?>".
            Ao salvar, esse treino será encerrado automaticamente e substituído por este novo cadastro.
        </div>
    <?php endif; ?>

    <?php if (!empty($erros)): ?>
        <div class="alerta alerta-erro">
            <ul>
                <?php foreach ($erros as $erro): ?>
                    <li><?= htmlspecialchars($erro, ENT_QUOTES, 'UTF-8') ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form method="POST" action="<?= htmlspecialchars(mantendoVoltar('/evfit/pages/treinos/novo.php?aluno_id=' . (int) $alunoId), ENT_QUOTES, 'UTF-8') ?>" class="form-cadastro largo" novalidate>
        <?= campoCsrf() ?>
        <input type="hidden" name="aluno_id" value="<?= (int) $alunoId ?>">

        <label for="nome">Nome do treino *</label>
        <input type="text" id="nome" name="nome" required placeholder="Ex: Treino A - Membros superiores"
               value="<?= htmlspecialchars($valores['nome'], ENT_QUOTES, 'UTF-8') ?>">

        <label for="objetivo">Objetivo</label>
        <input type="text" id="objetivo" name="objetivo" maxlength="150" placeholder="Ex: Hipertrofia"
               value="<?= htmlspecialchars($valores['objetivo'], ENT_QUOTES, 'UTF-8') ?>">

        <label for="observacoes">Observações</label>
        <textarea id="observacoes" name="observacoes" rows="4"><?= htmlspecialchars($valores['observacoes'], ENT_QUOTES, 'UTF-8') ?></textarea>

        <div class="acoes-form">
            <button type="submit" class="btn-primario">
                <?= $treinoAtivo ? 'Encerrar treino atual e cadastrar novo' : 'Cadastrar treino' ?>
            </button>
        </div>
    </form>
<?php finalizarLayout(); ?>
