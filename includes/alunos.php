<?php

require_once __DIR__ . '/../config/database.php';

// Regras de negocio do modulo de alunos.
// Controle de acesso e feito nas paginas via exigirLogin()/exigirPerfil()
// (includes/auth.php). Exclusao nao e permitida: alunos sao
// ativados/inativados (mesmo padrao do modulo de usuarios).
//
// Multi-academia: toda funcao recebe a academia do usuario logado
// (academiaAtualId()). Aluno de outra academia e tratado como
// inexistente. O CPF e unico por academia.

function normalizarCpf(string $cpf): string
{
    return preg_replace('/\D/', '', $cpf) ?? '';
}

function formatarCpf(string $cpfDigitos): string
{
    return substr($cpfDigitos, 0, 3) . '.' . substr($cpfDigitos, 3, 3) . '.' . substr($cpfDigitos, 6, 3) . '-' . substr($cpfDigitos, 9, 2);
}

// Validacao do CPF pelo algoritmo oficial de digitos verificadores.
function cpfValido(string $cpfDigitos): bool
{
    if (strlen($cpfDigitos) !== 11 || preg_match('/^(\d)\1{10}$/', $cpfDigitos) === 1) {
        return false;
    }

    for ($posicao = 9; $posicao < 11; $posicao++) {
        $soma = 0;
        for ($i = 0; $i < $posicao; $i++) {
            $soma += (int) $cpfDigitos[$i] * (($posicao + 1) - $i);
        }
        $digitoVerificador = (10 * $soma) % 11;
        if ($digitoVerificador === 10) {
            $digitoVerificador = 0;
        }
        if ((int) $cpfDigitos[$posicao] !== $digitoVerificador) {
            return false;
        }
    }

    return true;
}

function listarAlunos(int $academiaId, ?string $busca, ?string $status): array
{
    $sql = 'SELECT id, nome_completo, cpf, telefone, email, data_nascimento, status, data_cadastro FROM alunos WHERE academia_id = ?';
    $params = [$academiaId];

    if ($busca !== null && $busca !== '') {
        $buscaCpfDigitos = normalizarCpf($busca);

        // So inclui a comparacao por CPF quando ha digitos na busca - senao
        // "REPLACE(cpf...) LIKE '%%'" casaria com qualquer registro.
        if ($buscaCpfDigitos !== '') {
            $sql .= ' AND (nome_completo LIKE ? OR REPLACE(REPLACE(cpf, ".", ""), "-", "") LIKE ?)';
            $params[] = '%' . $busca . '%';
            $params[] = '%' . $buscaCpfDigitos . '%';
        } else {
            $sql .= ' AND nome_completo LIKE ?';
            $params[] = '%' . $busca . '%';
        }
    }

    if ($status !== null && $status !== '') {
        $sql .= ' AND status = ?';
        $params[] = $status;
    }

    $sql .= ' ORDER BY nome_completo';

    $pdo = getConexao();
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchAll();
}

// Inclui o nome de quem cadastrou (LEFT JOIN, pois cadastrado_por pode ficar
// nulo se o usuario responsavel for excluido futuramente).
function buscarAlunoPorId(int $id, int $academiaId): ?array
{
    $pdo = getConexao();
    $stmt = $pdo->prepare(
        'SELECT a.*, u.nome AS cadastrado_por_nome
         FROM alunos a
         LEFT JOIN usuarios u ON u.id = a.cadastrado_por
         WHERE a.id = ? AND a.academia_id = ?
         LIMIT 1'
    );
    $stmt->execute([$id, $academiaId]);
    $aluno = $stmt->fetch();

    return $aluno ?: null;
}

// Unicidade por academia: o mesmo CPF pode existir em outra academia.
function cpfEmUso(string $cpfFormatado, int $academiaId, ?int $ignorarId = null): bool
{
    $pdo = getConexao();

    if ($ignorarId !== null) {
        $stmt = $pdo->prepare('SELECT id FROM alunos WHERE cpf = ? AND academia_id = ? AND id <> ? LIMIT 1');
        $stmt->execute([$cpfFormatado, $academiaId, $ignorarId]);
    } else {
        $stmt = $pdo->prepare('SELECT id FROM alunos WHERE cpf = ? AND academia_id = ? LIMIT 1');
        $stmt->execute([$cpfFormatado, $academiaId]);
    }

    return (bool) $stmt->fetch();
}

function validarDadosAluno(string $nome, string $cpfDigitos, string $email, string $dataNascimento, string $telefone): array
{
    $erros = [];

    if (mb_strlen(trim($nome)) < 3) {
        $erros[] = 'Informe o nome completo (mínimo 3 caracteres).';
    }

    if (!cpfValido($cpfDigitos)) {
        $erros[] = 'CPF inválido.';
    }

    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $erros[] = 'Informe um e-mail válido.';
    }

    if ($dataNascimento !== '') {
        $data = DateTime::createFromFormat('Y-m-d', $dataNascimento);
        if (!$data || $data->format('Y-m-d') !== $dataNascimento) {
            $erros[] = 'Data de nascimento inválida.';
        } elseif ($data > new DateTime()) {
            $erros[] = 'Data de nascimento não pode ser no futuro.';
        }
    }

    if ($telefone !== '') {
        $digitos = preg_replace('/\D/', '', $telefone);
        if (strlen($digitos) < 10 || strlen($digitos) > 11) {
            $erros[] = 'Telefone inválido.';
        }
    }

    return $erros;
}

function criarAluno(int $academiaId, array $dados, int $usuarioId): array
{
    $nome = trim($dados['nome_completo'] ?? '');
    $cpfDigitos = normalizarCpf($dados['cpf'] ?? '');
    $telefone = trim($dados['telefone'] ?? '');
    $email = trim($dados['email'] ?? '');
    $dataNascimento = trim($dados['data_nascimento'] ?? '');
    $endereco = trim($dados['endereco'] ?? '');
    $contatoNome = trim($dados['contato_emergencia_nome'] ?? '');
    $contatoTelefone = trim($dados['contato_emergencia_telefone'] ?? '');
    $observacoes = trim($dados['observacoes'] ?? '');

    $erros = validarDadosAluno($nome, $cpfDigitos, $email, $dataNascimento, $telefone);

    if (!empty($erros)) {
        return ['sucesso' => false, 'erros' => $erros];
    }

    $cpfFormatado = formatarCpf($cpfDigitos);

    if (cpfEmUso($cpfFormatado, $academiaId)) {
        return ['sucesso' => false, 'erros' => ['Já existe um aluno cadastrado com este CPF.']];
    }

    $pdo = getConexao();
    $stmt = $pdo->prepare(
        'INSERT INTO alunos
            (academia_id, nome_completo, cpf, telefone, email, data_nascimento, endereco, contato_emergencia_nome, contato_emergencia_telefone, status, observacoes, cadastrado_por)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $academiaId,
        $nome,
        $cpfFormatado,
        $telefone !== '' ? $telefone : null,
        $email !== '' ? $email : null,
        $dataNascimento !== '' ? $dataNascimento : null,
        $endereco !== '' ? $endereco : null,
        $contatoNome !== '' ? $contatoNome : null,
        $contatoTelefone !== '' ? $contatoTelefone : null,
        'ativo',
        $observacoes !== '' ? $observacoes : null,
        $usuarioId,
    ]);

    return ['sucesso' => true, 'mensagem' => 'Aluno cadastrado com sucesso.', 'id' => (int) $pdo->lastInsertId()];
}

// Nao altera cadastrado_por (preserva quem originalmente cadastrou o aluno)
// nem o status (alterado apenas via alternarStatusAluno).
function atualizarAluno(int $id, int $academiaId, array $dados): array
{
    $alunoExistente = buscarAlunoPorId($id, $academiaId);
    if (!$alunoExistente) {
        return ['sucesso' => false, 'erros' => ['Aluno não encontrado.']];
    }

    $nome = trim($dados['nome_completo'] ?? '');
    $cpfDigitos = normalizarCpf($dados['cpf'] ?? '');
    $telefone = trim($dados['telefone'] ?? '');
    $email = trim($dados['email'] ?? '');
    $dataNascimento = trim($dados['data_nascimento'] ?? '');
    $endereco = trim($dados['endereco'] ?? '');
    $contatoNome = trim($dados['contato_emergencia_nome'] ?? '');
    $contatoTelefone = trim($dados['contato_emergencia_telefone'] ?? '');
    $observacoes = trim($dados['observacoes'] ?? '');

    $erros = validarDadosAluno($nome, $cpfDigitos, $email, $dataNascimento, $telefone);

    if (!empty($erros)) {
        return ['sucesso' => false, 'erros' => $erros];
    }

    $cpfFormatado = formatarCpf($cpfDigitos);

    if (cpfEmUso($cpfFormatado, $academiaId, $id)) {
        return ['sucesso' => false, 'erros' => ['Já existe um aluno cadastrado com este CPF.']];
    }

    $pdo = getConexao();
    $stmt = $pdo->prepare(
        'UPDATE alunos SET
            nome_completo = ?, cpf = ?, telefone = ?, email = ?, data_nascimento = ?,
            endereco = ?, contato_emergencia_nome = ?, contato_emergencia_telefone = ?, observacoes = ?
         WHERE id = ? AND academia_id = ?'
    );
    $stmt->execute([
        $nome,
        $cpfFormatado,
        $telefone !== '' ? $telefone : null,
        $email !== '' ? $email : null,
        $dataNascimento !== '' ? $dataNascimento : null,
        $endereco !== '' ? $endereco : null,
        $contatoNome !== '' ? $contatoNome : null,
        $contatoTelefone !== '' ? $contatoTelefone : null,
        $observacoes !== '' ? $observacoes : null,
        $id,
        $academiaId,
    ]);

    return ['sucesso' => true, 'mensagem' => 'Aluno atualizado com sucesso.'];
}

function alternarStatusAluno(int $id, int $academiaId): array
{
    $aluno = buscarAlunoPorId($id, $academiaId);
    if (!$aluno) {
        return ['sucesso' => false, 'mensagem' => 'Aluno não encontrado.'];
    }

    $novoStatus = $aluno['status'] === 'ativo' ? 'inativo' : 'ativo';

    $pdo = getConexao();
    $stmt = $pdo->prepare('UPDATE alunos SET status = ? WHERE id = ? AND academia_id = ?');
    $stmt->execute([$novoStatus, $id, $academiaId]);

    return ['sucesso' => true, 'mensagem' => "Aluno {$aluno['nome_completo']} agora está {$novoStatus}."];
}
