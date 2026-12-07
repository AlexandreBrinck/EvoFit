<?php

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/formatacao.php';

// Layout compartilhado: sidebar + cabecalho/rodape de pagina.
// Centraliza a navegacao que antes estava duplicada em cada uma das ~45
// paginas (topbar com os mesmos links repetidos). Nenhuma logica de
// permissao nova foi criada aqui - cada item da sidebar usa EXATAMENTE a
// mesma condicao de perfil que a pagina de destino ja aplica via
// exigirPerfil()/exigirLogin(). Esconder um link aqui e so cosmetico; a
// protecao real continua sendo a verificacao no servidor de cada pagina.

// Pequeno conjunto de icones de linha (SVG inline, sem biblioteca
// externa) usados na sidebar e em alguns cards.
function icone(string $nome, int $tamanho = 18): string
{
    $miolos = [
        'home' => '<path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path><polyline points="9 22 9 12 15 12 15 22"></polyline>',
        'users' => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M23 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path>',
        'clipboard' => '<path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"></path><rect x="8" y="2" width="8" height="4" rx="1" ry="1"></rect>',
        'card' => '<rect x="1" y="4" width="22" height="16" rx="2" ry="2"></rect><line x1="1" y1="10" x2="23" y2="10"></line>',
        'dollar' => '<line x1="12" y1="1" x2="12" y2="23"></line><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"></path>',
        'activity' => '<polyline points="22 12 18 12 15 21 9 3 6 12 2 12"></polyline>',
        'list' => '<line x1="8" y1="6" x2="21" y2="6"></line><line x1="8" y1="12" x2="21" y2="12"></line><line x1="8" y1="18" x2="21" y2="18"></line><line x1="3" y1="6" x2="3.01" y2="6"></line><line x1="3" y1="12" x2="3.01" y2="12"></line><line x1="3" y1="18" x2="3.01" y2="18"></line>',
        'bar-chart' => '<line x1="18" y1="20" x2="18" y2="10"></line><line x1="12" y1="20" x2="12" y2="4"></line><line x1="6" y1="20" x2="6" y2="14"></line>',
        'clock' => '<circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline>',
        'file-text' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line>',
        'bell' => '<path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path><path d="M13.73 21a2 2 0 0 1-3.46 0"></path>',
        'shield' => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path>',
        'menu' => '<line x1="3" y1="12" x2="21" y2="12"></line><line x1="3" y1="6" x2="21" y2="6"></line><line x1="3" y1="18" x2="21" y2="18"></line>',
        'x' => '<line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line>',
        'log-out' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path><polyline points="16 17 21 12 16 7"></polyline><line x1="21" y1="12" x2="9" y2="12"></line>',
        'alert-triangle' => '<path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path><line x1="12" y1="9" x2="12" y2="13"></line><line x1="12" y1="17" x2="12.01" y2="17"></line>',
        'check-circle' => '<path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><polyline points="22 4 12 14.01 9 17.01"></polyline>',
        'info' => '<circle cx="12" cy="12" r="10"></circle><line x1="12" y1="16" x2="12" y2="12"></line><line x1="12" y1="8" x2="12.01" y2="8"></line>',
        'arrow-left' => '<line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline>',
        'building' => '<rect x="4" y="2" width="16" height="20" rx="2" ry="2"></rect><line x1="9" y1="22" x2="9" y2="18"></line><line x1="15" y1="22" x2="15" y2="18"></line><line x1="8" y1="6" x2="8.01" y2="6"></line><line x1="12" y1="6" x2="12.01" y2="6"></line><line x1="16" y1="6" x2="16.01" y2="6"></line><line x1="8" y1="10" x2="8.01" y2="10"></line><line x1="12" y1="10" x2="12.01" y2="10"></line><line x1="16" y1="10" x2="16.01" y2="10"></line><line x1="8" y1="14" x2="8.01" y2="14"></line><line x1="12" y1="14" x2="12.01" y2="14"></line><line x1="16" y1="14" x2="16.01" y2="14"></line>',
    ];
    $miolo = $miolos[$nome] ?? $miolos['info'];

    return '<svg class="icon" width="' . $tamanho . '" height="' . $tamanho . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $miolo . '</svg>';
}

// Itens da sidebar. 'mostrar' reaproveita as MESMAS condicoes de perfil
// ja usadas por exigirPerfil() nas paginas de destino - ver comentario no
// topo do arquivo.
function itensSidebar(array $usuario): array
{
    $podeVerFinanceiro = in_array($usuario['perfil'], ['admin', 'recepcionista'], true);
    $podeGerenciarExercicios = in_array($usuario['perfil'], ['admin', 'instrutor'], true);
    $ehAdmin = $usuario['perfil'] === 'admin';

    return [
        ['id' => 'dashboard', 'href' => '/evfit/pages/home.php', 'label' => 'Dashboard', 'icone' => 'home', 'mostrar' => true],
        ['id' => 'alunos', 'href' => '/evfit/pages/alunos/index.php', 'label' => 'Alunos', 'icone' => 'users', 'mostrar' => true],
        ['id' => 'planos', 'href' => '/evfit/pages/planos/index.php', 'label' => 'Planos', 'icone' => 'clipboard', 'mostrar' => true],
        ['id' => 'mensalidades', 'href' => '/evfit/pages/mensalidades/index.php', 'label' => 'Mensalidades', 'icone' => 'card', 'mostrar' => $podeVerFinanceiro],
        ['id' => 'pagamentos', 'href' => '/evfit/pages/pagamentos/index.php', 'label' => 'Pagamentos', 'icone' => 'dollar', 'mostrar' => $podeVerFinanceiro],
        ['id' => 'treinos', 'href' => '/evfit/pages/treinos/geral.php', 'label' => 'Treinos', 'icone' => 'activity', 'mostrar' => true],
        ['id' => 'exercicios', 'href' => '/evfit/pages/exercicios/index.php', 'label' => 'Exercícios', 'icone' => 'list', 'mostrar' => $podeGerenciarExercicios],
        ['id' => 'avaliacoes', 'href' => '/evfit/pages/avaliacoes/geral.php', 'label' => 'Avaliações', 'icone' => 'bar-chart', 'mostrar' => true],
        ['id' => 'frequencia', 'href' => '/evfit/pages/frequencia/geral.php', 'label' => 'Frequência', 'icone' => 'clock', 'mostrar' => true],
        ['id' => 'relatorios', 'href' => '/evfit/pages/relatorios/index.php', 'label' => 'Relatórios', 'icone' => 'file-text', 'mostrar' => true],
        ['id' => 'alertas', 'href' => '/evfit/pages/alertas/index.php', 'label' => 'Alertas', 'icone' => 'bell', 'mostrar' => true],
        ['id' => 'usuarios', 'href' => '/evfit/pages/usuarios/index.php', 'label' => 'Usuários', 'icone' => 'shield', 'mostrar' => $ehAdmin],
        ['id' => 'academia', 'href' => '/evfit/pages/academia/index.php', 'label' => 'Minha academia', 'icone' => 'building', 'mostrar' => $ehAdmin],
    ];
}

// Card de "atencao" das paginas gerais (treinos/avaliacoes). Cada item de
// $itens e ['texto' => string, 'href' => string, 'detalhe' => string|null].
// Mostra no maximo $limite itens e informa quantos ficaram de fora.
function blocoAtencao(string $titulo, array $itens, string $mensagemVazio, int $limite = 8): void
{
    $total = count($itens);
    ?>
    <div class="atencao-card<?= $total === 0 ? ' atencao-ok' : '' ?>">
        <h3>
            <span><?= htmlspecialchars($titulo, ENT_QUOTES, 'UTF-8') ?></span>
            <span class="atencao-contador"><?= $total ?></span>
        </h3>
        <?php if ($total === 0): ?>
            <p class="atencao-vazio"><?= htmlspecialchars($mensagemVazio, ENT_QUOTES, 'UTF-8') ?></p>
        <?php else: ?>
            <ul class="atencao-lista">
                <?php foreach (array_slice($itens, 0, $limite) as $item): ?>
                    <li>
                        <a href="<?= htmlspecialchars($item['href'], ENT_QUOTES, 'UTF-8') ?>" class="link-acao"><?= htmlspecialchars($item['texto'], ENT_QUOTES, 'UTF-8') ?></a>
                        <?php if (!empty($item['detalhe'])): ?>
                            <span class="atencao-detalhe"><?= htmlspecialchars($item['detalhe'], ENT_QUOTES, 'UTF-8') ?></span>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
            <?php if ($total > $limite): ?>
                <p class="atencao-mais">e mais <?= $total - $limite ?>.</p>
            <?php endif; ?>
        <?php endif; ?>
    </div>
    <?php
}

// Formulario GET "Novo ..." com selecao do aluno: leva para uma pagina de
// cadastro ja existente (treinos/novo.php, avaliacoes/nova.php), que
// continua sendo quem valida permissao e academia.
function formularioNovoComAluno(string $acao, array $alunosAtivos, string $rotuloBotao): void
{
    ?>
    <form method="GET" action="<?= htmlspecialchars($acao, ENT_QUOTES, 'UTF-8') ?>" class="form-novo-aluno" data-sem-loading>
        <label for="novo_aluno_id" class="sr-only">Aluno</label>
        <input type="hidden" name="voltar" value="<?= htmlspecialchars($_SERVER['REQUEST_URI'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
        <select id="novo_aluno_id" name="aluno_id" required>
            <option value="">Selecione o aluno...</option>
            <?php foreach ($alunosAtivos as $a): ?>
                <option value="<?= (int) $a['id'] ?>"><?= htmlspecialchars($a['nome_completo'], ENT_QUOTES, 'UTF-8') ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn-primario"><?= htmlspecialchars($rotuloBotao, ENT_QUOTES, 'UTF-8') ?></button>
    </form>
    <?php
}

// Navegacao "Voltar": a pagina de origem vai no parametro GET "voltar".
// So aceita caminhos internos do sistema (/evfit/pages/...php), para nao
// virar um redirecionamento aberto para sites externos.
function urlVoltar(string $padrao): string
{
    $voltar = $_GET['voltar'] ?? '';
    if (is_string($voltar) && strlen($voltar) <= 1000
        && preg_match('#^/evfit/pages/[A-Za-z0-9_/-]+\.php(\?[A-Za-z0-9_\-=&%.+]*)?$#', $voltar)) {
        return $voltar;
    }
    return $padrao;
}

function temVoltar(): bool
{
    return urlVoltar('') !== '';
}

// Link para outra pagina, levando a pagina atual como origem.
function comOrigem(string $url): string
{
    return $url . (str_contains($url, '?') ? '&' : '?') . 'voltar=' . rawurlencode($_SERVER['REQUEST_URI'] ?? '');
}

// Repassa a origem recebida (para action de formulario e redirecionamentos).
function mantendoVoltar(string $url): string
{
    $voltar = urlVoltar('');
    if ($voltar === '') {
        return $url;
    }
    return $url . (str_contains($url, '?') ? '&' : '?') . 'voltar=' . rawurlencode($voltar);
}

// Para onde ir depois de salvar um formulario. Se o formulario foi aberto
// a partir da propria pagina de destino (ex.: historico -> nova avaliacao
// -> historico), volta para ela como estava, com a origem dela; assim o
// Voltar do destino nunca aponta para ele mesmo.
function destinoMantendoVoltar(string $destino): string
{
    $voltar = urlVoltar('');
    if ($voltar !== '' && mesmaPagina($voltar, $destino)) {
        return $voltar;
    }
    return mantendoVoltar($destino);
}

// Mesma pagina = mesmo caminho e mesmos valores para os parametros do
// destino (os demais parametros da origem, como filtros, sao ignorados).
function mesmaPagina(string $url, string $destino): bool
{
    $a = parse_url($url);
    $b = parse_url($destino);
    if (($a['path'] ?? '') !== ($b['path'] ?? '')) {
        return false;
    }
    parse_str($a['query'] ?? '', $paramsUrl);
    parse_str($b['query'] ?? '', $paramsDestino);
    foreach ($paramsDestino as $chave => $valor) {
        if (($paramsUrl[$chave] ?? null) !== $valor) {
            return false;
        }
    }
    return true;
}

// Botoes "Exportar CSV" e "Imprimir" dos relatorios. O CSV usa a mesma
// URL da pagina, com os filtros atuais + exportar=csv (includes/csv.php).
function botoesRelatorio(string $urlCsv): void
{
    ?>
    <div class="botoes-relatorio">
        <a href="<?= htmlspecialchars($urlCsv, ENT_QUOTES, 'UTF-8') ?>" class="btn-outline-laranja" download>Exportar CSV</a>
        <button type="button" class="btn-secundario" data-imprimir>Imprimir</button>
    </div>
    <?php
}

// Cabecalho que so aparece na impressao: academia, nome do relatorio,
// filtros usados e data de emissao. $filtros: [rotulo => valor legivel];
// filtros vazios sao omitidos.
function cabecalhoImpressao(string $tituloRelatorio, array $filtros): void
{
    $usuario = usuarioAtual();
    $filtros = array_filter($filtros, fn ($v) => $v !== null && $v !== '');
    ?>
    <div class="cabecalho-impressao">
        <div class="cabecalho-impressao-academia"><?= htmlspecialchars($usuario['academia_nome'] ?? '', ENT_QUOTES, 'UTF-8') ?></div>
        <div class="cabecalho-impressao-titulo"><?= htmlspecialchars($tituloRelatorio, ENT_QUOTES, 'UTF-8') ?></div>
        <div class="cabecalho-impressao-detalhes">
            <strong>Filtros:</strong>
            <?php if (empty($filtros)): ?>
                nenhum (todos os registros)
            <?php else: ?>
                <?= htmlspecialchars(implode(' · ', array_map(fn ($r, $v) => $r . ': ' . $v, array_keys($filtros), $filtros)), ENT_QUOTES, 'UTF-8') ?>
            <?php endif; ?>
            <br>
            <strong>Emitido em:</strong> <?= date('d/m/Y H:i') ?>
            por <?= htmlspecialchars($usuario['nome'] ?? '', ENT_QUOTES, 'UTF-8') ?>
        </div>
    </div>
    <?php
}

// Nome de um item de uma lista (ex.: aluno do filtro) para o cabecalho de
// impressao; null se o id nao estiver na lista.
function nomeNaLista(array $itens, ?int $id, string $campoNome): ?string
{
    if ($id === null) {
        return null;
    }
    foreach ($itens as $item) {
        if ((int) $item['id'] === $id) {
            return $item[$campoNome];
        }
    }

    return null;
}

// Periodo legivel (dd/mm/aaaa a dd/mm/aaaa, "a partir de", "ate").
function descreverPeriodo(string $inicio, string $fim, ?callable $formatar = null): ?string
{
    $formatar ??= 'formatarData';
    if ($inicio !== '' && $fim !== '') {
        return $formatar($inicio) . ' a ' . $formatar($fim);
    }
    if ($inicio !== '') {
        return 'a partir de ' . $formatar($inicio);
    }
    if ($fim !== '') {
        return 'até ' . $formatar($fim);
    }

    return null;
}

// Abre o documento HTML, renderiza a sidebar/topbar mobile e abre a tag
// <main>. $paginaAtiva deve ser um dos ids de itensSidebar() para
// destacar o item correspondente. $classeMain replica o padrao ja usado
// (conteudo | conteudo conteudo-larga).
function iniciarLayout(string $titulo, array $usuario, string $paginaAtiva = '', string $classeMain = 'conteudo'): void
{
    $itens = itensSidebar($usuario);
    // Versao do arquivo anexada como query string: forca o navegador a
    // buscar o CSS/JS novamente sempre que o conteudo do arquivo mudar,
    // em vez de servir uma copia antiga do cache (auth.css e layout.js
    // sao referenciados sempre pela mesma URL).
    $versaoCss = @filemtime(__DIR__ . '/../css/auth.css') ?: time();
    $versaoJs = @filemtime(__DIR__ . '/../js/layout.js') ?: time();
    ?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>EvoFit - <?= htmlspecialchars($titulo, ENT_QUOTES, 'UTF-8') ?></title>
    <link rel="stylesheet" href="/evfit/css/auth.css?v=<?= $versaoCss ?>">
    <script>document.documentElement.classList.add('js-ativo');</script>
</head>
<body>
<div id="progresso-navegacao"></div>
<div class="sidebar-overlay" data-sidebar-overlay></div>
<dialog id="modal-confirmacao" class="modal-confirmacao">
    <h3>Confirmar ação</h3>
    <p id="modal-confirmacao-mensagem">Confirma esta ação?</p>
    <div class="modal-confirmacao-acoes">
        <button type="button" class="btn-secundario" data-modal-cancelar>Cancelar</button>
        <button type="button" class="btn-primario" data-modal-confirmar>Confirmar</button>
    </div>
</dialog>
<header class="topbar-mobile">
    <button type="button" class="menu-toggle" data-sidebar-abrir aria-label="Abrir menu">
        <?= icone('menu', 22) ?>
    </button>
    <h1 class="logo">Evo<span>Fit</span></h1>
</header>
<div class="app-shell">
    <aside class="sidebar" data-sidebar>
        <div class="sidebar-marca">
            <h1 class="logo">Evo<span>Fit</span></h1>
            <button type="button" class="sidebar-fechar" data-sidebar-fechar aria-label="Fechar menu">
                <?= icone('x', 20) ?>
            </button>
        </div>
        <div class="sidebar-usuario">
            <?php if (!empty($usuario['academia_nome'])): ?>
                <div class="sidebar-usuario-academia"><?= htmlspecialchars($usuario['academia_nome'], ENT_QUOTES, 'UTF-8') ?></div>
            <?php endif; ?>
            <div class="sidebar-usuario-nome"><?= htmlspecialchars($usuario['nome'], ENT_QUOTES, 'UTF-8') ?></div>
            <div class="sidebar-usuario-perfil"><?= htmlspecialchars($usuario['perfil'], ENT_QUOTES, 'UTF-8') ?></div>
        </div>
        <nav class="sidebar-nav">
            <?php foreach ($itens as $item): ?>
                <?php if (!$item['mostrar']) { continue; } ?>
                <a href="<?= htmlspecialchars($item['href'], ENT_QUOTES, 'UTF-8') ?>"
                   class="sidebar-link<?= $paginaAtiva === $item['id'] ? ' ativo' : '' ?>">
                    <?= icone($item['icone']) ?>
                    <span><?= htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8') ?></span>
                </a>
            <?php endforeach; ?>
        </nav>
        <div class="sidebar-rodape">
            <form method="POST" action="/evfit/pages/logout.php" class="form-sair">
                <?= campoCsrf() ?>
                <button type="submit" class="sidebar-sair">
                    <?= icone('log-out') ?>
                    <span>Sair</span>
                </button>
            </form>
        </div>
    </aside>
    <div class="conteudo-area">
        <main class="<?= htmlspecialchars($classeMain, ENT_QUOTES, 'UTF-8') ?>">
    <?php
}

// $scriptsExtras: arquivos de js/ usados so por algumas paginas
// (ex.: ['grafico_evolucao.js']).
function finalizarLayout(array $scriptsExtras = []): void
{
    $versaoJs = @filemtime(__DIR__ . '/../js/layout.js') ?: time();
    $versaoInteracoes = @filemtime(__DIR__ . '/../js/interacoes.js') ?: time();
    ?>
        </main>
    </div>
</div>
<script src="/evfit/js/layout.js?v=<?= $versaoJs ?>"></script>
<script src="/evfit/js/interacoes.js?v=<?= $versaoInteracoes ?>"></script>
<?php foreach ($scriptsExtras as $script): ?>
<?php $arquivo = basename($script); ?>
<script src="/evfit/js/<?= htmlspecialchars($arquivo, ENT_QUOTES, 'UTF-8') ?>?v=<?= @filemtime(__DIR__ . '/../js/' . $arquivo) ?: time() ?>"></script>
<?php endforeach; ?>
</body>
</html>
    <?php
}
