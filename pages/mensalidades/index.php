<?php

require_once __DIR__ . '/../../includes/layout.php';
require_once __DIR__ . '/../../includes/mensalidades.php';

// Financeiro e visivel apenas a admin/recepcionista.
exigirPerfil(['admin', 'recepcionista']);

$academiaId = academiaAtualId();

$usuarioLogado = usuarioAtual();
$statusFiltro = $_GET['status'] ?? '';

// Cria as cobrancas dos ciclos que ainda nao foram cobrados (idempotente).
$geradasAgora = executarGeracaoAutomatica($academiaId);

try {
    $mensalidades = listarMensalidades($academiaId, null, $statusFiltro !== '' ? $statusFiltro : null);
    $erroCarregamento = null;
} catch (Throwable $e) {
    error_log('Erro ao listar mensalidades: ' . $e->getMessage());
    $mensalidades = [];
    $erroCarregamento = 'Não foi possível carregar as mensalidades. Tente novamente mais tarde.';
}

$mensagemSucesso = $_SESSION['flash_sucesso'] ?? null;
unset($_SESSION['flash_sucesso']);

$mensagemErro = $_SESSION['flash_erro'] ?? null;
unset($_SESSION['flash_erro']);

iniciarLayout('Mensalidades', $usuarioLogado, 'mensalidades', 'conteudo conteudo-larga');
?>
    <div class="cabecalho-pagina">
        <h2>Mensalidades</h2>
        <form method="POST" action="/evfit/pages/mensalidades/gerar.php" class="form-inline">
            <?= campoCsrf() ?>
            <button type="submit" class="btn-outline-laranja">Gerar mensalidades pendentes</button>
        </form>
    </div>
    <p class="nota mt-0">As cobranças de cada ciclo dos planos ativos são geradas automaticamente até <?= DIAS_ALERTA_VENCIMENTO_PROXIMO ?> dias antes do vencimento. Mensalidades avulsas podem ser lançadas pela página de plano do aluno.</p>

    <?php if ($geradasAgora > 0): ?>
        <div class="alerta alerta-info"><?= $geradasAgora === 1 ? '1 mensalidade foi gerada automaticamente.' : $geradasAgora . ' mensalidades foram geradas automaticamente.' ?></div>
    <?php endif; ?>

    <?php if ($mensagemSucesso): ?>
        <div class="alerta alerta-sucesso"><?= htmlspecialchars($mensagemSucesso, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>
    <?php if ($mensagemErro): ?>
        <div class="alerta alerta-erro"><?= htmlspecialchars($mensagemErro, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>
    <?php if ($erroCarregamento): ?>
        <div class="alerta alerta-erro"><?= htmlspecialchars($erroCarregamento, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <form method="GET" action="/evfit/pages/mensalidades/index.php" class="form-busca">
        <div class="campo">
            <label for="status">Status</label>
            <select id="status" name="status">
                <option value="">Todos</option>
                <option value="pendente" <?= $statusFiltro === 'pendente' ? 'selected' : '' ?>>Pendente</option>
                <option value="vencida" <?= $statusFiltro === 'vencida' ? 'selected' : '' ?>>Vencida</option>
                <option value="em_dia" <?= $statusFiltro === 'em_dia' ? 'selected' : '' ?>>Em dia</option>
                <option value="cancelada" <?= $statusFiltro === 'cancelada' ? 'selected' : '' ?>>Cancelada</option>
            </select>
        </div>
        <div class="campo">
            <button type="submit" class="btn-primario">Filtrar</button>
        </div>
        <?php if ($statusFiltro !== ''): ?>
            <div class="campo">
                <a href="/evfit/pages/mensalidades/index.php" class="link-acao">Limpar filtro</a>
            </div>
        <?php endif; ?>
    </form>

    <?php if (empty($mensalidades)): ?>
        <div class="estado-vazio">
            <div class="estado-vazio-icone"><?= icone('card') ?></div>
            <h3>Nenhuma mensalidade encontrada</h3>
            <p><?= $statusFiltro !== '' ? 'Ajuste o filtro de status para ver outras mensalidades.' : 'Mensalidades geradas a partir dos planos dos alunos aparecerão aqui.' ?></p>
        </div>
    <?php else: ?>
    <div class="tabela-wrapper">
        <table class="tabela">
            <thead>
            <tr>
                <th>Aluno</th>
                <th>Plano</th>
                <th>Competência</th>
                <th>Vencimento</th>
                <th>Valor</th>
                <th>Status</th>
                <th>Ações</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($mensalidades as $m): ?>
                <tr>
                    <td><?= htmlspecialchars($m['aluno_nome'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= htmlspecialchars($m['plano_nome'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= htmlspecialchars(formatarCompetencia($m['competencia']), ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= htmlspecialchars(formatarData($m['data_vencimento']), ENT_QUOTES, 'UTF-8') ?></td>
                    <td>R$ <?= number_format((float) $m['valor'], 2, ',', '.') ?></td>
                    <td>
                        <span class="badge <?= classeBadgeMensalidade($m['status']) ?>"><?= rotuloMensalidade($m['status']) ?></span>
                    </td>
                    <td class="acoes">
                        <a href="/evfit/pages/mensalidades/visualizar.php?id=<?= (int) $m['id'] ?>" class="link-acao">Ver</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
<?php finalizarLayout(); ?>
