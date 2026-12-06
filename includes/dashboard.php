<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/mensalidades.php'; // reutiliza atualizarMensalidadesVencidas()

// Consultas do dashboard gerencial.
// Cada indicador e calculado com dados reais das tabelas existentes.
// Controle de acesso as SECOES
// (financeiro, etc.) e feito na propria home.php, reaproveitando as mesmas
// regras de perfil ja usadas pelos modulos correspondentes.
//
// Multi-academia: todo indicador recebe a academia do usuario logado e e
// calculado apenas com os dados dela (JOIN ate alunos.academia_id).

// Saudacao da Home - baseada no horario do servidor, sem
// nenhum dado fixo/fictício.
// Madrugada (00h-04h59) conta como "Boa noite".
function saudacaoPorHorario(?int $hora = null): string
{
    $hora ??= (int) date('G');

    if ($hora < 5) {
        return 'Boa noite';
    }

    if ($hora < 12) {
        return 'Bom dia';
    }

    if ($hora < 18) {
        return 'Boa tarde';
    }

    return 'Boa noite';
}

function primeiroNome(string $nomeCompleto): string
{
    $partes = explode(' ', trim($nomeCompleto));

    return $partes[0];
}

// Variacao percentual real entre dois periodos, usada pelos selos de
// tendencia dos cards. Retorna null quando o periodo anterior
// e zero - evita exibir "+100%"/"∞%" sem sentido quando nao ha base de
// comparacao.
function calcularVariacaoPercentual(float $atual, float $anterior): ?float
{
    if ($anterior <= 0.0) {
        return null;
    }

    return round((($atual - $anterior) / $anterior) * 100);
}

function contarAlunosPorStatus(int $academiaId): array
{
    $pdo = getConexao();
    $stmt = $pdo->prepare('SELECT status, COUNT(*) AS total FROM alunos WHERE academia_id = ? GROUP BY status');
    $stmt->execute([$academiaId]);

    $contagem = ['total' => 0, 'ativo' => 0, 'inativo' => 0];
    foreach ($stmt->fetchAll() as $linha) {
        $contagem[$linha['status']] = (int) $linha['total'];
        $contagem['total'] += (int) $linha['total'];
    }

    return $contagem;
}

// Reaproveita atualizarMensalidadesVencidas() (includes/mensalidades.php)
// para que "vencida" reflita a data atual antes de contar - mesma logica
// ja usada por listarMensalidades()/buscarMensalidadePorId().
function contarMensalidadesPorStatus(int $academiaId): array
{
    atualizarMensalidadesVencidas();

    $pdo = getConexao();
    $stmt = $pdo->prepare(
        'SELECT m.status, COUNT(*) AS total
         FROM mensalidades m
         JOIN aluno_planos ap ON ap.id = m.aluno_plano_id
         JOIN alunos a ON a.id = ap.aluno_id
         WHERE a.academia_id = ?
         GROUP BY m.status'
    );
    $stmt->execute([$academiaId]);

    $contagem = ['pendente' => 0, 'vencida' => 0, 'em_dia' => 0, 'cancelada' => 0];
    foreach ($stmt->fetchAll() as $linha) {
        $contagem[$linha['status']] = (int) $linha['total'];
    }

    return $contagem;
}

// Soma dos pagamentos da academia em um mes. $deslocamentoMeses = 0 para o
// mes corrente, 1 para o mes anterior.
function somarPagamentosDoMes(int $academiaId, int $deslocamentoMeses): float
{
    $pdo = getConexao();
    $stmt = $pdo->prepare(
        "SELECT COALESCE(SUM(pg.valor_pago), 0) AS total
         FROM pagamentos pg
         JOIN mensalidades m ON m.id = pg.mensalidade_id
         JOIN aluno_planos ap ON ap.id = m.aluno_plano_id
         JOIN alunos a ON a.id = ap.aluno_id
         WHERE a.academia_id = ?
           AND DATE_FORMAT(pg.data_pagamento, '%Y-%m') = DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL ? MONTH), '%Y-%m')"
    );
    $stmt->bindValue(1, $academiaId, PDO::PARAM_INT);
    $stmt->bindValue(2, $deslocamentoMeses, PDO::PARAM_INT);
    $stmt->execute();

    return round((float) $stmt->fetchColumn(), 2);
}

// Periodo considerado: MES CORRENTE (dia 1 ao ultimo dia do mes atual),
// com base em pagamentos.data_pagamento.
function valorRecebidoNoMesAtual(int $academiaId): float
{
    return somarPagamentosDoMes($academiaId, 0);
}

// Mesmo criterio de valorRecebidoNoMesAtual(), referente ao mes anterior
// ao atual - usado apenas para calcular a variacao percentual real
// exibida no card de indicador. Nunca usado isoladamente como
// indicador principal.
function valorRecebidoNoMesAnterior(int $academiaId): float
{
    return somarPagamentosDoMes($academiaId, 1);
}

function contarTreinosAtivos(int $academiaId): int
{
    $pdo = getConexao();
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM treinos t
         JOIN alunos a ON a.id = t.aluno_id
         WHERE t.status = 'ativo' AND a.academia_id = ?"
    );
    $stmt->execute([$academiaId]);

    return (int) $stmt->fetchColumn();
}

function contarAvaliacoesFisicas(int $academiaId): int
{
    $pdo = getConexao();
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM avaliacoes_fisicas av
         JOIN alunos a ON a.id = av.aluno_id
         WHERE a.academia_id = ?'
    );
    $stmt->execute([$academiaId]);

    return (int) $stmt->fetchColumn();
}

// Entradas registradas em um mes. $deslocamentoMeses = 0 para o mes
// corrente, 1 para o mes anterior.
function contarFrequenciaDoMes(int $academiaId, int $deslocamentoMeses): int
{
    $pdo = getConexao();
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM frequencia f
         JOIN alunos a ON a.id = f.aluno_id
         WHERE a.academia_id = ?
           AND DATE_FORMAT(f.data_hora_entrada, '%Y-%m') = DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL ? MONTH), '%Y-%m')"
    );
    $stmt->bindValue(1, $academiaId, PDO::PARAM_INT);
    $stmt->bindValue(2, $deslocamentoMeses, PDO::PARAM_INT);
    $stmt->execute();

    return (int) $stmt->fetchColumn();
}

// Mesmo criterio de periodo de valorRecebidoNoMesAtual() (mes corrente).
function contarFrequenciaNoMesAtual(int $academiaId): int
{
    return contarFrequenciaDoMes($academiaId, 0);
}

// Mesmo criterio de contarFrequenciaNoMesAtual(), mes anterior - usado
// so para a variacao percentual real do card.
function contarFrequenciaNoMesAnterior(int $academiaId): int
{
    return contarFrequenciaDoMes($academiaId, 1);
}

// Novos alunos cadastrados no mes atual ou anterior (usa alunos.data_cadastro,
// ja existente). Base do card "Novos alunos" e de sua variacao percentual
//.
function contarNovosAlunosNoMes(int $academiaId, string $referencia = 'atual'): int
{
    $pdo = getConexao();
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM alunos
         WHERE academia_id = ?
           AND DATE_FORMAT(data_cadastro, '%Y-%m') = DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL ? MONTH), '%Y-%m')"
    );
    $stmt->bindValue(1, $academiaId, PDO::PARAM_INT);
    $stmt->bindValue(2, $referencia === 'anterior' ? 1 : 0, PDO::PARAM_INT);
    $stmt->execute();

    return (int) $stmt->fetchColumn();
}

// Mensalidades que precisam de atencao: vencidas primeiro, depois
// pendentes, ordenadas pelo vencimento mais proximo/antigo primeiro.
function listarAlertasFinanceiros(int $academiaId, int $limite = 8): array
{
    atualizarMensalidadesVencidas();

    $pdo = getConexao();
    $stmt = $pdo->prepare(
        "SELECT m.id, m.valor, m.competencia, m.data_vencimento, m.status,
                " . SQL_TOTAL_PAGO_MENSALIDADE . " AS total_pago,
                a.nome_completo AS aluno_nome
         FROM mensalidades m
         JOIN aluno_planos ap ON ap.id = m.aluno_plano_id
         JOIN alunos a ON a.id = ap.aluno_id
         WHERE m.status IN ('pendente', 'vencida') AND a.academia_id = ?
         ORDER BY (m.status = 'vencida') DESC, m.data_vencimento ASC
         LIMIT ?"
    );
    $stmt->bindValue(1, $academiaId, PDO::PARAM_INT);
    $stmt->bindValue(2, $limite, PDO::PARAM_INT);
    $stmt->execute();

    return $stmt->fetchAll();
}

function listarFrequenciaRecente(int $academiaId, int $limite = 8): array
{
    $pdo = getConexao();
    $stmt = $pdo->prepare(
        'SELECT f.id, f.data_hora_entrada, a.nome_completo AS aluno_nome, u.nome AS registrado_por_nome
         FROM frequencia f
         JOIN alunos a ON a.id = f.aluno_id
         LEFT JOIN usuarios u ON u.id = f.registrado_por
         WHERE a.academia_id = ?
         ORDER BY f.data_hora_entrada DESC, f.id DESC
         LIMIT ?'
    );
    $stmt->bindValue(1, $academiaId, PDO::PARAM_INT);
    $stmt->bindValue(2, $limite, PDO::PARAM_INT);
    $stmt->execute();

    return $stmt->fetchAll();
}

// Ordenado por id (nao por data_criacao) pelo mesmo motivo documentado em
// listarTreinosDoAluno() (includes/treinos.php): data_criacao tem precisao
// de segundos e o id e sempre monotonico.
function listarTreinosRecentes(int $academiaId, int $limite = 8): array
{
    $pdo = getConexao();
    $stmt = $pdo->prepare(
        'SELECT t.id, t.nome, t.status, t.data_criacao,
                a.nome_completo AS aluno_nome, u.nome AS instrutor_nome
         FROM treinos t
         JOIN alunos a ON a.id = t.aluno_id
         JOIN usuarios u ON u.id = t.instrutor_id
         WHERE a.academia_id = ?
         ORDER BY t.id DESC
         LIMIT ?'
    );
    $stmt->bindValue(1, $academiaId, PDO::PARAM_INT);
    $stmt->bindValue(2, $limite, PDO::PARAM_INT);
    $stmt->execute();

    return $stmt->fetchAll();
}

function listarAvaliacoesRecentes(int $academiaId, int $limite = 8): array
{
    $pdo = getConexao();
    $stmt = $pdo->prepare(
        'SELECT av.id, av.data_avaliacao, av.peso, av.altura, av.imc, av.percentual_gordura,
                a.nome_completo AS aluno_nome
         FROM avaliacoes_fisicas av
         JOIN alunos a ON a.id = av.aluno_id
         WHERE a.academia_id = ?
         ORDER BY av.data_avaliacao DESC, av.id DESC
         LIMIT ?'
    );
    $stmt->bindValue(1, $academiaId, PDO::PARAM_INT);
    $stmt->bindValue(2, $limite, PDO::PARAM_INT);
    $stmt->execute();

    return $stmt->fetchAll();
}
