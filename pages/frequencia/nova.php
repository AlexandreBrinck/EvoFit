<?php

require_once __DIR__ . '/../../includes/layout.php';
require_once __DIR__ . '/../../includes/alunos.php';
require_once __DIR__ . '/../../includes/frequencia.php';
require_once __DIR__ . '/../../includes/pagamentos.php'; // resumoFinanceiroDoAluno()

// Apenas admin e recepcionista registram entrada
// (instrutor nao registra entrada).
// Regras (validadas no backend, em registrarEntrada()): aluno inativo nao
// registra entrada; uma segunda entrada no mesmo dia so e gravada com a
// confirmacao "Registrar mesmo assim". Mensalidade vencida gera apenas um
// aviso, sem bloquear.
exigirPerfil(['admin', 'recepcionista']);

$academiaId = academiaAtualId();

$usuarioLogado = usuarioAtual();
$alunoIdPreSelecionado = isset($_GET['aluno_id']) ? (int) $_GET['aluno_id'] : 0;

try {
    $alunosAtivos = listarAlunos($academiaId, null, 'ativo');
} catch (Throwable $e) {
    error_log('Erro ao listar alunos: ' . $e->getMessage());
    $alunosAtivos = [];
}

$erros = [];
$entradasNoDia = [];
$valores = [
    'aluno_id' => $alunoIdPreSelecionado > 0 ? (string) $alunoIdPreSelecionado : '',
    'data_hora_entrada' => date('Y-m-d\TH:i'),
    'observacoes' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($valores as $campo => $_) {
        $valores[$campo] = $_POST[$campo] ?? '';
    }

    $alunoIdSelecionado = (int) $valores['aluno_id'];

    if ($alunoIdSelecionado <= 0) {
        $erros[] = 'Selecione um aluno.';
    } else {
        $confirmarDuplicada = ($_POST['confirmar_duplicada'] ?? '') === '1';

        try {
            $resultado = registrarEntrada($alunoIdSelecionado, $academiaId, (int) $usuarioLogado['id'], $valores, $confirmarDuplicada);
        } catch (Throwable $e) {
            error_log('Erro ao registrar entrada: ' . $e->getMessage());
            $resultado = ['sucesso' => false, 'erros' => ['Erro ao registrar a entrada. Tente novamente mais tarde.']];
        }

        if ($resultado['sucesso']) {
            $_SESSION['flash_sucesso'] = $resultado['mensagem'];

            // Aviso (sem bloquear) de mensalidade vencida.
            try {
                $financeiro = resumoFinanceiroDoAluno($alunoIdSelecionado, $academiaId);
                if ($financeiro['vencidas'] > 0) {
                    $_SESSION['flash_aviso'] = 'Atenção: este aluno tem ' . $financeiro['vencidas']
                        . ($financeiro['vencidas'] === 1 ? ' mensalidade vencida' : ' mensalidades vencidas')
                        . ' (' . formatarMoeda($financeiro['saldo_vencido']) . ' em atraso).';
                }
            } catch (Throwable $e) {
                error_log('Erro ao verificar mensalidades vencidas na frequencia: ' . $e->getMessage());
            }

            header('Location: ' . destinoMantendoVoltar('/evfit/pages/frequencia/index.php?aluno_id=' . $alunoIdSelecionado));
            exit;
        }

        $erros = $resultado['erros'];
        $entradasNoDia = $resultado['entradas_no_dia'] ?? [];
    }
}

iniciarLayout('Registrar entrada', $usuarioLogado, 'frequencia');
?>
    <a href="<?= htmlspecialchars(urlVoltar('/evfit/pages/frequencia/geral.php'), ENT_QUOTES, 'UTF-8') ?>" class="link-voltar"><?= icone('arrow-left') ?> Voltar</a>
    <h2>Registrar entrada</h2>

    <?php if (!empty($erros)): ?>
        <div class="alerta alerta-erro">
            <ul>
                <?php foreach ($erros as $erro): ?>
                    <li><?= htmlspecialchars($erro, ENT_QUOTES, 'UTF-8') ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form method="POST" action="<?= htmlspecialchars(mantendoVoltar('/evfit/pages/frequencia/nova.php'), ENT_QUOTES, 'UTF-8') ?>" class="form-cadastro" novalidate>
        <?= campoCsrf() ?>
        <label for="aluno_id">Aluno *</label>
        <select id="aluno_id" name="aluno_id" required>
            <option value="">Selecione...</option>
            <?php foreach ($alunosAtivos as $a): ?>
                <option value="<?= (int) $a['id'] ?>" <?= (string) $a['id'] === $valores['aluno_id'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($a['nome_completo'], ENT_QUOTES, 'UTF-8') ?>
                </option>
            <?php endforeach; ?>
        </select>

        <label for="data_hora_entrada">Data/hora da entrada *</label>
        <input type="datetime-local" id="data_hora_entrada" name="data_hora_entrada" required
               value="<?= htmlspecialchars($valores['data_hora_entrada'], ENT_QUOTES, 'UTF-8') ?>">

        <label for="observacoes">Observações</label>
        <textarea id="observacoes" name="observacoes" rows="3"><?= htmlspecialchars($valores['observacoes'], ENT_QUOTES, 'UTF-8') ?></textarea>

        <?php if (!empty($entradasNoDia)): ?>
            <div class="alerta alerta-aviso">
                Este aluno já tem <?= count($entradasNoDia) === 1 ? 'uma entrada registrada' : count($entradasNoDia) . ' entradas registradas' ?>
                em <?= htmlspecialchars(formatarData(substr($valores['data_hora_entrada'], 0, 10)), ENT_QUOTES, 'UTF-8') ?>
                (<?= htmlspecialchars(implode(', ', $entradasNoDia), ENT_QUOTES, 'UTF-8') ?>).
                Confirme abaixo para registrar outra entrada no mesmo dia.
                <label class="campo-confirmacao">
                    <input type="checkbox" name="confirmar_duplicada" value="1">
                    Registrar mesmo assim
                </label>
            </div>
        <?php endif; ?>

        <div class="acoes-form">
            <button type="submit" class="btn-primario">Registrar entrada</button>
        </div>
    </form>
<?php finalizarLayout(); ?>
