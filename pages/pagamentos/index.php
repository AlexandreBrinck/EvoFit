<?php

require_once __DIR__ . '/../../includes/layout.php';
require_once __DIR__ . '/../../includes/pagamentos.php';

// Financeiro e visivel apenas a admin/recepcionista.
exigirPerfil(['admin', 'recepcionista']);

$academiaId = academiaAtualId();

$usuarioLogado = usuarioAtual();
$busca = trim($_GET['busca'] ?? '');

try {
    $pagamentos = listarPagamentos($academiaId, $busca !== '' ? $busca : null);
    $erroCarregamento = null;
} catch (Throwable $e) {
    error_log('Erro ao listar pagamentos: ' . $e->getMessage());
    $pagamentos = [];
    $erroCarregamento = 'Não foi possível carregar os pagamentos. Tente novamente mais tarde.';
}

iniciarLayout('Pagamentos', $usuarioLogado, 'pagamentos', 'conteudo conteudo-larga');
?>
    <div class="cabecalho-pagina">
        <h2>Pagamentos</h2>
    </div>

    <?php if ($erroCarregamento): ?>
        <div class="alerta alerta-erro"><?= htmlspecialchars($erroCarregamento, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <form method="GET" action="/evfit/pages/pagamentos/index.php" class="form-busca">
        <div class="campo">
            <label for="busca">Buscar por aluno</label>
            <input type="text" id="busca" name="busca" value="<?= htmlspecialchars($busca, ENT_QUOTES, 'UTF-8') ?>" placeholder="Nome do aluno">
        </div>
        <div class="campo">
            <button type="submit" class="btn-primario">Filtrar</button>
        </div>
        <?php if ($busca !== ''): ?>
            <div class="campo">
                <a href="/evfit/pages/pagamentos/index.php" class="link-acao">Limpar filtro</a>
            </div>
        <?php endif; ?>
    </form>

    <?php if (empty($pagamentos)): ?>
        <div class="estado-vazio">
            <div class="estado-vazio-icone"><?= icone('dollar') ?></div>
            <h3>Nenhum pagamento encontrado</h3>
            <p><?= $busca !== '' ? 'Ajuste a busca ou tente outro nome de aluno.' : 'Pagamentos registrados a partir de uma mensalidade aparecerão aqui.' ?></p>
        </div>
    <?php else: ?>
    <div class="tabela-wrapper">
        <table class="tabela">
            <thead>
            <tr>
                <th>Aluno</th>
                <th>Competência</th>
                <th>Valor mensalidade</th>
                <th>Valor pago</th>
                <th>Data pagamento</th>
                <th>Forma</th>
                <th>Registrado por</th>
                <th>Ações</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($pagamentos as $p): ?>
                <tr>
                    <td><?= htmlspecialchars($p['aluno_nome'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= htmlspecialchars(formatarCompetencia($p['competencia']), ENT_QUOTES, 'UTF-8') ?></td>
                    <td>R$ <?= number_format((float) $p['mensalidade_valor'], 2, ',', '.') ?></td>
                    <td>R$ <?= number_format((float) $p['valor_pago'], 2, ',', '.') ?></td>
                    <td><?= htmlspecialchars(formatarData($p['data_pagamento']), ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= htmlspecialchars($p['forma_pagamento'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= htmlspecialchars($p['registrado_por_nome'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td class="acoes">
                        <a href="/evfit/pages/mensalidades/visualizar.php?id=<?= (int) $p['mensalidade_id'] ?>" class="link-acao">Ver mensalidade</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
<?php finalizarLayout(); ?>
