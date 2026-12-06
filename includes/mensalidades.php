<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/aluno_planos.php';
require_once __DIR__ . '/planos.php'; // reutiliza parseValorMonetario()

// Modulo de mensalidades.
// Controle de acesso: admin e recepcionista (instrutor nao possui
// nenhuma permissao financeira).
//
// Mensalidades sao criadas de duas formas: manualmente (criarMensalidade,
// uma por competencia) ou pela geracao automatica por ciclo do plano
// (gerarMensalidadesPendentes, ver o final deste arquivo).
//
// Multi-academia: mensalidades herdam a academia pelo aluno
// (mensalidades -> aluno_planos -> alunos.academia_id). Consultas e
// gravacoes recebem a academia atual e fazem esse JOIN.

// ============================================================
// Regra de status da mensalidade (fonte unica)
// ============================================================
// - cancelada: nunca muda automaticamente;
// - total pago >= valor: em_dia;
// - total pago < valor e vencimento < hoje: vencida;
// - total pago < valor e vencimento >= hoje: pendente.
// O "total pago" e sempre a soma de TODOS os pagamentos da mensalidade, de
// modo que um pagamento parcial nao impede a mensalidade de vencer, e um
// pagamento parcial em mensalidade ja vencida a mantem vencida.

// Subconsulta do total pago de uma mensalidade (alias "m"). Reaproveitada
// pelas listagens que exibem o saldo em aberto (valor - total pago).
const SQL_TOTAL_PAGO_MENSALIDADE = '(SELECT COALESCE(SUM(pg.valor_pago), 0) FROM pagamentos pg WHERE pg.mensalidade_id = m.id)';

// Aplica a regra acima. Sem $mensalidadeId atualiza todas as mensalidades
// (atualizacao em lote, chamada antes das consultas); com $mensalidadeId,
// apenas aquela (usado apos registrar um pagamento). So grava quando o
// status realmente muda.
//
// Atua no banco inteiro de proposito quando chamada em lote: a regra e a
// mesma para todas as academias e e uma unica UPDATE, sem expor dados de
// ninguem.
function recalcularStatusMensalidades(?int $mensalidadeId = null): void
{
    // Subconsulta correlacionada (uma soma por mensalidade, pelo indice de
    // pagamentos.mensalidade_id): com $mensalidadeId informado, a UPDATE so
    // le e trava aquela mensalidade e os pagamentos dela.
    $novoStatus = "CASE
            WHEN " . SQL_TOTAL_PAGO_MENSALIDADE . " >= m.valor THEN 'em_dia'
            WHEN m.data_vencimento < CURDATE() THEN 'vencida'
            ELSE 'pendente'
        END";

    $sql = "UPDATE mensalidades m
            SET m.status = $novoStatus
            WHERE m.status <> 'cancelada'
              AND m.status <> $novoStatus";
    $params = [];

    if ($mensalidadeId !== null) {
        $sql .= ' AND m.id = ?';
        $params[] = $mensalidadeId;
    }

    getConexao()->prepare($sql)->execute($params);
}

// Mantem o campo `status` coerente com a data atual sem exigir job
// externo (schema.sql documenta essa necessidade de recalculo). Nome
// mantido porque e chamada por varias consultas do sistema.
function atualizarMensalidadesVencidas(): void
{
    recalcularStatusMensalidades();
}

// Saldo em aberto de uma linha que traga 'valor', 'status' e 'total_pago'.
// Mensalidade cancelada nao tem saldo a cobrar.
function saldoEmAbertoMensalidade(array $mensalidade): float
{
    if (($mensalidade['status'] ?? '') === 'cancelada') {
        return 0.0;
    }

    return round(max((float) $mensalidade['valor'] - (float) ($mensalidade['total_pago'] ?? 0), 0), 2);
}

function listarMensalidades(int $academiaId, ?int $alunoId, ?string $status): array
{
    atualizarMensalidadesVencidas();

    $sql = 'SELECT m.id, m.aluno_plano_id, m.valor, m.competencia, m.data_vencimento, m.status, m.data_criacao,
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

    $sql .= ' ORDER BY m.data_vencimento DESC';

    $pdo = getConexao();
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchAll();
}

function buscarMensalidadePorId(int $id, int $academiaId): ?array
{
    atualizarMensalidadesVencidas();

    $pdo = getConexao();
    $stmt = $pdo->prepare(
        'SELECT m.*, a.id AS aluno_id, a.nome_completo AS aluno_nome, p.nome AS plano_nome,
                uc.nome AS cancelado_por_nome
         FROM mensalidades m
         JOIN aluno_planos ap ON ap.id = m.aluno_plano_id
         JOIN alunos a ON a.id = ap.aluno_id
         JOIN planos p ON p.id = ap.plano_id
         LEFT JOIN usuarios uc ON uc.id = m.cancelado_por
         WHERE m.id = ? AND a.academia_id = ?
         LIMIT 1'
    );
    $stmt->execute([$id, $academiaId]);
    $mensalidade = $stmt->fetch();

    return $mensalidade ?: null;
}

function validarDadosMensalidade(?float $valor, string $competencia, string $dataVencimento): array
{
    $erros = [];

    if ($valor === null || $valor <= 0) {
        $erros[] = 'Informe um valor monetário válido (maior que zero).';
    }

    $competenciaData = DateTime::createFromFormat('Y-m', $competencia);
    if (!$competenciaData || $competenciaData->format('Y-m') !== $competencia) {
        $erros[] = 'Informe a competência (mês/ano).';
    }

    $vencimentoData = DateTime::createFromFormat('Y-m-d', $dataVencimento);
    if (!$vencimentoData || $vencimentoData->format('Y-m-d') !== $dataVencimento) {
        $erros[] = 'Data de vencimento inválida.';
    }

    return $erros;
}

function criarMensalidade(int $alunoPlanoId, int $academiaId, array $dados): array
{
    $alunoPlano = buscarAlunoPlanoPorId($alunoPlanoId, $academiaId);
    if (!$alunoPlano) {
        return ['sucesso' => false, 'erros' => ['Associação aluno/plano não encontrada.']];
    }

    $competencia = trim($dados['competencia'] ?? '');
    $dataVencimento = trim($dados['data_vencimento'] ?? '');
    $valor = parseValorMonetario($dados['valor'] ?? '');

    $erros = validarDadosMensalidade($valor, $competencia, $dataVencimento);
    if (!empty($erros)) {
        return ['sucesso' => false, 'erros' => $erros];
    }

    $competenciaSql = $competencia . '-01';

    $pdo = getConexao();

    $stmtExiste = $pdo->prepare('SELECT id FROM mensalidades WHERE aluno_plano_id = ? AND competencia = ? LIMIT 1');
    $stmtExiste->execute([$alunoPlanoId, $competenciaSql]);
    if ($stmtExiste->fetch()) {
        return ['sucesso' => false, 'erros' => ['Já existe uma mensalidade gerada para esta competência.']];
    }

    $stmt = $pdo->prepare('INSERT INTO mensalidades (aluno_plano_id, valor, competencia, data_vencimento, status) VALUES (?, ?, ?, ?, ?)');
    $stmt->execute([$alunoPlanoId, $valor, $competenciaSql, $dataVencimento, 'pendente']);
    $novoId = (int) $pdo->lastInsertId();

    // Vencimento no passado ja nasce como vencida (mesma regra de status).
    recalcularStatusMensalidades($novoId);

    return ['sucesso' => true, 'mensagem' => 'Mensalidade gerada com sucesso.', 'id' => $novoId];
}

function classeBadgeMensalidade(string $status): string
{
    return match ($status) {
        'em_dia' => 'badge-ativo',
        'vencida' => 'badge-inativo',
        'pendente' => 'badge-pendente',
        default => 'badge-neutro',
    };
}

function rotuloMensalidade(string $status): string
{
    return match ($status) {
        'em_dia' => 'Em dia',
        'vencida' => 'Vencida',
        'pendente' => 'Pendente',
        'cancelada' => 'Cancelada',
        default => ucfirst($status),
    };
}

// ============================================================
// Ciclos do plano e geracao automatica de mensalidades
// ============================================================

// Janela de dias usada para considerar uma mensalidade "proxima do
// vencimento" (alertas, dashboard, ficha do aluno). Tambem e a antecedencia
// da geracao automatica: a cobranca de um ciclo e criada ate esse numero de
// dias antes de vencer, para aparecer nos alertas de vencimento proximo.
const DIAS_ALERTA_VENCIMENTO_PROXIMO = 7;

// Duracoes (em dias) que correspondem a meses de calendario: a academia
// cobra no mesmo dia do mes, sem o vencimento "escorregar". Qualquer outra
// duracao continua contada em dias.
const CICLO_MESES_POR_DURACAO = [30 => 1, 60 => 2, 90 => 3, 180 => 6, 360 => 12, 365 => 12];

// Teto de seguranca para o calculo de ciclos (evita laco sem fim com
// dados inconsistentes).
const CICLOS_MAXIMOS = 5000;

// Inicio do ciclo $k (0 = primeiro ciclo, que comeca em $dataInicio).
// Duracao mensal: data_inicio + (k x meses), no mesmo dia do mes; se esse
// dia nao existir no mes (ex.: 31 em fevereiro), usa o ultimo dia do mes,
// sempre calculado a partir da data de inicio (o ajuste nao se acumula).
function inicioDoCiclo(DateTimeImmutable $inicio, int $duracaoDias, int $k): DateTimeImmutable
{
    $meses = CICLO_MESES_POR_DURACAO[$duracaoDias] ?? null;

    if ($meses === null) {
        return $inicio->modify('+' . ($k * $duracaoDias) . ' days');
    }

    $totalMeses = (int) $inicio->format('n') - 1 + $k * $meses;
    $ano = (int) $inicio->format('Y') + intdiv($totalMeses, 12);
    $mes = $totalMeses % 12 + 1;
    $ultimoDia = (int) (new DateTimeImmutable(sprintf('%04d-%02d-01', $ano, $mes)))->format('t');
    $dia = min((int) $inicio->format('j'), $ultimoDia);

    return new DateTimeImmutable(sprintf('%04d-%02d-%02d', $ano, $mes, $dia));
}

// Ciclos do plano, a partir do ciclo $deK, cujo inicio e <= $ate.
// Retorna [k => 'aaaa-mm-dd' (inicio do ciclo)]. E a unica implementacao
// da regra de ciclos: geracao, alertas e cicloDaData() usam esta funcao.
function ciclosDoPlano(string $dataInicio, int $duracaoDias, string $ate, int $deK = 0): array
{
    $inicio = new DateTimeImmutable($dataInicio);
    $limite = new DateTimeImmutable($ate);
    $ciclos = [];

    if ($duracaoDias <= 0) {
        return $ciclos;
    }

    for ($k = max(0, $deK); $k < CICLOS_MAXIMOS; $k++) {
        $inicioCiclo = inicioDoCiclo($inicio, $duracaoDias, $k);
        if ($inicioCiclo > $limite) {
            break;
        }
        $ciclos[$k] = $inicioCiclo->format('Y-m-d');
    }

    return $ciclos;
}

// Indice do ciclo que contem $data. Datas anteriores ao inicio do plano
// pertencem ao primeiro ciclo (k = 0).
function cicloDaData(string $dataInicio, int $duracaoDias, string $data): int
{
    $ciclos = ciclosDoPlano($dataInicio, $duracaoDias, $data);

    return empty($ciclos) ? 0 : (int) array_key_last($ciclos);
}

// Ciclo coberto por uma cobranca existente: a automatica pelo proprio
// ciclo_inicio; a manual pelo ciclo que contem o seu vencimento.
// Cobrancas canceladas tambem cobrem o ciclo (nao sao geradas de novo).
function cicloDaCobranca(array $plano, array $cobranca): int
{
    $referencia = !empty($cobranca['ciclo_inicio']) ? $cobranca['ciclo_inicio'] : $cobranca['data_vencimento'];

    return cicloDaData($plano['data_inicio'], (int) $plano['duracao_dias'], $referencia);
}

// Planos ativos (aluno_planos) de alunos ativos da academia, cada um com a
// lista das suas cobrancas (ciclo_inicio, data_vencimento). Base da geracao
// automatica e do alerta de ciclo atual sem cobranca.
function planosAtivosComCobrancas(int $academiaId): array
{
    $pdo = getConexao();
    $stmt = $pdo->prepare(
        "SELECT ap.id AS aluno_plano_id, ap.data_inicio, a.id AS aluno_id, a.nome_completo AS aluno_nome,
                p.nome AS plano_nome, p.valor AS plano_valor, p.duracao_dias
         FROM aluno_planos ap
         JOIN alunos a ON a.id = ap.aluno_id
         JOIN planos p ON p.id = ap.plano_id
         WHERE a.academia_id = ? AND ap.status = 'ativo' AND a.status = 'ativo'
         ORDER BY a.nome_completo ASC, ap.id ASC"
    );
    $stmt->execute([$academiaId]);
    $planos = [];
    foreach ($stmt->fetchAll() as $plano) {
        $plano['cobrancas'] = [];
        $planos[(int) $plano['aluno_plano_id']] = $plano;
    }

    if (empty($planos)) {
        return [];
    }

    $marcadores = implode(', ', array_fill(0, count($planos), '?'));
    $stmtCobrancas = $pdo->prepare(
        "SELECT aluno_plano_id, ciclo_inicio, data_vencimento FROM mensalidades WHERE aluno_plano_id IN ($marcadores)"
    );
    $stmtCobrancas->execute(array_keys($planos));
    foreach ($stmtCobrancas->fetchAll() as $cobranca) {
        $planos[(int) $cobranca['aluno_plano_id']]['cobrancas'][] = $cobranca;
    }

    return array_values($planos);
}

// Ciclos que ainda precisam de cobranca, segundo a regra aprovada:
// - com cobranca existente: a partir do ciclo seguinte a ultima;
// - sem nenhuma cobranca: a partir do ciclo atual (o que contem hoje);
// - se a ultima cobranca for de um ciclo futuro (lancada manualmente com
//   antecedencia), o ciclo atual ainda e verificado - nunca se volta para
//   ciclos anteriores ao atual;
// - ate o ultimo ciclo que comeca em hoje + DIAS_ALERTA_VENCIMENTO_PROXIMO;
// - ciclos ja cobertos (inclusive por cobranca cancelada) sao ignorados.
// Retorna [k => inicio do ciclo].
function ciclosSemCobranca(array $plano, ?string $hoje = null): array
{
    $hoje ??= date('Y-m-d');
    $ate = (new DateTimeImmutable($hoje))->modify('+' . DIAS_ALERTA_VENCIMENTO_PROXIMO . ' days')->format('Y-m-d');
    $duracao = (int) $plano['duracao_dias'];

    $cobertos = array_map(fn ($c) => cicloDaCobranca($plano, $c), $plano['cobrancas']);
    $cicloAtual = cicloDaData($plano['data_inicio'], $duracao, $hoje);
    $deK = empty($cobertos) ? $cicloAtual : min(max($cobertos) + 1, $cicloAtual);

    return array_diff_key(ciclosDoPlano($plano['data_inicio'], $duracao, $ate, $deK), array_flip($cobertos));
}

// Cria as cobrancas que ainda nao existem para os planos ativos da academia.
// Idempotente: o indice unico (aluno_plano_id, ciclo_inicio) impede
// duplicatas mesmo com duas execucoes simultaneas. Valor = valor atual do
// plano; vencimento = inicio do ciclo; competencia = mes do inicio do ciclo.
// Retorna a quantidade de mensalidades criadas.
function gerarMensalidadesPendentes(int $academiaId): int
{
    // Duas geracoes ao mesmo tempo (ex.: duas abas) podem, raramente, gerar
    // um deadlock no banco; nesse caso a operacao e repetida uma vez.
    for ($tentativa = 1; ; $tentativa++) {
        try {
            return gerarMensalidadesPendentesUmaVez($academiaId);
        } catch (PDOException $e) {
            if ($tentativa >= 2 || $e->getCode() !== '40001') {
                throw $e;
            }
        }
    }
}

function gerarMensalidadesPendentesUmaVez(int $academiaId): int
{
    $pdo = getConexao();
    $stmtInsere = $pdo->prepare(
        "INSERT INTO mensalidades (aluno_plano_id, valor, competencia, data_vencimento, ciclo_inicio, status)
         VALUES (?, ?, ?, ?, ?, 'pendente')
         ON DUPLICATE KEY UPDATE id = id"
    );

    // A transacao so insere (sempre na mesma ordem); o status das cobrancas
    // novas e aplicado depois do commit, uma a uma, pela regra unica.
    $novas = [];
    $pdo->beginTransaction();
    try {
        foreach (planosAtivosComCobrancas($academiaId) as $plano) {
            foreach (ciclosSemCobranca($plano) as $inicioCiclo) {
                $stmtInsere->execute([
                    $plano['aluno_plano_id'],
                    $plano['plano_valor'],
                    substr($inicioCiclo, 0, 7) . '-01',
                    $inicioCiclo,
                    $inicioCiclo,
                ]);
                if ($stmtInsere->rowCount() === 1) {
                    $novas[] = (int) $pdo->lastInsertId();
                }
            }
        }

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    foreach ($novas as $id) {
        recalcularStatusMensalidades($id);
    }

    return count($novas);
}

// Geracao automatica disparada ao abrir o dashboard, a lista de
// mensalidades e a pagina de alertas (o XAMPP nao tem agendador). Uma falha
// aqui e registrada no log e nao impede a pagina de abrir.
function executarGeracaoAutomatica(int $academiaId): int
{
    try {
        return gerarMensalidadesPendentes($academiaId);
    } catch (Throwable $e) {
        error_log('Erro na geracao automatica de mensalidades: ' . $e->getMessage());
        return 0;
    }
}

// ============================================================
// Cancelamento
// ============================================================

const MOTIVO_CANCELAMENTO_MAXIMO = 255;

// Cancela a mensalidade (admin/recepcionista - verificado na pagina).
// Nao permite cancelar mensalidade com pagamento registrado nem uma ja
// cancelada. A condicao e repetida no UPDATE para que um pagamento
// registrado ao mesmo tempo nao passe despercebido.
function cancelarMensalidade(int $id, int $academiaId, int $usuarioId, string $motivo): array
{
    $mensalidade = buscarMensalidadePorId($id, $academiaId);
    if (!$mensalidade) {
        return ['sucesso' => false, 'erros' => ['Mensalidade não encontrada.']];
    }

    if ($mensalidade['status'] === 'cancelada') {
        return ['sucesso' => false, 'erros' => ['Esta mensalidade já está cancelada.']];
    }

    $stmtPagamentos = getConexao()->prepare('SELECT COUNT(*) FROM pagamentos WHERE mensalidade_id = ?');
    $stmtPagamentos->execute([$id]);
    if ((int) $stmtPagamentos->fetchColumn() > 0) {
        return ['sucesso' => false, 'erros' => ['Não é possível cancelar uma mensalidade que já possui pagamento registrado.']];
    }

    $motivo = trim($motivo);
    if (mb_strlen($motivo) < 3) {
        return ['sucesso' => false, 'erros' => ['Informe o motivo do cancelamento.']];
    }
    if (mb_strlen($motivo) > MOTIVO_CANCELAMENTO_MAXIMO) {
        return ['sucesso' => false, 'erros' => ['O motivo deve ter no máximo ' . MOTIVO_CANCELAMENTO_MAXIMO . ' caracteres.']];
    }

    $stmt = getConexao()->prepare(
        "UPDATE mensalidades m
         SET m.status = 'cancelada', m.motivo_cancelamento = ?, m.data_cancelamento = NOW(), m.cancelado_por = ?
         WHERE m.id = ? AND m.status <> 'cancelada'
           AND NOT EXISTS (SELECT 1 FROM pagamentos pg WHERE pg.mensalidade_id = m.id)"
    );
    $stmt->execute([$motivo, $usuarioId, $id]);

    if ($stmt->rowCount() !== 1) {
        return ['sucesso' => false, 'erros' => ['Não é possível cancelar uma mensalidade que já possui pagamento registrado.']];
    }

    return ['sucesso' => true, 'mensagem' => 'Mensalidade cancelada.'];
}

// Origem da cobranca para exibicao.
function origemMensalidade(array $mensalidade): string
{
    return empty($mensalidade['ciclo_inicio']) ? 'Lançada manualmente' : 'Gerada automaticamente';
}
