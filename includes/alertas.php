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

// Janela de dias usada para considerar uma mensalidade "proxima do
// vencimento". Dashboard e relatorios so distinguem pendente/vencida,
// sem janela de dias; aqui a janela e fixada em 7 dias.
const DIAS_ALERTA_VENCIMENTO_PROXIMO = 7;

// Mensalidades vencidas. Usa o MESMO criterio ja aplicado em todo o
// sistema (atualizarMensalidadesVencidas(), includes/mensalidades.php):
// nunca compara data_vencimento < hoje diretamente - respeita pagamentos
// parciais (uma mensalidade com algum pagamento registrado nunca e
// marcada 'vencida' automaticamente) e mensalidades canceladas/em dia,
// que tem status proprio e nunca entram aqui.
function buscarMensalidadesVencidas(): array
{
    atualizarMensalidadesVencidas();

    $pdo = getConexao();
    $stmt = $pdo->query(
        "SELECT m.id, m.valor, m.competencia, m.data_vencimento, m.status,
                a.id AS aluno_id, a.nome_completo AS aluno_nome
         FROM mensalidades m
         JOIN aluno_planos ap ON ap.id = m.aluno_plano_id
         JOIN alunos a ON a.id = ap.aluno_id
         WHERE m.status = 'vencida'
         ORDER BY m.data_vencimento ASC"
    );

    return $stmt->fetchAll();
}

// Mensalidades cujo vencimento ainda NAO passou, mas esta dentro da
// janela de alerta (hoje at+ DIAS_ALERTA_VENCIMENTO_PROXIMO dias).
// Usa status = 'pendente' (nunca 'em_dia' ou 'cancelada'), ja atualizado
// pela mesma rotina usada no restante do sistema.
function buscarMensalidadesProximasVencimento(): array
{
    atualizarMensalidadesVencidas();

    $pdo = getConexao();
    $stmt = $pdo->prepare(
        'SELECT m.id, m.valor, m.competencia, m.data_vencimento, m.status,
                a.id AS aluno_id, a.nome_completo AS aluno_nome,
                DATEDIFF(m.data_vencimento, CURDATE()) AS dias_restantes
         FROM mensalidades m
         JOIN aluno_planos ap ON ap.id = m.aluno_plano_id
         JOIN alunos a ON a.id = ap.aluno_id
         WHERE m.status = \'pendente\'
           AND m.data_vencimento BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL ? DAY)
         ORDER BY m.data_vencimento ASC'
    );
    $stmt->bindValue(1, DIAS_ALERTA_VENCIMENTO_PROXIMO, PDO::PARAM_INT);
    $stmt->execute();

    return $stmt->fetchAll();
}

// "Outro alerta" 1: treinos ATIVOS sem nenhum
// exercicio cadastrado em treino_exercicios - indica um cadastro
// incompleto (instrutor criou o treino mas ainda nao adicionou os
// exercicios). Dado 100% objetivo (COUNT = 0), sem limiar inventado.
// Segue a permissao de CONSULTA do modulo de treinos (liberada aos tres
// perfis - pages/treinos/index.php usa exigirLogin()).
function buscarTreinosAtivosSemExercicios(): array
{
    $pdo = getConexao();
    $stmt = $pdo->query(
        "SELECT t.id, t.nome, t.data_criacao,
                a.id AS aluno_id, a.nome_completo AS aluno_nome,
                u.nome AS instrutor_nome
         FROM treinos t
         JOIN alunos a ON a.id = t.aluno_id
         JOIN usuarios u ON u.id = t.instrutor_id
         LEFT JOIN treino_exercicios te ON te.treino_id = t.id
         WHERE t.status = 'ativo' AND te.id IS NULL
         ORDER BY t.data_criacao ASC"
    );

    return $stmt->fetchAll();
}

// "Outro alerta" 2: planos de aluno ATIVOS
// (aluno_planos.status = 'ativo') sem nenhuma mensalidade gerada para a
// competencia do MES ATUAL. O sistema nao gera mensalidades
// automaticamente (comentario original em includes/mensalidades.php:
// "aqui a mensalidade e criada manualmente") - este alerta sinaliza que
// a cobranca do mes ainda nao foi lancada para aquele aluno. Dado
// objetivo (ausencia de registro), sem regra de negocio inventada.
// Financeiro -> segue a mesma permissao de admin/recepcionista.
function buscarPlanosAtivosSemMensalidadeNoMes(): array
{
    $pdo = getConexao();
    $stmt = $pdo->query(
        "SELECT ap.id AS aluno_plano_id, a.id AS aluno_id, a.nome_completo AS aluno_nome,
                p.nome AS plano_nome, ap.data_inicio
         FROM aluno_planos ap
         JOIN alunos a ON a.id = ap.aluno_id
         JOIN planos p ON p.id = ap.plano_id
         LEFT JOIN mensalidades m ON m.aluno_plano_id = ap.id
             AND DATE_FORMAT(m.competencia, '%Y-%m') = DATE_FORMAT(CURDATE(), '%Y-%m')
         WHERE ap.status = 'ativo' AND m.id IS NULL
         ORDER BY a.nome_completo ASC"
    );

    return $stmt->fetchAll();
}

// Resumo de contagens para o widget compacto do Dashboard. Reaproveita as
// mesmas funcoes de listagem acima (sem duplicar SQL) - o custo extra de
// buscar as linhas apenas para contar e irrelevante no volume atual do
// projeto (mesma decisao tomada em includes/relatorios.php).
function contarAlertas(): array
{
    return [
        'vencidas' => count(buscarMensalidadesVencidas()),
        'proximas' => count(buscarMensalidadesProximasVencimento()),
        'treinos_sem_exercicios' => count(buscarTreinosAtivosSemExercicios()),
        'planos_sem_mensalidade' => count(buscarPlanosAtivosSemMensalidadeNoMes()),
    ];
}
