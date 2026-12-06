<?php

require_once __DIR__ . '/../config/database.php';

// Regras de negocio do modulo de usuarios.
// Apenas administradores gerenciam usuarios - o controle de acesso e
// feito nas paginas via exigirPerfil(['admin']) (includes/auth.php).
// Exclusao nao e permitida: usuarios sao ativados/inativados.
//
// Multi-academia: toda funcao recebe a academia do usuario logado
// (academiaAtualId()) e so enxerga/altera usuarios dessa academia. O
// e-mail, porem, e unico no sistema todo, pois o login e feito so com
// e-mail e senha.

const PERFIS_VALIDOS = ['admin', 'recepcionista', 'instrutor'];

// Tamanho minimo de senha, aplicado a toda senha nova ou alterada
// (usuarios e cadastro de academia). Senhas ja gravadas nao sao afetadas.
const SENHA_TAMANHO_MINIMO = 8;

function listarUsuarios(int $academiaId): array
{
    $pdo = getConexao();
    $stmt = $pdo->prepare(
        'SELECT id, nome, email, perfil, status, data_cadastro, ultimo_login
         FROM usuarios
         WHERE academia_id = ?
         ORDER BY nome'
    );
    $stmt->execute([$academiaId]);

    return $stmt->fetchAll();
}

// Usuarios da academia com um dos perfis informados (ativos e inativos -
// um instrutor inativado continua aparecendo nos treinos que criou).
// Usado no filtro "Instrutor" da pagina geral de treinos.
function listarUsuariosPorPerfil(int $academiaId, array $perfis): array
{
    $perfis = array_values(array_intersect($perfis, PERFIS_VALIDOS));
    if (empty($perfis)) {
        return [];
    }

    $marcadores = implode(', ', array_fill(0, count($perfis), '?'));
    $pdo = getConexao();
    $stmt = $pdo->prepare(
        "SELECT id, nome, perfil, status FROM usuarios
         WHERE academia_id = ? AND perfil IN ($marcadores)
         ORDER BY nome"
    );
    $stmt->execute(array_merge([$academiaId], $perfis));

    return $stmt->fetchAll();
}

// Retorna null tambem quando o usuario existe, mas pertence a outra
// academia - para a pagina, os dois casos sao "nao encontrado".
function buscarUsuarioPorId(int $id, int $academiaId): ?array
{
    $pdo = getConexao();
    $stmt = $pdo->prepare(
        'SELECT id, nome, email, perfil, status, data_cadastro, ultimo_login
         FROM usuarios
         WHERE id = ? AND academia_id = ?
         LIMIT 1'
    );
    $stmt->execute([$id, $academiaId]);
    $usuario = $stmt->fetch();

    return $usuario ?: null;
}

// Verificacao global (todas as academias), pois o e-mail identifica o
// usuario no login.
function emailEmUso(string $email, ?int $ignorarId = null): bool
{
    $pdo = getConexao();

    if ($ignorarId !== null) {
        $stmt = $pdo->prepare('SELECT id FROM usuarios WHERE email = ? AND id <> ? LIMIT 1');
        $stmt->execute([$email, $ignorarId]);
    } else {
        $stmt = $pdo->prepare('SELECT id FROM usuarios WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
    }

    return (bool) $stmt->fetch();
}

// Valida campos comuns a criacao e edicao. Retorna lista de erros (vazia = ok).
function validarDadosUsuario(string $nome, string $email, string $perfil): array
{
    $erros = [];

    if (mb_strlen(trim($nome)) < 3) {
        $erros[] = 'Informe o nome completo (mínimo 3 caracteres).';
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $erros[] = 'Informe um e-mail válido.';
    }

    if (!in_array($perfil, PERFIS_VALIDOS, true)) {
        $erros[] = 'Perfil inválido.';
    }

    return $erros;
}

function senhaAtendeTamanhoMinimo(string $senha): bool
{
    return mb_strlen($senha) >= SENHA_TAMANHO_MINIMO;
}

function criarUsuario(int $academiaId, string $nome, string $email, string $senha, string $perfil): array
{
    $nome = trim($nome);
    $email = trim($email);

    $erros = validarDadosUsuario($nome, $email, $perfil);

    if (!senhaAtendeTamanhoMinimo($senha)) {
        $erros[] = 'A senha deve ter no mínimo ' . SENHA_TAMANHO_MINIMO . ' caracteres.';
    }

    if (!empty($erros)) {
        return ['sucesso' => false, 'erros' => $erros];
    }

    if (emailEmUso($email)) {
        return ['sucesso' => false, 'erros' => ['Já existe um usuário cadastrado com este e-mail.']];
    }

    $pdo = getConexao();
    $stmt = $pdo->prepare('INSERT INTO usuarios (academia_id, nome, email, senha_hash, perfil, status) VALUES (?, ?, ?, ?, ?, ?)');
    $stmt->execute([$academiaId, $nome, $email, password_hash($senha, PASSWORD_DEFAULT), $perfil, 'ativo']);

    return ['sucesso' => true, 'mensagem' => 'Usuário cadastrado com sucesso.'];
}

// Conta os administradores ativos da academia, desconsiderando $ignorarId.
// Usa FOR UPDATE: deve ser chamada dentro de uma transacao, para que duas
// alteracoes simultaneas nao deixem a academia sem nenhum administrador.
function contarOutrosAdminsAtivos(PDO $pdo, int $academiaId, int $ignorarId): int
{
    $stmt = $pdo->prepare(
        "SELECT id FROM usuarios
         WHERE academia_id = ? AND perfil = 'admin' AND status = 'ativo' AND id <> ?
         FOR UPDATE"
    );
    $stmt->execute([$academiaId, $ignorarId]);

    return count($stmt->fetchAll());
}

// Verdadeiro quando a alteracao tira um administrador ativo dessa condicao
// (rebaixa o perfil ou inativa).
function alteracaoRemoveAdminAtivo(array $usuarioExistente, string $novoPerfil, string $novoStatus): bool
{
    $eraAdminAtivo = $usuarioExistente['perfil'] === 'admin' && $usuarioExistente['status'] === 'ativo';

    return $eraAdminAtivo && ($novoPerfil !== 'admin' || $novoStatus !== 'ativo');
}

const MENSAGEM_ULTIMO_ADMIN = 'A academia precisa manter pelo menos um administrador ativo.';

// $novaSenha vazio mantem a senha atual.
function atualizarUsuario(int $id, int $academiaId, string $nome, string $email, string $perfil, string $status, string $novaSenha, int $usuarioLogadoId): array
{
    $nome = trim($nome);
    $email = trim($email);

    $usuarioExistente = buscarUsuarioPorId($id, $academiaId);
    if (!$usuarioExistente) {
        return ['sucesso' => false, 'erros' => ['Usuário não encontrado.']];
    }

    $erros = validarDadosUsuario($nome, $email, $perfil);

    if (!in_array($status, ['ativo', 'inativo'], true)) {
        $erros[] = 'Status inválido.';
    }

    // Protecao contra auto-bloqueio: mesmo que o formulario seja adulterado,
    // ninguem altera o proprio perfil/status por este modulo.
    if ($id === $usuarioLogadoId && ($perfil !== $usuarioExistente['perfil'] || $status !== $usuarioExistente['status'])) {
        $erros[] = 'Você não pode alterar seu próprio perfil ou status.';
    }

    if ($novaSenha !== '' && !senhaAtendeTamanhoMinimo($novaSenha)) {
        $erros[] = 'A nova senha deve ter no mínimo ' . SENHA_TAMANHO_MINIMO . ' caracteres.';
    }

    if (!empty($erros)) {
        return ['sucesso' => false, 'erros' => $erros];
    }

    if (emailEmUso($email, $id)) {
        return ['sucesso' => false, 'erros' => ['Já existe um usuário cadastrado com este e-mail.']];
    }

    $pdo = getConexao();
    $pdo->beginTransaction();
    try {
        if (alteracaoRemoveAdminAtivo($usuarioExistente, $perfil, $status)
            && contarOutrosAdminsAtivos($pdo, $academiaId, $id) === 0) {
            $pdo->rollBack();
            return ['sucesso' => false, 'erros' => [MENSAGEM_ULTIMO_ADMIN]];
        }

        if ($novaSenha !== '') {
            $stmt = $pdo->prepare('UPDATE usuarios SET nome = ?, email = ?, perfil = ?, status = ?, senha_hash = ? WHERE id = ? AND academia_id = ?');
            $stmt->execute([$nome, $email, $perfil, $status, password_hash($novaSenha, PASSWORD_DEFAULT), $id, $academiaId]);
        } else {
            $stmt = $pdo->prepare('UPDATE usuarios SET nome = ?, email = ?, perfil = ?, status = ? WHERE id = ? AND academia_id = ?');
            $stmt->execute([$nome, $email, $perfil, $status, $id, $academiaId]);
        }

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    return ['sucesso' => true, 'mensagem' => 'Usuário atualizado com sucesso.'];
}

// Nao permite que o proprio usuario logado altere seu status (evita auto-bloqueio).
function alternarStatusUsuario(int $id, int $academiaId, int $usuarioLogadoId): array
{
    if ($id === $usuarioLogadoId) {
        return ['sucesso' => false, 'mensagem' => 'Você não pode ativar/inativar seu próprio usuário.'];
    }

    $usuario = buscarUsuarioPorId($id, $academiaId);
    if (!$usuario) {
        return ['sucesso' => false, 'mensagem' => 'Usuário não encontrado.'];
    }

    $novoStatus = $usuario['status'] === 'ativo' ? 'inativo' : 'ativo';

    $pdo = getConexao();
    $pdo->beginTransaction();
    try {
        if (alteracaoRemoveAdminAtivo($usuario, $usuario['perfil'], $novoStatus)
            && contarOutrosAdminsAtivos($pdo, $academiaId, $id) === 0) {
            $pdo->rollBack();
            return ['sucesso' => false, 'mensagem' => MENSAGEM_ULTIMO_ADMIN];
        }

        $stmt = $pdo->prepare('UPDATE usuarios SET status = ? WHERE id = ? AND academia_id = ?');
        $stmt->execute([$novoStatus, $id, $academiaId]);

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    return ['sucesso' => true, 'mensagem' => "Usuário {$usuario['nome']} agora está {$novoStatus}."];
}
