<?php

require_once __DIR__ . '/../../includes/layout.php';
require_once __DIR__ . '/../../includes/academias.php';

// "Minha academia": consulta e edicao dos dados da propria academia.
// Apenas o administrador. A academia vem sempre da sessao - a pagina nao
// recebe nenhum id pela URL ou pelo formulario.
exigirPerfil(['admin']);

$usuarioLogado = usuarioAtual();
$academiaId = academiaAtualId();

try {
    $academia = buscarAcademiaPorId($academiaId);
} catch (Throwable $e) {
    error_log('Erro ao buscar academia: ' . $e->getMessage());
    http_response_code(500);
    die('Erro ao carregar os dados da academia. Tente novamente mais tarde.');
}

if (!$academia) {
    http_response_code(404);
    die('Academia não encontrada.');
}

$erros = [];
$valores = [
    'nome' => $academia['nome'],
    'cnpj' => $academia['cnpj'] ?? '',
    'email' => $academia['email'] ?? '',
    'telefone' => $academia['telefone'] ?? '',
    'endereco' => $academia['endereco'] ?? '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($valores as $campo => $_) {
        $valores[$campo] = (string) ($_POST[$campo] ?? '');
    }

    try {
        $resultado = atualizarAcademia($academiaId, $valores);
    } catch (Throwable $e) {
        error_log('Erro ao atualizar academia: ' . $e->getMessage());
        $resultado = ['sucesso' => false, 'erros' => ['Erro ao salvar os dados da academia. Tente novamente mais tarde.']];
    }

    if ($resultado['sucesso']) {
        $_SESSION['flash_sucesso'] = $resultado['mensagem'];
        header('Location: /evfit/pages/academia/index.php');
        exit;
    }

    $erros = $resultado['erros'];
}

$mensagemSucesso = $_SESSION['flash_sucesso'] ?? null;
unset($_SESSION['flash_sucesso']);

iniciarLayout('Minha academia', $usuarioLogado, 'academia');
?>
    <h2>Minha academia</h2>

    <?php if ($mensagemSucesso): ?>
        <div class="alerta alerta-sucesso"><?= htmlspecialchars($mensagemSucesso, ENT_QUOTES, 'UTF-8') ?></div>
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

    <div class="detalhes-card" style="margin-bottom:16px;">
        <div class="detalhes-grid">
            <div>
                <div class="campo-label">Situação</div>
                <div class="campo-valor">
                    <span class="badge <?= $academia['status'] === 'ativa' ? 'badge-ativo' : 'badge-inativo' ?>">
                        <?= $academia['status'] === 'ativa' ? 'Ativa' : 'Inativa' ?>
                    </span>
                </div>
            </div>
            <div>
                <div class="campo-label">Cliente desde</div>
                <div class="campo-valor"><?= htmlspecialchars(formatarData($academia['data_cadastro']), ENT_QUOTES, 'UTF-8') ?></div>
            </div>
        </div>
    </div>

    <form method="POST" action="/evfit/pages/academia/index.php" class="form-cadastro largo form-grid" novalidate>
        <?= campoCsrf() ?>
        <div class="campo-grid campo-largo">
            <label for="nome">Nome da academia *</label>
            <input type="text" id="nome" name="nome" required maxlength="150"
                   value="<?= htmlspecialchars($valores['nome'], ENT_QUOTES, 'UTF-8') ?>">
        </div>

        <div class="campo-grid">
            <label for="cnpj">CNPJ</label>
            <input type="text" id="cnpj" name="cnpj" maxlength="18" placeholder="00.000.000/0000-00"
                   value="<?= htmlspecialchars($valores['cnpj'], ENT_QUOTES, 'UTF-8') ?>">
        </div>

        <div class="campo-grid">
            <label for="telefone">Telefone</label>
            <input type="tel" id="telefone" name="telefone" maxlength="20"
                   value="<?= htmlspecialchars($valores['telefone'], ENT_QUOTES, 'UTF-8') ?>">
        </div>

        <div class="campo-grid campo-largo">
            <label for="email">E-mail</label>
            <input type="email" id="email" name="email" maxlength="150"
                   value="<?= htmlspecialchars($valores['email'], ENT_QUOTES, 'UTF-8') ?>">
        </div>

        <div class="campo-grid campo-largo">
            <label for="endereco">Endereço</label>
            <input type="text" id="endereco" name="endereco" maxlength="255"
                   value="<?= htmlspecialchars($valores['endereco'], ENT_QUOTES, 'UTF-8') ?>">
        </div>

        <div class="campo-grid campo-largo acoes-form">
            <button type="submit" class="btn-primario">Salvar alterações</button>
        </div>
    </form>
<?php finalizarLayout(); ?>
