<?php

require_once __DIR__ . '/../../includes/layout.php';
require_once __DIR__ . '/../../includes/alunos.php';
require_once __DIR__ . '/../../includes/aluno_planos.php';
require_once __DIR__ . '/../../includes/planos.php';
require_once __DIR__ . '/../../includes/mensalidades.php';

// Plano/financeiro e visivel apenas a admin/recepcionista (instrutor
// nao possui nenhuma permissao financeira).
exigirPerfil(['admin', 'recepcionista']);

$academiaId = academiaAtualId();

$usuarioLogado = usuarioAtual();
$alunoId = isset($_GET['id']) ? (int) $_GET['id'] : 0;

try {
    $aluno = buscarAlunoPorId($alunoId, $academiaId);
} catch (Throwable $e) {
    error_log('Erro ao buscar aluno: ' . $e->getMessage());
    http_response_code(500);
    die('Erro ao carregar aluno. Tente novamente mais tarde.');
}

if (!$aluno) {
    http_response_code(404);
    die('Aluno não encontrado.');
}

$erros = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $planoId = isset($_POST['plano_id']) ? (int) $_POST['plano_id'] : 0;
    $dataInicio = trim($_POST['data_inicio'] ?? '');

    try {
        $resultado = associarPlano($alunoId, $academiaId, $planoId, $dataInicio);
    } catch (Throwable $e) {
        error_log('Erro ao associar plano: ' . $e->getMessage());
        $resultado = ['sucesso' => false, 'erros' => ['Erro ao associar o plano. Tente novamente mais tarde.']];
    }

    if ($resultado['sucesso']) {
        $_SESSION['flash_sucesso'] = $resultado['mensagem'];
        header('Location: /evfit/pages/alunos/plano.php?id=' . $alunoId);
        exit;
    }

    $erros = $resultado['erros'];
}

try {
    $planoAtivo = buscarAlunoPlanoAtivo($alunoId, $academiaId);
    $historico = listarPlanosDoAluno($alunoId, $academiaId);
    $planosAtivos = array_filter(listarPlanos($academiaId), fn ($p) => $p['status'] === 'ativo');
    $mensalidadesAluno = listarMensalidades($academiaId, $alunoId, null);
} catch (Throwable $e) {
    error_log('Erro ao carregar dados de plano do aluno: ' . $e->getMessage());
    $planoAtivo = null;
    $historico = [];
    $planosAtivos = [];
    $mensalidadesAluno = [];
}

$mensagemSucesso = $_SESSION['flash_sucesso'] ?? null;
unset($_SESSION['flash_sucesso']);

iniciarLayout('Plano de ' . $aluno['nome_completo'], $usuarioLogado, 'alunos', 'conteudo conteudo-larga');
?>
    <a href="/evfit/pages/alunos/visualizar.php?id=<?= (int) $alunoId ?>" class="link-voltar"><?= icone('arrow-left') ?> Voltar ao aluno</a>
    <h2>Plano de <?= htmlspecialchars($aluno['nome_completo'], ENT_QUOTES, 'UTF-8') ?></h2>

    <?php if ($mensagemSucesso): ?>
        <div class="alerta alerta-sucesso"><?= htmlspecialchars($mensagemSucesso, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>
    <?php if (!empty($erros)): ?>
        <div class="alerta alerta-erro">
            <ul>
                <?php foreach ($erros as $erro): ?>
                    <li><?= htmlspecialchars($erro, ENT_QUOTES, 'UTF-8') ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <div class="detalhes-card">
        <h3 style="margin-top:0;">Plano atual</h3>
        <?php if ($planoAtivo): ?>
            <div class="detalhes-grid">
                <div>
                    <div class="campo-label">Plano</div>
                    <div class="campo-valor"><?= htmlspecialchars($planoAtivo['plano_nome'], ENT_QUOTES, 'UTF-8') ?></div>
                </div>
                <div>
                    <div class="campo-label">Valor</div>
                    <div class="campo-valor">R$ <?= number_format((float) $planoAtivo['plano_valor'], 2, ',', '.') ?></div>
                </div>
                <div>
                    <div class="campo-label">Início</div>
                    <div class="campo-valor"><?= htmlspecialchars(formatarData($planoAtivo['data_inicio']), ENT_QUOTES, 'UTF-8') ?></div>
                </div>
                <div>
                    <div class="campo-label">Duração do ciclo</div>
                    <div class="campo-valor"><?= (int) $planoAtivo['plano_duracao_dias'] ?> dias</div>
                </div>
            </div>
            <div class="acoes-form" style="margin-top:16px;">
                <a href="/evfit/pages/mensalidades/nova.php?aluno_plano_id=<?= (int) $planoAtivo['id'] ?>" class="btn-primario">Gerar mensalidade</a>
            </div>
        <?php else: ?>
            <p class="nota">Este aluno ainda não possui um plano ativo.</p>
        <?php endif; ?>
    </div>

    <div class="detalhes-card" style="margin-top:16px;">
        <h3 style="margin-top:0;"><?= $planoAtivo ? 'Trocar de plano' : 'Associar plano' ?></h3>
        <form method="POST" action="/evfit/pages/alunos/plano.php?id=<?= (int) $alunoId ?>" class="form-cadastro" novalidate>
            <?= campoCsrf() ?>
            <label for="plano_id">Plano *</label>
            <select id="plano_id" name="plano_id" required>
                <option value="">Selecione...</option>
                <?php foreach ($planosAtivos as $p): ?>
                    <option value="<?= (int) $p['id'] ?>">
                        <?= htmlspecialchars($p['nome'], ENT_QUOTES, 'UTF-8') ?> - R$ <?= number_format((float) $p['valor'], 2, ',', '.') ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <label for="data_inicio">Data de início *</label>
            <input type="date" id="data_inicio" name="data_inicio" required value="<?= date('Y-m-d') ?>">

            <div class="acoes-form">
                <button type="submit" class="btn-primario">
                    <?= $planoAtivo ? 'Encerrar plano atual e associar novo' : 'Associar plano' ?>
                </button>
            </div>
        </form>
    </div>

    <?php if (!empty($historico)): ?>
    <div class="tabela-wrapper" style="margin-top:16px;">
        <h3>Histórico de planos</h3>
        <table class="tabela">
            <thead>
            <tr>
                <th>Plano</th>
                <th>Início</th>
                <th>Fim</th>
                <th>Status</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($historico as $h): ?>
                <tr>
                    <td><?= htmlspecialchars($h['plano_nome'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= htmlspecialchars(formatarData($h['data_inicio']), ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= $h['data_fim'] ? htmlspecialchars(formatarData($h['data_fim']), ENT_QUOTES, 'UTF-8') : '-' ?></td>
                    <td>
                        <span class="badge <?= classeBadgeAlunoPlano($h['status']) ?>"><?= rotuloAlunoPlano($h['status']) ?></span>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>

    <?php if (!empty($mensalidadesAluno)): ?>
    <div class="tabela-wrapper" style="margin-top:16px;">
        <h3>Mensalidades deste aluno</h3>
        <table class="tabela">
            <thead>
            <tr>
                <th>Competência</th>
                <th>Vencimento</th>
                <th>Valor</th>
                <th>Status</th>
                <th>Ações</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($mensalidadesAluno as $m): ?>
                <tr>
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
