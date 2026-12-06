// Grafico de evolucao do aluno (pages/avaliacoes/index.php). O SVG e gerado
// no servidor (includes/grafico_evolucao.php); este arquivo so acrescenta:
// (1) troca do indicador sem recarregar a pagina, (2) linha-guia + dica ao
// passar o mouse/dedo ou focar um ponto pelo teclado. Sem JavaScript, o
// seletor funciona como formulario GET e cada ponto mostra data e valor
// pelo <title> do SVG.
(function () {
    function mostrarPainel(chave) {
        document.querySelectorAll('[data-grafico-painel]').forEach(function (painel) {
            painel.hidden = painel.getAttribute('data-grafico-painel') !== chave;
        });
        if (window.history && window.history.replaceState) {
            var url = new URL(window.location.href);
            url.searchParams.set('indicador', chave);
            window.history.replaceState(null, '', url.toString());
        }
    }

    function iniciarSeletor() {
        var seletor = document.querySelector('[data-grafico-seletor] select');
        if (!seletor) {
            return;
        }
        seletor.addEventListener('change', function () {
            mostrarPainel(seletor.value);
        });
    }

    // Dica com o valor (em destaque) e a data. Conteudo sempre por
    // textContent, nunca innerHTML.
    function mostrarDica(area, svg, ponto) {
        var dica = area.querySelector('.grafico-dica');
        var guia = svg.querySelector('.grafico-guia');
        if (!dica || !guia) {
            return;
        }
        var x = ponto.getAttribute('data-x');
        guia.setAttribute('x1', x);
        guia.setAttribute('x2', x);
        guia.setAttribute('visibility', 'visible');

        dica.querySelector('.grafico-dica-valor').textContent = ponto.getAttribute('data-valor');
        dica.querySelector('.grafico-dica-data').textContent = ponto.getAttribute('data-data');
        dica.hidden = false;

        var marcador = ponto.querySelector('.grafico-marcador').getBoundingClientRect();
        var caixa = area.getBoundingClientRect();
        var esquerda = marcador.left + marcador.width / 2 - caixa.left;
        var topo = marcador.top - caixa.top;
        var largura = dica.offsetWidth;
        esquerda = Math.max(0, Math.min(esquerda - largura / 2, caixa.width - largura));
        dica.style.left = esquerda + 'px';
        dica.style.top = Math.max(0, topo - dica.offsetHeight - 10) + 'px';
    }

    function esconderDica(area, svg) {
        var dica = area.querySelector('.grafico-dica');
        var guia = svg.querySelector('.grafico-guia');
        if (dica) {
            dica.hidden = true;
        }
        if (guia) {
            guia.setAttribute('visibility', 'hidden');
        }
    }

    // A linha-guia "encontra" o ponto mais proximo no eixo X: o leitor
    // mira uma data, nunca precisa acertar o ponto.
    function pontoMaisProximo(svg, evento) {
        var ctm = svg.getScreenCTM();
        if (!ctm) {
            return null;
        }
        var p = svg.createSVGPoint();
        p.x = evento.clientX;
        p.y = evento.clientY;
        var xSvg = p.matrixTransform(ctm.inverse()).x;
        var melhor = null;
        var menorDistancia = Infinity;
        svg.querySelectorAll('.grafico-ponto').forEach(function (ponto) {
            var d = Math.abs(parseFloat(ponto.getAttribute('data-x')) - xSvg);
            if (d < menorDistancia) {
                menorDistancia = d;
                melhor = ponto;
            }
        });
        return melhor;
    }

    function iniciarDicas() {
        document.querySelectorAll('.grafico-area').forEach(function (area) {
            area.querySelectorAll('svg').forEach(function (svg) {
                svg.addEventListener('pointermove', function (evento) {
                    var ponto = pontoMaisProximo(svg, evento);
                    if (ponto) {
                        mostrarDica(area, svg, ponto);
                    }
                });
                svg.addEventListener('pointerleave', function () {
                    esconderDica(area, svg);
                });
                svg.querySelectorAll('.grafico-ponto').forEach(function (ponto) {
                    ponto.addEventListener('focus', function () {
                        mostrarDica(area, svg, ponto);
                    });
                    ponto.addEventListener('blur', function () {
                        esconderDica(area, svg);
                    });
                });
            });
        });
    }

    function iniciar() {
        iniciarSeletor();
        iniciarDicas();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', iniciar);
    } else {
        iniciar();
    }
})();
