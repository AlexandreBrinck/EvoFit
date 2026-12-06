<?php

require_once __DIR__ . '/../../includes/layout.php';
require_once __DIR__ . '/../../includes/alunos.php';

// Apenas admin e recepcionista cadastram alunos.
exigirPerfil(['admin', 'recepcionista']);

$academiaId = academiaAtualId();

$usuarioLogado = usuarioAtual();
$erros = [];
$valores = [
    'nome_completo' => '',
    'cpf' => '',
    'telefone' => '',
    'email' => '',
    'data_nascimento' => '',
    'endereco' => '',
    'contato_emergencia_nome' => '',
    'contato_emergencia_telefone' => '',
    'observacoes' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($valores as $campo => $_) {
        $valores[$campo] = $_POST[$campo] ?? '';
    }

    try {
        $resultado = criarAluno($academiaId, $valores, (int) $usuarioLogado['id']);
    } catch (Throwable $e) {
        error_log('Erro ao criar aluno: ' . $e->getMessage());
        $resultado = ['sucesso' => false, 'erros' => ['Erro ao salvar o aluno. Tente novamente mais tarde.']];
    }

    if ($resultado['sucesso']) {
        $_SESSION['flash_sucesso'] = $resultado['mensagem'];
        header('Location: /evfit/pages/alunos/index.php');
        exit;
    }

    $erros = $resultado['erros'];
}

iniciarLayout('Novo aluno', $usuarioLogado, 'alunos');
?>
    <a href="/evfit/pages/alunos/index.php" class="link-voltar"><?= icone('arrow-left') ?> Voltar</a>
    <h2>Novo aluno</h2>

    <?php if (!empty($erros)): ?>
        <div class="alerta alerta-erro">
            <ul>
                <?php foreach ($erros as $erro): ?>
                    <li><?= htmlspecialchars($erro, ENT_QUOTES, 'UTF-8') ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form method="POST" action="/evfit/pages/alunos/novo.php" class="form-cadastro largo form-grid" novalidate>
        <?= campoCsrf() ?>
        <div class="campo-grid campo-largo">
            <label for="nome_completo">Nome completo *</label>
            <input type="text" id="nome_completo" name="nome_completo" required
                   value="<?= htmlspecialchars($valores['nome_completo'], ENT_QUOTES, 'UTF-8') ?>">
        </div>

        <div class="campo-grid">
            <label for="cpf">CPF *</label>
            <input type="text" id="cpf" name="cpf" required maxlength="14" placeholder="000.000.000-00"
                   value="<?= htmlspecialchars($valores['cpf'], ENT_QUOTES, 'UTF-8') ?>">
        </div>

        <div class="campo-grid">
            <label for="data_nascimento">Data de nascimento</label>
            <input type="date" id="data_nascimento" name="data_nascimento"
                   value="<?= htmlspecialchars($valores['data_nascimento'], ENT_QUOTES, 'UTF-8') ?>">
        </div>

        <div class="campo-grid">
            <label for="telefone">Telefone</label>
            <input type="text" id="telefone" name="telefone" placeholder="(00) 00000-0000"
                   value="<?= htmlspecialchars($valores['telefone'], ENT_QUOTES, 'UTF-8') ?>">
        </div>

        <div class="campo-grid">
            <label for="email">E-mail</label>
            <input type="email" id="email" name="email"
                   value="<?= htmlspecialchars($valores['email'], ENT_QUOTES, 'UTF-8') ?>">
        </div>

        <div class="campo-grid campo-largo">
            <label for="endereco">Endereço</label>
            <input type="text" id="endereco" name="endereco"
                   value="<?= htmlspecialchars($valores['endereco'], ENT_QUOTES, 'UTF-8') ?>">
        </div>

        <div class="campo-grid">
            <label for="contato_emergencia_nome">Contato de emergência - nome</label>
            <input type="text" id="contato_emergencia_nome" name="contato_emergencia_nome"
                   value="<?= htmlspecialchars($valores['contato_emergencia_nome'], ENT_QUOTES, 'UTF-8') ?>">
        </div>

        <div class="campo-grid">
            <label for="contato_emergencia_telefone">Contato de emergência - telefone</label>
            <input type="text" id="contato_emergencia_telefone" name="contato_emergencia_telefone" placeholder="(00) 00000-0000"
                   value="<?= htmlspecialchars($valores['contato_emergencia_telefone'], ENT_QUOTES, 'UTF-8') ?>">
        </div>

        <div class="campo-grid campo-largo">
            <label for="observacoes">Observações</label>
            <textarea id="observacoes" name="observacoes" rows="3"><?= htmlspecialchars($valores['observacoes'], ENT_QUOTES, 'UTF-8') ?></textarea>
        </div>

        <div class="campo-grid campo-largo acoes-form">
            <button type="submit" class="btn-primario">Cadastrar</button>
        </div>
    </form>
<?php finalizarLayout(); ?>
