<?php

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/academias.php';

// Pagina publica: cadastro de uma nova academia junto com o seu primeiro
// administrador. Apos o cadastro, o administrador ja entra logado.
// Protegida por CSRF e pelo limite de tentativas (includes/limite_tentativas.php):
// falhas por e-mail e por IP e um teto de academias criadas por IP por hora.

iniciarSessao();

if (estaLogado()) {
    header('Location: /evfit/pages/home.php');
    exit;
}

$camposAcademia = ['nome', 'cnpj', 'email', 'telefone', 'endereco'];
$camposAdmin = ['nome', 'email'];

$academia = array_fill_keys($camposAcademia, '');
$admin = array_fill_keys($camposAdmin, '');
$erros = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validarCsrf();

    foreach ($camposAcademia as $campo) {
        $academia[$campo] = (string) ($_POST['academia_' . $campo] ?? '');
    }
    foreach ($camposAdmin as $campo) {
        $admin[$campo] = (string) ($_POST['admin_' . $campo] ?? '');
    }

    $dadosAdmin = $admin + [
        'senha' => (string) ($_POST['admin_senha'] ?? ''),
        'confirmar_senha' => (string) ($_POST['admin_confirmar_senha'] ?? ''),
    ];

    $ip = ipCliente();

    try {
        if (tentativasBloqueadas('cadastro', $admin['email'], $ip)) {
            $resultado = ['sucesso' => false, 'erros' => [MENSAGEM_MUITAS_TENTATIVAS], 'bloqueado' => true];
        } else {
            $resultado = criarAcademiaComAdministrador($academia, $dadosAdmin);
        }
    } catch (Throwable $e) {
        error_log('Erro ao cadastrar academia: ' . $e->getMessage());
        $resultado = ['sucesso' => false, 'erros' => ['Não foi possível concluir o cadastro. Tente novamente mais tarde.']];
    }

    // Tentativas recusadas pelo proprio bloqueio nao sao registradas.
    if (empty($resultado['bloqueado'])) {
        try {
            registrarTentativa('cadastro', $admin['email'], $ip, $resultado['sucesso']);
        } catch (Throwable $e) {
            error_log('Erro ao registrar tentativa de cadastro: ' . $e->getMessage());
        }
    }

    if ($resultado['sucesso']) {
        iniciarSessaoUsuario($resultado['usuario']);
        $_SESSION['flash_sucesso'] = 'Academia cadastrada com sucesso. Bem-vindo ao EvoFit!';
        header('Location: /evfit/pages/home.php');
        exit;
    }

    $erros = $resultado['erros'];
}

function valorCampo(string $valor): string
{
    return htmlspecialchars($valor, ENT_QUOTES, 'UTF-8');
}

$versaoCss = @filemtime(__DIR__ . '/../css/auth.css') ?: time();
$versaoInteracoes = @filemtime(__DIR__ . '/../js/interacoes.js') ?: time();
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>EvoFit - Cadastrar academia</title>
    <link rel="stylesheet" href="/evfit/css/auth.css?v=<?= $versaoCss ?>">
</head>
<body>
    <div class="auth-pagina">
        <div class="auth-ilustracao">
            <h1 class="logo">Evo<span>Fit</span></h1>
            <div class="auth-ilustracao-texto">
                <h2>Comece a gerir sua academia hoje</h2>
                <p>Cadastre sua academia e o primeiro administrador. Depois, você mesmo convida recepcionistas e instrutores.</p>
            </div>
            <p class="auth-ilustracao-rodape">EvoFit &middot; Sistema de Gestão para Academias</p>
        </div>
        <div class="auth-container">
            <div class="auth-box auth-box-largo">
                <h1 class="logo">Evo<span>Fit</span></h1>
                <p class="subtitulo">Cadastrar minha academia</p>

                <?php if (!empty($erros)): ?>
                    <div class="alerta alerta-erro">
                        <ul>
                            <?php foreach ($erros as $erro): ?>
                                <li><?= htmlspecialchars($erro, ENT_QUOTES, 'UTF-8') ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <form method="POST" action="/evfit/pages/cadastro.php" novalidate>
                    <?= campoCsrf() ?>
                    <h2 class="auth-secao">Dados da academia</h2>
                    <div class="auth-grade">
                        <div class="auth-campo-largo">
                            <label for="academia_nome">Nome da academia *</label>
                            <input type="text" id="academia_nome" name="academia_nome" required maxlength="150" autofocus
                                   value="<?= valorCampo($academia['nome']) ?>">
                        </div>
                        <div>
                            <label for="academia_cnpj">CNPJ</label>
                            <input type="text" id="academia_cnpj" name="academia_cnpj" maxlength="18" placeholder="00.000.000/0000-00"
                                   value="<?= valorCampo($academia['cnpj']) ?>">
                        </div>
                        <div>
                            <label for="academia_telefone">Telefone</label>
                            <input type="tel" id="academia_telefone" name="academia_telefone" maxlength="20"
                                   value="<?= valorCampo($academia['telefone']) ?>">
                        </div>
                        <div class="auth-campo-largo">
                            <label for="academia_email">E-mail da academia</label>
                            <input type="email" id="academia_email" name="academia_email" maxlength="150"
                                   value="<?= valorCampo($academia['email']) ?>">
                        </div>
                        <div class="auth-campo-largo">
                            <label for="academia_endereco">Endereço</label>
                            <input type="text" id="academia_endereco" name="academia_endereco" maxlength="255"
                                   value="<?= valorCampo($academia['endereco']) ?>">
                        </div>
                    </div>

                    <h2 class="auth-secao">Administrador</h2>
                    <div class="auth-grade">
                        <div class="auth-campo-largo">
                            <label for="admin_nome">Nome completo *</label>
                            <input type="text" id="admin_nome" name="admin_nome" required maxlength="150"
                                   value="<?= valorCampo($admin['nome']) ?>">
                        </div>
                        <div class="auth-campo-largo">
                            <label for="admin_email">E-mail de acesso *</label>
                            <input type="email" id="admin_email" name="admin_email" required maxlength="150"
                                   value="<?= valorCampo($admin['email']) ?>">
                        </div>
                        <div>
                            <label for="admin_senha">Senha * (mín. <?= SENHA_TAMANHO_MINIMO ?> caracteres)</label>
                            <input type="password" id="admin_senha" name="admin_senha" required minlength="<?= SENHA_TAMANHO_MINIMO ?>">
                        </div>
                        <div>
                            <label for="admin_confirmar_senha">Confirmar senha *</label>
                            <input type="password" id="admin_confirmar_senha" name="admin_confirmar_senha" required minlength="<?= SENHA_TAMANHO_MINIMO ?>">
                        </div>
                    </div>

                    <button type="submit">Cadastrar academia</button>
                </form>

                <p class="auth-rodape">
                    Já tem uma conta?
                    <a href="/evfit/pages/login.php">Entrar</a>
                </p>
            </div>
        </div>
    </div>
    <script src="/evfit/js/interacoes.js?v=<?= $versaoInteracoes ?>"></script>
</body>
</html>
