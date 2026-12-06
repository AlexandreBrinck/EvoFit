<?php

require_once __DIR__ . '/../../includes/layout.php';
require_once __DIR__ . '/../../includes/alunos.php';
require_once __DIR__ . '/../../includes/dashboard.php'; // reutiliza contarAlunosPorStatus()
require_once __DIR__ . '/../../includes/csv.php';

// Consulta de alunos e liberada aos tres perfis (mesma regra de
// alunos/index.php).
exigirLogin();

$academiaId = academiaAtualId();

$usuarioLogado = usuarioAtual();
$busca = trim($_GET['busca'] ?? '');
$statusFiltro = $_GET['status'] ?? '';

try {
    $alunos = listarAlunos($academiaId, $busca !== '' ? $busca : null, $statusFiltro !== '' ? $statusFiltro : null);
    $resumo = contarAlunosPorStatus($academiaId);
    $erroCarregamento = null;
} catch (Throwable $e) {
    error_log('Erro ao gerar relatorio de alunos: ' . $e->getMessage());
    $alunos = [];
    $resumo = ['total' => 0, 'ativo' => 0, 'inativo' => 0];
    $erroCarregamento = 'Não foi possível carregar o relatório. Tente novamente mais tarde.';
}

// Filtros em texto, para o cabecalho de impressao.
$filtrosImpressao = [
    'Nome ou CPF' => $busca,
    'Status' => $statusFiltro === 'ativo' ? 'Ativos' : ($statusFiltro === 'inativo' ? 'Inativos' : null),
];

// Exportacao CSV: mesmos filtros, permissoes e academia da tela.
if (exportacaoCsvSolicitada() && $erroCarregamento === null) {
    try {
        $linhas = array_map(fn ($a) => [
            csvTexto($a['nome_completo']), $a['cpf'], csvTexto($a['telefone']), csvTexto($a['email']),
            csvData($a['data_nascimento']), $a['status'] === 'ativo' ? 'Ativo' : 'Inativo', csvData($a['data_cadastro']),
        ], $alunos);
        enviarCsv('alunos', ['Nome', 'CPF', 'Telefone', 'E-mail', 'Data de nascimento', 'Status', 'Data de cadastro'], $linhas);
    } catch (Throwable $e) {
        error_log('Erro ao exportar relatorio de alunos: ' . $e->getMessage());
        $erroCarregamento = 'Não foi possível exportar o relatório. Tente novamente mais tarde.';
    }
}

iniciarLayout('Relatório de Alunos', $usuarioLogado, 'relatorios', 'conteudo conteudo-larga');
?>
    <a href="/evfit/pages/relatorios/index.php" class="link-voltar"><?= icone('arrow-left') ?> Relatórios</a>
    <div class="cabecalho-pagina" style="margin-top:8px;">
        <h2>Relatório de Alunos</h2>
        <?php botoesRelatorio(urlExportacaoCsv()); ?>
    </div>
    <?php cabecalhoImpressao('Relatório de Alunos', $filtrosImpressao); ?>

    <?php if ($erroCarregamento): ?>
        <div class="alerta alerta-erro"><?= htmlspecialchars($erroCarregamento, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <div class="dashboard-cards" style="margin-bottom:16px;">
        <div class="stat-card">
            <div class="stat-valor"><?= (int) $resumo['total'] ?></div>
            <div class="stat-rotulo">Total de alunos</div>
        </div>
        <div class="stat-card">
            <div class="stat-valor"><?= (int) $resumo['ativo'] ?></div>
            <div class="stat-rotulo">Alunos ativos</div>
        </div>
        <div class="stat-card">
            <div class="stat-valor"><?= (int) $resumo['inativo'] ?></div>
            <div class="stat-rotulo">Alunos inativos</div>
        </div>
    </div>

    <form method="GET" action="/evfit/pages/relatorios/alunos.php" class="form-busca">
        <div class="campo">
            <label for="busca">Nome ou CPF</label>
            <input type="text" id="busca" name="busca" value="<?= htmlspecialchars($busca, ENT_QUOTES, 'UTF-8') ?>" placeholder="Buscar aluno">
        </div>
        <div class="campo">
            <label for="status">Status</label>
            <select id="status" name="status">
                <option value="">Todos</option>
                <option value="ativo" <?= $statusFiltro === 'ativo' ? 'selected' : '' ?>>Ativo</option>
                <option value="inativo" <?= $statusFiltro === 'inativo' ? 'selected' : '' ?>>Inativo</option>
            </select>
        </div>
        <div class="campo">
            <button type="submit" class="btn-primario">Filtrar</button>
        </div>
        <?php if ($busca !== '' || $statusFiltro !== ''): ?>
            <div class="campo">
                <a href="/evfit/pages/relatorios/alunos.php" class="link-acao">Limpar filtros</a>
            </div>
        <?php endif; ?>
    </form>

    <?php if (empty($alunos)): ?>
        <div class="estado-vazio">
            <div class="estado-vazio-icone"><?= icone('users') ?></div>
            <h3>Nenhum registro encontrado</h3>
            <p>Ajuste os filtros para ver outros alunos.</p>
        </div>
    <?php else: ?>
    <div class="tabela-wrapper">
        <table class="tabela">
            <thead>
            <tr>
                <th>Nome</th>
                <th>CPF</th>
                <th>Telefone</th>
                <th>E-mail</th>
                <th>Data de nascimento</th>
                <th>Status</th>
                <th>Cadastro</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($alunos as $a): ?>
                <tr>
                    <td><?= htmlspecialchars($a['nome_completo'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= htmlspecialchars($a['cpf'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= $a['telefone'] ? htmlspecialchars($a['telefone'], ENT_QUOTES, 'UTF-8') : '-' ?></td>
                    <td><?= $a['email'] ? htmlspecialchars($a['email'], ENT_QUOTES, 'UTF-8') : '-' ?></td>
                    <td><?= $a['data_nascimento'] ? htmlspecialchars(formatarData($a['data_nascimento']), ENT_QUOTES, 'UTF-8') : '-' ?></td>
                    <td><span class="badge <?= $a['status'] === 'ativo' ? 'badge-ativo' : 'badge-inativo' ?>"><?= $a['status'] === 'ativo' ? 'Ativo' : 'Inativo' ?></span></td>
                    <td><?= htmlspecialchars(formatarData($a['data_cadastro']), ENT_QUOTES, 'UTF-8') ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
<?php finalizarLayout(); ?>
