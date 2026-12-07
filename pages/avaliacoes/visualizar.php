<?php

require_once __DIR__ . '/../../includes/layout.php';
require_once __DIR__ . '/../../includes/avaliacoes.php';

// Consulta de avaliações é liberada aos três perfis.
exigirLogin();

$academiaId = academiaAtualId();

$usuarioLogado = usuarioAtual();
$podeGerenciar = in_array($usuarioLogado['perfil'], ['admin', 'instrutor'], true);
$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;

try {
    $avaliacao = buscarAvaliacaoPorId($id, $academiaId);
} catch (Throwable $e) {
    error_log('Erro ao buscar avaliação: ' . $e->getMessage());
    http_response_code(500);
    die('Erro ao carregar avaliação. Tente novamente mais tarde.');
}

if (!$avaliacao) {
    http_response_code(404);
    die('Avaliação não encontrada.');
}

try {
    $medidas = listarMedidasDaAvaliacao($id, $academiaId);
} catch (Throwable $e) {
    error_log('Erro ao carregar medidas da avaliação: ' . $e->getMessage());
    $medidas = [];
}

iniciarLayout('Avaliação de ' . $avaliacao['aluno_nome'], $usuarioLogado, 'avaliacoes');
?>
    <a href="<?= htmlspecialchars(urlVoltar('/evfit/pages/avaliacoes/index.php?aluno_id=' . (int) $avaliacao['aluno_id']), ENT_QUOTES, 'UTF-8') ?>" class="link-voltar"><?= icone('arrow-left') ?> Voltar</a>
    <div class="cabecalho-pagina" style="margin-top:8px;">
        <h2>Avaliação de <?= htmlspecialchars(formatarData($avaliacao['data_avaliacao']), ENT_QUOTES, 'UTF-8') ?></h2>
        <?php if ($podeGerenciar): ?>
            <a href="<?= htmlspecialchars(comOrigem('/evfit/pages/avaliacoes/editar.php?id=' . (int) $avaliacao['id']), ENT_QUOTES, 'UTF-8') ?>" class="btn-primario">Editar</a>
        <?php endif; ?>
    </div>

    <div class="detalhes-card">
        <div class="detalhes-grid">
            <div>
                <div class="campo-label">Aluno</div>
                <div class="campo-valor">
                    <a href="/evfit/pages/alunos/visualizar.php?id=<?= (int) $avaliacao['aluno_id'] ?>" class="link-acao">
                        <?= htmlspecialchars($avaliacao['aluno_nome'], ENT_QUOTES, 'UTF-8') ?>
                    </a>
                </div>
            </div>
            <div>
                <div class="campo-label">Avaliador</div>
                <div class="campo-valor"><?= htmlspecialchars($avaliacao['avaliador_nome'], ENT_QUOTES, 'UTF-8') ?></div>
            </div>
            <div>
                <div class="campo-label">Data da avaliação</div>
                <div class="campo-valor"><?= htmlspecialchars(formatarData($avaliacao['data_avaliacao']), ENT_QUOTES, 'UTF-8') ?></div>
            </div>
            <div>
                <div class="campo-label">Peso</div>
                <div class="campo-valor"><?= number_format((float) $avaliacao['peso'], 2, ',', '.') ?> kg</div>
            </div>
            <div>
                <div class="campo-label">Altura</div>
                <div class="campo-valor"><?= number_format((float) $avaliacao['altura'], 2, ',', '.') ?> m</div>
            </div>
            <div>
                <div class="campo-label">IMC</div>
                <div class="campo-valor"><?= number_format((float) $avaliacao['imc'], 2, ',', '.') ?></div>
            </div>
            <div>
                <div class="campo-label">% Gordura</div>
                <div class="campo-valor"><?= $avaliacao['percentual_gordura'] !== null ? number_format((float) $avaliacao['percentual_gordura'], 2, ',', '.') . '%' : '-' ?></div>
            </div>
        </div>

        <?php if (!empty($avaliacao['observacoes'])): ?>
            <div style="margin-top: 16px;">
                <div class="campo-label">Observações</div>
                <div class="campo-valor"><?= nl2br(htmlspecialchars($avaliacao['observacoes'], ENT_QUOTES, 'UTF-8')) ?></div>
            </div>
        <?php endif; ?>
    </div>

    <div class="tabela-wrapper" style="margin-top:16px;">
        <h3>Medidas corporais</h3>
        <table class="tabela">
            <thead>
            <tr>
                <th>Medida</th>
                <th>Valor</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($medidas as $m): ?>
                <tr>
                    <td><?= htmlspecialchars($m['tipo_medida'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= number_format((float) $m['valor_cm'], 2, ',', '.') ?> cm</td>
                </tr>
            <?php endforeach; ?>
            <?php if (empty($medidas)): ?>
                <tr><td colspan="2">Nenhuma medida registrada nesta avaliação.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
<?php finalizarLayout(); ?>
