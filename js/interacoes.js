// Microinteracoes do EvoFit. Responsabilidade deste arquivo,
// separada de js/layout.js (que so cuida do menu mobile): (1) revelar
// secoes/elementos ao rolar a tela, (2) animar a contagem de numeros nos
// cards de indicador, (3) modal de confirmacao reutilizavel no lugar do
// confirm() nativo, (4) estado de "carregando" no botao ao enviar um
// formulario, (5) uma barra fina de progresso de navegacao (decorativa).
// Nenhuma logica de negocio do sistema depende deste arquivo: se ele
// falhar ao carregar, os formularios continuam funcionando normalmente
// (ver fallbacks comentados abaixo).
(function () {
    var prefereMenosMovimento = window.matchMedia &&
        window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    /* ----------------------------------------------------------
       1. Revelar ao rolar
       ---------------------------------------------------------- */
    function iniciarRevelacao() {
        var elementos = document.querySelectorAll('[data-reveal]');
        if (!elementos.length) {
            return;
        }

        elementos.forEach(function (el) {
            var atraso = el.getAttribute('data-reveal-atraso');
            if (atraso && !prefereMenosMovimento) {
                el.style.transitionDelay = atraso + 'ms';
            }
        });

        if (prefereMenosMovimento || typeof IntersectionObserver === 'undefined') {
            elementos.forEach(function (el) {
                el.classList.add('reveal-ativo', 'fluxo-ativa');
            });
            return;
        }

        var observador = new IntersectionObserver(function (entradas) {
            entradas.forEach(function (entrada) {
                if (entrada.isIntersecting) {
                    entrada.target.classList.add('reveal-ativo', 'fluxo-ativa');
                    observador.unobserve(entrada.target);
                }
            });
        }, { threshold: 0.15, rootMargin: '0px 0px -40px 0px' });

        elementos.forEach(function (el) {
            observador.observe(el);
        });
    }

    /* ----------------------------------------------------------
       2. Contagem progressiva dos numeros dos cards
       O valor final SEMPRE vem do PHP (data-valor-final). O JS so
       anima a transicao ate ele - nunca inventa o numero exibido.
       ---------------------------------------------------------- */
    function formatarContador(valor, decimais, prefixo, sufixo) {
        var texto = valor.toLocaleString('pt-BR', {
            minimumFractionDigits: decimais,
            maximumFractionDigits: decimais,
        });
        return prefixo + texto + sufixo;
    }

    function animarContador(el) {
        var valorFinal = parseFloat(el.getAttribute('data-valor-final'));
        if (isNaN(valorFinal)) {
            return;
        }
        var decimais = parseInt(el.getAttribute('data-decimais') || '0', 10);
        var prefixo = el.getAttribute('data-prefixo') || '';
        var sufixo = el.getAttribute('data-sufixo') || '';

        if (prefereMenosMovimento) {
            el.textContent = formatarContador(valorFinal, decimais, prefixo, sufixo);
            return;
        }

        var duracao = 900;
        var inicio = null;

        function quadro(timestamp) {
            if (inicio === null) {
                inicio = timestamp;
            }
            var progresso = Math.min((timestamp - inicio) / duracao, 1);
            var valorAtual = valorFinal * progresso;
            el.textContent = formatarContador(valorAtual, decimais, prefixo, sufixo);
            if (progresso < 1) {
                window.requestAnimationFrame(quadro);
            }
        }

        window.requestAnimationFrame(quadro);
    }

    function iniciarContadores() {
        var elementos = document.querySelectorAll('[data-contador]');
        if (!elementos.length) {
            return;
        }

        if (typeof IntersectionObserver === 'undefined') {
            elementos.forEach(animarContador);
            return;
        }

        var observador = new IntersectionObserver(function (entradas) {
            entradas.forEach(function (entrada) {
                if (entrada.isIntersecting) {
                    animarContador(entrada.target);
                    observador.unobserve(entrada.target);
                }
            });
        }, { threshold: 0.4 });

        elementos.forEach(function (el) {
            observador.observe(el);
        });
    }

    /* ----------------------------------------------------------
       3. Modal de confirmacao (substitui o confirm() nativo nos
       formularios marcados com data-confirmar).
       ---------------------------------------------------------- */
    function iniciarModalConfirmacao() {
        var dialogo = document.getElementById('modal-confirmacao');
        var formularios = document.querySelectorAll('form[data-confirmar]');
        if (!dialogo || typeof dialogo.showModal !== 'function' || !formularios.length) {
            // Sem suporte a <dialog> ou sem formularios marcados: os
            // formularios continuam enviando normalmente (sem confirmacao
            // extra) - nenhuma funcionalidade e bloqueada.
            return;
        }

        var mensagemEl = document.getElementById('modal-confirmacao-mensagem');
        var botaoCancelar = dialogo.querySelector('[data-modal-cancelar]');
        var botaoConfirmar = dialogo.querySelector('[data-modal-confirmar]');
        var formAtual = null;

        function fechar() {
            dialogo.close();
            formAtual = null;
        }

        botaoCancelar.addEventListener('click', fechar);

        botaoConfirmar.addEventListener('click', function () {
            var form = formAtual;
            dialogo.close();
            formAtual = null;
            if (form) {
                form.dataset.confirmado = 'true';
                aplicarLoadingBotao(form);
                mostrarProgresso();
                if (form.requestSubmit) {
                    form.requestSubmit();
                } else {
                    form.submit();
                }
            }
        });

        formularios.forEach(function (form) {
            form.addEventListener('submit', function (evento) {
                if (form.dataset.confirmado === 'true') {
                    return; // envio programatico apos confirmacao - deixa passar
                }
                evento.preventDefault();
                formAtual = form;
                if (mensagemEl) {
                    mensagemEl.textContent = form.getAttribute('data-mensagem') || 'Confirma esta ação?';
                }
                dialogo.showModal();
            });
        });
    }

    /* ----------------------------------------------------------
       4. Estado de "carregando" no botao ao enviar formulario
       ---------------------------------------------------------- */
    function aplicarLoadingBotao(form, botaoClicado) {
        if (form.dataset.semLoading !== undefined) {
            return;
        }
        var botao = botaoClicado || form.querySelector('button[type="submit"], input[type="submit"]');
        if (botao && botao.dataset && botao.dataset.semLoading === undefined) {
            botao.classList.add('is-loading');
            botao.disabled = true;
        }
    }

    function iniciarLoadingFormularios() {
        document.addEventListener('submit', function (evento) {
            var form = evento.target;
            if (!(form instanceof HTMLFormElement)) {
                return;
            }
            if (form.hasAttribute('data-confirmar') && form.dataset.confirmado !== 'true') {
                return; // tratado pelo modal de confirmacao
            }
            aplicarLoadingBotao(form, evento.submitter);
        });
    }

    /* ----------------------------------------------------------
       5. Barra de progresso de navegacao (decorativa, opcional)
       ---------------------------------------------------------- */
    function mostrarProgresso() {
        if (prefereMenosMovimento) {
            return;
        }
        var barra = document.getElementById('progresso-navegacao');
        if (!barra) {
            return;
        }
        barra.style.width = '0';
        barra.classList.add('ativo');
        window.requestAnimationFrame(function () {
            window.requestAnimationFrame(function () {
                barra.style.width = '70%';
            });
        });
    }

    function iniciarProgressoNavegacao() {
        document.addEventListener('click', function (evento) {
            var link = evento.target.closest ? evento.target.closest('a[href]') : null;
            if (!link || link.target === '_blank' || link.hasAttribute('download')) {
                return;
            }
            var href = link.getAttribute('href') || '';
            if (href === '' || href.charAt(0) === '#' || href.indexOf('javascript:') === 0 || href.indexOf('mailto:') === 0) {
                return;
            }
            if (evento.metaKey || evento.ctrlKey || evento.shiftKey || evento.altKey) {
                return;
            }
            mostrarProgresso();
        });

        document.addEventListener('submit', function (evento) {
            var form = evento.target;
            if (!(form instanceof HTMLFormElement)) {
                return;
            }
            if (form.hasAttribute('data-confirmar') && form.dataset.confirmado !== 'true') {
                return; // a barra aparece quando o envio realmente ocorrer (apos confirmar)
            }
            mostrarProgresso();
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', iniciar);
    } else {
        iniciar();
    }

    /* ----------------------------------------------------------
       6. Botao "Imprimir" dos relatorios
       ---------------------------------------------------------- */
    function iniciarImpressao() {
        document.querySelectorAll('[data-imprimir]').forEach(function (botao) {
            botao.addEventListener('click', function () {
                window.print();
            });
        });
    }

    function iniciar() {
        iniciarImpressao();
        iniciarRevelacao();
        iniciarContadores();
        iniciarModalConfirmacao();
        iniciarLoadingFormularios();
        iniciarProgressoNavegacao();
    }
})();
