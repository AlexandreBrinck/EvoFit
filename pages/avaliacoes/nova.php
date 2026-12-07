<?php

require_once __DIR__ . '/../../includes/layout.php';
require_once __DIR__ . '/../../includes/alunos.php';
require_once __DIR__ . '/../../includes/avaliacoes.php';

// Apenas admin e instrutor cadastram avaliações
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

$erros = [];
$valores = ['data_avaliacao' => date('Y-m-d'), 'peso' => '', 'altura' => '', 'percentual_gordura' => '', 'observacoes' => ''];
$medidasValores = array_fill_keys(array_keys(MEDIDAS_TIPOS), '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($valores as $campo => $_) {
        $valores[$campo] = $_POST[$campo] ?? '';
    }
    foreach ($medidasValores as $campo => $_) {
        $medidasValores[$campo] = $_POST['medidas'][$campo] ?? '';
    }

    try {
        $resultado = criarAvaliacao($alunoId, $academiaId, (int) $usuarioLogado['id'], $valores, $_POST['medidas'] ?? []);
    } catch (Throwable $e) {
        error_log('Erro ao criar avaliação: ' . $e->getMessage());
        $resultado = ['sucesso' => false, 'erros' => ['Erro ao salvar a avaliação. Tente novamente mais tarde.']];
    }

    if ($resultado['sucesso']) {
        $_SESSION['flash_sucesso'] = $resultado['mensagem'];
        header('Location: ' . destinoMantendoVoltar('/evfit/pages/avaliacoes/index.php?aluno_id=' . $alunoId));
        exit;
    }

    $erros = $resultado['erros'];
}

iniciarLayout('Nova avaliação', $usuarioLogado, 'avaliacoes');
?>
    <a href="<?= htmlspecialchars(urlVoltar('/evfit/pages/avaliacoes/index.php?aluno_id=' . (int) $alunoId), ENT_QUOTES, 'UTF-8') ?>" class="link-voltar"><?= icone('arrow-left') ?> Voltar</a>
    <h2>Nova avaliação física</h2>
    <p class="nota">Aluno: <strong><?= htmlspecialchars($aluno['nome_completo'], ENT_QUOTES, 'UTF-8') ?></strong></p>

    <?php if (!empty($erros)): ?>
        <div class="alerta alerta-erro">
            <ul>
                <?php foreach ($erros as $erro): ?>
                    <li><?= htmlspecialchars($erro, ENT_QUOTES, 'UTF-8') ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form method="POST" action="<?= htmlspecialchars(mantendoVoltar('/evfit/pages/avaliacoes/nova.php?aluno_id=' . (int) $alunoId), ENT_QUOTES, 'UTF-8') ?>" class="form-cadastro largo form-grid" novalidate>
        <?= campoCsrf() ?>
        <input type="hidden" name="aluno_id" value="<?= (int) $alunoId ?>">

        <div class="campo-grid">
            <label for="data_avaliacao">Data da avaliação *</label>
            <input type="date" id="data_avaliacao" name="data_avaliacao" required
                   value="<?= htmlspecialchars($valores['data_avaliacao'], ENT_QUOTES, 'UTF-8') ?>">
        </div>

        <div class="campo-grid">
            <label for="percentual_gordura">Percentual de gordura (%)</label>
            <input type="text" id="percentual_gordura" name="percentual_gordura" placeholder="18,50"
                   value="<?= htmlspecialchars($valores['percentual_gordura'], ENT_QUOTES, 'UTF-8') ?>">
        </div>

        <div class="campo-grid">
            <label for="peso">Peso (kg) *</label>
            <input type="text" id="peso" name="peso" required placeholder="75,50"
                   value="<?= htmlspecialchars($valores['peso'], ENT_QUOTES, 'UTF-8') ?>">
        </div>

        <div class="campo-grid">
            <label for="altura">Altura (m) *</label>
            <input type="text" id="altura" name="altura" required placeholder="1,75"
                   value="<?= htmlspecialchars($valores['altura'], ENT_QUOTES, 'UTF-8') ?>">
        </div>

        <p class="nota campo-largo">O IMC é calculado automaticamente pelo sistema a partir do peso e da altura informados.</p>

        <div class="campo-grid campo-largo">
            <label for="observacoes">Observações</label>
            <textarea id="observacoes" name="observacoes" rows="3"><?= htmlspecialchars($valores['observacoes'], ENT_QUOTES, 'UTF-8') ?></textarea>
        </div>

        <p class="nota campo-largo" style="margin-top:8px;margin-bottom:0;"><strong>Medidas corporais (cm) - opcional</strong></p>
        <?php foreach (MEDIDAS_TIPOS as $chave => $rotulo): ?>
            <div class="campo-grid">
                <label for="medida_<?= htmlspecialchars($chave, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($rotulo, ENT_QUOTES, 'UTF-8') ?></label>
                <input type="text" id="medida_<?= htmlspecialchars($chave, ENT_QUOTES, 'UTF-8') ?>" name="medidas[<?= htmlspecialchars($chave, ENT_QUOTES, 'UTF-8') ?>]"
                       value="<?= htmlspecialchars($medidasValores[$chave], ENT_QUOTES, 'UTF-8') ?>">
            </div>
        <?php endforeach; ?>

        <div class="campo-grid campo-largo acoes-form">
            <button type="submit" class="btn-primario">Cadastrar avaliação</button>
        </div>
    </form>
<?php finalizarLayout(); ?>
