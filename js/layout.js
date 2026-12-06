// Alterna a sidebar em telas estreitas. Unica responsabilidade
// deste arquivo: abrir/fechar o menu lateral no mobile. Nenhuma logica de
// negocio do sistema depende de JavaScript.
(function () {
    var body = document.body;
    var botaoAbrir = document.querySelector('[data-sidebar-abrir]');
    var botaoFechar = document.querySelector('[data-sidebar-fechar]');
    var overlay = document.querySelector('[data-sidebar-overlay]');

    function abrirSidebar() {
        body.classList.add('sidebar-aberta');
    }

    function fecharSidebar() {
        body.classList.remove('sidebar-aberta');
    }

    if (botaoAbrir) {
        botaoAbrir.addEventListener('click', abrirSidebar);
    }
    if (botaoFechar) {
        botaoFechar.addEventListener('click', fecharSidebar);
    }
    if (overlay) {
        overlay.addEventListener('click', fecharSidebar);
    }
    document.addEventListener('keydown', function (evento) {
        if (evento.key === 'Escape') {
            fecharSidebar();
        }
    });
})();
