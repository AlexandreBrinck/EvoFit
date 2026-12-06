<?php

require_once __DIR__ . '/../../includes/layout.php';
require_once __DIR__ . '/../../includes/alunos.php';

// Todos os perfis podem consultar dados do aluno.
exigirLogin();

$usuarioLogado = usuarioAtual();
$podeGerenciar = in_array($usuarioLogado['perfil'], ['admin', 'recepcionista'], true);
$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;

try {
    $aluno = buscarAlunoPorId($id);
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

iniciarLayout($aluno['nome_completo'], $usuarioLogado, 'alunos');
?>
    <a href="/evfit/pages/alunos/index.php" class="link-acao">&larr; Voltar</a>
    <div class="cabecalho-pagina" style="margin-top:8px;">
        <h2><?= htmlspecialchars($aluno['nome_completo'], ENT_QUOTES, 'UTF-8') ?></h2>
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
                <div class="campo-valor"><?= htmlspecialchars(valorOuTraco($aluno['data_nascimento']), ENT_QUOTES, 'UTF-8') ?></div>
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
                <div class="campo-valor"><?= htmlspecialchars($aluno['data_cadastro'], ENT_QUOTES, 'UTF-8') ?></div>
            </div>
        </div>

        <?php if (!empty($aluno['observacoes'])): ?>
            <div style="margin-top: 16px;">
                <div class="campo-label">Observações</div>
                <div class="campo-valor"><?= nl2br(htmlspecialchars($aluno['observacoes'], ENT_QUOTES, 'UTF-8')) ?></div>
            </div>
        <?php endif; ?>
    </div>
<?php finalizarLayout(); ?>
