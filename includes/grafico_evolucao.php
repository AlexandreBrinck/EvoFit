<?php

require_once __DIR__ . '/formatacao.php';

// Grafico de linha da evolucao do aluno, gerado em SVG no servidor (sem
// biblioteca). Uma serie por vez: o titulo do grafico nomeia o indicador,
// por isso nao ha legenda. Especificacao visual:
// - linha de 2px na cor de destaque (#E85D04), pontos de raio 4.5 com anel
//   branco de 2px; grade horizontal de 1px, cinza e continua;
// - eixo X proporcional ao tempo entre as avaliacoes (nao espacamento igual);
// - eixo Y com valores "redondos";
// - so o ultimo valor recebe rotulo direto; os demais ficam na dica (hover/
//   foco) e na tabela de valores exibida junto do grafico.
// O JavaScript (js/grafico_evolucao.js) apenas acrescenta a linha-guia e a
// dica; sem ele, cada ponto ainda mostra data e valor pelo <title> do SVG.

const GRAFICO_COR_SERIE = '#E85D04';
const GRAFICO_COR_GRADE = '#E5E5E5';
const GRAFICO_COR_TEXTO = '#595959';
const GRAFICO_COR_TEXTO_FORTE = '#171717';

function formatarNumeroGrafico(float $valor, int $decimais): string
{
    return number_format($valor, $decimais, ',', '.');
}

function formatarValorIndicador(float $valor, array $indicador): string
{
    $texto = formatarNumeroGrafico($valor, $indicador['decimais']);

    return $indicador['unidade'] === '' ? $texto : $texto . ($indicador['unidade'] === '%' ? '%' : ' ' . $indicador['unidade']);
}

// Valores "redondos" para o eixo Y cobrindo [min, max] (passos de 1, 2,
// 2,5 ou 5 x 10^n). Retorna ['ticks' => [...], 'decimais' => int].
function ticksEixoY(float $minimo, float $maximo, int $quantidadeAlvo = 4): array
{
    if ($maximo - $minimo < 1e-9) {
        $folga = max(abs($maximo) * 0.05, 1.0);
        $minimo -= $folga;
        $maximo += $folga;
    }

    $passoBruto = ($maximo - $minimo) / $quantidadeAlvo;
    $potencia = 10 ** floor(log10($passoBruto));
    $passo = $potencia * 10;
    foreach ([1, 2, 2.5, 5, 10] as $multiplo) {
        if ($passoBruto <= $multiplo * $potencia) {
            $passo = $multiplo * $potencia;
            break;
        }
    }

    $inicio = floor($minimo / $passo) * $passo;
    $fim = ceil($maximo / $passo) * $passo;
    $ticks = [];
    for ($v = $inicio; $v <= $fim + $passo / 2; $v += $passo) {
        $ticks[] = round($v, 6);
    }

    $decimais = $passo >= 1 ? 0 : ($passo >= 0.1 ? 1 : 2);
    if ($decimais === 0 && fmod($passo, 1.0) !== 0.0) {
        $decimais = 1;
    }

    return ['ticks' => $ticks, 'decimais' => $decimais];
}

// $pontos: [['data' => 'aaaa-mm-dd', 'valor' => float], ...] em ordem de data
// (minimo 2). $largura/$altura: dimensoes do viewBox (o SVG ocupa 100% da
// largura do container e mantem a proporcao).
function svgGraficoEvolucao(array $pontos, array $indicador, int $largura, int $altura, string $classe): string
{
    $compacto = $largura < 500;
    $fonte = 12;
    $margem = ['topo' => 18, 'direita' => $compacto ? 62 : 72, 'base' => 30, 'esquerda' => $compacto ? 40 : 48];
    $areaL = $largura - $margem['esquerda'] - $margem['direita'];
    $areaA = $altura - $margem['topo'] - $margem['base'];

    $valores = array_column($pontos, 'valor');
    $eixo = ticksEixoY(min($valores), max($valores));
    $yMin = $eixo['ticks'][0];
    $yMax = end($eixo['ticks']);

    $tempos = array_map(fn ($p) => strtotime($p['data']), $pontos);
    $t0 = min($tempos);
    $intervalo = max($tempos) - $t0;
    $total = count($pontos);

    $xDe = function (int $i) use ($tempos, $t0, $intervalo, $total, $areaL, $margem): float {
        // Datas iguais (intervalo zero): distribui pelos indices.
        $fracao = $intervalo > 0 ? ($tempos[$i] - $t0) / $intervalo : ($total > 1 ? $i / ($total - 1) : 0.5);

        return $margem['esquerda'] + $fracao * $areaL;
    };
    $yDe = fn (float $v): float => $margem['topo'] + (1 - ($v - $yMin) / ($yMax - $yMin)) * $areaA;

    $e = fn (string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    $n = fn (float $v): string => number_format($v, 1, '.', '');

    $svg = '<svg class="' . $e($classe) . '" viewBox="0 0 ' . $largura . ' ' . $altura . '" role="img" '
        . 'aria-label="' . $e('Evolução de ' . $indicador['rotulo'] . ': ' . $total . ' avaliações') . '" '
        . 'font-family="inherit" font-size="' . $fonte . '">';

    // Grade horizontal e valores do eixo Y.
    foreach ($eixo['ticks'] as $tick) {
        $y = $n($yDe($tick));
        $svg .= '<line x1="' . $margem['esquerda'] . '" x2="' . ($largura - $margem['direita']) . '" y1="' . $y . '" y2="' . $y
            . '" stroke="' . GRAFICO_COR_GRADE . '" stroke-width="1" shape-rendering="crispEdges"/>';
        $svg .= '<text x="' . ($margem['esquerda'] - 8) . '" y="' . $y . '" dy="0.32em" text-anchor="end" fill="' . GRAFICO_COR_TEXTO . '">'
            . $e(formatarNumeroGrafico($tick, $eixo['decimais'])) . '</text>';
    }

    // Datas no eixo X: primeira (ancorada a esquerda) e ultima (ancorada a
    // direita) sempre; as intermediarias (centralizadas) so entram se o
    // espaco que ocupam nao encostar no de nenhuma data ja escolhida.
    // Largura estimada de "dd/mm/aa" na fonte de 12px, mais uma folga.
    $larguraRotulo = 54;
    $folgaRotulo = 10;
    $ocupado = function (int $i) use ($xDe, $total, $larguraRotulo): array {
        $x = $xDe($i);
        if ($i === 0) {
            return [$x, $x + $larguraRotulo];
        }
        if ($i === $total - 1) {
            return [$x - $larguraRotulo, $x];
        }

        return [$x - $larguraRotulo / 2, $x + $larguraRotulo / 2];
    };
    $sobrepoe = fn (array $a, array $b): bool => $a[0] < $b[1] + $folgaRotulo && $b[0] < $a[1] + $folgaRotulo;

    $indicesRotulo = [0];
    if ($total > 1 && !$sobrepoe($ocupado(0), $ocupado($total - 1))) {
        $indicesRotulo[] = $total - 1;
    } elseif ($total > 1) {
        $indicesRotulo = [$total - 1];
    }
    for ($i = 1; $i < $total - 1; $i++) {
        $livre = true;
        foreach ($indicesRotulo as $j) {
            if ($sobrepoe($ocupado($i), $ocupado($j))) {
                $livre = false;
                break;
            }
        }
        if ($livre) {
            $indicesRotulo[] = $i;
        }
    }
    sort($indicesRotulo);

    $yEixoX = $altura - $margem['base'] + 18;
    foreach ($indicesRotulo as $i) {
        $ancora = $i === 0 ? 'start' : ($i === $total - 1 ? 'end' : 'middle');
        $svg .= '<text x="' . $n($xDe($i)) . '" y="' . $yEixoX . '" text-anchor="' . $ancora . '" fill="' . GRAFICO_COR_TEXTO . '">'
            . $e(date('d/m/y', $tempos[$i])) . '</text>';
    }

    // Linha da serie.
    $coordenadas = [];
    foreach ($pontos as $i => $p) {
        $coordenadas[] = $n($xDe($i)) . ',' . $n($yDe($p['valor']));
    }
    $svg .= '<polyline points="' . implode(' ', $coordenadas) . '" fill="none" stroke="' . GRAFICO_COR_SERIE
        . '" stroke-width="2" stroke-linejoin="round" stroke-linecap="round"/>';

    // Linha-guia (mostrada pelo JavaScript).
    $svg .= '<line class="grafico-guia" x1="0" x2="0" y1="' . $margem['topo'] . '" y2="' . ($altura - $margem['base'])
        . '" stroke="' . GRAFICO_COR_TEXTO . '" stroke-width="1" visibility="hidden"/>';

    // Pontos: marcador com anel branco + area de toque transparente (24px).
    foreach ($pontos as $i => $p) {
        $x = $n($xDe($i));
        $y = $n($yDe($p['valor']));
        $dataBr = date('d/m/Y', $tempos[$i]);
        $valorTexto = formatarValorIndicador($p['valor'], $indicador);
        $svg .= '<g class="grafico-ponto" tabindex="0" data-x="' . $x . '" data-y="' . $y . '" data-data="' . $e($dataBr)
            . '" data-valor="' . $e($valorTexto) . '">'
            . '<title>' . $e($dataBr . ': ' . $valorTexto) . '</title>'
            . '<circle cx="' . $x . '" cy="' . $y . '" r="12" fill="transparent"/>'
            . '<circle class="grafico-marcador" cx="' . $x . '" cy="' . $y . '" r="4.5" fill="' . GRAFICO_COR_SERIE
            . '" stroke="#FFFFFF" stroke-width="2"/>'
            . '</g>';
    }

    // Rotulo direto apenas no ultimo valor.
    $ultimo = $total - 1;
    $svg .= '<text x="' . $n($xDe($ultimo) + 9) . '" y="' . $n($yDe($pontos[$ultimo]['valor'])) . '" dy="0.32em" '
        . 'font-weight="700" fill="' . GRAFICO_COR_TEXTO_FORTE . '">'
        . $e(formatarValorIndicador($pontos[$ultimo]['valor'], $indicador)) . '</text>';

    return $svg . '</svg>';
}
