<?php

require_once __DIR__ . '/../../includes/layout.php';
require_once __DIR__ . '/../../includes/alunos.php';
require_once __DIR__ . '/../../includes/frequencia.php';

// Apenas admin e recepcionista registram entrada (instrutor
// NAO pode registrar entrada).
exigirPerfil(['admin', 'recepcionista']);

$academiaId = academiaAtualId();

$usuarioLogado = usuarioAtual();
$alunoIdPreSelecionado = isset($_GET['aluno_id']) ? (int) $_GET['aluno_id'] : 0;

try {
    $alunosAtivos = listarAlunos($academiaId, null, 'ativo');
} catch (Throwable $e) {
    error_log('Erro ao listar alunos: ' . $e->getMessage());
    $alunosAtivos = [];
}

$erros = [];
$valores = [
    'aluno_id' => $alunoIdPreSelecionado > 0 ? (string) $alunoIdPreSelecionado : '',
    'data_hora_entrada' => date('Y-m-d\TH:i'),
    'observacoes' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($valores as $campo => $_) {
        $valores[$campo] = $_POST[$campo] ?? '';
    }

    $alunoIdSelecionado = (int) $valores['aluno_id'];

    if ($alunoIdSelecionado <= 0) {
        $erros[] = 'Selecione um aluno.';
    } else {
        try {
            $resultado = registrarEntrada($alunoIdSelecionado, $academiaId, (int) $usuarioLogado['id'], $valores);
        } catch (Throwable $e) {
            error_log('Erro ao registrar entrada: ' . $e->getMessage());
            $resultado = ['sucesso' => false, 'erros' => ['Erro ao registrar a entrada. Tente novamente mais tarde.']];
        }

        if ($resultado['sucesso']) {
            $_SESSION['flash_sucesso'] = $resultado['mensagem'];
            header('Location: /evfit/pages/frequencia/index.php?aluno_id=' . $alunoIdSelecionado);
            exit;
        }

        $erros = $resultado['erros'];
    }
}

iniciarLayout('Registrar entrada', $usuarioLogado, 'frequencia');
?>
    <a href="/evfit/pages/frequencia/geral.php" class="link-acao">&larr; Voltar</a>
    <h2>Registrar entrada</h2>

    <?php if (!empty($erros)): ?>
        <div class="alerta alerta-erro">
            <ul>
                <?php foreach ($erros as $erro): ?>
                    <li><?= htmlspecialchars($erro, ENT_QUOTES, 'UTF-8') ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form method="POST" action="/evfit/pages/frequencia/nova.php" class="form-cadastro" novalidate>
        <?= campoCsrf() ?>
        <label for="aluno_id">Aluno *</label>
        <select id="aluno_id" name="aluno_id" required>
            <option value="">Selecione...</option>
            <?php foreach ($alunosAtivos as $a): ?>
                <option value="<?= (int) $a['id'] ?>" <?= (string) $a['id'] === $valores['aluno_id'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($a['nome_completo'], ENT_QUOTES, 'UTF-8') ?>
                </option>
            <?php endforeach; ?>
        </select>

        <label for="data_hora_entrada">Data/hora da entrada *</label>
        <input type="datetime-local" id="data_hora_entrada" name="data_hora_entrada" required
               value="<?= htmlspecialchars($valores['data_hora_entrada'], ENT_QUOTES, 'UTF-8') ?>">

        <label for="observacoes">Observações</label>
        <textarea id="observacoes" name="observacoes" rows="3"><?= htmlspecialchars($valores['observacoes'], ENT_QUOTES, 'UTF-8') ?></textarea>

        <div class="acoes-form">
            <button type="submit" class="btn-primario">Registrar entrada</button>
        </div>
    </form>
<?php finalizarLayout(); ?>
