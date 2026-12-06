<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/alunos.php'; // buscarAlunoPorId()

// Modulo de avaliacoes fisicas e evolucao.
// Controle de acesso e feito nas paginas via exigirLogin()/exigirPerfil()
// (includes/auth.php). Cada nova avaliacao gera um novo registro - nunca
// substitui a anterior (mesmo padrao aplicado ao historico de treinos).
//
// Multi-academia: avaliacoes e medidas herdam a academia pelo aluno
// (avaliacoes_fisicas -> alunos.academia_id).

// Lista fixa de medidas corporais suportadas pelo formulario. A coluna
// tipo_medida continua livre (VARCHAR) - esta lista apenas define quais
// campos o formulario oferece, sem exigir alteracao no schema para
// adicionar/remover tipos no futuro.
const MEDIDAS_TIPOS = [
    'braco' => 'Braço',
    'peito' => 'Peito',
    'cintura' => 'Cintura',
    'abdomen' => 'Abdômen',
    'quadril' => 'Quadril',
    'coxa' => 'Coxa',
    'panturrilha' => 'Panturrilha',
];

function listarAvaliacoesDoAluno(int $alunoId, int $academiaId): array
{
    $pdo = getConexao();
    $stmt = $pdo->prepare(
        'SELECT av.id, av.aluno_id, av.avaliador_id, av.data_avaliacao, av.peso, av.altura, av.imc,
                av.percentual_gordura, av.observacoes,
                u.nome AS avaliador_nome
         FROM avaliacoes_fisicas av
         JOIN alunos a ON a.id = av.aluno_id
         JOIN usuarios u ON u.id = av.avaliador_id
         WHERE av.aluno_id = ? AND a.academia_id = ?
         ORDER BY av.data_avaliacao DESC, av.id DESC'
    );
    $stmt->execute([$alunoId, $academiaId]);

    return $stmt->fetchAll();
}

function buscarAvaliacaoPorId(int $id, int $academiaId): ?array
{
    $pdo = getConexao();
    $stmt = $pdo->prepare(
        'SELECT av.id, av.aluno_id, av.avaliador_id, av.data_avaliacao, av.peso, av.altura, av.imc,
                av.percentual_gordura, av.observacoes,
                a.nome_completo AS aluno_nome,
                u.nome AS avaliador_nome
         FROM avaliacoes_fisicas av
         JOIN alunos a ON a.id = av.aluno_id
         JOIN usuarios u ON u.id = av.avaliador_id
         WHERE av.id = ? AND a.academia_id = ?
         LIMIT 1'
    );
    $stmt->execute([$id, $academiaId]);
    $avaliacao = $stmt->fetch();

    return $avaliacao ?: null;
}

// Ordenado por id (ordem de insercao = ordem fixa de MEDIDAS_TIPOS usada
// no cadastro/edicao), assim a exibicao fica sempre consistente.
function listarMedidasDaAvaliacao(int $avaliacaoId, int $academiaId): array
{
    $pdo = getConexao();
    $stmt = $pdo->prepare(
        'SELECT m.id, m.avaliacao_id, m.tipo_medida, m.valor_cm
         FROM avaliacao_medidas m
         JOIN avaliacoes_fisicas av ON av.id = m.avaliacao_id
         JOIN alunos a ON a.id = av.aluno_id
         WHERE m.avaliacao_id = ? AND a.academia_id = ?
         ORDER BY m.id ASC'
    );
    $stmt->execute([$avaliacaoId, $academiaId]);

    return $stmt->fetchAll();
}

// Mapa tipo_medida => valor_cm, para prefill do formulario de edicao.
function mapaMedidasPorTipo(int $avaliacaoId, int $academiaId): array
{
    $mapa = [];
    foreach (listarMedidasDaAvaliacao($avaliacaoId, $academiaId) as $m) {
        $mapa[$m['tipo_medida']] = $m['valor_cm'];
    }

    return $mapa;
}

// IMC = peso / altura^2, arredondado para 2 casas decimais (coluna
// DECIMAL(4,2)). Sempre calculado pela aplicacao,
// nunca informado manualmente pelo usuario).
function calcularImc(float $peso, float $altura): float
{
    return round($peso / ($altura * $altura), 2);
}

// Aceita "75.5" ou "75,5". Retorna null se vazio ou nao numerico.
function parseNumeroDecimal(string $valor): ?float
{
    $valor = trim($valor);

    if ($valor === '') {
        return null;
    }

    $valor = str_replace(',', '.', $valor);

    if (!is_numeric($valor)) {
        return null;
    }

    return round((float) $valor, 2);
}

function validarDadosAvaliacao(string $dataAvaliacao, ?float $peso, ?float $altura, ?float $percentualGordura): array
{
    $erros = [];

    $data = DateTime::createFromFormat('Y-m-d', $dataAvaliacao);
    if (!$data || $data->format('Y-m-d') !== $dataAvaliacao) {
        $erros[] = 'Data da avaliação inválida.';
    } elseif ($data > new DateTime()) {
        $erros[] = 'Data da avaliação não pode ser no futuro.';
    }

    // Limites conforme a capacidade das colunas (peso DECIMAL(5,2),
    // altura DECIMAL(3,2)) - evita erro de truncamento no banco e
    // barra dados claramente invalidos.
    if ($peso === null || $peso <= 0 || $peso > 999.99) {
        $erros[] = 'Informe um peso válido, maior que zero (em kg).';
    }

    if ($altura === null || $altura <= 0 || $altura > 9.99) {
        $erros[] = 'Informe uma altura válida, maior que zero (em metros, ex: 1.75).';
    }

    if ($percentualGordura !== null && ($percentualGordura < 0 || $percentualGordura > 99.99)) {
        $erros[] = 'Percentual de gordura inválido.';
    }

    return $erros;
}

// Retorna ['valores' => [tipo_medida => valor_cm], 'erros' => [...]].
// Ignora campos vazios (medida opcional); valida os preenchidos.
function parseMedidas(array $medidasRaw): array
{
    $valores = [];
    $erros = [];

    foreach (MEDIDAS_TIPOS as $chave => $rotulo) {
        $bruto = trim((string) ($medidasRaw[$chave] ?? ''));
        if ($bruto === '') {
            continue;
        }

        $valor = parseNumeroDecimal($bruto);
        if ($valor === null || $valor <= 0 || $valor > 999.99) {
            $erros[] = "Medida \"{$rotulo}\" inválida.";
            continue;
        }

        $valores[$rotulo] = $valor;
    }

    return ['valores' => $valores, 'erros' => $erros];
}

// O aluno precisa ser da academia informada; o avaliador e sempre o
// usuario logado (passado pela pagina).
function criarAvaliacao(int $alunoId, int $academiaId, int $avaliadorId, array $dados, array $medidasRaw): array
{
    if (!buscarAlunoPorId($alunoId, $academiaId)) {
        return ['sucesso' => false, 'erros' => ['Aluno não encontrado.']];
    }

    $dataAvaliacao = trim($dados['data_avaliacao'] ?? '');
    $peso = parseNumeroDecimal($dados['peso'] ?? '');
    $altura = parseNumeroDecimal($dados['altura'] ?? '');
    $percentualGordura = parseNumeroDecimal($dados['percentual_gordura'] ?? '');
    $observacoes = trim($dados['observacoes'] ?? '');

    $erros = validarDadosAvaliacao($dataAvaliacao, $peso, $altura, $percentualGordura);

    $medidas = parseMedidas($medidasRaw);
    $erros = array_merge($erros, $medidas['erros']);

    if (!empty($erros)) {
        return ['sucesso' => false, 'erros' => $erros];
    }

    $imc = calcularImc($peso, $altura);
    if ($imc <= 0 || $imc > 99.99) {
        return ['sucesso' => false, 'erros' => ['Peso e altura informados geram um IMC fora da faixa válida. Confira os valores.']];
    }

    $pdo = getConexao();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare(
            'INSERT INTO avaliacoes_fisicas (aluno_id, avaliador_id, data_avaliacao, peso, altura, imc, percentual_gordura, observacoes)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $alunoId,
            $avaliadorId,
            $dataAvaliacao,
            $peso,
            $altura,
            $imc,
            $percentualGordura,
            $observacoes !== '' ? $observacoes : null,
        ]);
        $novoId = (int) $pdo->lastInsertId();

        inserirMedidas($pdo, $novoId, $medidas['valores']);

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    return ['sucesso' => true, 'mensagem' => 'Avaliação cadastrada com sucesso.', 'id' => $novoId];
}

// Atualiza a avaliacao existente (recalculando o IMC) e substitui as
// medidas vinculadas a ela. Nao cria um novo registro em avaliacoes_fisicas.
function atualizarAvaliacao(int $id, int $academiaId, array $dados, array $medidasRaw): array
{
    $avaliacaoExistente = buscarAvaliacaoPorId($id, $academiaId);
    if (!$avaliacaoExistente) {
        return ['sucesso' => false, 'erros' => ['Avaliação não encontrada.']];
    }

    $dataAvaliacao = trim($dados['data_avaliacao'] ?? '');
    $peso = parseNumeroDecimal($dados['peso'] ?? '');
    $altura = parseNumeroDecimal($dados['altura'] ?? '');
    $percentualGordura = parseNumeroDecimal($dados['percentual_gordura'] ?? '');
    $observacoes = trim($dados['observacoes'] ?? '');

    $erros = validarDadosAvaliacao($dataAvaliacao, $peso, $altura, $percentualGordura);

    $medidas = parseMedidas($medidasRaw);
    $erros = array_merge($erros, $medidas['erros']);

    if (!empty($erros)) {
        return ['sucesso' => false, 'erros' => $erros];
    }

    $imc = calcularImc($peso, $altura);
    if ($imc <= 0 || $imc > 99.99) {
        return ['sucesso' => false, 'erros' => ['Peso e altura informados geram um IMC fora da faixa válida. Confira os valores.']];
    }

    $pdo = getConexao();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare(
            'UPDATE avaliacoes_fisicas
             SET data_avaliacao = ?, peso = ?, altura = ?, imc = ?, percentual_gordura = ?, observacoes = ?
             WHERE id = ?'
        );
        $stmt->execute([
            $dataAvaliacao,
            $peso,
            $altura,
            $imc,
            $percentualGordura,
            $observacoes !== '' ? $observacoes : null,
            $id,
        ]);

        $stmtLimpa = $pdo->prepare('DELETE FROM avaliacao_medidas WHERE avaliacao_id = ?');
        $stmtLimpa->execute([$id]);

        inserirMedidas($pdo, $id, $medidas['valores']);

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    return ['sucesso' => true, 'mensagem' => 'Avaliação atualizada com sucesso.'];
}

function inserirMedidas(PDO $pdo, int $avaliacaoId, array $valoresPorTipo): void
{
    if (empty($valoresPorTipo)) {
        return;
    }

    $stmt = $pdo->prepare('INSERT INTO avaliacao_medidas (avaliacao_id, tipo_medida, valor_cm) VALUES (?, ?, ?)');
    foreach ($valoresPorTipo as $tipo => $valor) {
        $stmt->execute([$avaliacaoId, $tipo, $valor]);
    }
}

// Diferenca entre o valor atual e o anterior, arredondada - usada na
// secao de evolucao (peso, IMC e medidas em comum entre duas avaliacoes).
function calcularDiferenca(float $atual, float $anterior): float
{
    return round($atual - $anterior, 2);
}

// ============================================================
// Series de evolucao (grafico da tela de avaliacoes do aluno)
// ============================================================

// Indicadores que o grafico oferece, na ordem do seletor: peso, IMC,
// percentual de gordura e cada medida corporal de MEDIDAS_TIPOS.
// 'decimais' e a precisao usada para exibir os valores.
function indicadoresEvolucao(): array
{
    $indicadores = [
        'peso' => ['rotulo' => 'Peso', 'unidade' => 'kg', 'decimais' => 2],
        'imc' => ['rotulo' => 'IMC', 'unidade' => '', 'decimais' => 2],
        'gordura' => ['rotulo' => '% de gordura', 'unidade' => '%', 'decimais' => 2],
    ];

    foreach (MEDIDAS_TIPOS as $chave => $rotulo) {
        $indicadores['medida_' . $chave] = ['rotulo' => $rotulo, 'unidade' => 'cm', 'decimais' => 2];
    }

    return $indicadores;
}

// Todas as avaliacoes do aluno em ordem de data (da mais antiga para a mais
// recente), organizadas por indicador: [chave => [['data' => 'aaaa-mm-dd',
// 'valor' => float], ...]]. Um indicador so recebe os pontos das avaliacoes
// em que foi medido (ex.: % de gordura e opcional).
function seriesEvolucaoDoAluno(int $alunoId, int $academiaId): array
{
    $series = array_fill_keys(array_keys(indicadoresEvolucao()), []);
    $pdo = getConexao();

    $stmt = $pdo->prepare(
        'SELECT av.id, av.data_avaliacao, av.peso, av.imc, av.percentual_gordura
         FROM avaliacoes_fisicas av
         JOIN alunos a ON a.id = av.aluno_id
         WHERE av.aluno_id = ? AND a.academia_id = ?
         ORDER BY av.data_avaliacao ASC, av.id ASC'
    );
    $stmt->execute([$alunoId, $academiaId]);
    $avaliacoes = $stmt->fetchAll();

    foreach ($avaliacoes as $av) {
        $series['peso'][] = ['data' => $av['data_avaliacao'], 'valor' => (float) $av['peso']];
        $series['imc'][] = ['data' => $av['data_avaliacao'], 'valor' => (float) $av['imc']];
        if ($av['percentual_gordura'] !== null) {
            $series['gordura'][] = ['data' => $av['data_avaliacao'], 'valor' => (float) $av['percentual_gordura']];
        }
    }

    if (empty($avaliacoes)) {
        return $series;
    }

    // tipo_medida guarda o rotulo (ex.: "Braço"); converte para a chave.
    $chavePorRotulo = array_flip(MEDIDAS_TIPOS);
    $stmtMedidas = $pdo->prepare(
        'SELECT av.data_avaliacao, m.tipo_medida, m.valor_cm
         FROM avaliacao_medidas m
         JOIN avaliacoes_fisicas av ON av.id = m.avaliacao_id
         JOIN alunos a ON a.id = av.aluno_id
         WHERE av.aluno_id = ? AND a.academia_id = ?
         ORDER BY av.data_avaliacao ASC, av.id ASC'
    );
    $stmtMedidas->execute([$alunoId, $academiaId]);
    foreach ($stmtMedidas->fetchAll() as $m) {
        $chave = $chavePorRotulo[$m['tipo_medida']] ?? null;
        if ($chave !== null) {
            $series['medida_' . $chave][] = ['data' => $m['data_avaliacao'], 'valor' => (float) $m['valor_cm']];
        }
    }

    return $series;
}
