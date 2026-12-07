<?php

require_once __DIR__ . '/../../includes/layout.php';
require_once __DIR__ . '/../../includes/avaliacoes.php';

// Apenas admin e instrutor editam avaliações
// (recepcionista apenas consulta).
exigirPerfil(['admin', 'instrutor']);

$academiaId = academiaAtualId();

$usuarioLogado = usuarioAtual();
$id = isset($_GET['id']) ? (int) $_GET['id'] : (isset($_POST['id']) ? (int) $_POST['id'] : 0);

try {
    $avaliacao = buscarAvaliacaoPorId($id, $academiaId);
} catch (Throwable $e) {
    error_log('Erro ao buscar avaliação: ' . $e->getMessage());
    http_response_code(500);
    die('Erro ao carregar avaliação. Tente novamente mais tarde.');
}

if (!$avaliacao) {
    http_response_code(404);
    die('Avaliação não encontrada.');
}

$erros = [];
$valores = [
    'data_avaliacao' => $avaliacao['data_avaliacao'],
    'peso' => number_format((float) $avaliacao['peso'], 2, ',', ''),
    'altura' => number_format((float) $avaliacao['altura'], 2, ',', ''),
    'percentual_gordura' => $avaliacao['percentual_gordura'] !== null ? number_format((float) $avaliacao['percentual_gordura'], 2, ',', '') : '',
    'observacoes' => (string) $avaliacao['observacoes'],
];

try {
    $medidasExistentes = mapaMedidasPorTipo($id, $academiaId);
} catch (Throwable $e) {
    error_log('Erro ao carregar medidas da avaliação: ' . $e->getMessage());
    $medidasExistentes = [];
}

$medidasValores = [];
foreach (MEDIDAS_TIPOS as $chave => $rotulo) {
    $medidasValores[$chave] = isset($medidasExistentes[$rotulo]) ? number_format((float) $medidasExistentes[$rotulo], 2, ',', '') : '';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (array_keys($valores) as $campo) {
        $valores[$campo] = $_POST[$campo] ?? '';
    }
    foreach ($medidasValores as $campo => $_) {
        $medidasValores[$campo] = $_POST['medidas'][$campo] ?? '';
    }

    try {
        $resultado = atualizarAvaliacao($id, $academiaId, $valores, $_POST['medidas'] ?? []);
    } catch (Throwable $e) {
        error_log('Erro ao atualizar avaliação: ' . $e->getMessage());
        $resultado = ['sucesso' => false, 'erros' => ['Erro ao salvar a avaliação. Tente novamente mais tarde.']];
    }

    if ($resultado['sucesso']) {
        $_SESSION['flash_sucesso'] = $resultado['mensagem'];
        header('Location: ' . destinoMantendoVoltar('/evfit/pages/avaliacoes/index.php?aluno_id=' . (int) $avaliacao['aluno_id']));
        exit;
    }

    $erros = $resultado['erros'];
}

iniciarLayout('Editar avaliação', $usuarioLogado, 'avaliacoes');
?>
    <a href="<?= htmlspecialchars(urlVoltar('/evfit/pages/avaliacoes/index.php?aluno_id=' . (int) $avaliacao['aluno_id']), ENT_QUOTES, 'UTF-8') ?>" class="link-voltar"><?= icone('arrow-left') ?> Voltar</a>
    <h2>Editar avaliação física</h2>
    <p class="nota">Aluno: <strong><?= htmlspecialchars($avaliacao['aluno_nome'], ENT_QUOTES, 'UTF-8') ?></strong></p>

    <?php if (!empty($erros)): ?>
        <div class="alerta alerta-erro">
            <ul>
                <?php foreach ($erros as $erro): ?>
                    <li><?= htmlspecialchars($erro, ENT_QUOTES, 'UTF-8') ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form method="POST" action="<?= htmlspecialchars(mantendoVoltar('/evfit/pages/avaliacoes/editar.php?id=' . (int) $id), ENT_QUOTES, 'UTF-8') ?>" class="form-cadastro largo form-grid" novalidate>
        <?= campoCsrf() ?>
        <input type="hidden" name="id" value="<?= (int) $id ?>">

        <div class="campo-grid">
            <label for="data_avaliacao">Data da avaliação *</label>
            <input type="date" id="data_avaliacao" name="data_avaliacao" required
                   value="<?= htmlspecialchars($valores['data_avaliacao'], ENT_QUOTES, 'UTF-8') ?>">
        </div>

        <div class="campo-grid">
            <label for="percentual_gordura">Percentual de gordura (%)</label>
            <input type="text" id="percentual_gordura" name="percentual_gordura"
                   value="<?= htmlspecialchars($valores['percentual_gordura'], ENT_QUOTES, 'UTF-8') ?>">
        </div>

        <div class="campo-grid">
            <label for="peso">Peso (kg) *</label>
            <input type="text" id="peso" name="peso" required
                   value="<?= htmlspecialchars($valores['peso'], ENT_QUOTES, 'UTF-8') ?>">
        </div>

        <div class="campo-grid">
            <label for="altura">Altura (m) *</label>
            <input type="text" id="altura" name="altura" required
                   value="<?= htmlspecialchars($valores['altura'], ENT_QUOTES, 'UTF-8') ?>">
        </div>

        <p class="nota campo-largo">
            IMC atual: <strong><?= number_format((float) $avaliacao['imc'], 2, ',', '.') ?></strong> -
            recalculado automaticamente ao salvar.
        </p>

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
            <button type="submit" class="btn-primario">Salvar alterações</button>
        </div>
    </form>
<?php finalizarLayout(); ?>
