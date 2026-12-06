<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/csrf.php';
require_once __DIR__ . '/limite_tentativas.php';

// Modulo de autenticacao: sessao, login, logout e controle de acesso.
// Regras: senha nunca em texto puro,
// area interna inacessivel sem sessao valida, permissao verificada no
// backend (nao apenas escondendo elementos na interface).

const CAMINHO_LOGIN = '/evfit/pages/login.php';

function iniciarSessao(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/evfit/',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }
}

function estaLogado(): bool
{
    iniciarSessao();
    return isset($_SESSION['usuario_id']);
}

function usuarioAtual(): ?array
{
    if (!estaLogado()) {
        return null;
    }

    return [
        'id' => $_SESSION['usuario_id'],
        'nome' => $_SESSION['usuario_nome'],
        'email' => $_SESSION['usuario_email'],
        'perfil' => $_SESSION['usuario_perfil'],
        'academia_id' => $_SESSION['academia_id'] ?? null,
        'academia_nome' => $_SESSION['academia_nome'] ?? '',
    ];
}

// Confere no banco, uma vez por requisicao, se o usuario e a academia
// da sessao continuam ativos. Tambem atualiza nome/perfil/academia na
// sessao: se o administrador alterar o perfil de alguem, a mudanca vale
// na proxima pagina aberta, sem depender de novo login.
function sessaoContinuaValida(): bool
{
    static $resultado = null;

    if ($resultado !== null) {
        return $resultado;
    }

    if (empty($_SESSION['usuario_id']) || empty($_SESSION['academia_id'])) {
        return $resultado = false;
    }

    try {
        $stmt = getConexao()->prepare(
            'SELECT u.nome, u.email, u.perfil, u.status, u.academia_id,
                    a.nome AS academia_nome, a.status AS academia_status
             FROM usuarios u
             JOIN academias a ON a.id = u.academia_id
             WHERE u.id = ?
             LIMIT 1'
        );
        $stmt->execute([(int) $_SESSION['usuario_id']]);
        $dados = $stmt->fetch();
    } catch (PDOException $e) {
        error_log('Erro ao validar sessao: ' . $e->getMessage());
        http_response_code(500);
        die('Erro ao acessar o sistema. Tente novamente mais tarde.');
    }

    if (!$dados
        || $dados['status'] !== 'ativo'
        || $dados['academia_status'] !== 'ativa'
        || (int) $dados['academia_id'] !== (int) $_SESSION['academia_id']) {
        return $resultado = false;
    }

    $_SESSION['usuario_nome'] = $dados['nome'];
    $_SESSION['usuario_email'] = $dados['email'];
    $_SESSION['usuario_perfil'] = $dados['perfil'];
    $_SESSION['academia_nome'] = $dados['academia_nome'];

    return $resultado = true;
}

// Bloqueia acesso a paginas internas sem sessao valida.
// Deve ser chamada no topo de toda pagina protegida.
function exigirLogin(): void
{
    if (!estaLogado()) {
        header('Location: ' . CAMINHO_LOGIN);
        exit;
    }

    if (!sessaoContinuaValida()) {
        encerrarSessao();
        header('Location: ' . CAMINHO_LOGIN . '?sessao=encerrada');
        exit;
    }

    // Toda pagina interna chama exigirLogin()/exigirPerfil() antes de
    // processar dados: um POST sem token CSRF valido para aqui (HTTP 403).
    validarCsrf();
}

// Academia do usuario logado. Todo filtro por academia usa este valor,
// que vem sempre da sessao - nunca de formulario ou URL.
function academiaAtualId(): int
{
    exigirLogin();

    return (int) $_SESSION['academia_id'];
}

// Restringe acesso por perfil. Uso: exigirPerfil(['admin']).
// Reforca no backend que um usuario sem permissao nao acesse a
// funcionalidade mesmo sabendo a URL exata.
function exigirPerfil(array $perfisPermitidos): void
{
    exigirLogin();

    if (!in_array($_SESSION['usuario_perfil'], $perfisPermitidos, true)) {
        http_response_code(403);
        die('Acesso negado: seu perfil nao tem permissao para acessar esta funcionalidade.');
    }
}

// Retorna ['sucesso' => bool, 'mensagem' => string] sem nunca revelar
// se o erro foi o e-mail ou a senha (evita enumeracao de contas).
// Aplica o limite de tentativas (includes/limite_tentativas.php): durante
// o bloqueio a senha nem e verificada, e a mensagem e sempre a mesma.
function autenticar(string $email, string $senha): array
{
    $email = trim($email);

    if ($email === '' || $senha === '') {
        return ['sucesso' => false, 'mensagem' => 'Informe e-mail e senha.'];
    }

    $ip = ipCliente();

    try {
        if (tentativasBloqueadas('login', $email, $ip)) {
            return ['sucesso' => false, 'mensagem' => MENSAGEM_MUITAS_TENTATIVAS];
        }
    } catch (PDOException $e) {
        error_log('Erro ao verificar tentativas de login: ' . $e->getMessage());
        return ['sucesso' => false, 'mensagem' => 'Erro ao acessar o sistema. Tente novamente mais tarde.'];
    }

    try {
        $pdo = getConexao();
        $stmt = $pdo->prepare(
            'SELECT u.id, u.nome, u.email, u.senha_hash, u.perfil, u.status, u.academia_id,
                    a.nome AS academia_nome, a.status AS academia_status
             FROM usuarios u
             JOIN academias a ON a.id = u.academia_id
             WHERE u.email = ?
             LIMIT 1'
        );
        $stmt->execute([$email]);
        $usuario = $stmt->fetch();
    } catch (PDOException $e) {
        error_log('Erro ao autenticar usuario: ' . $e->getMessage());
        return ['sucesso' => false, 'mensagem' => 'Erro ao acessar o sistema. Tente novamente mais tarde.'];
    }

    $falha = null;
    if (!$usuario || !password_verify($senha, $usuario['senha_hash'])) {
        $falha = 'E-mail ou senha inválidos.';
    } elseif ($usuario['status'] !== 'ativo') {
        $falha = 'Usuário inativo. Contate o administrador.';
    } elseif ($usuario['academia_status'] !== 'ativa') {
        $falha = 'O acesso desta academia está suspenso. Contate o responsável pela academia.';
    }

    try {
        registrarTentativa('login', $email, $ip, $falha === null);
        if ($falha === null) {
            limparFalhasDoEmail('login', $email);
        }
    } catch (PDOException $e) {
        // Falha ao registrar a tentativa nao muda o resultado do login.
        error_log('Erro ao registrar tentativa de login: ' . $e->getMessage());
    }

    if ($falha !== null) {
        return ['sucesso' => false, 'mensagem' => $falha];
    }

    iniciarSessaoUsuario($usuario);

    try {
        $update = $pdo->prepare('UPDATE usuarios SET ultimo_login = NOW() WHERE id = ?');
        $update->execute([$usuario['id']]);
    } catch (PDOException $e) {
        // Falha ao registrar ultimo_login nao deve impedir o login.
        error_log('Erro ao atualizar ultimo_login: ' . $e->getMessage());
    }

    return ['sucesso' => true];
}

// Grava na sessao os dados do usuario autenticado. Usada pelo login e
// pelo cadastro de academia (que ja entra logado). $usuario precisa das
// chaves id, nome, email, perfil, academia_id e academia_nome.
function iniciarSessaoUsuario(array $usuario): void
{
    iniciarSessao();
    session_regenerate_id(true);

    $_SESSION['usuario_id'] = (int) $usuario['id'];
    $_SESSION['usuario_nome'] = $usuario['nome'];
    $_SESSION['usuario_email'] = $usuario['email'];
    $_SESSION['usuario_perfil'] = $usuario['perfil'];
    $_SESSION['academia_id'] = (int) $usuario['academia_id'];
    $_SESSION['academia_nome'] = $usuario['academia_nome'];

    regenerarTokenCsrf();
}

function encerrarSessao(): void
{
    iniciarSessao();

    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }

    session_destroy();
}
