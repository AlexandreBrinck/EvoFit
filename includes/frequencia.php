<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/alunos.php';

// Modulo de controle de frequencia.
// Registro manual de entrada (recepcao) - sem QR code, biometria, catraca
// ou qualquer integracao externa nesta fase. Controle de acesso e feito
// nas paginas via exigirLogin()/exigirPerfil() (includes/auth.php):
// consulta liberada aos tres perfis, registro de entrada restrito a
// admin/recepcionista (instrutor nao pode registrar
// entrada). Registros nao sao excluidos nem alterados automaticamente.

function listarFrequenciaDoAluno(int $alunoId): array
{
    $pdo = getConexao();
    $stmt = $pdo->prepare(
        'SELECT f.id, f.aluno_id, f.data_hora_entrada, f.observacoes,
                u.nome AS registrado_por_nome
         FROM frequencia f
         LEFT JOIN usuarios u ON u.id = f.registrado_por
         WHERE f.aluno_id = ?
         ORDER BY f.data_hora_entrada DESC, f.id DESC'
    );
    $stmt->execute([$alunoId]);

    return $stmt->fetchAll();
}

// Consulta geral (todos os alunos), com filtros opcionais por aluno e por
// periodo (intervalo de datas sobre data_hora_entrada).
function listarFrequenciaGeral(?int $alunoId, ?string $dataInicio, ?string $dataFim): array
{
    $sql = 'SELECT f.id, f.aluno_id, f.data_hora_entrada, f.observacoes,
                   a.nome_completo AS aluno_nome,
                   u.nome AS registrado_por_nome
            FROM frequencia f
            JOIN alunos a ON a.id = f.aluno_id
            LEFT JOIN usuarios u ON u.id = f.registrado_por
            WHERE 1 = 1';
    $params = [];

    if ($alunoId !== null) {
        $sql .= ' AND f.aluno_id = ?';
        $params[] = $alunoId;
    }

    if ($dataInicio !== null && $dataInicio !== '') {
        $sql .= ' AND DATE(f.data_hora_entrada) >= ?';
        $params[] = $dataInicio;
    }

    if ($dataFim !== null && $dataFim !== '') {
        $sql .= ' AND DATE(f.data_hora_entrada) <= ?';
        $params[] = $dataFim;
    }

    $sql .= ' ORDER BY f.data_hora_entrada DESC, f.id DESC';

    $pdo = getConexao();
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchAll();
}

function buscarFrequenciaPorId(int $id): ?array
{
    $pdo = getConexao();
    $stmt = $pdo->prepare(
        'SELECT f.id, f.aluno_id, f.data_hora_entrada, f.registrado_por, f.observacoes,
                a.nome_completo AS aluno_nome,
                u.nome AS registrado_por_nome
         FROM frequencia f
         JOIN alunos a ON a.id = f.aluno_id
         LEFT JOIN usuarios u ON u.id = f.registrado_por
         WHERE f.id = ?
         LIMIT 1'
    );
    $stmt->execute([$id]);
    $registro = $stmt->fetch();

    return $registro ?: null;
}

// Aceita o formato produzido pelo <input type="datetime-local"> (Y-m-d\TH:i).
function validarDataHoraEntrada(string $dataHoraEntrada): array
{
    $erros = [];

    $data = DateTime::createFromFormat('Y-m-d\TH:i', $dataHoraEntrada);
    if (!$data || $data->format('Y-m-d\TH:i') !== $dataHoraEntrada) {
        $erros[] = 'Informe uma data e hora de entrada válidas.';
    } elseif ($data > new DateTime()) {
        $erros[] = 'A data/hora de entrada não pode ser no futuro.';
    }

    return $erros;
}

function registrarEntrada(int $alunoId, int $usuarioId, array $dados): array
{
    $aluno = buscarAlunoPorId($alunoId);
    if (!$aluno) {
        return ['sucesso' => false, 'erros' => ['Aluno não encontrado.']];
    }

    $dataHoraEntrada = trim($dados['data_hora_entrada'] ?? '');
    $observacoes = trim($dados['observacoes'] ?? '');

    $erros = validarDataHoraEntrada($dataHoraEntrada);

    if (mb_strlen($observacoes) > 255) {
        $erros[] = 'Observações devem ter no máximo 255 caracteres.';
    }

    if (!empty($erros)) {
        return ['sucesso' => false, 'erros' => $erros];
    }

    $data = DateTime::createFromFormat('Y-m-d\TH:i', $dataHoraEntrada);
    $dataHoraSql = $data->format('Y-m-d H:i:s');

    $pdo = getConexao();
    $stmt = $pdo->prepare(
        'INSERT INTO frequencia (aluno_id, data_hora_entrada, registrado_por, observacoes) VALUES (?, ?, ?, ?)'
    );
    $stmt->execute([
        $alunoId,
        $dataHoraSql,
        $usuarioId,
        $observacoes !== '' ? $observacoes : null,
    ]);

    return ['sucesso' => true, 'mensagem' => 'Entrada registrada com sucesso.', 'id' => (int) $pdo->lastInsertId()];
}
