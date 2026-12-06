<?php

require_once __DIR__ . '/formatacao.php';

// Exportacao dos relatorios em CSV, no formato que o Excel em portugues abre
// direto: separador ";", UTF-8 com BOM, numeros com virgula decimal (sem
// separador de milhar) e datas em dd/mm/aaaa.
//
// A exportacao e feita pela propria pagina do relatorio (?exportar=csv),
// depois de aplicar os mesmos filtros, validacoes, permissoes e academia da
// tela. A unica diferenca e o limite de linhas: a tela mostra no maximo
// LIMITE_RELATORIO; o arquivo, ate LIMITE_EXPORTACAO_CSV.

const LIMITE_EXPORTACAO_CSV = 10000;

function exportacaoCsvSolicitada(): bool
{
    return ($_GET['exportar'] ?? '') === 'csv';
}

// URL da propria pagina com os filtros atuais + exportar=csv.
function urlExportacaoCsv(): string
{
    $parametros = $_GET;
    $parametros['exportar'] = 'csv';
    $caminho = strtok($_SERVER['REQUEST_URI'] ?? '', '?');

    return $caminho . '?' . http_build_query($parametros);
}

// Texto livre (nomes, observacoes): um valor que comece com = + - @ (ou
// tabulacao/retorno) seria interpretado como formula pelo Excel; recebe um
// apostrofo na frente para continuar sendo texto.
function csvTexto(?string $valor): string
{
    $valor = (string) $valor;

    return preg_match('/^[=+\-@\t\r]/', $valor) === 1 ? "'" . $valor : $valor;
}

function csvNumero(float|string|null $valor, int $decimais = 2): string
{
    if ($valor === null || $valor === '') {
        return '';
    }

    return number_format((float) $valor, $decimais, ',', '');
}

function csvData(?string $valor): string
{
    return $valor === null || $valor === '' ? '' : formatarData($valor);
}

function csvDataHora(?string $valor): string
{
    return $valor === null || $valor === '' ? '' : formatarDataHora($valor);
}

// Envia o arquivo e encerra a requisicao. $linhas ja vem com os valores
// formatados (use as funcoes csv* acima).
function enviarCsv(string $nomeRelatorio, array $cabecalho, array $linhas): void
{
    $nomeArquivo = 'relatorio-' . $nomeRelatorio . '-' . date('Y-m-d') . '.csv';

    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $nomeArquivo . '"');
    header('Cache-Control: no-store, max-age=0');
    header('X-Content-Type-Options: nosniff');

    // Quebra de linha CRLF (padrao do formato CSV e do Excel no Windows).
    $saida = fopen('php://output', 'w');
    fwrite($saida, "\xEF\xBB\xBF");
    fputcsv($saida, $cabecalho, ';', '"', '', "\r\n");
    foreach (array_slice($linhas, 0, LIMITE_EXPORTACAO_CSV) as $linha) {
        fputcsv($saida, $linha, ';', '"', '', "\r\n");
    }
    fclose($saida);
    exit;
}
