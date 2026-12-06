<?php

require_once __DIR__ . '/../config/database.php';

// Catalogo de exercicios reutilizavel entre treinos.
// Controle de acesso e feito nas paginas via exigirPerfil() (includes/auth.php):
// gerenciar exercicios e restrito a admin/instrutor.
// Cada academia mantem o seu proprio catalogo (exercicios.academia_id).

const GRUPOS_MUSCULARES_VALIDOS = [
    'Peito', 'Costas', 'Ombros', 'Bíceps', 'Tríceps',
    'Pernas', 'Glúteos', 'Abdômen', 'Panturrilha', 'Cardio',
];

function listarExercicios(int $academiaId): array
{
    $pdo = getConexao();
    $stmt = $pdo->prepare('SELECT id, nome, grupo_muscular, descricao FROM exercicios WHERE academia_id = ? ORDER BY nome');
    $stmt->execute([$academiaId]);

    return $stmt->fetchAll();
}

function buscarExercicioPorId(int $id, int $academiaId): ?array
{
    $pdo = getConexao();
    $stmt = $pdo->prepare('SELECT id, nome, grupo_muscular, descricao FROM exercicios WHERE id = ? AND academia_id = ? LIMIT 1');
    $stmt->execute([$id, $academiaId]);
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

function criarExercicio(int $academiaId, array $dados): array
{
    $nome = trim($dados['nome'] ?? '');
    $grupoMuscular = trim($dados['grupo_muscular'] ?? '');
    $descricao = trim($dados['descricao'] ?? '');

    $erros = validarDadosExercicio($nome, $grupoMuscular);
    if (!empty($erros)) {
        return ['sucesso' => false, 'erros' => $erros];
    }

    $pdo = getConexao();
    $stmt = $pdo->prepare('INSERT INTO exercicios (academia_id, nome, grupo_muscular, descricao) VALUES (?, ?, ?, ?)');
    $stmt->execute([
        $academiaId,
        $nome,
        $grupoMuscular !== '' ? $grupoMuscular : null,
        $descricao !== '' ? $descricao : null,
    ]);

    return ['sucesso' => true, 'mensagem' => 'Exercício cadastrado com sucesso.', 'id' => (int) $pdo->lastInsertId()];
}

function atualizarExercicio(int $id, int $academiaId, array $dados): array
{
    $exercicioExistente = buscarExercicioPorId($id, $academiaId);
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
    $stmt = $pdo->prepare('UPDATE exercicios SET nome = ?, grupo_muscular = ?, descricao = ? WHERE id = ? AND academia_id = ?');
    $stmt->execute([
        $nome,
        $grupoMuscular !== '' ? $grupoMuscular : null,
        $descricao !== '' ? $descricao : null,
        $id,
        $academiaId,
    ]);

    return ['sucesso' => true, 'mensagem' => 'Exercício atualizado com sucesso.'];
}
