<?php

require_once __DIR__ . '/../../includes/layout.php';
require_once __DIR__ . '/../../includes/alunos.php';
require_once __DIR__ . '/../../includes/frequencia.php';

// Consulta de frequencia e liberada aos tres perfis.
// Registro de entrada fica restrito a admin/recepcionista (nova.php).
exigirLogin();

$academiaId = academiaAtualId();

$usuarioLogado = usuarioAtual();
$podeRegistrar = in_array($usuarioLogado['perfil'], ['admin', 'recepcionista'], true);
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
    $historico = listarFrequenciaDoAluno($alunoId, $academiaId);
} catch (Throwable $e) {
    error_log('Erro ao carregar frequência do aluno: ' . $e->getMessage());
    $historico = [];
}

$mensagemSucesso = $_SESSION['flash_sucesso'] ?? null;
unset($_SESSION['flash_sucesso']);
$mensagemAviso = $_SESSION['flash_aviso'] ?? null;
unset($_SESSION['flash_aviso']);

iniciarLayout('Frequência de ' . $aluno['nome_completo'], $usuarioLogado, 'frequencia', 'conteudo conteudo-larga');
?>
    <a href="<?= htmlspecialchars(urlVoltar('/evfit/pages/alunos/visualizar.php?id=' . (int) $alunoId), ENT_QUOTES, 'UTF-8') ?>" class="link-voltar"><?= icone('arrow-left') ?> <?= temVoltar() ? 'Voltar' : 'Voltar ao aluno' ?></a>
    <div class="cabecalho-pagina" style="margin-top:8px;">
        <h2>Frequência de <?= htmlspecialchars($aluno['nome_completo'], ENT_QUOTES, 'UTF-8') ?></h2>
        <?php if ($podeRegistrar): ?>
            <a href="<?= htmlspecialchars(comOrigem('/evfit/pages/frequencia/nova.php?aluno_id=' . (int) $alunoId), ENT_QUOTES, 'UTF-8') ?>" class="btn-primario">+ Registrar entrada</a>
        <?php endif; ?>
    </div>

    <?php if ($mensagemSucesso): ?>
        <div class="alerta alerta-sucesso"><?= htmlspecialchars($mensagemSucesso, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>
    <?php if ($mensagemAviso): ?>
        <div class="alerta alerta-aviso"><?= htmlspecialchars($mensagemAviso, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <?php if (empty($historico)): ?>
        <div class="estado-vazio">
            <div class="estado-vazio-icone"><?= icone('clock') ?></div>
            <h3>Nenhum registro de frequência</h3>
            <p>Este aluno ainda não possui registros de entrada.</p>
            <?php if ($podeRegistrar): ?>
                <a href="<?= htmlspecialchars(comOrigem('/evfit/pages/frequencia/nova.php?aluno_id=' . (int) $alunoId), ENT_QUOTES, 'UTF-8') ?>" class="btn-primario">+ Registrar entrada</a>
            <?php endif; ?>
        </div>
    <?php else: ?>
    <div class="tabela-wrapper">
        <table class="tabela">
            <thead>
            <tr>
                <th>Data</th>
                <th>Horário</th>
                <th>Registrado por</th>
                <th>Observações</th>
                <th>Ações</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($historico as $f): ?>
                <?php [$dataParte, $horaParte] = explode(' ', $f['data_hora_entrada']); ?>
                <tr>
                    <td><?= htmlspecialchars(formatarData($dataParte), ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= htmlspecialchars(substr($horaParte, 0, 5), ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= htmlspecialchars($f['registrado_por_nome'] ?? '-', ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= htmlspecialchars($f['observacoes'] ?? '-', ENT_QUOTES, 'UTF-8') ?></td>
                    <td class="acoes">
                        <a href="<?= htmlspecialchars(comOrigem('/evfit/pages/frequencia/visualizar.php?id=' . (int) $f['id']), ENT_QUOTES, 'UTF-8') ?>" class="link-acao">Ver</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
<?php finalizarLayout(); ?>
