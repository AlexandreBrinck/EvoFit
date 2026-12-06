<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/mensalidades.php'; // reutiliza atualizarMensalidadesVencidas()

// Modulo de alertas internos. Area de CONSULTA apenas -
// nenhuma funcao aqui cria, edita ou exclui registros; todos os alertas
// sao CALCULADOS dinamicamente a partir das tabelas ja existentes
// (nenhuma tabela nova foi criada). Controle de acesso e feito nas
// paginas via exigirLogin()/exigirPerfil() (includes/auth.php),
// reaproveitando exatamente as mesmas regras de perfil ja usadas pelos
// modulos correspondentes (financeiro = admin/recepcionista; treinos =
// consulta liberada aos tres perfis).
//
// IMPORTANTE: este arquivo NAO substitui includes/dashboard.php::
// listarAlertasFinanceiros() (usada pela tabela "Alertas financeiros" ja
// existente no Dashboard, que mostra QUALQUER mensalidade pendente ou
// vencida). As funcoes abaixo sao mais especificas (vencida vs. proxima
// dentro de uma janela de dias) e alimentam o NOVO resumo de alertas do
// Dashboard e a nova pagina pages/alertas/index.php - ambas usam
// exatamente as mesmas funcoes deste arquivo, sem duplicar SQL entre si.
//
// Multi-academia: todo alerta e calculado apenas com os dados da academia
// informada (JOIN ate alunos.academia_id).

// DIAS_ALERTA_VENCIMENTO_PROXIMO (janela de "proxima do vencimento") fica
// em includes/mensalidades.php, pois tambem define a antecedencia da
// geracao automatica de mensalidades.

// Mensalidades vencidas. Usa o MESMO criterio ja aplicado em todo o
// sistema (atualizarMensalidadesVencidas(), includes/mensalidades.php):
// nunca compara data_vencimento < hoje diretamente - respeita pagamentos
// parciais (uma mensalidade com algum pagamento registrado nunca e
// marcada 'vencida' automaticamente) e mensalidades canceladas/em dia,
// que tem status proprio e nunca entram aqui.
function buscarMensalidadesVencidas(int $academiaId): array
{
    atualizarMensalidadesVencidas();

    $pdo = getConexao();
    $stmt = $pdo->prepare(
        "SELECT m.id, m.valor, m.competencia, m.data_vencimento, m.status,
                " . SQL_TOTAL_PAGO_MENSALIDADE . " AS total_pago,
                a.id AS aluno_id, a.nome_completo AS aluno_nome
         FROM mensalidades m
         JOIN aluno_planos ap ON ap.id = m.aluno_plano_id
         JOIN alunos a ON a.id = ap.aluno_id
         WHERE m.status = 'vencida' AND a.academia_id = ?
         ORDER BY m.data_vencimento ASC"
    );
    $stmt->execute([$academiaId]);

    return $stmt->fetchAll();
}

// Mensalidades cujo vencimento ainda NAO passou, mas esta dentro da
// janela de alerta (hoje at+ DIAS_ALERTA_VENCIMENTO_PROXIMO dias).
// Usa status = 'pendente' (nunca 'em_dia' ou 'cancelada'), ja atualizado
// pela mesma rotina usada no restante do sistema.
function buscarMensalidadesProximasVencimento(int $academiaId): array
{
    atualizarMensalidadesVencidas();

    $pdo = getConexao();
    $stmt = $pdo->prepare(
        'SELECT m.id, m.valor, m.competencia, m.data_vencimento, m.status,
                ' . SQL_TOTAL_PAGO_MENSALIDADE . ' AS total_pago,
                a.id AS aluno_id, a.nome_completo AS aluno_nome,
                DATEDIFF(m.data_vencimento, CURDATE()) AS dias_restantes
         FROM mensalidades m
         JOIN aluno_planos ap ON ap.id = m.aluno_plano_id
         JOIN alunos a ON a.id = ap.aluno_id
         WHERE m.status = \'pendente\'
           AND a.academia_id = ?
           AND m.data_vencimento BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL ? DAY)
         ORDER BY m.data_vencimento ASC'
    );
    $stmt->bindValue(1, $academiaId, PDO::PARAM_INT);
    $stmt->bindValue(2, DIAS_ALERTA_VENCIMENTO_PROXIMO, PDO::PARAM_INT);
    $stmt->execute();

    return $stmt->fetchAll();
}

// Treinos ATIVOS sem nenhum
// exercicio cadastrado em treino_exercicios - indica um cadastro
// incompleto (instrutor criou o treino mas ainda nao adicionou os
// exercicios). Dado 100% objetivo (COUNT = 0), sem limiar inventado.
// Segue a permissao de CONSULTA do modulo de treinos (liberada aos tres
// perfis - pages/treinos/index.php usa exigirLogin()).
function buscarTreinosAtivosSemExercicios(int $academiaId): array
{
    $pdo = getConexao();
    $stmt = $pdo->prepare(
        "SELECT t.id, t.nome, t.data_criacao,
                a.id AS aluno_id, a.nome_completo AS aluno_nome,
                u.nome AS instrutor_nome
         FROM treinos t
         JOIN alunos a ON a.id = t.aluno_id
         JOIN usuarios u ON u.id = t.instrutor_id
         LEFT JOIN treino_exercicios te ON te.treino_id = t.id
         WHERE t.status = 'ativo' AND te.id IS NULL AND a.academia_id = ?
         ORDER BY t.data_criacao ASC"
    );
    $stmt->execute([$academiaId]);

    return $stmt->fetchAll();
}

// "Outro alerta" 2: planos ativos de alunos ativos cujo CICLO ATUAL (o
// ciclo do plano que contem a data de hoje - ciclosDoPlano(), includes/
// mensalidades.php) nao tem nenhuma cobranca, nem manual nem automatica.
// Como a geracao automatica roda ao abrir o dashboard, a lista de
// mensalidades e esta pagina, o alerta so aparece se algo impediu a
// geracao. Planos que ainda nao comecaram ficam de fora.
// Financeiro -> segue a mesma permissao de admin/recepcionista.
function buscarPlanosAtivosSemCobrancaNoCicloAtual(int $academiaId): array
{
    $hoje = date('Y-m-d');
    $resultado = [];

    foreach (planosAtivosComCobrancas($academiaId) as $plano) {
        if ($plano['data_inicio'] > $hoje) {
            continue;
        }

        $ciclos = ciclosDoPlano($plano['data_inicio'], (int) $plano['duracao_dias'], $hoje);
        $cicloAtual = (int) array_key_last($ciclos);
        $cobertos = array_map(fn ($c) => cicloDaCobranca($plano, $c), $plano['cobrancas']);

        if (!in_array($cicloAtual, $cobertos, true)) {
            $plano['ciclo_inicio'] = $ciclos[$cicloAtual];
            $resultado[] = $plano;
        }
    }

    return $resultado;
}

// Resumo de contagens para o widget compacto do Dashboard. Reaproveita as
// mesmas funcoes de listagem acima (sem duplicar SQL) - o custo extra de
// buscar as linhas apenas para contar e irrelevante no volume atual do
// projeto (mesma decisao tomada em includes/relatorios.php).
function contarAlertas(int $academiaId): array
{
    return [
        'vencidas' => count(buscarMensalidadesVencidas($academiaId)),
        'proximas' => count(buscarMensalidadesProximasVencimento($academiaId)),
        'treinos_sem_exercicios' => count(buscarTreinosAtivosSemExercicios($academiaId)),
        'planos_sem_mensalidade' => count(buscarPlanosAtivosSemCobrancaNoCicloAtual($academiaId)),
    ];
}

// ============================================================
// Alertas de acompanhamento (paginas gerais de treinos e avaliacoes)
// ============================================================

// Intervalo maximo, em dias, entre a ultima avaliacao fisica de um aluno
// ativo e hoje, antes de ele aparecer como "reavaliacao atrasada".
const DIAS_ALERTA_REAVALIACAO = 90;

// Alunos ativos sem nenhum treino com status 'ativo'.
function buscarAlunosAtivosSemTreino(int $academiaId): array
{
    $pdo = getConexao();
    $stmt = $pdo->prepare(
        "SELECT a.id AS aluno_id, a.nome_completo AS aluno_nome, a.data_cadastro
         FROM alunos a
         WHERE a.academia_id = ? AND a.status = 'ativo'
           AND NOT EXISTS (SELECT 1 FROM treinos t WHERE t.aluno_id = a.id AND t.status = 'ativo')
         ORDER BY a.nome_completo ASC"
    );
    $stmt->execute([$academiaId]);

    return $stmt->fetchAll();
}

// Alunos ativos que nunca tiveram avaliacao fisica registrada.
function buscarAlunosAtivosNuncaAvaliados(int $academiaId): array
{
    $pdo = getConexao();
    $stmt = $pdo->prepare(
        "SELECT a.id AS aluno_id, a.nome_completo AS aluno_nome, a.data_cadastro
         FROM alunos a
         WHERE a.academia_id = ? AND a.status = 'ativo'
           AND NOT EXISTS (SELECT 1 FROM avaliacoes_fisicas av WHERE av.aluno_id = a.id)
         ORDER BY a.nome_completo ASC"
    );
    $stmt->execute([$academiaId]);

    return $stmt->fetchAll();
}

// Alunos ativos cuja avaliacao mais recente tem mais de
// DIAS_ALERTA_REAVALIACAO dias. Alunos nunca avaliados ficam de fora
// (aparecem em buscarAlunosAtivosNuncaAvaliados()).
function buscarAlunosComReavaliacaoAtrasada(int $academiaId): array
{
    $pdo = getConexao();
    $stmt = $pdo->prepare(
        "SELECT a.id AS aluno_id, a.nome_completo AS aluno_nome,
                MAX(av.data_avaliacao) AS ultima_avaliacao,
                DATEDIFF(CURDATE(), MAX(av.data_avaliacao)) AS dias_desde_ultima
         FROM alunos a
         JOIN avaliacoes_fisicas av ON av.aluno_id = a.id
         WHERE a.academia_id = ? AND a.status = 'ativo'
         GROUP BY a.id, a.nome_completo
         HAVING dias_desde_ultima > ?
         ORDER BY dias_desde_ultima DESC"
    );
    $stmt->bindValue(1, $academiaId, PDO::PARAM_INT);
    $stmt->bindValue(2, DIAS_ALERTA_REAVALIACAO, PDO::PARAM_INT);
    $stmt->execute();

    return $stmt->fetchAll();
}
