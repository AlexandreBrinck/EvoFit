<?php

require_once __DIR__ . '/../../includes/layout.php';
require_once __DIR__ . '/../../includes/alertas.php';

// Area de alertas: acessivel a qualquer usuario autenticado. As secoes
// financeiras (mensalidades) exigem admin/recepcionista - mesma regra do
// modulo financeiro (mensalidades/index.php, pagamentos/index.php). A
// secao de treinos segue a permissao de CONSULTA do modulo de treinos,
// que e liberada aos tres perfis (pages/treinos/index.php usa
// exigirLogin()). Nenhuma estrutura de permissao nova foi criada.
exigirLogin();

$academiaId = academiaAtualId();

$usuarioLogado = usuarioAtual();
$podeVerFinanceiro = in_array($usuarioLogado['perfil'], ['admin', 'recepcionista'], true);

$vencidas = [];
$proximas = [];
$treinosSemExercicios = [];
$planosSemMensalidade = [];
$erroCarregamento = null;

// Mantem as cobrancas em dia antes de calcular os alertas (o alerta de
// "ciclo atual sem cobranca" depende disso).
executarGeracaoAutomatica($academiaId);

try {
    if ($podeVerFinanceiro) {
        $vencidas = buscarMensalidadesVencidas($academiaId);
        $proximas = buscarMensalidadesProximasVencimento($academiaId);
        $planosSemMensalidade = buscarPlanosAtivosSemCobrancaNoCicloAtual($academiaId);
    }
    $treinosSemExercicios = buscarTreinosAtivosSemExercicios($academiaId);
} catch (Throwable $e) {
    error_log('Erro ao carregar alertas: ' . $e->getMessage());
    $erroCarregamento = 'Não foi possível carregar os alertas. Tente novamente mais tarde.';
}

$totalAlertas = count($vencidas) + count($proximas) + count($treinosSemExercicios) + count($planosSemMensalidade);

iniciarLayout('Alertas', $usuarioLogado, 'alertas', 'conteudo conteudo-larga');
?>
    <div class="cabecalho-pagina">
        <h2>Alertas</h2>
    </div>
    <p class="nota mt-0">Situações que podem precisar da sua atenção, calculadas a partir dos dados atuais.</p>

    <?php if ($erroCarregamento): ?>
        <div class="alerta alerta-erro"><?= htmlspecialchars($erroCarregamento, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <?php if ($totalAlertas === 0 && !$erroCarregamento): ?>
        <p class="dashboard-lista-vazia">Nenhum alerta no momento. Tudo em ordem.</p>
    <?php endif; ?>

    <?php if ($podeVerFinanceiro): ?>
        <h3 class="alerta-secao"><span class="alerta-severidade critico"><?= icone('alert-triangle', 16) ?></span> Mensalidades vencidas</h3>
        <?php if (empty($vencidas)): ?>
            <p class="dashboard-lista-vazia">Nenhuma mensalidade vencida no momento.</p>
        <?php else: ?>
            <div class="tabela-wrapper">
                <table class="tabela">
                    <thead>
                    <tr>
                        <th>Aluno</th>
                        <th>Competência</th>
                        <th>Valor</th>
                        <th>Saldo em aberto</th>
                        <th>Vencimento</th>
                        <th>Situação</th>
                        <th>Ações</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($vencidas as $m): ?>
                        <tr>
                            <td><?= htmlspecialchars($m['aluno_nome'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars(formatarCompetencia($m['competencia']), ENT_QUOTES, 'UTF-8') ?></td>
                            <td>R$ <?= number_format((float) $m['valor'], 2, ',', '.') ?></td>
                            <td><?= formatarMoeda(saldoEmAbertoMensalidade($m)) ?></td>
                            <td><?= htmlspecialchars(formatarData($m['data_vencimento']), ENT_QUOTES, 'UTF-8') ?></td>
                            <td><span class="badge badge-inativo">Vencida</span></td>
                            <td class="acoes">
                                <a href="<?= htmlspecialchars(comOrigem('/evfit/pages/mensalidades/visualizar.php?id=' . (int) $m['id']), ENT_QUOTES, 'UTF-8') ?>" class="link-acao">Ver</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <h3 class="alerta-secao"><span class="alerta-severidade atencao"><?= icone('clock', 16) ?></span> Próximas do vencimento (<?= DIAS_ALERTA_VENCIMENTO_PROXIMO ?> dias)</h3>
        <?php if (empty($proximas)): ?>
            <p class="dashboard-lista-vazia">Nenhuma mensalidade vence nos próximos <?= DIAS_ALERTA_VENCIMENTO_PROXIMO ?> dias.</p>
        <?php else: ?>
            <div class="tabela-wrapper">
                <table class="tabela">
                    <thead>
                    <tr>
                        <th>Aluno</th>
                        <th>Competência</th>
                        <th>Valor</th>
                        <th>Saldo em aberto</th>
                        <th>Vencimento</th>
                        <th>Dias restantes</th>
                        <th>Ações</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($proximas as $m): ?>
                        <tr>
                            <td><?= htmlspecialchars($m['aluno_nome'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars(formatarCompetencia($m['competencia']), ENT_QUOTES, 'UTF-8') ?></td>
                            <td>R$ <?= number_format((float) $m['valor'], 2, ',', '.') ?></td>
                            <td><?= formatarMoeda(saldoEmAbertoMensalidade($m)) ?></td>
                            <td><?= htmlspecialchars(formatarData($m['data_vencimento']), ENT_QUOTES, 'UTF-8') ?></td>
                            <td><span class="badge badge-pendente">
                                <?= (int) $m['dias_restantes'] === 0 ? 'Vence hoje' : 'Vence em ' . (int) $m['dias_restantes'] . ' dia(s)' ?>
                            </span></td>
                            <td class="acoes">
                                <a href="<?= htmlspecialchars(comOrigem('/evfit/pages/mensalidades/visualizar.php?id=' . (int) $m['id']), ENT_QUOTES, 'UTF-8') ?>" class="link-acao">Ver</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <h3 class="alerta-secao"><span class="alerta-severidade informativo"><?= icone('info', 16) ?></span> Planos ativos sem cobrança no ciclo atual</h3>
        <?php if (empty($planosSemMensalidade)): ?>
            <p class="dashboard-lista-vazia">Todos os planos ativos já possuem cobrança para o ciclo atual.</p>
        <?php else: ?>
            <div class="tabela-wrapper">
                <table class="tabela">
                    <thead>
                    <tr>
                        <th>Aluno</th>
                        <th>Plano</th>
                        <th>Início do plano</th>
                        <th>Ciclo atual desde</th>
                        <th>Ações</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($planosSemMensalidade as $pl): ?>
                        <tr>
                            <td><?= htmlspecialchars($pl['aluno_nome'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars($pl['plano_nome'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars(formatarData($pl['data_inicio']), ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars(formatarData($pl['ciclo_inicio']), ENT_QUOTES, 'UTF-8') ?></td>
                            <td class="acoes">
                                <a href="/evfit/pages/mensalidades/nova.php?aluno_plano_id=<?= (int) $pl['aluno_plano_id'] ?>" class="link-acao">Gerar mensalidade</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    <?php endif; ?>

    <h3 class="alerta-secao"><span class="alerta-severidade informativo"><?= icone('activity', 16) ?></span> Treinos ativos sem exercícios cadastrados</h3>
    <?php if (empty($treinosSemExercicios)): ?>
        <p class="dashboard-lista-vazia">Todos os treinos ativos já possuem exercícios cadastrados.</p>
    <?php else: ?>
        <div class="tabela-wrapper">
            <table class="tabela">
                <thead>
                <tr>
                    <th>Treino</th>
                    <th>Aluno</th>
                    <th>Instrutor</th>
                    <th>Criado em</th>
                    <th>Ações</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($treinosSemExercicios as $t): ?>
                    <tr>
                        <td><?= htmlspecialchars($t['nome'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td><?= htmlspecialchars($t['aluno_nome'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td><?= htmlspecialchars($t['instrutor_nome'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td><?= htmlspecialchars(formatarDataHora($t['data_criacao']), ENT_QUOTES, 'UTF-8') ?></td>
                        <td class="acoes">
                            <a href="<?= htmlspecialchars(comOrigem('/evfit/pages/treinos/visualizar.php?id=' . (int) $t['id']), ENT_QUOTES, 'UTF-8') ?>" class="link-acao">Ver</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
<?php finalizarLayout(); ?>
