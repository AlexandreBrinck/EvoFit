<?php

require_once __DIR__ . '/../config/database.php';

// Catalogo de exercicios reutilizavel entre treinos.
// Controle de acesso e feito nas paginas via exigirPerfil() (includes/auth.php):
// gerenciar exercicios e restrito a admin/instrutor.

const GRUPOS_MUSCULARES_VALIDOS = [
    'Peito', 'Costas', 'Ombros', 'Bíceps', 'Tríceps',
    'Pernas', 'Glúteos', 'Abdômen', 'Panturrilha', 'Cardio',
];

function listarExercicios(): array
{
    $pdo = getConexao();
    $stmt = $pdo->query('SELECT id, nome, grupo_muscular, descricao FROM exercicios ORDER BY nome');

    return $stmt->fetchAll();
}

function buscarExercicioPorId(int $id): ?array
{
    $pdo = getConexao();
    $stmt = $pdo->prepare('SELECT id, nome, grupo_muscular, descricao FROM exercicios WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    $exercicio = $stmt->fetch();

    return $exercicio ?: null;
}

function validarDadosExercicio(string $nome, string $grupoMuscular): array
{
    $erros = [];

    if (mb_strlen(trim($nome)) < 2) {
        $erros[] = 'Informe o nome do exercício (mínimo 2 caracteres).';
    }

    if ($grupoMuscular !== '' && !in_array($grupoMuscular, GRUPOS_MUSCULARES_VALIDOS, true)) {
        $erros[] = 'Grupo muscular inválido.';
    }

    return $erros;
}

function criarExercicio(array $dados): array
{
    $nome = trim($dados['nome'] ?? '');
    $grupoMuscular = trim($dados['grupo_muscular'] ?? '');
    $descricao = trim($dados['descricao'] ?? '');

    $erros = validarDadosExercicio($nome, $grupoMuscular);
    if (!empty($erros)) {
        return ['sucesso' => false, 'erros' => $erros];
    }

    $pdo = getConexao();
    $stmt = $pdo->prepare('INSERT INTO exercicios (nome, grupo_muscular, descricao) VALUES (?, ?, ?)');
    $stmt->execute([
        $nome,
        $grupoMuscular !== '' ? $grupoMuscular : null,
        $descricao !== '' ? $descricao : null,
    ]);

    return ['sucesso' => true, 'mensagem' => 'Exercício cadastrado com sucesso.', 'id' => (int) $pdo->lastInsertId()];
}

function atualizarExercicio(int $id, array $dados): array
{
    $exercicioExistente = buscarExercicioPorId($id);
    if (!$exercicioExistente) {
        return ['sucesso' => false, 'erros' => ['Exercício não encontrado.']];
    }

    $nome = trim($dados['nome'] ?? '');
    $grupoMuscular = trim($dados['grupo_muscular'] ?? '');
    $descricao = trim($dados['descricao'] ?? '');

    $erros = validarDadosExercicio($nome, $grupoMuscular);
    if (!empty($erros)) {
        return ['sucesso' => false, 'erros' => $erros];
    }

    $pdo = getConexao();
    $stmt = $pdo->prepare('UPDATE exercicios SET nome = ?, grupo_muscular = ?, descricao = ? WHERE id = ?');
    $stmt->execute([
        $nome,
        $grupoMuscular !== '' ? $grupoMuscular : null,
        $descricao !== '' ? $descricao : null,
        $id,
    ]);

    return ['sucesso' => true, 'mensagem' => 'Exercício atualizado com sucesso.'];
}
