<?php

require_once __DIR__ . '/../../includes/layout.php';
require_once __DIR__ . '/../../includes/frequencia.php';

// Consulta de frequencia e liberada aos tres perfis.
exigirLogin();

$academiaId = academiaAtualId();

$usuarioLogado = usuarioAtual();
$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;

try {
    $registro = buscarFrequenciaPorId($id, $academiaId);
} catch (Throwable $e) {
    error_log('Erro ao buscar registro de frequência: ' . $e->getMessage());
    http_response_code(500);
    die('Erro ao carregar o registro. Tente novamente mais tarde.');
}

if (!$registro) {
    http_response_code(404);
    die('Registro de frequência não encontrado.');
}

[$dataParte, $horaParte] = explode(' ', $registro['data_hora_entrada']);

iniciarLayout('Frequência de ' . $registro['aluno_nome'], $usuarioLogado, 'frequencia');
?>
    <a href="<?= htmlspecialchars(urlVoltar('/evfit/pages/frequencia/index.php?aluno_id=' . (int) $registro['aluno_id']), ENT_QUOTES, 'UTF-8') ?>" class="link-voltar"><?= icone('arrow-left') ?> Voltar</a>
    <h2>Entrada registrada</h2>

    <div class="detalhes-card">
        <div class="detalhes-grid">
            <div>
                <div class="campo-label">Aluno</div>
                <div class="campo-valor">
                    <a href="/evfit/pages/alunos/visualizar.php?id=<?= (int) $registro['aluno_id'] ?>" class="link-acao">
                        <?= htmlspecialchars($registro['aluno_nome'], ENT_QUOTES, 'UTF-8') ?>
                    </a>
                </div>
            </div>
            <div>
                <div class="campo-label">Data</div>
                <div class="campo-valor"><?= htmlspecialchars(formatarData($dataParte), ENT_QUOTES, 'UTF-8') ?></div>
            </div>
            <div>
                <div class="campo-label">Horário</div>
                <div class="campo-valor"><?= htmlspecialchars(substr($horaParte, 0, 5), ENT_QUOTES, 'UTF-8') ?></div>
            </div>
            <div>
                <div class="campo-label">Registrado por</div>
                <div class="campo-valor"><?= htmlspecialchars($registro['registrado_por_nome'] ?? '-', ENT_QUOTES, 'UTF-8') ?></div>
            </div>
        </div>

        <?php if (!empty($registro['observacoes'])): ?>
            <div style="margin-top: 16px;">
                <div class="campo-label">Observações</div>
                <div class="campo-valor"><?= nl2br(htmlspecialchars($registro['observacoes'], ENT_QUOTES, 'UTF-8')) ?></div>
            </div>
        <?php endif; ?>
    </div>
<?php finalizarLayout(); ?>
