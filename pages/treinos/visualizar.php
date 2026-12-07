<?php

require_once __DIR__ . '/../../includes/layout.php';
require_once __DIR__ . '/../../includes/treinos.php';

// Consulta de treinos e liberada aos tres perfis.
exigirLogin();

$academiaId = academiaAtualId();

$usuarioLogado = usuarioAtual();
$podeGerenciar = in_array($usuarioLogado['perfil'], ['admin', 'instrutor'], true);
$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;

try {
    $treino = buscarTreinoPorId($id, $academiaId);
} catch (Throwable $e) {
    error_log('Erro ao buscar treino: ' . $e->getMessage());
    http_response_code(500);
    die('Erro ao carregar treino. Tente novamente mais tarde.');
}

if (!$treino) {
    http_response_code(404);
    die('Treino não encontrado.');
}

try {
    $exerciciosDoTreino = listarExerciciosDoTreino($id, $academiaId);
} catch (Throwable $e) {
    error_log('Erro ao listar exercicios do treino: ' . $e->getMessage());
    $exerciciosDoTreino = [];
}

iniciarLayout($treino['nome'], $usuarioLogado, 'treinos', 'conteudo conteudo-larga');
?>
    <a href="<?= htmlspecialchars(urlVoltar('/evfit/pages/treinos/index.php?aluno_id=' . (int) $treino['aluno_id']), ENT_QUOTES, 'UTF-8') ?>" class="link-voltar"><?= icone('arrow-left') ?> Voltar</a>
    <div class="cabecalho-pagina" style="margin-top:8px;">
        <h2><?= htmlspecialchars($treino['nome'], ENT_QUOTES, 'UTF-8') ?></h2>
        <?php if ($podeGerenciar): ?>
            <a href="<?= htmlspecialchars(comOrigem('/evfit/pages/treinos/editar.php?id=' . (int) $treino['id']), ENT_QUOTES, 'UTF-8') ?>" class="btn-primario">Editar</a>
        <?php endif; ?>
    </div>

    <div class="detalhes-card">
        <span class="badge <?= classeBadgeTreino($treino['status']) ?>"><?= rotuloTreino($treino['status']) ?></span>

        <div class="detalhes-grid">
            <div>
                <div class="campo-label">Aluno</div>
                <div class="campo-valor">
                    <a href="/evfit/pages/alunos/visualizar.php?id=<?= (int) $treino['aluno_id'] ?>" class="link-acao">
                        <?= htmlspecialchars($treino['aluno_nome'], ENT_QUOTES, 'UTF-8') ?>
                    </a>
                </div>
            </div>
            <div>
                <div class="campo-label">Instrutor responsável</div>
                <div class="campo-valor"><?= htmlspecialchars($treino['instrutor_nome'], ENT_QUOTES, 'UTF-8') ?></div>
            </div>
            <div>
                <div class="campo-label">Objetivo</div>
                <div class="campo-valor"><?= $treino['objetivo'] ? htmlspecialchars($treino['objetivo'], ENT_QUOTES, 'UTF-8') : '-' ?></div>
            </div>
            <div>
                <div class="campo-label">Criado em</div>
                <div class="campo-valor"><?= htmlspecialchars(formatarDataHora($treino['data_criacao']), ENT_QUOTES, 'UTF-8') ?></div>
            </div>
        </div>

        <?php if (!empty($treino['observacoes'])): ?>
            <div style="margin-top: 16px;">
                <div class="campo-label">Observações</div>
                <div class="campo-valor"><?= nl2br(htmlspecialchars($treino['observacoes'], ENT_QUOTES, 'UTF-8')) ?></div>
            </div>
        <?php endif; ?>
    </div>

    <div class="tabela-wrapper" style="margin-top:16px;">
        <h3>Exercícios do treino</h3>
        <?php if (empty($exerciciosDoTreino)): ?>
            <p class="nota">Este treino ainda não possui exercícios cadastrados.</p>
        <?php else: ?>
            <table class="tabela">
                <thead>
                <tr>
                    <th>#</th>
                    <th>Exercício</th>
                    <th>Séries</th>
                    <th>Repetições</th>
                    <th>Carga</th>
                    <th>Descanso</th>
                    <th>Observações</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($exerciciosDoTreino as $te): ?>
                    <tr>
                        <td><?= (int) $te['ordem'] ?></td>
                        <td><?= htmlspecialchars($te['exercicio_nome'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td><?= (int) $te['series'] ?></td>
                        <td><?= htmlspecialchars($te['repeticoes'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td><?= $te['carga'] ? htmlspecialchars($te['carga'], ENT_QUOTES, 'UTF-8') : '-' ?></td>
                        <td><?= $te['descanso'] ? htmlspecialchars($te['descanso'], ENT_QUOTES, 'UTF-8') : '-' ?></td>
                        <td><?= $te['observacoes'] ? htmlspecialchars($te['observacoes'], ENT_QUOTES, 'UTF-8') : '-' ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
<?php finalizarLayout(); ?>
