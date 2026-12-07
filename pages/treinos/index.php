<?php

require_once __DIR__ . '/../../includes/layout.php';
require_once __DIR__ . '/../../includes/alunos.php';
require_once __DIR__ . '/../../includes/treinos.php';

// Consulta de treinos e liberada aos tres perfis.
// Cadastro/edicao ficam restritos a admin e instrutor (recepcionista
// "apenas consulta").
exigirLogin();

$academiaId = academiaAtualId();

$usuarioLogado = usuarioAtual();
$podeGerenciar = in_array($usuarioLogado['perfil'], ['admin', 'instrutor'], true);
$alunoId = isset($_GET['aluno_id']) ? (int) $_GET['aluno_id'] : 0;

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

try {
    $treinoAtivo = buscarTreinoAtivoDoAluno($alunoId, $academiaId);
    $historico = listarTreinosDoAluno($alunoId, $academiaId);
} catch (Throwable $e) {
    error_log('Erro ao carregar treinos do aluno: ' . $e->getMessage());
    $treinoAtivo = null;
    $historico = [];
}

$mensagemSucesso = $_SESSION['flash_sucesso'] ?? null;
unset($_SESSION['flash_sucesso']);

iniciarLayout('Treinos de ' . $aluno['nome_completo'], $usuarioLogado, 'treinos', 'conteudo conteudo-larga');
?>
    <a href="<?= htmlspecialchars(urlVoltar('/evfit/pages/alunos/visualizar.php?id=' . (int) $alunoId), ENT_QUOTES, 'UTF-8') ?>" class="link-voltar"><?= icone('arrow-left') ?> <?= temVoltar() ? 'Voltar' : 'Voltar ao aluno' ?></a>
    <div class="cabecalho-pagina" style="margin-top:8px;">
        <h2>Treinos de <?= htmlspecialchars($aluno['nome_completo'], ENT_QUOTES, 'UTF-8') ?></h2>
        <?php if ($podeGerenciar): ?>
            <a href="<?= htmlspecialchars(comOrigem('/evfit/pages/treinos/novo.php?aluno_id=' . (int) $alunoId), ENT_QUOTES, 'UTF-8') ?>" class="btn-primario">
                <?= $treinoAtivo ? '+ Novo treino (encerra o atual)' : '+ Novo treino' ?>
            </a>
        <?php endif; ?>
    </div>

    <?php if ($mensagemSucesso): ?>
        <div class="alerta alerta-sucesso"><?= htmlspecialchars($mensagemSucesso, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <div class="detalhes-card">
        <h3 style="margin-top:0;">Treino atual</h3>
        <?php if ($treinoAtivo): ?>
            <span class="badge <?= classeBadgeTreino($treinoAtivo['status']) ?>"><?= rotuloTreino($treinoAtivo['status']) ?></span>
            <div class="detalhes-grid">
                <div>
                    <div class="campo-label">Nome</div>
                    <div class="campo-valor"><?= htmlspecialchars($treinoAtivo['nome'], ENT_QUOTES, 'UTF-8') ?></div>
                </div>
                <div>
                    <div class="campo-label">Objetivo</div>
                    <div class="campo-valor"><?= $treinoAtivo['objetivo'] ? htmlspecialchars($treinoAtivo['objetivo'], ENT_QUOTES, 'UTF-8') : '-' ?></div>
                </div>
                <div>
                    <div class="campo-label">Instrutor</div>
                    <div class="campo-valor"><?= htmlspecialchars($treinoAtivo['instrutor_nome'], ENT_QUOTES, 'UTF-8') ?></div>
                </div>
                <div>
                    <div class="campo-label">Criado em</div>
                    <div class="campo-valor"><?= htmlspecialchars(formatarDataHora($treinoAtivo['data_criacao']), ENT_QUOTES, 'UTF-8') ?></div>
                </div>
            </div>
            <div class="acoes-form" style="margin-top:16px;">
                <a href="<?= htmlspecialchars(comOrigem('/evfit/pages/treinos/visualizar.php?id=' . (int) $treinoAtivo['id']), ENT_QUOTES, 'UTF-8') ?>" class="btn-outline-laranja">Ver detalhes</a>
                <?php if ($podeGerenciar): ?>
                    <a href="<?= htmlspecialchars(comOrigem('/evfit/pages/treinos/editar.php?id=' . (int) $treinoAtivo['id']), ENT_QUOTES, 'UTF-8') ?>" class="btn-outline-laranja">Editar</a>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <p class="nota">Este aluno ainda não possui um treino ativo.</p>
        <?php endif; ?>
    </div>

    <?php if (!empty($historico)): ?>
    <div class="tabela-wrapper" style="margin-top:16px;">
        <h3>Histórico de treinos</h3>
        <table class="tabela">
            <thead>
            <tr>
                <th>Nome</th>
                <th>Instrutor</th>
                <th>Início</th>
                <th>Encerramento</th>
                <th>Status</th>
                <th>Ações</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($historico as $t): ?>
                <tr>
                    <td><?= htmlspecialchars($t['nome'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= htmlspecialchars($t['instrutor_nome'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= htmlspecialchars(formatarDataHora($t['data_criacao']), ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= $t['data_encerramento'] ? htmlspecialchars(formatarDataHora($t['data_encerramento']), ENT_QUOTES, 'UTF-8') : '-' ?></td>
                    <td>
                        <span class="badge <?= classeBadgeTreino($t['status']) ?>"><?= rotuloTreino($t['status']) ?></span>
                    </td>
                    <td class="acoes">
                        <a href="<?= htmlspecialchars(comOrigem('/evfit/pages/treinos/visualizar.php?id=' . (int) $t['id']), ENT_QUOTES, 'UTF-8') ?>" class="link-acao">Ver</a>
                        <?php if ($podeGerenciar): ?>
                            <a href="<?= htmlspecialchars(comOrigem('/evfit/pages/treinos/editar.php?id=' . (int) $t['id']), ENT_QUOTES, 'UTF-8') ?>" class="link-acao">Editar</a>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
<?php finalizarLayout(); ?>
