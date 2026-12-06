<?php

// Formatacao de datas para exibicao (padrao brasileiro). O banco continua
// gravando no formato ISO (aaaa-mm-dd / aaaa-mm-dd hh:mm:ss) e os campos
// de formulario continuam recebendo esse formato - estas funcoes sao usadas
// apenas na hora de mostrar o valor ao usuario.
//
// Valor vazio/NULL vira "-". Valor que nao for uma data reconhecida e
// devolvido como veio, para nunca esconder um dado.

const TEXTO_SEM_VALOR = '-';

function interpretarDataBanco(?string $valor): ?DateTime
{
    if ($valor === null || trim($valor) === '') {
        return null;
    }

    $valor = trim($valor);
    foreach (['Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d'] as $formato) {
        $data = DateTime::createFromFormat('!' . $formato, $valor);
        if ($data && $data->format($formato) === $valor) {
            return $data;
        }
    }

    return null;
}

// dd/mm/aaaa (descarta a hora, se houver).
function formatarData(?string $valor): string
{
    if ($valor === null || trim($valor) === '') {
        return TEXTO_SEM_VALOR;
    }

    $data = interpretarDataBanco($valor);

    return $data ? $data->format('d/m/Y') : $valor;
}

// dd/mm/aaaa hh:mm. Se o valor nao tiver hora (coluna DATE), mostra so a data.
function formatarDataHora(?string $valor): string
{
    if ($valor === null || trim($valor) === '') {
        return TEXTO_SEM_VALOR;
    }

    $data = interpretarDataBanco($valor);
    if (!$data) {
        return $valor;
    }

    return strlen(trim($valor)) > 10 ? $data->format('d/m/Y H:i') : $data->format('d/m/Y');
}

// Competencia (mes de referencia, gravada como aaaa-mm-01): mm/aaaa.
function formatarCompetencia(?string $valor): string
{
    if ($valor === null || trim($valor) === '') {
        return TEXTO_SEM_VALOR;
    }

    $data = interpretarDataBanco($valor);

    return $data ? $data->format('m/Y') : $valor;
}

// So a hora (hh:mm) de um valor data/hora - usada nas tabelas de
// frequencia, que mostram data e hora em colunas separadas.
function formatarHora(?string $valor): string
{
    $data = interpretarDataBanco($valor);

    return $data && strlen(trim((string) $valor)) > 10 ? $data->format('H:i') : TEXTO_SEM_VALOR;
}

// Valor monetario no padrao brasileiro: R$ 1.234,56.
function formatarMoeda(float $valor): string
{
    return 'R$ ' . number_format($valor, 2, ',', '.');
}
