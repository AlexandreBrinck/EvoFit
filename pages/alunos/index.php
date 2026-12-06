<?php

require_once __DIR__ . '/../../includes/layout.php';
require_once __DIR__ . '/../../includes/alunos.php';

// Todos os perfis podem consultar alunos.
exigirLogin();

$academiaId = academiaAtualId();

$usuarioLogado = usuarioAtual();
$podeGerenciar = in_array($usuarioLogado['perfil'], ['admin', 'recepcionista'], true);

$busca = trim($_GET['busca'] ?? '');
$statusFiltro = $_GET['status'] ?? '';

try {
    $alunos = listarAlunos($academiaId, $busca !== '' ? $busca : null, $statusFiltro !== '' ? $statusFiltro : null);
    $erroCarregamento = null;
} catch (Throwable $e) {
    error_log('Erro ao listar alunos: ' . $e->getMessage());
    $alunos = [];
    $erroCarregamento = 'Não foi possível carregar a lista de alunos. Tente novamente mais tarde.';
}

$mensagemSucesso = $_SESSION['flash_sucesso'] ?? null;
unset($_SESSION['flash_sucesso']);

$mensagemErro = $_SESSION['flash_erro'] ?? null;
unset($_SESSION['flash_erro']);

iniciarLayout('Alunos', $usuarioLogado, 'alunos', 'conteudo conteudo-larga');
?>
    <div class="cabecalho-pagina">
        <h2>Alunos</h2>
        <?php if ($podeGerenciar): ?>
            <a href="/evfit/pages/alunos/novo.php" class="btn-primario">+ Novo aluno</a>
        <?php endif; ?>
    </div>

    <?php if ($mensagemSucesso): ?>
        <div class="alerta alerta-sucesso"><?= htmlspecialchars($mensagemSucesso, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>
    <?php if ($mensagemErro): ?>
        <div class="alerta alerta-erro"><?= htmlspecialchars($mensagemErro, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>
    <?php if ($erroCarregamento): ?>
        <div class="alerta alerta-erro"><?= htmlspecialchars($erroCarregamento, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <form method="GET" action="/evfit/pages/alunos/index.php" class="form-busca">
        <div class="campo">
            <label for="busca">Buscar por nome ou CPF</label>
            <input type="text" id="busca" name="busca" value="<?= htmlspecialchars($busca, ENT_QUOTES, 'UTF-8') ?>" placeholder="Nome ou CPF">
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
                <a href="/evfit/pages/alunos/index.php" class="link-acao">Limpar filtros</a>
            </div>
        <?php endif; ?>
    </form>

    <?php if (empty($alunos)): ?>
        <div class="estado-vazio">
            <div class="estado-vazio-icone"><?= icone('users') ?></div>
            <h3>Nenhum aluno encontrado</h3>
            <p><?= ($busca !== '' || $statusFiltro !== '') ? 'Ajuste os filtros de busca ou cadastre um novo aluno.' : 'Comece cadastrando o primeiro aluno da academia.' ?></p>
            <?php if ($podeGerenciar): ?>
                <a href="/evfit/pages/alunos/novo.php" class="btn-primario">+ Novo aluno</a>
            <?php endif; ?>
        </div>
    <?php else: ?>
    <div class="tabela-wrapper">
        <table class="tabela">
            <thead>
            <tr>
                <th>Nome</th>
                <th>CPF</th>
                <th>Telefone</th>
                <th>Status</th>
                <th>Cadastrado em</th>
                <th>Ações</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($alunos as $a): ?>
                <tr>
                    <td><?= htmlspecialchars($a['nome_completo'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= htmlspecialchars($a['cpf'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= htmlspecialchars($a['telefone'] ?? '-', ENT_QUOTES, 'UTF-8') ?></td>
                    <td>
                        <span class="badge badge-<?= $a['status'] === 'ativo' ? 'ativo' : 'inativo' ?>">
                            <?= $a['status'] === 'ativo' ? 'Ativo' : 'Inativo' ?>
                        </span>
                    </td>
                    <td><?= htmlspecialchars(formatarData($a['data_cadastro']), ENT_QUOTES, 'UTF-8') ?></td>
                    <td class="acoes">
                        <a href="/evfit/pages/alunos/visualizar.php?id=<?= (int) $a['id'] ?>" class="link-acao">Ver</a>
                        <?php if ($podeGerenciar): ?>
                            <a href="/evfit/pages/alunos/editar.php?id=<?= (int) $a['id'] ?>" class="link-acao">Editar</a>
                            <form method="POST" action="/evfit/pages/alunos/status.php" class="form-inline"
                                  data-confirmar data-mensagem="<?= htmlspecialchars(($a['status'] === 'ativo' ? 'Inativar' : 'Ativar') . ' este aluno?', ENT_QUOTES, 'UTF-8') ?>">
                                <?= campoCsrf() ?>
                                <input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
                                <button type="submit" class="link-acao link-acao-botao">
                                    <?= $a['status'] === 'ativo' ? 'Inativar' : 'Ativar' ?>
                                </button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
<?php finalizarLayout(); ?>
