<?php

require_once __DIR__ . '/../config/database.php';

// Regras de negocio do modulo de planos.
// Controle de acesso e feito nas paginas via exigirLogin()/exigirPerfil()
// (includes/auth.php). Exclusao nao e permitida: planos sao
// ativados/inativados (mesmo padrao dos modulos de usuarios e alunos).

function listarPlanos(): array
{
    $pdo = getConexao();
    $stmt = $pdo->query('SELECT id, nome, descricao, valor, duracao_dias, status FROM planos ORDER BY nome');

    return $stmt->fetchAll();
}

function buscarPlanoPorId(int $id): ?array
{
    $pdo = getConexao();
    $stmt = $pdo->prepare('SELECT id, nome, descricao, valor, duracao_dias, status FROM planos WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    $plano = $stmt->fetch();

    return $plano ?: null;
}

// Aceita tanto "150.00" quanto o formato brasileiro "1.234,56" ou "150,00".
function parseValorMonetario(string $valor): ?float
{
    $valor = trim(str_replace(['R$', ' '], '', $valor));

    if ($valor === '') {
        return null;
    }

    if (strpos($valor, ',') !== false) {
        $valor = str_replace('.', '', $valor);
        $valor = str_replace(',', '.', $valor);
    }

    if (!is_numeric($valor)) {
        return null;
    }

    return round((float) $valor, 2);
}

function validarDadosPlano(string $nome, ?float $valor, string $duracaoDiasRaw): array
{
    $erros = [];

    if (mb_strlen(trim($nome)) < 3) {
        $erros[] = 'Informe o nome do plano (mínimo 3 caracteres).';
    }

    if ($valor === null || $valor <= 0) {
        $erros[] = 'Informe um valor monetário válido (maior que zero).';
    }

    $duracaoDiasRaw = trim($duracaoDiasRaw);
    if (!ctype_digit($duracaoDiasRaw) || (int) $duracaoDiasRaw <= 0) {
        $erros[] = 'A duração (em dias) deve ser um número inteiro positivo.';
    }

    return $erros;
}

function criarPlano(array $dados): array
{
    $nome = trim($dados['nome'] ?? '');
    $descricao = trim($dados['descricao'] ?? '');
    $duracaoDiasRaw = trim($dados['duracao_dias'] ?? '');
    $valor = parseValorMonetario($dados['valor'] ?? '');

    $erros = validarDadosPlano($nome, $valor, $duracaoDiasRaw);

    if (!empty($erros)) {
        return ['sucesso' => false, 'erros' => $erros];
    }

    $pdo = getConexao();
    $stmt = $pdo->prepare('INSERT INTO planos (nome, descricao, valor, duracao_dias, status) VALUES (?, ?, ?, ?, ?)');
    $stmt->execute([
        $nome,
        $descricao !== '' ? $descricao : null,
        $valor,
        (int) $duracaoDiasRaw,
        'ativo',
    ]);

    return ['sucesso' => true, 'mensagem' => 'Plano cadastrado com sucesso.', 'id' => (int) $pdo->lastInsertId()];
}

// Nao altera o status (alterado apenas via alternarStatusPlano).
function atualizarPlano(int $id, array $dados): array
{
    $planoExistente = buscarPlanoPorId($id);
    if (!$planoExistente) {
        return ['sucesso' => false, 'erros' => ['Plano não encontrado.']];
    }

    $nome = trim($dados['nome'] ?? '');
    $descricao = trim($dados['descricao'] ?? '');
    $duracaoDiasRaw = trim($dados['duracao_dias'] ?? '');
    $valor = parseValorMonetario($dados['valor'] ?? '');

    $erros = validarDadosPlano($nome, $valor, $duracaoDiasRaw);

    if (!empty($erros)) {
        return ['sucesso' => false, 'erros' => $erros];
    }

    $pdo = getConexao();
    $stmt = $pdo->prepare('UPDATE planos SET nome = ?, descricao = ?, valor = ?, duracao_dias = ? WHERE id = ?');
    $stmt->execute([
        $nome,
        $descricao !== '' ? $descricao : null,
        $valor,
        (int) $duracaoDiasRaw,
        $id,
    ]);

    return ['sucesso' => true, 'mensagem' => 'Plano atualizado com sucesso.'];
}

function alternarStatusPlano(int $id): array
{
    $plano = buscarPlanoPorId($id);
    if (!$plano) {
        return ['sucesso' => false, 'mensagem' => 'Plano não encontrado.'];
    }

    $novoStatus = $plano['status'] === 'ativo' ? 'inativo' : 'ativo';

    $pdo = getConexao();
    $stmt = $pdo->prepare('UPDATE planos SET status = ? WHERE id = ?');
    $stmt->execute([$novoStatus, $id]);

    return ['sucesso' => true, 'mensagem' => "Plano {$plano['nome']} agora está {$novoStatus}."];
}
