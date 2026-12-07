<?php

require_once __DIR__ . '/../../includes/layout.php';
require_once __DIR__ . '/../../includes/alunos.php';
require_once __DIR__ . '/../../includes/avaliacoes.php';
require_once __DIR__ . '/../../includes/grafico_evolucao.php';

// Consulta de avaliacoes e liberada aos tres perfis.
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
    $historico = listarAvaliacoesDoAluno($alunoId, $academiaId);
} catch (Throwable $e) {
    error_log('Erro ao carregar avaliações do aluno: ' . $e->getMessage());
    $historico = [];
}

$avaliacaoAtual = $historico[0] ?? null;
$avaliacaoAnterior = $historico[1] ?? null;

$medidasAtuais = [];
$medidasAnteriores = [];
if ($avaliacaoAtual) {
    try {
        $medidasAtuais = mapaMedidasPorTipo((int) $avaliacaoAtual['id'], $academiaId);
        if ($avaliacaoAnterior) {
            $medidasAnteriores = mapaMedidasPorTipo((int) $avaliacaoAnterior['id'], $academiaId);
        }
    } catch (Throwable $e) {
        error_log('Erro ao carregar medidas das avaliações: ' . $e->getMessage());
    }
}

// Grafico de evolucao: todas as avaliacoes, um indicador por vez.
$indicadores = indicadoresEvolucao();
$indicadorSelecionado = (string) ($_GET['indicador'] ?? 'peso');
if (!isset($indicadores[$indicadorSelecionado])) {
    $indicadorSelecionado = 'peso';
}
try {
    $series = seriesEvolucaoDoAluno($alunoId, $academiaId);
} catch (Throwable $e) {
    error_log('Erro ao carregar series de evolucao: ' . $e->getMessage());
    $series = null;
}

$mensagemSucesso = $_SESSION['flash_sucesso'] ?? null;
unset($_SESSION['flash_sucesso']);

iniciarLayout('Avaliações de ' . $aluno['nome_completo'], $usuarioLogado, 'avaliacoes', 'conteudo conteudo-larga');
?>
    <a href="<?= htmlspecialchars(urlVoltar('/evfit/pages/alunos/visualizar.php?id=' . (int) $alunoId), ENT_QUOTES, 'UTF-8') ?>" class="link-voltar"><?= icone('arrow-left') ?> <?= temVoltar() ? 'Voltar' : 'Voltar ao aluno' ?></a>
    <div class="cabecalho-pagina" style="margin-top:8px;">
        <h2>Avaliações de <?= htmlspecialchars($aluno['nome_completo'], ENT_QUOTES, 'UTF-8') ?></h2>
        <?php if ($podeGerenciar): ?>
            <a href="<?= htmlspecialchars(comOrigem('/evfit/pages/avaliacoes/nova.php?aluno_id=' . (int) $alunoId), ENT_QUOTES, 'UTF-8') ?>" class="btn-primario">+ Nova avaliação</a>
        <?php endif; ?>
    </div>

    <?php if ($mensagemSucesso): ?>
        <div class="alerta alerta-sucesso"><?= htmlspecialchars($mensagemSucesso, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <div class="detalhes-card">
        <h3 style="margin-top:0;">Avaliação mais recente</h3>
        <?php if ($avaliacaoAtual): ?>
            <div class="detalhes-grid">
                <div>
                    <div class="campo-label">Data</div>
                    <div class="campo-valor"><?= htmlspecialchars(formatarData($avaliacaoAtual['data_avaliacao']), ENT_QUOTES, 'UTF-8') ?></div>
                </div>
                <div>
                    <div class="campo-label">Peso</div>
                    <div class="campo-valor"><?= number_format((float) $avaliacaoAtual['peso'], 2, ',', '.') ?> kg</div>
                </div>
                <div>
                    <div class="campo-label">Altura</div>
                    <div class="campo-valor"><?= number_format((float) $avaliacaoAtual['altura'], 2, ',', '.') ?> m</div>
                </div>
                <div>
                    <div class="campo-label">IMC</div>
                    <div class="campo-valor"><?= number_format((float) $avaliacaoAtual['imc'], 2, ',', '.') ?></div>
                </div>
                <div>
                    <div class="campo-label">% Gordura</div>
                    <div class="campo-valor"><?= $avaliacaoAtual['percentual_gordura'] !== null ? number_format((float) $avaliacaoAtual['percentual_gordura'], 2, ',', '.') . '%' : '-' ?></div>
                </div>
                <div>
                    <div class="campo-label">Avaliador</div>
                    <div class="campo-valor"><?= htmlspecialchars($avaliacaoAtual['avaliador_nome'], ENT_QUOTES, 'UTF-8') ?></div>
                </div>
            </div>
            <div class="acoes-form" style="margin-top:16px;">
                <a href="<?= htmlspecialchars(comOrigem('/evfit/pages/avaliacoes/visualizar.php?id=' . (int) $avaliacaoAtual['id']), ENT_QUOTES, 'UTF-8') ?>" class="btn-outline-laranja">Ver detalhes</a>
                <?php if ($podeGerenciar): ?>
                    <a href="<?= htmlspecialchars(comOrigem('/evfit/pages/avaliacoes/editar.php?id=' . (int) $avaliacaoAtual['id']), ENT_QUOTES, 'UTF-8') ?>" class="btn-outline-laranja">Editar</a>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <p class="nota">Este aluno ainda não possui avaliações registradas.</p>
        <?php endif; ?>
    </div>

    <section class="detalhes-card grafico-card" style="margin-top:16px;">
        <div class="grafico-cabecalho">
            <h3>Evolução</h3>
            <?php if (count($historico) >= 2 && $series !== null): ?>
                <form method="GET" action="/evfit/pages/avaliacoes/index.php" class="form-indicador" data-grafico-seletor>
                    <input type="hidden" name="aluno_id" value="<?= (int) $alunoId ?>">
                    <?php if (temVoltar()): ?>
                        <input type="hidden" name="voltar" value="<?= htmlspecialchars(urlVoltar(''), ENT_QUOTES, 'UTF-8') ?>">
                    <?php endif; ?>
                    <label for="indicador">Indicador</label>
                    <select id="indicador" name="indicador">
                        <?php foreach ($indicadores as $chave => $ind): ?>
                            <option value="<?= $chave ?>" <?= $chave === $indicadorSelecionado ? 'selected' : '' ?>>
                                <?= htmlspecialchars($ind['rotulo'] . ($ind['unidade'] !== '' ? ' (' . $ind['unidade'] . ')' : ''), ENT_QUOTES, 'UTF-8') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" class="btn-secundario so-sem-js">Ver</button>
                </form>
            <?php endif; ?>
        </div>

        <?php if ($series === null): ?>
            <p class="nota">Não foi possível carregar o gráfico de evolução.</p>
        <?php elseif (count($historico) === 0): ?>
            <p class="nota">Nenhuma avaliação registrada ainda. O gráfico de evolução aparece a partir da segunda avaliação.</p>
        <?php elseif (count($historico) === 1): ?>
            <p class="nota">Apenas uma avaliação registrada (<?= htmlspecialchars(formatarData($historico[0]['data_avaliacao']), ENT_QUOTES, 'UTF-8') ?>). O gráfico de evolução aparece a partir da segunda avaliação.</p>
        <?php else: ?>
            <?php foreach ($indicadores as $chave => $ind): ?>
                <?php $pontos = $series[$chave]; ?>
                <div class="grafico-painel" data-grafico-painel="<?= $chave ?>" <?= $chave === $indicadorSelecionado ? '' : 'hidden' ?>>
                    <h4 class="grafico-titulo">
                        <?= htmlspecialchars($ind['rotulo'] . ($ind['unidade'] !== '' ? ' (' . $ind['unidade'] . ')' : ''), ENT_QUOTES, 'UTF-8') ?>
                    </h4>
                    <?php if (count($pontos) < 2): ?>
                        <p class="nota">
                            <?= count($pontos) === 0 ? 'Este indicador ainda não foi medido em nenhuma avaliação.' : 'Este indicador foi medido em apenas uma avaliação (' . htmlspecialchars(formatarData($pontos[0]['data']), ENT_QUOTES, 'UTF-8') . ': ' . htmlspecialchars(formatarValorIndicador($pontos[0]['valor'], $ind), ENT_QUOTES, 'UTF-8') . '). O gráfico aparece a partir da segunda medição.' ?>
                        </p>
                    <?php else: ?>
                        <?php
                        $primeiro = $pontos[0];
                        $ultimo = end($pontos);
                        $variacao = round($ultimo['valor'] - $primeiro['valor'], 2);
                        ?>
                        <p class="grafico-resumo">
                            <?= count($pontos) ?> medições, de <?= htmlspecialchars(formatarData($primeiro['data']), ENT_QUOTES, 'UTF-8') ?>
                            a <?= htmlspecialchars(formatarData($ultimo['data']), ENT_QUOTES, 'UTF-8') ?> &middot;
                            variação no período: <strong><?= $variacao > 0 ? '+' : '' ?><?= htmlspecialchars(formatarValorIndicador($variacao, $ind), ENT_QUOTES, 'UTF-8') ?></strong>
                        </p>
                        <div class="grafico-area">
                            <?= svgGraficoEvolucao($pontos, $ind, 720, 280, 'grafico-svg grafico-svg-largo') ?>
                            <?= svgGraficoEvolucao($pontos, $ind, 360, 240, 'grafico-svg grafico-svg-compacto') ?>
                            <div class="grafico-dica" hidden>
                                <strong class="grafico-dica-valor"></strong>
                                <span class="grafico-dica-data"></span>
                            </div>
                        </div>
                        <details class="grafico-valores">
                            <summary>Ver os valores em tabela</summary>
                            <table class="tabela">
                                <thead><tr><th>Data</th><th><?= htmlspecialchars($ind['rotulo'], ENT_QUOTES, 'UTF-8') ?></th></tr></thead>
                                <tbody>
                                <?php foreach ($pontos as $ponto): ?>
                                    <tr>
                                        <td><?= htmlspecialchars(formatarData($ponto['data']), ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><?= htmlspecialchars(formatarValorIndicador($ponto['valor'], $ind), ENT_QUOTES, 'UTF-8') ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </details>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </section>

    <?php if ($avaliacaoAtual && $avaliacaoAnterior): ?>
    <div class="detalhes-card" style="margin-top:16px;">
        <h3 style="margin-top:0;">Evolução (avaliação atual x anterior)</h3>
        <p class="nota">
            Anterior: <?= htmlspecialchars(formatarData($avaliacaoAnterior['data_avaliacao']), ENT_QUOTES, 'UTF-8') ?> -
            Atual: <?= htmlspecialchars(formatarData($avaliacaoAtual['data_avaliacao']), ENT_QUOTES, 'UTF-8') ?>
        </p>
        <div class="tabela-wrapper">
            <table class="tabela">
                <thead>
                <tr>
                    <th>Indicador</th>
                    <th>Anterior</th>
                    <th>Atual</th>
                    <th>Diferença</th>
                </tr>
                </thead>
                <tbody>
                <?php
                $diffPeso = calcularDiferenca((float) $avaliacaoAtual['peso'], (float) $avaliacaoAnterior['peso']);
                $diffImc = calcularDiferenca((float) $avaliacaoAtual['imc'], (float) $avaliacaoAnterior['imc']);
                ?>
                <tr>
                    <td>Peso</td>
                    <td><?= number_format((float) $avaliacaoAnterior['peso'], 2, ',', '.') ?> kg</td>
                    <td><?= number_format((float) $avaliacaoAtual['peso'], 2, ',', '.') ?> kg</td>
                    <td><?= $diffPeso > 0 ? '+' : '' ?><?= number_format($diffPeso, 2, ',', '.') ?> kg</td>
                </tr>
                <tr>
                    <td>IMC</td>
                    <td><?= number_format((float) $avaliacaoAnterior['imc'], 2, ',', '.') ?></td>
                    <td><?= number_format((float) $avaliacaoAtual['imc'], 2, ',', '.') ?></td>
                    <td><?= $diffImc > 0 ? '+' : '' ?><?= number_format($diffImc, 2, ',', '.') ?></td>
                </tr>
                <?php foreach ($medidasAtuais as $tipo => $valorAtual): ?>
                    <?php if (isset($medidasAnteriores[$tipo])): ?>
                        <?php $diffMedida = calcularDiferenca((float) $valorAtual, (float) $medidasAnteriores[$tipo]); ?>
                        <tr>
                            <td><?= htmlspecialchars($tipo, ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= number_format((float) $medidasAnteriores[$tipo], 2, ',', '.') ?> cm</td>
                            <td><?= number_format((float) $valorAtual, 2, ',', '.') ?> cm</td>
                            <td><?= $diffMedida > 0 ? '+' : '' ?><?= number_format($diffMedida, 2, ',', '.') ?> cm</td>
                        </tr>
                    <?php endif; ?>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php elseif ($avaliacaoAtual): ?>
        <p class="nota" style="margin-top:16px;">É necessário pelo menos duas avaliações para exibir a evolução.</p>
    <?php endif; ?>

    <?php if (!empty($historico)): ?>
    <div class="tabela-wrapper" style="margin-top:16px;">
        <h3>Histórico de avaliações</h3>
        <table class="tabela">
            <thead>
            <tr>
                <th>Data</th>
                <th>Peso</th>
                <th>IMC</th>
                <th>Avaliador</th>
                <th>Ações</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($historico as $av): ?>
                <tr>
                    <td><?= htmlspecialchars(formatarData($av['data_avaliacao']), ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= number_format((float) $av['peso'], 2, ',', '.') ?> kg</td>
                    <td><?= number_format((float) $av['imc'], 2, ',', '.') ?></td>
                    <td><?= htmlspecialchars($av['avaliador_nome'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td class="acoes">
                        <a href="<?= htmlspecialchars(comOrigem('/evfit/pages/avaliacoes/visualizar.php?id=' . (int) $av['id']), ENT_QUOTES, 'UTF-8') ?>" class="link-acao">Ver</a>
                        <?php if ($podeGerenciar): ?>
                            <a href="<?= htmlspecialchars(comOrigem('/evfit/pages/avaliacoes/editar.php?id=' . (int) $av['id']), ENT_QUOTES, 'UTF-8') ?>" class="link-acao">Editar</a>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
<?php finalizarLayout(['grafico_evolucao.js']); ?>
