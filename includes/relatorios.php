<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/mensalidades.php'; // reutiliza atualizarMensalidadesVencidas()

// Modulo de relatorios. Area de CONSULTA apenas - nenhuma
// funcao aqui cria, edita ou exclui registros. Controle de acesso e feito
// nas paginas via exigirLogin()/exigirPerfil() (includes/auth.php),
// reaproveitando exatamente as mesmas regras de perfil ja usadas pelos
// modulos correspondentes (financeiro = admin/recepcionista; alunos,
// treinos, avaliacoes e frequencia = consulta liberada aos tres perfis).
//
// Todas as consultas usam prepared statements. Um LIMIT fixo e aplicado
// em cada listagem (constante abaixo) como protecao simples contra
// volumes grandes - o volume atual das tabelas e pequeno e nao justifica
// paginacao completa.
//
// Multi-academia: todo relatorio recebe a academia do usuario logado e so
// considera dados dela (JOIN ate alunos.academia_id). Um filtro por aluno
// de outra academia simplesmente nao retorna linhas.
//
// A exportacao CSV passa um limite maior em $limite (ver includes/csv.php).
const LIMITE_RELATORIO = 200;

// Executa um SQL preparado detectando o tipo de cada parametro
// automaticamente (PDO::PARAM_INT para inteiros - necessario para LIMIT
// funcionar corretamente com prepares nativos - e PARAM_STR para o
// restante). Usado por todas as consultas deste arquivo.
function executarRelatorio(string $sql, array $params): array
{
    $pdo = getConexao();
    $stmt = $pdo->prepare($sql);
    foreach ($params as $indice => $valor) {
        $tipo = is_int($valor) ? PDO::PARAM_INT : PDO::PARAM_STR;
        $stmt->bindValue($indice + 1, $valor, $tipo);
    }
    $stmt->execute();

    return $stmt->fetchAll();
}

function validarData(string $data): bool
{
    if ($data === '') {
        return true;
    }
    $d = DateTime::createFromFormat('Y-m-d', $data);

    return $d && $d->format('Y-m-d') === $data;
}

// Valida um par de datas (formato Y-m-d, ambas opcionais). Retorna lista
// de erros - vazia quando tudo valido.
function validarIntervaloDatas(string $dataInicio, string $dataFim): array
{
    $erros = [];

    if (!validarData($dataInicio)) {
        $erros[] = 'Data inicial inválida.';
    }
    if (!validarData($dataFim)) {
        $erros[] = 'Data final inválida.';
    }
    if (empty($erros) && $dataInicio !== '' && $dataFim !== '' && $dataInicio > $dataFim) {
        $erros[] = 'A data inicial não pode ser posterior à data final.';
    }

    return $erros;
}

// ============================================================
// RELATORIO FINANCEIRO (resumo por periodo)
// ============================================================
// IMPORTANTE - datas usadas em cada calculo (nao misturar):
// - "previsto", "pendente", "vencido" e "em dia" usam
//   mensalidades.data_vencimento (o que estava previsto vencer dentro do
//   periodo informado, e a situacao atual de cada uma).
// - "recebido" usa pagamentos.data_pagamento (dinheiro que efetivamente
//   entrou no periodo, independente da competencia/vencimento da
//   mensalidade a que o pagamento se refere).
// $dataInicio/$dataFim no formato Y-m-d (obrigatorios - a pagina define
// o periodo padrao quando o usuario nao informa nenhum).
function resumoFinanceiroPeriodo(int $academiaId, string $dataInicio, string $dataFim): array
{
    atualizarMensalidadesVencidas();

    $linhasMensalidades = executarRelatorio(
        'SELECT m.status, COUNT(*) AS quantidade, COALESCE(SUM(m.valor), 0) AS total
         FROM mensalidades m
         JOIN aluno_planos ap ON ap.id = m.aluno_plano_id
         JOIN alunos a ON a.id = ap.aluno_id
         WHERE a.academia_id = ? AND m.data_vencimento BETWEEN ? AND ?
         GROUP BY m.status',
        [$academiaId, $dataInicio, $dataFim]
    );

    $resumo = [
        'previsto_total' => 0.0, 'previsto_qtd' => 0,
        'em_dia_total' => 0.0, 'em_dia_qtd' => 0,
        'pendente_total' => 0.0, 'pendente_qtd' => 0,
        'vencido_total' => 0.0, 'vencido_qtd' => 0,
        'cancelado_total' => 0.0, 'cancelado_qtd' => 0,
        'recebido_total' => 0.0, 'recebido_qtd' => 0,
    ];

    foreach ($linhasMensalidades as $linha) {
        $total = round((float) $linha['total'], 2);
        $qtd = (int) $linha['quantidade'];

        $resumo['previsto_total'] = round($resumo['previsto_total'] + $total, 2);
        $resumo['previsto_qtd'] += $qtd;

        $chave = match ($linha['status']) {
            'em_dia' => 'em_dia',
            'pendente' => 'pendente',
            'vencida' => 'vencido',
            'cancelada' => 'cancelado',
            default => null,
        };
        if ($chave !== null) {
            $resumo["{$chave}_total"] = $total;
            $resumo["{$chave}_qtd"] = $qtd;
        }
    }

    $linhaPagamentos = executarRelatorio(
        'SELECT COUNT(*) AS quantidade, COALESCE(SUM(pg.valor_pago), 0) AS total
         FROM pagamentos pg
         JOIN mensalidades m ON m.id = pg.mensalidade_id
         JOIN aluno_planos ap ON ap.id = m.aluno_plano_id
         JOIN alunos a ON a.id = ap.aluno_id
         WHERE a.academia_id = ? AND pg.data_pagamento BETWEEN ? AND ?',
        [$academiaId, $dataInicio . ' 00:00:00', $dataFim . ' 23:59:59']
    )[0];
    $resumo['recebido_total'] = round((float) $linhaPagamentos['total'], 2);
    $resumo['recebido_qtd'] = (int) $linhaPagamentos['quantidade'];

    return $resumo;
}

// ============================================================
// RELATORIO DE MENSALIDADES (lista detalhada)
// ============================================================
// Independente de listarMensalidades() (includes/mensalidades.php, usada
// por mensalidades/index.php e alunos/plano.php) para nao alterar uma
// funcao ja usada por outros modulos. Filtro de periodo usa a
// COMPETENCIA (mes/ano de referencia), nao o vencimento.
function relatorioMensalidades(int $academiaId, ?int $alunoId, ?string $status, string $competenciaInicio, string $competenciaFim, int $limite = LIMITE_RELATORIO): array
{
    atualizarMensalidadesVencidas();

    $sql = 'SELECT m.id, m.valor, m.competencia, m.data_vencimento, m.status,
                   ' . SQL_TOTAL_PAGO_MENSALIDADE . ' AS total_pago,
                   a.id AS aluno_id, a.nome_completo AS aluno_nome, p.nome AS plano_nome
            FROM mensalidades m
            JOIN aluno_planos ap ON ap.id = m.aluno_plano_id
            JOIN alunos a ON a.id = ap.aluno_id
            JOIN planos p ON p.id = ap.plano_id
            WHERE a.academia_id = ?';
    $params = [$academiaId];

    if ($alunoId !== null) {
        $sql .= ' AND a.id = ?';
        $params[] = $alunoId;
    }
    if ($status !== null && $status !== '') {
        $sql .= ' AND m.status = ?';
        $params[] = $status;
    }
    if ($competenciaInicio !== '') {
        $sql .= ' AND m.competencia >= ?';
        $params[] = $competenciaInicio . '-01';
    }
    if ($competenciaFim !== '') {
        $sql .= ' AND m.competencia <= LAST_DAY(?)';
        $params[] = $competenciaFim . '-01';
    }

    $sql .= ' ORDER BY m.data_vencimento DESC LIMIT ?';
    $params[] = $limite;

    return executarRelatorio($sql, $params);
}

// Tally em PHP a partir do resultado ja filtrado (evita uma segunda
// consulta SQL com a mesma clausula WHERE). 'saldo_aberto' soma o saldo
// (valor - total pago) das mensalidades listadas que nao estao canceladas.
function resumoStatusMensalidades(array $linhas): array
{
    $resumo = ['em_dia' => 0, 'pendente' => 0, 'vencida' => 0, 'cancelada' => 0, 'saldo_aberto' => 0.0];
    foreach ($linhas as $linha) {
        if (isset($resumo[$linha['status']])) {
            $resumo[$linha['status']]++;
        }
        $resumo['saldo_aberto'] = round($resumo['saldo_aberto'] + saldoEmAbertoMensalidade($linha), 2);
    }

    return $resumo;
}

// ============================================================
// RELATORIO DE PAGAMENTOS (lista detalhada)
// ============================================================
// Independente de listarPagamentos() (includes/pagamentos.php, usada por
// pagamentos/index.php). Filtro de periodo usa pagamentos.data_pagamento
// (data em que o dinheiro foi efetivamente recebido).
function relatorioPagamentos(int $academiaId, string $dataInicio, string $dataFim, ?string $formaPagamento, ?string $alunoBusca, int $limite = LIMITE_RELATORIO): array
{
    $sql = 'SELECT pg.id, pg.mensalidade_id, pg.valor_pago, pg.data_pagamento, pg.forma_pagamento, pg.observacoes,
                   m.competencia, a.id AS aluno_id, a.nome_completo AS aluno_nome,
                   u.nome AS registrado_por_nome
            FROM pagamentos pg
            JOIN mensalidades m ON m.id = pg.mensalidade_id
            JOIN aluno_planos ap ON ap.id = m.aluno_plano_id
            JOIN alunos a ON a.id = ap.aluno_id
            JOIN usuarios u ON u.id = pg.registrado_por
            WHERE a.academia_id = ?';
    $params = [$academiaId];

    if ($dataInicio !== '') {
        $sql .= ' AND pg.data_pagamento >= ?';
        $params[] = $dataInicio . ' 00:00:00';
    }
    if ($dataFim !== '') {
        $sql .= ' AND pg.data_pagamento <= ?';
        $params[] = $dataFim . ' 23:59:59';
    }
    if ($formaPagamento !== null && $formaPagamento !== '') {
        $sql .= ' AND pg.forma_pagamento = ?';
        $params[] = $formaPagamento;
    }
    if ($alunoBusca !== null && $alunoBusca !== '') {
        $sql .= ' AND a.nome_completo LIKE ?';
        $params[] = '%' . $alunoBusca . '%';
    }

    $sql .= ' ORDER BY pg.data_pagamento DESC LIMIT ?';
    $params[] = $limite;

    return executarRelatorio($sql, $params);
}

// Soma em PHP a partir do resultado ja filtrado (mesmo motivo de
// resumoStatusMensalidades - evita duplicar a clausula WHERE em SQL).
function totalPagamentos(array $linhas): float
{
    return round(array_sum(array_column($linhas, 'valor_pago')), 2);
}

// ============================================================
// RELATORIO DE TREINOS (lista detalhada, todos os alunos)
// ============================================================
// Nao substitui listarTreinosDoAluno()/criarTreino() (includes/treinos.php)
// - apenas consulta, sem alterar a regra de treino ativo unico por aluno
// nem o historico. Filtro de periodo usa treinos.data_criacao.
// $instrutorId (opcional) filtra pelo usuario que criou o treino - usado
// pela pagina geral de treinos (pages/treinos/geral.php).
function relatorioTreinos(int $academiaId, ?int $alunoId, ?string $status, string $dataInicio, string $dataFim, ?int $instrutorId = null, int $limite = LIMITE_RELATORIO): array
{
    $sql = "SELECT t.id, t.nome, t.objetivo, t.status, t.data_criacao,
                   a.id AS aluno_id, a.nome_completo AS aluno_nome,
                   u.nome AS instrutor_nome,
                   COUNT(te.id) AS total_exercicios
            FROM treinos t
            JOIN alunos a ON a.id = t.aluno_id
            JOIN usuarios u ON u.id = t.instrutor_id
            LEFT JOIN treino_exercicios te ON te.treino_id = t.id
            WHERE a.academia_id = ?";
    $params = [$academiaId];

    if ($alunoId !== null) {
        $sql .= ' AND a.id = ?';
        $params[] = $alunoId;
    }
    if ($status !== null && $status !== '') {
        $sql .= ' AND t.status = ?';
        $params[] = $status;
    }
    if ($instrutorId !== null) {
        $sql .= ' AND t.instrutor_id = ?';
        $params[] = $instrutorId;
    }
    if ($dataInicio !== '') {
        $sql .= ' AND t.data_criacao >= ?';
        $params[] = $dataInicio . ' 00:00:00';
    }
    if ($dataFim !== '') {
        $sql .= ' AND t.data_criacao <= ?';
        $params[] = $dataFim . ' 23:59:59';
    }

    $sql .= ' GROUP BY t.id ORDER BY t.id DESC LIMIT ?';
    $params[] = $limite;

    return executarRelatorio($sql, $params);
}

// ============================================================
// RELATORIO DE AVALIACOES / EVOLUCAO (lista detalhada, todos os alunos)
// ============================================================
// Nao substitui listarAvaliacoesDoAluno() (includes/avaliacoes.php).
// Ordenado por aluno e depois por data crescente, para que avaliacoes do
// mesmo aluno apareçam agrupadas em ordem cronologica (evolucao).
// Com $ordem = 'recentes' (pagina geral de avaliacoes), as mais recentes
// vem primeiro, independente do aluno.
function relatorioAvaliacoes(int $academiaId, ?int $alunoId, string $dataInicio, string $dataFim, string $ordem = 'aluno', int $limite = LIMITE_RELATORIO): array
{
    $sql = 'SELECT av.id, av.data_avaliacao, av.peso, av.altura, av.imc, av.percentual_gordura,
                   a.id AS aluno_id, a.nome_completo AS aluno_nome,
                   u.nome AS avaliador_nome
            FROM avaliacoes_fisicas av
            JOIN alunos a ON a.id = av.aluno_id
            JOIN usuarios u ON u.id = av.avaliador_id
            WHERE a.academia_id = ?';
    $params = [$academiaId];

    if ($alunoId !== null) {
        $sql .= ' AND a.id = ?';
        $params[] = $alunoId;
    }
    if ($dataInicio !== '') {
        $sql .= ' AND av.data_avaliacao >= ?';
        $params[] = $dataInicio;
    }
    if ($dataFim !== '') {
        $sql .= ' AND av.data_avaliacao <= ?';
        $params[] = $dataFim;
    }

    $sql .= $ordem === 'recentes'
        ? ' ORDER BY av.data_avaliacao DESC, av.id DESC LIMIT ?'
        : ' ORDER BY a.nome_completo ASC, av.data_avaliacao ASC, av.id ASC LIMIT ?';
    $params[] = $limite;

    return executarRelatorio($sql, $params);
}

// Resumo simples em PHP (sem segunda consulta): total de registros no
// conjunto filtrado e quantidade de alunos distintos nele presentes.
// Usado tanto pelo relatorio de frequencia quanto pelo de avaliacoes.
function contarRegistrosEAlunosDistintos(array $linhas): array
{
    return [
        'total_registros' => count($linhas),
        'total_alunos' => count(array_unique(array_column($linhas, 'aluno_id'))),
    ];
}
