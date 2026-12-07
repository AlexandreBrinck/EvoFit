<?php

require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/dashboard.php';
require_once __DIR__ . '/../includes/alertas.php';

// Dashboard gerencial. Acessivel a qualquer usuario
// autenticado - as secoes/links sensiveis (financeiro, exercicios) usam as
// MESMAS regras de perfil ja aplicadas aos modulos correspondentes
// (nenhuma estrutura de permissao nova foi criada para esta pagina).
exigirLogin();

$academiaId = academiaAtualId();

// Mantem as cobrancas dos planos em dia antes de calcular os indicadores
// (geracao automatica de mensalidades, idempotente).
executarGeracaoAutomatica($academiaId);

$usuario = usuarioAtual();
$podeVerFinanceiro = in_array($usuario['perfil'], ['admin', 'recepcionista'], true);
$podeGerenciarExercicios = in_array($usuario['perfil'], ['admin', 'instrutor'], true);

try {
    $alunosPorStatus = contarAlunosPorStatus($academiaId);
    $treinosAtivos = contarTreinosAtivos($academiaId);
    $totalAvaliacoes = contarAvaliacoesFisicas($academiaId);
    $frequenciaNoMes = contarFrequenciaNoMesAtual($academiaId);
    $frequenciaRecente = listarFrequenciaRecente($academiaId);
    $treinosRecentes = listarTreinosRecentes($academiaId);
    $avaliacoesRecentes = listarAvaliacoesRecentes($academiaId);
    $erroCarregamento = null;
} catch (Throwable $e) {
    error_log('Erro ao carregar indicadores do dashboard: ' . $e->getMessage());
    $alunosPorStatus = ['total' => 0, 'ativo' => 0, 'inativo' => 0];
    $treinosAtivos = 0;
    $totalAvaliacoes = 0;
    $frequenciaNoMes = 0;
    $frequenciaRecente = [];
    $treinosRecentes = [];
    $avaliacoesRecentes = [];
    $erroCarregamento = 'Não foi possível carregar todos os indicadores do dashboard. Tente novamente mais tarde.';
}

// Tendencias reais - comparam o mes atual com o mes anterior
// usando as mesmas tabelas ja consultadas acima. Se a consulta falhar,
// o selo de tendencia simplesmente nao aparece (calcularVariacaoPercentual
// retorna null quando nao ha base de comparacao) - nunca um numero
// inventado.
$novosAlunosMes = 0;
$variacaoNovosAlunos = null;
$variacaoFrequencia = null;
try {
    $novosAlunosMes = contarNovosAlunosNoMes($academiaId, 'atual');
    $novosAlunosMesAnterior = contarNovosAlunosNoMes($academiaId, 'anterior');
    $variacaoNovosAlunos = calcularVariacaoPercentual((float) $novosAlunosMes, (float) $novosAlunosMesAnterior);

    $frequenciaMesAnterior = contarFrequenciaNoMesAnterior($academiaId);
    $variacaoFrequencia = calcularVariacaoPercentual((float) $frequenciaNoMes, (float) $frequenciaMesAnterior);
} catch (Throwable $e) {
    error_log('Erro ao carregar tendencias do dashboard: ' . $e->getMessage());
}

// Mensalidades pendentes continuam no card Financeiro (informacao unica,
// nao duplicada em nenhum outro lugar do Dashboard). "Vencidas" NAO entra
// mais aqui - esta disponivel apenas na secao Alertas logo abaixo, para
// evitar a mesma informacao em dois lugares sem remover
// nenhuma informacao (o numero continua acessivel, so que em um unico
// lugar).
$mensalidadesPendentes = 0;
$valorRecebidoMes = 0.0;
$alertasFinanceiros = [];
$variacaoValorRecebido = null;

if ($podeVerFinanceiro) {
    try {
        $mensalidadesPendentes = contarMensalidadesPorStatus($academiaId)['pendente'];
        $valorRecebidoMes = valorRecebidoNoMesAtual($academiaId);
        $alertasFinanceiros = listarAlertasFinanceiros($academiaId);
        $variacaoValorRecebido = calcularVariacaoPercentual($valorRecebidoMes, valorRecebidoNoMesAnterior($academiaId));
    } catch (Throwable $e) {
        error_log('Erro ao carregar indicadores financeiros do dashboard: ' . $e->getMessage());
        $erroCarregamento = 'Não foi possível carregar todos os indicadores do dashboard. Tente novamente mais tarde.';
    }
}

$referenciaMesAtual = date('m/Y');

// Resumo compacto de alertas. Reaproveita exatamente as mesmas
// funcoes de includes/alertas.php usadas por pages/alertas/index.php -
// nenhuma consulta e duplicada entre as duas paginas. As contagens
// financeiras so sao calculadas quando o perfil tem permissao financeira
// (mesmo padrao $podeVerFinanceiro usado no restante desta pagina).
$resumoAlertas = ['vencidas' => 0, 'proximas' => 0, 'treinos_sem_exercicios' => 0];
try {
    $resumoAlertas['treinos_sem_exercicios'] = count(buscarTreinosAtivosSemExercicios($academiaId));
    if ($podeVerFinanceiro) {
        $resumoAlertas['vencidas'] = count(buscarMensalidadesVencidas($academiaId));
        $resumoAlertas['proximas'] = count(buscarMensalidadesProximasVencimento($academiaId));
    }
} catch (Throwable $e) {
    error_log('Erro ao carregar resumo de alertas do dashboard: ' . $e->getMessage());
}

$mensagemSucesso = $_SESSION['flash_sucesso'] ?? null;
unset($_SESSION['flash_sucesso']);
$mensagemErro = $_SESSION['flash_erro'] ?? null;
unset($_SESSION['flash_erro']);

iniciarLayout('Dashboard', $usuario, 'dashboard', 'conteudo conteudo-larga');
?>
    <section class="dashboard-hero">
        <h1 data-reveal><?= htmlspecialchars(saudacaoPorHorario(), ENT_QUOTES, 'UTF-8') ?>, <?= htmlspecialchars(primeiroNome($usuario['nome']), ENT_QUOTES, 'UTF-8') ?>.</h1>
        <p class="dashboard-hero-sub" data-reveal data-reveal-atraso="120">Tenha uma visão completa da sua academia, com dados atualizados em tempo real.</p>
    </section>

    <?php if ($mensagemSucesso): ?>
        <div class="alerta alerta-sucesso"><?= htmlspecialchars($mensagemSucesso, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>
    <?php if ($mensagemErro): ?>
        <div class="alerta alerta-erro"><?= htmlspecialchars($mensagemErro, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>
    <?php if ($erroCarregamento): ?>
        <div class="alerta alerta-erro"><?= htmlspecialchars($erroCarregamento, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <h3 class="dashboard-secao-titulo"><?= icone('bell') ?> Alertas</h3>
    <div class="dashboard-cards" data-reveal>
        <?php if ($podeVerFinanceiro): ?>
            <div class="stat-card stat-card-alerta">
                <div class="stat-card-icone"><?= icone('alert-triangle') ?></div>
                <div class="stat-valor" data-contador data-valor-final="<?= (int) $resumoAlertas['vencidas'] ?>"><?= (int) $resumoAlertas['vencidas'] ?></div>
                <div class="stat-rotulo">Mensalidades vencidas</div>
            </div>
            <div class="stat-card stat-card-aviso">
                <div class="stat-card-icone"><?= icone('clock') ?></div>
                <div class="stat-valor" data-contador data-valor-final="<?= (int) $resumoAlertas['proximas'] ?>"><?= (int) $resumoAlertas['proximas'] ?></div>
                <div class="stat-rotulo">Próximas do vencimento (<?= DIAS_ALERTA_VENCIMENTO_PROXIMO ?> dias)</div>
            </div>
        <?php endif; ?>
        <div class="stat-card stat-card-neutro">
            <div class="stat-card-icone"><?= icone('activity') ?></div>
            <div class="stat-valor" data-contador data-valor-final="<?= (int) $resumoAlertas['treinos_sem_exercicios'] ?>"><?= (int) $resumoAlertas['treinos_sem_exercicios'] ?></div>
            <div class="stat-rotulo">Treinos sem exercícios cadastrados</div>
        </div>
    </div>
    <p class="acoes-form" style="margin-top:14px;">
        <a href="/evfit/pages/alertas/index.php" class="btn-outline-laranja">Ver todos os alertas</a>
    </p>

    <h3 class="dashboard-secao-titulo"><?= icone('users') ?> Alunos</h3>
    <div class="dashboard-cards" data-reveal data-reveal-atraso="60">
        <div class="stat-card">
            <div class="stat-card-icone"><?= icone('users') ?></div>
            <div class="stat-valor" data-contador data-valor-final="<?= (int) $alunosPorStatus['total'] ?>"><?= (int) $alunosPorStatus['total'] ?></div>
            <div class="stat-rotulo">Total de alunos</div>
        </div>
        <div class="stat-card">
            <div class="stat-card-icone"><?= icone('check-circle') ?></div>
            <div class="stat-valor" data-contador data-valor-final="<?= (int) $alunosPorStatus['ativo'] ?>"><?= (int) $alunosPorStatus['ativo'] ?></div>
            <div class="stat-rotulo">Alunos ativos</div>
        </div>
        <div class="stat-card">
            <div class="stat-card-icone"><?= icone('users') ?></div>
            <div class="stat-valor" data-contador data-valor-final="<?= (int) $alunosPorStatus['inativo'] ?>"><?= (int) $alunosPorStatus['inativo'] ?></div>
            <div class="stat-rotulo">Alunos inativos</div>
        </div>
        <div class="stat-card">
            <div class="stat-card-icone"><?= icone('check-circle') ?></div>
            <div class="stat-valor" data-contador data-valor-final="<?= (int) $novosAlunosMes ?>"><?= (int) $novosAlunosMes ?></div>
            <div class="stat-rotulo">Novos alunos em <?= htmlspecialchars($referenciaMesAtual, ENT_QUOTES, 'UTF-8') ?></div>
            <?php if ($variacaoNovosAlunos !== null): ?>
                <span class="stat-tendencia <?= $variacaoNovosAlunos >= 0 ? 'positiva' : 'negativa' ?>">
                    <?= icone($variacaoNovosAlunos >= 0 ? 'bar-chart' : 'activity', 14) ?>
                    <?= $variacaoNovosAlunos >= 0 ? '+' : '' ?><?= (int) $variacaoNovosAlunos ?>% vs. mês anterior
                </span>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($podeVerFinanceiro): ?>
    <h3 class="dashboard-secao-titulo"><?= icone('dollar') ?> Financeiro</h3>
    <div class="dashboard-cards" data-reveal data-reveal-atraso="120">
        <div class="stat-card stat-card-aviso">
            <div class="stat-card-icone"><?= icone('card') ?></div>
            <div class="stat-valor" data-contador data-valor-final="<?= (int) $mensalidadesPendentes ?>"><?= (int) $mensalidadesPendentes ?></div>
            <div class="stat-rotulo">Mensalidades pendentes</div>
        </div>
        <div class="stat-card">
            <div class="stat-card-icone"><?= icone('dollar') ?></div>
            <div class="stat-valor" data-contador data-valor-final="<?= $valorRecebidoMes ?>" data-decimais="2" data-prefixo="R$ ">R$ <?= number_format($valorRecebidoMes, 2, ',', '.') ?></div>
            <div class="stat-rotulo">Valor recebido em <?= htmlspecialchars($referenciaMesAtual, ENT_QUOTES, 'UTF-8') ?></div>
            <?php if ($variacaoValorRecebido !== null): ?>
                <span class="stat-tendencia <?= $variacaoValorRecebido >= 0 ? 'positiva' : 'negativa' ?>">
                    <?= icone($variacaoValorRecebido >= 0 ? 'bar-chart' : 'activity', 14) ?>
                    <?= $variacaoValorRecebido >= 0 ? '+' : '' ?><?= (int) $variacaoValorRecebido ?>% vs. mês anterior
                </span>
            <?php endif; ?>
        </div>
    </div>
    <p class="nota">As mensalidades vencidas estão detalhadas na seção Alertas, acima.</p>
    <?php endif; ?>

    <h3 class="dashboard-secao-titulo"><?= icone('activity') ?> Treinos, avaliações e frequência</h3>
    <div class="dashboard-cards" data-reveal data-reveal-atraso="180">
        <div class="stat-card">
            <div class="stat-card-icone"><?= icone('activity') ?></div>
            <div class="stat-valor" data-contador data-valor-final="<?= (int) $treinosAtivos ?>"><?= (int) $treinosAtivos ?></div>
            <div class="stat-rotulo">Treinos ativos</div>
        </div>
        <div class="stat-card">
            <div class="stat-card-icone"><?= icone('bar-chart') ?></div>
            <div class="stat-valor" data-contador data-valor-final="<?= (int) $totalAvaliacoes ?>"><?= (int) $totalAvaliacoes ?></div>
            <div class="stat-rotulo">Avaliações físicas cadastradas</div>
        </div>
        <div class="stat-card">
            <div class="stat-card-icone"><?= icone('clock') ?></div>
            <div class="stat-valor" data-contador data-valor-final="<?= (int) $frequenciaNoMes ?>"><?= (int) $frequenciaNoMes ?></div>
            <div class="stat-rotulo">Registros de frequência em <?= htmlspecialchars($referenciaMesAtual, ENT_QUOTES, 'UTF-8') ?></div>
            <?php if ($variacaoFrequencia !== null): ?>
                <span class="stat-tendencia <?= $variacaoFrequencia >= 0 ? 'positiva' : 'negativa' ?>">
                    <?= icone($variacaoFrequencia >= 0 ? 'bar-chart' : 'activity', 14) ?>
                    <?= $variacaoFrequencia >= 0 ? '+' : '' ?><?= (int) $variacaoFrequencia ?>% vs. mês anterior
                </span>
            <?php endif; ?>
        </div>
    </div>

    <section class="dashboard-ecossistema">
        <h2 data-reveal>Gestão completa. Em um só lugar.</h2>
        <p class="dashboard-hero-sub" data-reveal data-reveal-atraso="80">O EvoFit centraliza os principais processos da academia para transformar informações dispersas em uma experiência de gestão simples, organizada e inteligente.</p>
        <div class="ecossistema-grid">
            <a href="/evfit/pages/alunos/index.php" class="ecossistema-item ecossistema-item-grande" data-reveal data-reveal-atraso="0">
                <div class="ecossistema-item-icone"><?= icone('users') ?></div>
                <h3>Alunos</h3>
                <p>Cadastro completo, situação financeira, treinos e evolução em um só lugar.</p>
            </a>
            <?php if ($podeVerFinanceiro): ?>
                <a href="/evfit/pages/mensalidades/index.php" class="ecossistema-item ecossistema-item-grande" data-reveal data-reveal-atraso="60">
                    <div class="ecossistema-item-icone"><?= icone('dollar') ?></div>
                    <h3>Financeiro</h3>
                    <p>Planos, mensalidades e pagamentos com alertas de vencimento automáticos.</p>
                </a>
            <?php endif; ?>
            <a href="/evfit/pages/alunos/index.php" class="ecossistema-item" data-reveal data-reveal-atraso="100">
                <div class="ecossistema-item-icone"><?= icone('activity') ?></div>
                <h3>Treinos</h3>
                <p>Treino atual e histórico completo de cada aluno.</p>
            </a>
            <a href="/evfit/pages/alunos/index.php" class="ecossistema-item" data-reveal data-reveal-atraso="140">
                <div class="ecossistema-item-icone"><?= icone('bar-chart') ?></div>
                <h3>Avaliações</h3>
                <p>Medidas, IMC e evolução física a cada nova avaliação.</p>
            </a>
            <a href="/evfit/pages/frequencia/geral.php" class="ecossistema-item" data-reveal data-reveal-atraso="180">
                <div class="ecossistema-item-icone"><?= icone('clock') ?></div>
                <h3>Frequência</h3>
                <p>Registro de entrada e acompanhamento de presença.</p>
            </a>
            <a href="/evfit/pages/relatorios/index.php" class="ecossistema-item" data-reveal data-reveal-atraso="220">
                <div class="ecossistema-item-icone"><?= icone('file-text') ?></div>
                <h3>Relatórios</h3>
                <p>Visão consolidada de alunos, financeiro, treinos e frequência.</p>
            </a>
        </div>
    </section>

    <section class="dashboard-fluxo">
        <h2 data-reveal>Como o EvoFit funciona</h2>
        <div class="fluxo-linha" data-reveal>
            <div class="fluxo-no"><?= icone('users') ?><span>Aluno</span></div>
            <div class="fluxo-conector"></div>
            <div class="fluxo-no"><?= icone('clipboard') ?><span>Plano</span></div>
            <div class="fluxo-conector"></div>
            <div class="fluxo-no"><?= icone('card') ?><span>Mensalidade</span></div>
            <div class="fluxo-conector"></div>
            <div class="fluxo-no"><?= icone('dollar') ?><span>Pagamento</span></div>
        </div>
        <div class="fluxo-linha" data-reveal data-reveal-atraso="120">
            <div class="fluxo-no"><?= icone('users') ?><span>Aluno</span></div>
            <div class="fluxo-conector"></div>
            <div class="fluxo-no"><?= icone('activity') ?><span>Treino</span></div>
            <div class="fluxo-conector"></div>
            <div class="fluxo-no"><?= icone('clock') ?><span>Frequência</span></div>
            <div class="fluxo-conector"></div>
            <div class="fluxo-no"><?= icone('bar-chart') ?><span>Avaliação</span></div>
            <div class="fluxo-conector"></div>
            <div class="fluxo-no"><?= icone('check-circle') ?><span>Evolução</span></div>
        </div>
    </section>

    <h3 class="dashboard-secao-titulo">Links rápidos</h3>
    <div class="links-rapidos">
        <a href="/evfit/pages/alunos/index.php" class="btn-outline-laranja">Alunos</a>
        <?php if ($podeVerFinanceiro): ?>
            <a href="/evfit/pages/mensalidades/index.php" class="btn-outline-laranja">Financeiro</a>
        <?php endif; ?>
        <a href="/evfit/pages/alunos/index.php" class="btn-outline-laranja">Treinos</a>
        <?php if ($podeGerenciarExercicios): ?>
            <a href="/evfit/pages/exercicios/index.php" class="btn-outline-laranja">Exercícios</a>
        <?php endif; ?>
        <a href="/evfit/pages/alunos/index.php" class="btn-outline-laranja">Avaliações</a>
        <a href="/evfit/pages/frequencia/geral.php" class="btn-outline-laranja">Frequência</a>
        <a href="/evfit/pages/relatorios/index.php" class="btn-outline-laranja">Relatórios</a>
    </div>
    <p class="nota">Treinos e avaliações são acessados a partir do cadastro de cada aluno.</p>

    <?php if ($podeVerFinanceiro): ?>
    <h3 class="dashboard-secao-titulo">Alertas financeiros</h3>
    <?php if (empty($alertasFinanceiros)): ?>
        <p class="dashboard-lista-vazia">Nenhuma mensalidade pendente ou vencida no momento.</p>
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
                    <th>Status</th>
                    <th>Ações</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($alertasFinanceiros as $al): ?>
                    <tr>
                        <td><?= htmlspecialchars($al['aluno_nome'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td><?= htmlspecialchars(formatarCompetencia($al['competencia']), ENT_QUOTES, 'UTF-8') ?></td>
                        <td>R$ <?= number_format((float) $al['valor'], 2, ',', '.') ?></td>
                        <td><?= formatarMoeda(saldoEmAbertoMensalidade($al)) ?></td>
                        <td><?= htmlspecialchars(formatarData($al['data_vencimento']), ENT_QUOTES, 'UTF-8') ?></td>
                        <td><span class="badge <?= classeBadgeMensalidade($al['status']) ?>"><?= rotuloMensalidade($al['status']) ?></span></td>
                        <td class="acoes">
                            <a href="<?= htmlspecialchars(comOrigem('/evfit/pages/mensalidades/visualizar.php?id=' . (int) $al['id']), ENT_QUOTES, 'UTF-8') ?>" class="link-acao">Ver</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
    <?php endif; ?>

    <h3 class="dashboard-secao-titulo">Atividade recente</h3>

    <p class="campo-label">Frequência recente</p>
    <?php if (empty($frequenciaRecente)): ?>
        <p class="dashboard-lista-vazia">Nenhum registro de frequência ainda.</p>
    <?php else: ?>
        <div class="tabela-wrapper" style="margin-bottom:var(--sp-5);">
            <table class="tabela">
                <thead>
                <tr>
                    <th>Aluno</th>
                    <th>Data/hora</th>
                    <th>Registrado por</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($frequenciaRecente as $f): ?>
                    <tr>
                        <td><?= htmlspecialchars($f['aluno_nome'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td><?= htmlspecialchars(formatarDataHora($f['data_hora_entrada']), ENT_QUOTES, 'UTF-8') ?></td>
                        <td><?= $f['registrado_por_nome'] ? htmlspecialchars($f['registrado_por_nome'], ENT_QUOTES, 'UTF-8') : '-' ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

    <p class="campo-label">Treinos recentes</p>
    <?php if (empty($treinosRecentes)): ?>
        <p class="dashboard-lista-vazia">Nenhum treino cadastrado ainda.</p>
    <?php else: ?>
        <div class="tabela-wrapper" style="margin-bottom:var(--sp-5);">
            <table class="tabela">
                <thead>
                <tr>
                    <th>Treino</th>
                    <th>Aluno</th>
                    <th>Instrutor</th>
                    <th>Status</th>
                    <th>Criado em</th>
                    <th>Ações</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($treinosRecentes as $t): ?>
                    <tr>
                        <td><?= htmlspecialchars($t['nome'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td><?= htmlspecialchars($t['aluno_nome'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td><?= htmlspecialchars($t['instrutor_nome'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td><span class="badge <?= $t['status'] === 'ativo' ? 'badge-ativo' : 'badge-neutro' ?>"><?= $t['status'] === 'ativo' ? 'Ativo' : 'Encerrado' ?></span></td>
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

    <p class="campo-label">Avaliações recentes</p>
    <?php if (empty($avaliacoesRecentes)): ?>
        <p class="dashboard-lista-vazia">Nenhuma avaliação física cadastrada ainda.</p>
    <?php else: ?>
        <div class="tabela-wrapper">
            <table class="tabela">
                <thead>
                <tr>
                    <th>Aluno</th>
                    <th>Data</th>
                    <th>Peso</th>
                    <th>Altura</th>
                    <th>% Gordura</th>
                    <th>IMC</th>
                    <th>Ações</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($avaliacoesRecentes as $av): ?>
                    <tr>
                        <td><?= htmlspecialchars($av['aluno_nome'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td><?= htmlspecialchars(formatarData($av['data_avaliacao']), ENT_QUOTES, 'UTF-8') ?></td>
                        <td><?= number_format((float) $av['peso'], 2, ',', '.') ?> kg</td>
                        <td><?= number_format((float) $av['altura'], 2, ',', '.') ?> m</td>
                        <td><?= $av['percentual_gordura'] !== null ? number_format((float) $av['percentual_gordura'], 2, ',', '.') . '%' : '-' ?></td>
                        <td><?= number_format((float) $av['imc'], 2, ',', '.') ?></td>
                        <td class="acoes">
                            <a href="<?= htmlspecialchars(comOrigem('/evfit/pages/avaliacoes/visualizar.php?id=' . (int) $av['id']), ENT_QUOTES, 'UTF-8') ?>" class="link-acao">Ver</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
<?php finalizarLayout(); ?>
