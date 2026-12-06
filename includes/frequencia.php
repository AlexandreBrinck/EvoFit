<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/alunos.php';

// Modulo de controle de frequencia.
// Registro manual de entrada (recepcao) - sem QR code, biometria, catraca
// ou qualquer integracao externa nesta fase. Controle de acesso e feito
// nas paginas via exigirLogin()/exigirPerfil() (includes/auth.php):
// consulta liberada aos tres perfis, registro de entrada restrito a
// admin/recepcionista (instrutor nao registra entrada). Registros nao sao excluidos nem alterados automaticamente.
//
// Multi-academia: frequencia herda a academia pelo aluno
// (frequencia -> alunos.academia_id).

function listarFrequenciaDoAluno(int $alunoId, int $academiaId): array
{
    $pdo = getConexao();
    $stmt = $pdo->prepare(
        'SELECT f.id, f.aluno_id, f.data_hora_entrada, f.observacoes,
                u.nome AS registrado_por_nome
         FROM frequencia f
         JOIN alunos a ON a.id = f.aluno_id
         LEFT JOIN usuarios u ON u.id = f.registrado_por
         WHERE f.aluno_id = ? AND a.academia_id = ?
         ORDER BY f.data_hora_entrada DESC, f.id DESC'
    );
    $stmt->execute([$alunoId, $academiaId]);

    return $stmt->fetchAll();
}

// Consulta geral (todos os alunos), com filtros opcionais por aluno e por
// periodo (intervalo de datas sobre data_hora_entrada).
function listarFrequenciaGeral(int $academiaId, ?int $alunoId, ?string $dataInicio, ?string $dataFim): array
{
    $sql = 'SELECT f.id, f.aluno_id, f.data_hora_entrada, f.observacoes,
                   a.nome_completo AS aluno_nome,
                   u.nome AS registrado_por_nome
            FROM frequencia f
            JOIN alunos a ON a.id = f.aluno_id
            LEFT JOIN usuarios u ON u.id = f.registrado_por
            WHERE a.academia_id = ?';
    $params = [$academiaId];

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

function buscarFrequenciaPorId(int $id, int $academiaId): ?array
{
    $pdo = getConexao();
    $stmt = $pdo->prepare(
        'SELECT f.id, f.aluno_id, f.data_hora_entrada, f.registrado_por, f.observacoes,
                a.nome_completo AS aluno_nome,
                u.nome AS registrado_por_nome
         FROM frequencia f
         JOIN alunos a ON a.id = f.aluno_id
         LEFT JOIN usuarios u ON u.id = f.registrado_por
         WHERE f.id = ? AND a.academia_id = ?
         LIMIT 1'
    );
    $stmt->execute([$id, $academiaId]);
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

// Horarios (hh:mm) das entradas ja registradas para o aluno em um dia
// (aaaa-mm-dd), em ordem.
function entradasDoAlunoNoDia(int $alunoId, int $academiaId, string $dia): array
{
    $pdo = getConexao();
    $stmt = $pdo->prepare(
        "SELECT DATE_FORMAT(f.data_hora_entrada, '%H:%i')
         FROM frequencia f
         JOIN alunos a ON a.id = f.aluno_id
         WHERE f.aluno_id = ? AND a.academia_id = ? AND DATE(f.data_hora_entrada) = ?
         ORDER BY f.data_hora_entrada ASC"
    );
    $stmt->execute([$alunoId, $academiaId, $dia]);

    return $stmt->fetchAll(PDO::FETCH_COLUMN);
}

// Regras do registro de entrada:
// - so aluno ativo (aluno inativo e recusado, mesmo que o formulario seja
//   adulterado);
// - se o aluno ja tiver entrada no mesmo dia da entrada informada, nada e
//   gravado sem $confirmarDuplicada = true; o retorno traz
//   'requer_confirmacao' => true e os horarios ja registrados naquele dia.
function registrarEntrada(int $alunoId, int $academiaId, int $usuarioId, array $dados, bool $confirmarDuplicada = false): array
{
    $aluno = buscarAlunoPorId($alunoId, $academiaId);
    if (!$aluno) {
        return ['sucesso' => false, 'erros' => ['Aluno não encontrado.']];
    }

    if ($aluno['status'] !== 'ativo') {
        return ['sucesso' => false, 'erros' => ['Não é possível registrar entrada: o aluno ' . $aluno['nome_completo'] . ' está inativo.']];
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

    $entradasNoDia = entradasDoAlunoNoDia($alunoId, $academiaId, $data->format('Y-m-d'));
    if (!empty($entradasNoDia) && !$confirmarDuplicada) {
        return [
            'sucesso' => false,
            'requer_confirmacao' => true,
            'entradas_no_dia' => $entradasNoDia,
            'erros' => [],
        ];
    }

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

// Resumo de frequencia para a ficha do aluno: data/hora da ultima entrada
// e quantidade de entradas no mes atual e no mes anterior.
function resumoFrequenciaDoAluno(int $alunoId, int $academiaId): array
{
    $pdo = getConexao();
    $stmt = $pdo->prepare(
        "SELECT MAX(f.data_hora_entrada) AS ultima_entrada,
                COALESCE(SUM(DATE_FORMAT(f.data_hora_entrada, '%Y-%m') = DATE_FORMAT(CURDATE(), '%Y-%m')), 0) AS mes_atual,
                COALESCE(SUM(DATE_FORMAT(f.data_hora_entrada, '%Y-%m') = DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 1 MONTH), '%Y-%m')), 0) AS mes_anterior
         FROM frequencia f
         JOIN alunos a ON a.id = f.aluno_id
         WHERE f.aluno_id = ? AND a.academia_id = ?"
    );
    $stmt->execute([$alunoId, $academiaId]);
    $linha = $stmt->fetch();

    return [
        'ultima_entrada' => $linha['ultima_entrada'] ?? null,
        'mes_atual' => (int) ($linha['mes_atual'] ?? 0),
        'mes_anterior' => (int) ($linha['mes_anterior'] ?? 0),
    ];
}
