<?php

require_once __DIR__ . '/../../includes/layout.php';
require_once __DIR__ . '/../../includes/treinos.php';

// Apenas admin e instrutor editam treinos
// (recepcionista apenas consulta).
exigirPerfil(['admin', 'instrutor']);

$academiaId = academiaAtualId();

$usuarioLogado = usuarioAtual();
$id = isset($_GET['id']) ? (int) $_GET['id'] : (isset($_POST['id']) ? (int) $_POST['id'] : 0);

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

$erros = [];
$valores = [
    'nome' => $treino['nome'],
    'objetivo' => (string) $treino['objetivo'],
    'observacoes' => (string) $treino['observacoes'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (array_keys($valores) as $campo) {
        $valores[$campo] = $_POST[$campo] ?? '';
    }

    try {
        $resultado = atualizarTreino($id, $academiaId, $valores);
    } catch (Throwable $e) {
        error_log('Erro ao atualizar treino: ' . $e->getMessage());
        $resultado = ['sucesso' => false, 'erros' => ['Erro ao salvar o treino. Tente novamente mais tarde.']];
    }

    if ($resultado['sucesso']) {
        $_SESSION['flash_sucesso'] = $resultado['mensagem'];
        header('Location: ' . destinoMantendoVoltar('/evfit/pages/treinos/index.php?aluno_id=' . (int) $treino['aluno_id']));
        exit;
    }

    $erros = $resultado['erros'];
}

try {
    $exerciciosDoTreino = listarExerciciosDoTreino($id, $academiaId);
} catch (Throwable $e) {
    error_log('Erro ao listar exercicios do treino: ' . $e->getMessage());
    $exerciciosDoTreino = [];
}

$mensagemSucesso = $_SESSION['flash_sucesso'] ?? null;
unset($_SESSION['flash_sucesso']);

$mensagemErro = $_SESSION['flash_erro'] ?? null;
unset($_SESSION['flash_erro']);

iniciarLayout('Editar treino', $usuarioLogado, 'treinos', 'conteudo conteudo-larga');
?>
    <a href="<?= htmlspecialchars(urlVoltar('/evfit/pages/treinos/index.php?aluno_id=' . (int) $treino['aluno_id']), ENT_QUOTES, 'UTF-8') ?>" class="link-voltar"><?= icone('arrow-left') ?> Voltar</a>
    <h2>Editar treino</h2>
    <p class="nota">
        Aluno: <strong><?= htmlspecialchars($treino['aluno_nome'], ENT_QUOTES, 'UTF-8') ?></strong> -
        <span class="badge <?= classeBadgeTreino($treino['status']) ?>"><?= rotuloTreino($treino['status']) ?></span>
    </p>

    <?php if ($mensagemSucesso): ?>
        <div class="alerta alerta-sucesso"><?= htmlspecialchars($mensagemSucesso, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>
    <?php if ($mensagemErro): ?>
        <div class="alerta alerta-erro"><?= htmlspecialchars($mensagemErro, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <?php if (!empty($erros)): ?>
        <div class="alerta alerta-erro">
            <ul>
                <?php foreach ($erros as $erro): ?>
                    <li><?= htmlspecialchars($erro, ENT_QUOTES, 'UTF-8') ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form method="POST" action="<?= htmlspecialchars(mantendoVoltar('/evfit/pages/treinos/editar.php?id=' . (int) $id), ENT_QUOTES, 'UTF-8') ?>" class="form-cadastro largo" novalidate>
        <?= campoCsrf() ?>
        <input type="hidden" name="id" value="<?= (int) $id ?>">

        <label for="nome">Nome do treino *</label>
        <input type="text" id="nome" name="nome" required
               value="<?= htmlspecialchars($valores['nome'], ENT_QUOTES, 'UTF-8') ?>">

        <label for="objetivo">Objetivo</label>
        <input type="text" id="objetivo" name="objetivo" maxlength="150"
               value="<?= htmlspecialchars($valores['objetivo'], ENT_QUOTES, 'UTF-8') ?>">

        <label for="observacoes">Observações</label>
        <textarea id="observacoes" name="observacoes" rows="4"><?= htmlspecialchars($valores['observacoes'], ENT_QUOTES, 'UTF-8') ?></textarea>

        <p class="nota">O status (ativo/encerrado) é alterado automaticamente ao cadastrar um novo treino para o aluno.</p>

        <div class="acoes-form">
            <button type="submit" class="btn-primario">Salvar alterações</button>
        </div>
    </form>

    <div class="tabela-wrapper" style="margin-top:24px;">
        <div class="cabecalho-pagina">
            <h3 style="margin:0;">Exercícios do treino</h3>
            <a href="<?= htmlspecialchars(comOrigem('/evfit/pages/treinos/exercicio_novo.php?treino_id=' . (int) $id), ENT_QUOTES, 'UTF-8') ?>" class="btn-primario">+ Adicionar exercício</a>
        </div>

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
                    <th>Ações</th>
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
                        <td class="acoes">
                            <a href="<?= htmlspecialchars(comOrigem('/evfit/pages/treinos/exercicio_editar.php?id=' . (int) $te['id']), ENT_QUOTES, 'UTF-8') ?>" class="link-acao">Editar</a>
                            <form method="POST" action="<?= htmlspecialchars(mantendoVoltar('/evfit/pages/treinos/exercicio_remover.php'), ENT_QUOTES, 'UTF-8') ?>" class="form-inline"
                                  data-confirmar data-mensagem="Remover este exercício do treino?">
                                <?= campoCsrf() ?>
                                <input type="hidden" name="id" value="<?= (int) $te['id'] ?>">
                                <button type="submit" class="link-acao link-acao-botao">Remover</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
<?php finalizarLayout(); ?>
