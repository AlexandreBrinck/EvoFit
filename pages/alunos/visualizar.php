<?php

require_once __DIR__ . '/../../includes/layout.php';
require_once __DIR__ . '/../../includes/alunos.php';
require_once __DIR__ . '/../../includes/aluno_planos.php';
require_once __DIR__ . '/../../includes/pagamentos.php';
require_once __DIR__ . '/../../includes/treinos.php';
require_once __DIR__ . '/../../includes/avaliacoes.php';
require_once __DIR__ . '/../../includes/frequencia.php';

// Ficha do aluno. Todos os perfis podem consultar os dados do aluno
//; o card financeiro aparece apenas para admin e
// recepcionista, mesma regra do modulo financeiro.
exigirLogin();

$academiaId = academiaAtualId();

$usuarioLogado = usuarioAtual();
$podeGerenciar = in_array($usuarioLogado['perfil'], ['admin', 'recepcionista'], true);
$podeVerFinanceiro = $podeGerenciar;
$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;

try {
    $aluno = buscarAlunoPorId($id, $academiaId);
} catch (Throwable $e) {
    error_log('Erro ao buscar aluno: ' . $e->getMessage());
    http_response_code(500);
    die('Erro ao carregar aluno. Tente novamente mais tarde.');
}

if (!$aluno) {
    http_response_code(404);
    die('Aluno não encontrado.');
}

function valorOuTraco(?string $valor): string
{
    return $valor !== null && $valor !== '' ? $valor : '-';
}

// Diferenca com sinal ("+1,20 kg", "-0,35"), ou texto informando que nao
// ha avaliacao anterior para comparar.
function formatarDiferencaAvaliacao(?array $anterior, array $atual, string $campo, string $unidade): string
{
    if ($anterior === null) {
        return 'primeira avaliação';
    }

    $diferenca = calcularDiferenca((float) $atual[$campo], (float) $anterior[$campo]);

    return ($diferenca > 0 ? '+' : '') . number_format($diferenca, 2, ',', '.') . $unidade . ' desde a anterior';
}

// Cada resumo e carregado separadamente: se um falhar, os demais cards
// continuam aparecendo.
$planoAtivo = null;
$resumoFinanceiro = null;
if ($podeVerFinanceiro) {
    try {
        $planoAtivo = buscarAlunoPlanoAtivo($id, $academiaId);
        $resumoFinanceiro = resumoFinanceiroDoAluno($id, $academiaId);
    } catch (Throwable $e) {
        error_log('Erro ao carregar resumo financeiro do aluno: ' . $e->getMessage());
    }
}

$treinoAtivo = null;
$totalExerciciosTreino = 0;
$erroTreino = false;
try {
    $treinoAtivo = buscarTreinoAtivoDoAluno($id, $academiaId);
    if ($treinoAtivo) {
        $totalExerciciosTreino = count(listarExerciciosDoTreino((int) $treinoAtivo['id'], $academiaId));
    }
} catch (Throwable $e) {
    error_log('Erro ao carregar treino atual do aluno: ' . $e->getMessage());
    $erroTreino = true;
}

$ultimaAvaliacao = null;
$avaliacaoAnterior = null;
$erroAvaliacao = false;
try {
    $avaliacoes = listarAvaliacoesDoAluno($id, $academiaId);
    $ultimaAvaliacao = $avaliacoes[0] ?? null;
    $avaliacaoAnterior = $avaliacoes[1] ?? null;
} catch (Throwable $e) {
    error_log('Erro ao carregar avaliacoes do aluno: ' . $e->getMessage());
    $erroAvaliacao = true;
}

$resumoFrequencia = null;
try {
    $resumoFrequencia = resumoFrequenciaDoAluno($id, $academiaId);
} catch (Throwable $e) {
    error_log('Erro ao carregar frequencia do aluno: ' . $e->getMessage());
}

$mensagemErroCard = 'Não foi possível carregar estas informações.';

iniciarLayout($aluno['nome_completo'], $usuarioLogado, 'alunos');
?>
    <a href="/evfit/pages/alunos/index.php" class="link-voltar"><?= icone('arrow-left') ?> Voltar</a>

    <?php if ($aluno['status'] !== 'ativo'): ?>
        <div class="alerta alerta-aviso" style="margin-top:12px;">
            <strong>Aluno inativo.</strong> O histórico abaixo continua disponível para consulta.
        </div>
    <?php endif; ?>

    <h2 style="margin:8px 0 0;"><?= htmlspecialchars($aluno['nome_completo'], ENT_QUOTES, 'UTF-8') ?></h2>
    <div class="ficha-acoes">
        <a href="/evfit/pages/treinos/index.php?aluno_id=<?= (int) $aluno['id'] ?>" class="btn-outline-laranja">Treinos</a>
        <a href="/evfit/pages/avaliacoes/index.php?aluno_id=<?= (int) $aluno['id'] ?>" class="btn-outline-laranja">Avaliações</a>
        <a href="/evfit/pages/frequencia/index.php?aluno_id=<?= (int) $aluno['id'] ?>" class="btn-outline-laranja">Frequência</a>
        <?php if ($podeGerenciar): ?>
            <a href="/evfit/pages/alunos/plano.php?id=<?= (int) $aluno['id'] ?>" class="btn-outline-laranja">Plano</a>
            <a href="/evfit/pages/alunos/editar.php?id=<?= (int) $aluno['id'] ?>" class="btn-primario">Editar</a>
        <?php endif; ?>
    </div>

    <div class="detalhes-card">
        <span class="badge badge-<?= $aluno['status'] === 'ativo' ? 'ativo' : 'inativo' ?>">
            <?= $aluno['status'] === 'ativo' ? 'Ativo' : 'Inativo' ?>
        </span>

        <div class="detalhes-grid">
            <div>
                <div class="campo-label">CPF</div>
                <div class="campo-valor"><?= htmlspecialchars($aluno['cpf'], ENT_QUOTES, 'UTF-8') ?></div>
            </div>
            <div>
                <div class="campo-label">Telefone</div>
                <div class="campo-valor"><?= htmlspecialchars(valorOuTraco($aluno['telefone']), ENT_QUOTES, 'UTF-8') ?></div>
            </div>
            <div>
                <div class="campo-label">E-mail</div>
                <div class="campo-valor"><?= htmlspecialchars(valorOuTraco($aluno['email']), ENT_QUOTES, 'UTF-8') ?></div>
            </div>
            <div>
                <div class="campo-label">Data de nascimento</div>
                <div class="campo-valor"><?= htmlspecialchars(formatarData($aluno['data_nascimento']), ENT_QUOTES, 'UTF-8') ?></div>
            </div>
            <div>
                <div class="campo-label">Endereço</div>
                <div class="campo-valor"><?= htmlspecialchars(valorOuTraco($aluno['endereco']), ENT_QUOTES, 'UTF-8') ?></div>
            </div>
            <div>
                <div class="campo-label">Contato de emergência</div>
                <div class="campo-valor">
                    <?= htmlspecialchars(valorOuTraco($aluno['contato_emergencia_nome']), ENT_QUOTES, 'UTF-8') ?>
                    <?php if (!empty($aluno['contato_emergencia_telefone'])): ?>
                        - <?= htmlspecialchars($aluno['contato_emergencia_telefone'], ENT_QUOTES, 'UTF-8') ?>
                    <?php endif; ?>
                </div>
            </div>
            <div>
                <div class="campo-label">Cadastrado por</div>
                <div class="campo-valor"><?= htmlspecialchars(valorOuTraco($aluno['cadastrado_por_nome']), ENT_QUOTES, 'UTF-8') ?></div>
            </div>
            <div>
                <div class="campo-label">Data de cadastro</div>
                <div class="campo-valor"><?= htmlspecialchars(formatarDataHora($aluno['data_cadastro']), ENT_QUOTES, 'UTF-8') ?></div>
            </div>
        </div>

        <?php if (!empty($aluno['observacoes'])): ?>
            <div style="margin-top: 16px;">
                <div class="campo-label">Observações</div>
                <div class="campo-valor"><?= nl2br(htmlspecialchars($aluno['observacoes'], ENT_QUOTES, 'UTF-8')) ?></div>
            </div>
        <?php endif; ?>
    </div>

    <div class="ficha-resumo">
        <?php if ($podeVerFinanceiro): ?>
            <section class="resumo-card">
                <h3 class="resumo-card-titulo"><?= icone('card', 16) ?> Plano e financeiro</h3>
                <?php if ($resumoFinanceiro === null): ?>
                    <p class="resumo-vazio"><?= $mensagemErroCard ?></p>
                <?php else: ?>
                    <?php
                    $situacao = situacaoFinanceiraAluno($resumoFinanceiro, $planoAtivo !== null);
                    $proxima = $resumoFinanceiro['proxima'];
                    ?>
                    <p class="resumo-destaque">
                        <?= $planoAtivo ? htmlspecialchars($planoAtivo['plano_nome'], ENT_QUOTES, 'UTF-8') : 'Sem plano ativo' ?>
                    </p>
                    <?php if ($planoAtivo): ?>
                        <div class="resumo-linha">
                            <span>Valor / início</span>
                            <span><?= formatarMoeda((float) $planoAtivo['plano_valor']) ?> desde <?= htmlspecialchars(formatarData($planoAtivo['data_inicio']), ENT_QUOTES, 'UTF-8') ?></span>
                        </div>
                    <?php endif; ?>
                    <div class="resumo-linha">
                        <span>Situação financeira</span>
                        <span><span class="badge <?= $situacao['classe'] ?>"><?= $situacao['rotulo'] ?></span></span>
                    </div>
                    <div class="resumo-linha">
                        <span>Próxima a pagar</span>
                        <span>
                            <?php if ($proxima): ?>
                                <?= formatarMoeda($proxima['saldo']) ?> &middot; vence <?= htmlspecialchars(formatarData($proxima['data_vencimento']), ENT_QUOTES, 'UTF-8') ?>
                                (<?= htmlspecialchars(formatarCompetencia($proxima['competencia']), ENT_QUOTES, 'UTF-8') ?>)
                            <?php else: ?>
                                Nenhuma mensalidade em aberto
                            <?php endif; ?>
                        </span>
                    </div>
                    <div class="resumo-linha">
                        <span>Saldo em aberto</span>
                        <span><strong><?= formatarMoeda($resumoFinanceiro['saldo_aberto']) ?></strong></span>
                    </div>
                <?php endif; ?>
                <a href="/evfit/pages/alunos/plano.php?id=<?= (int) $aluno['id'] ?>" class="resumo-ver-tudo">Ver tudo &rarr;</a>
            </section>
        <?php endif; ?>

        <section class="resumo-card">
            <h3 class="resumo-card-titulo"><?= icone('activity', 16) ?> Treino atual</h3>
            <?php if ($erroTreino): ?>
                <p class="resumo-vazio"><?= $mensagemErroCard ?></p>
            <?php elseif (!$treinoAtivo): ?>
                <p class="resumo-vazio">Sem treino ativo.</p>
            <?php else: ?>
                <p class="resumo-destaque"><?= htmlspecialchars($treinoAtivo['nome'], ENT_QUOTES, 'UTF-8') ?></p>
                <div class="resumo-linha">
                    <span>Objetivo</span>
                    <span><?= htmlspecialchars(valorOuTraco($treinoAtivo['objetivo']), ENT_QUOTES, 'UTF-8') ?></span>
                </div>
                <div class="resumo-linha">
                    <span>Instrutor</span>
                    <span><?= htmlspecialchars($treinoAtivo['instrutor_nome'], ENT_QUOTES, 'UTF-8') ?></span>
                </div>
                <div class="resumo-linha">
                    <span>Criado em</span>
                    <span><?= htmlspecialchars(formatarDataHora($treinoAtivo['data_criacao']), ENT_QUOTES, 'UTF-8') ?></span>
                </div>
                <div class="resumo-linha">
                    <span>Exercícios</span>
                    <span><?= $totalExerciciosTreino ?></span>
                </div>
            <?php endif; ?>
            <a href="/evfit/pages/treinos/index.php?aluno_id=<?= (int) $aluno['id'] ?>" class="resumo-ver-tudo">Ver tudo &rarr;</a>
        </section>

        <section class="resumo-card">
            <h3 class="resumo-card-titulo"><?= icone('bar-chart', 16) ?> Última avaliação</h3>
            <?php if ($erroAvaliacao): ?>
                <p class="resumo-vazio"><?= $mensagemErroCard ?></p>
            <?php elseif (!$ultimaAvaliacao): ?>
                <p class="resumo-vazio">Nenhuma avaliação registrada.</p>
            <?php else: ?>
                <p class="resumo-destaque"><?= htmlspecialchars(formatarData($ultimaAvaliacao['data_avaliacao']), ENT_QUOTES, 'UTF-8') ?></p>
                <div class="resumo-linha">
                    <span>Peso</span>
                    <span>
                        <?= number_format((float) $ultimaAvaliacao['peso'], 2, ',', '.') ?> kg
                        <br><small class="nota"><?= htmlspecialchars(formatarDiferencaAvaliacao($avaliacaoAnterior, $ultimaAvaliacao, 'peso', ' kg'), ENT_QUOTES, 'UTF-8') ?></small>
                    </span>
                </div>
                <div class="resumo-linha">
                    <span>IMC</span>
                    <span>
                        <?= number_format((float) $ultimaAvaliacao['imc'], 2, ',', '.') ?>
                        <br><small class="nota"><?= htmlspecialchars(formatarDiferencaAvaliacao($avaliacaoAnterior, $ultimaAvaliacao, 'imc', ''), ENT_QUOTES, 'UTF-8') ?></small>
                    </span>
                </div>
            <?php endif; ?>
            <a href="/evfit/pages/avaliacoes/index.php?aluno_id=<?= (int) $aluno['id'] ?>" class="resumo-ver-tudo">Ver tudo &rarr;</a>
        </section>

        <section class="resumo-card">
            <h3 class="resumo-card-titulo"><?= icone('clock', 16) ?> Frequência</h3>
            <?php if ($resumoFrequencia === null): ?>
                <p class="resumo-vazio"><?= $mensagemErroCard ?></p>
            <?php else: ?>
                <p class="resumo-destaque">
                    <?= $resumoFrequencia['ultima_entrada'] ? 'Última entrada: ' . htmlspecialchars(formatarDataHora($resumoFrequencia['ultima_entrada']), ENT_QUOTES, 'UTF-8') : 'Nenhuma entrada registrada' ?>
                </p>
                <div class="resumo-linha">
                    <span>Entradas em <?= date('m/Y') ?></span>
                    <span><?= $resumoFrequencia['mes_atual'] ?></span>
                </div>
                <div class="resumo-linha">
                    <span>Entradas em <?= date('m/Y', strtotime('first day of last month')) ?></span>
                    <span><?= $resumoFrequencia['mes_anterior'] ?></span>
                </div>
            <?php endif; ?>
            <a href="/evfit/pages/frequencia/index.php?aluno_id=<?= (int) $aluno['id'] ?>" class="resumo-ver-tudo">Ver tudo &rarr;</a>
        </section>
    </div>
<?php finalizarLayout(); ?>
