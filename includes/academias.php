<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/usuarios.php'; // emailEmUso(), validarDadosUsuario(), senhaAtendeTamanhoMinimo()

// Cadastro e manutencao das academias (contas do sistema).
// Uma academia e criada pela pagina publica de cadastro, sempre junto com
// o seu primeiro administrador. Depois disso, so o administrador da propria
// academia consulta e edita os dados dela ("Minha academia").
//
// O status (ativa/inativa) nao e editavel pela interface: sem um
// administrador da plataforma, inativar a academia trancaria o proprio
// administrador para fora do sistema. Alteracao de status e feita
// diretamente no banco.

// Remove pontuacao e espacos. Mantem letras (em maiusculas) porque o CNPJ
// passou a aceitar caracteres alfanumericos nas 12 primeiras posicoes.
function normalizarCnpj(string $cnpj): string
{
    return preg_replace('/[^0-9A-Z]/', '', strtoupper($cnpj)) ?? '';
}

function formatarCnpj(string $cnpjNormalizado): string
{
    return substr($cnpjNormalizado, 0, 2) . '.' . substr($cnpjNormalizado, 2, 3) . '.'
        . substr($cnpjNormalizado, 5, 3) . '/' . substr($cnpjNormalizado, 8, 4) . '-'
        . substr($cnpjNormalizado, 12, 2);
}

// Valida pelos digitos verificadores (modulo 11). Aceita o formato
// numerico tradicional e o alfanumerico da Receita Federal: as 12
// primeiras posicoes podem ter letras e numeros, os 2 digitos
// verificadores sao sempre numericos. Cada caractere vale o seu codigo
// ASCII menos 48 (para digitos, o proprio numero).
function cnpjValido(string $cnpjNormalizado): bool
{
    if (preg_match('/^[0-9A-Z]{12}[0-9]{2}$/', $cnpjNormalizado) !== 1) {
        return false;
    }

    if (preg_match('/^(.)\1{13}$/', $cnpjNormalizado) === 1) {
        return false;
    }

    $pesos = [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];

    foreach ([12, 13] as $tamanho) {
        $pesosUsados = array_slice($pesos, 13 - $tamanho);
        $soma = 0;
        for ($i = 0; $i < $tamanho; $i++) {
            $soma += (ord($cnpjNormalizado[$i]) - 48) * $pesosUsados[$i];
        }
        $resto = $soma % 11;
        $digito = $resto < 2 ? 0 : 11 - $resto;

        if ((int) $cnpjNormalizado[$tamanho] !== $digito) {
            return false;
        }
    }

    return true;
}

function telefoneValido(string $telefone): bool
{
    $digitos = preg_replace('/\D/', '', $telefone) ?? '';

    return strlen($digitos) >= 10 && strlen($digitos) <= 11;
}

function buscarAcademiaPorId(int $id): ?array
{
    $pdo = getConexao();
    $stmt = $pdo->prepare(
        'SELECT id, nome, cnpj, email, telefone, endereco, status, data_cadastro FROM academias WHERE id = ? LIMIT 1'
    );
    $stmt->execute([$id]);
    $academia = $stmt->fetch();

    return $academia ?: null;
}

function cnpjEmUso(string $cnpjFormatado, ?int $ignorarId = null): bool
{
    $pdo = getConexao();

    if ($ignorarId !== null) {
        $stmt = $pdo->prepare('SELECT id FROM academias WHERE cnpj = ? AND id <> ? LIMIT 1');
        $stmt->execute([$cnpjFormatado, $ignorarId]);
    } else {
        $stmt = $pdo->prepare('SELECT id FROM academias WHERE cnpj = ? LIMIT 1');
        $stmt->execute([$cnpjFormatado]);
    }

    return (bool) $stmt->fetch();
}

// Valida e normaliza os dados da academia. Retorna
// ['erros' => [...], 'dados' => [nome, cnpj (formatado ou null), email,
// telefone, endereco]] - campos opcionais vazios viram null.
function prepararDadosAcademia(array $dados, ?int $ignorarId = null): array
{
    $nome = trim($dados['nome'] ?? '');
    $cnpjInformado = trim($dados['cnpj'] ?? '');
    $email = trim($dados['email'] ?? '');
    $telefone = trim($dados['telefone'] ?? '');
    $endereco = trim($dados['endereco'] ?? '');

    $erros = [];
    $cnpjFormatado = null;

    if (mb_strlen($nome) < 3 || mb_strlen($nome) > 150) {
        $erros[] = 'Informe o nome da academia (entre 3 e 150 caracteres).';
    }

    if ($cnpjInformado !== '') {
        $cnpjNormalizado = normalizarCnpj($cnpjInformado);
        if (!cnpjValido($cnpjNormalizado)) {
            $erros[] = 'CNPJ inválido.';
        } else {
            $cnpjFormatado = formatarCnpj($cnpjNormalizado);
            if (cnpjEmUso($cnpjFormatado, $ignorarId)) {
                $erros[] = 'Já existe uma academia cadastrada com este CNPJ.';
            }
        }
    }

    if ($email !== '' && (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150)) {
        $erros[] = 'Informe um e-mail válido para a academia.';
    }

    if ($telefone !== '' && !telefoneValido($telefone)) {
        $erros[] = 'Telefone da academia inválido.';
    }

    if (mb_strlen($endereco) > 255) {
        $erros[] = 'O endereço deve ter no máximo 255 caracteres.';
    }

    return [
        'erros' => $erros,
        'dados' => [
            'nome' => $nome,
            'cnpj' => $cnpjFormatado,
            'email' => $email !== '' ? $email : null,
            'telefone' => $telefone !== '' ? $telefone : null,
            'endereco' => $endereco !== '' ? $endereco : null,
        ],
    ];
}

// Cria a academia e o seu primeiro administrador em uma unica transacao:
// se qualquer parte falhar, nada e gravado. Em caso de sucesso devolve os
// dados do administrador no formato esperado por iniciarSessaoUsuario().
function criarAcademiaComAdministrador(array $dadosAcademia, array $dadosAdmin): array
{
    $academia = prepararDadosAcademia($dadosAcademia);
    $erros = $academia['erros'];

    $adminNome = trim($dadosAdmin['nome'] ?? '');
    $adminEmail = trim($dadosAdmin['email'] ?? '');
    $senha = $dadosAdmin['senha'] ?? '';
    $confirmarSenha = $dadosAdmin['confirmar_senha'] ?? '';

    $erros = array_merge($erros, validarDadosUsuario($adminNome, $adminEmail, 'admin'));

    if (!senhaAtendeTamanhoMinimo($senha)) {
        $erros[] = 'A senha deve ter no mínimo ' . SENHA_TAMANHO_MINIMO . ' caracteres.';
    } elseif ($senha !== $confirmarSenha) {
        $erros[] = 'A confirmação de senha não confere.';
    }

    if (empty($erros) && emailEmUso($adminEmail)) {
        $erros[] = 'Este e-mail já está cadastrado no sistema. Use outro e-mail para o administrador.';
    }

    if (!empty($erros)) {
        return ['sucesso' => false, 'erros' => $erros];
    }

    $d = $academia['dados'];
    $pdo = getConexao();
    $pdo->beginTransaction();
    try {
        $stmtAcademia = $pdo->prepare(
            "INSERT INTO academias (nome, cnpj, email, telefone, endereco, status) VALUES (?, ?, ?, ?, ?, 'ativa')"
        );
        $stmtAcademia->execute([$d['nome'], $d['cnpj'], $d['email'], $d['telefone'], $d['endereco']]);
        $academiaId = (int) $pdo->lastInsertId();

        $stmtAdmin = $pdo->prepare(
            "INSERT INTO usuarios (academia_id, nome, email, senha_hash, perfil, status) VALUES (?, ?, ?, ?, 'admin', 'ativo')"
        );
        $stmtAdmin->execute([$academiaId, $adminNome, $adminEmail, password_hash($senha, PASSWORD_DEFAULT)]);
        $usuarioId = (int) $pdo->lastInsertId();

        $pdo->commit();
    } catch (PDOException $e) {
        $pdo->rollBack();
        // 23000 = violacao de indice unico: outro cadastro usou o mesmo
        // e-mail ou CNPJ entre a validacao e a gravacao.
        if ($e->getCode() === '23000') {
            return ['sucesso' => false, 'erros' => ['E-mail ou CNPJ já cadastrado. Confira os dados e tente novamente.']];
        }
        throw $e;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    return [
        'sucesso' => true,
        'usuario' => [
            'id' => $usuarioId,
            'nome' => $adminNome,
            'email' => $adminEmail,
            'perfil' => 'admin',
            'academia_id' => $academiaId,
            'academia_nome' => $d['nome'],
        ],
    ];
}

// Atualiza os dados cadastrais da academia. Nunca altera o status.
function atualizarAcademia(int $academiaId, array $dados): array
{
    if (!buscarAcademiaPorId($academiaId)) {
        return ['sucesso' => false, 'erros' => ['Academia não encontrada.']];
    }

    $academia = prepararDadosAcademia($dados, $academiaId);
    if (!empty($academia['erros'])) {
        return ['sucesso' => false, 'erros' => $academia['erros']];
    }

    $d = $academia['dados'];
    $pdo = getConexao();
    try {
        $stmt = $pdo->prepare('UPDATE academias SET nome = ?, cnpj = ?, email = ?, telefone = ?, endereco = ? WHERE id = ?');
        $stmt->execute([$d['nome'], $d['cnpj'], $d['email'], $d['telefone'], $d['endereco'], $academiaId]);
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') {
            return ['sucesso' => false, 'erros' => ['Já existe uma academia cadastrada com este CNPJ.']];
        }
        throw $e;
    }

    return ['sucesso' => true, 'mensagem' => 'Dados da academia atualizados com sucesso.'];
}
