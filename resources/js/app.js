/**
 * Comportamentos globais mínimos do Core.
 * Mantém o tema sem scripts inline nem handlers HTML inline.
 */
const chaveTema = 'tema';

function alternarTema() {
    const escuro = document.documentElement.classList.toggle('dark');

    try {
        window.localStorage.setItem(chaveTema, escuro ? 'escuro' : 'claro');
    } catch {
        // O tema continua funcional durante a sessão mesmo sem acesso ao storage.
    }
}


document.addEventListener('click', (evento) => {
    const botao = evento.target.closest('[data-acao="alternar-tema"]');

    if (botao) {
        alternarTema();
    }
});

document.addEventListener('change', (evento) => {
    if (!(evento.target instanceof Element)) {
        return;
    }

    const filtro = evento.target.closest('[data-acao="filtrar-estado"]');

    if (! filtro) {
        return;
    }

    const secao = filtro.closest('section');

    if (! secao) {
        return;
    }

    const estado = filtro.value;

    secao.querySelectorAll('tbody tr[data-estado]').forEach((linha) => {
        linha.hidden = Boolean(estado) && linha.dataset.estado !== estado;
    });
});

document.addEventListener('submit', (evento) => {
    if (!(evento.target instanceof HTMLFormElement)) {
        return;
    }

    const mensagem = evento.target.dataset.confirmar;

    if (mensagem && ! window.confirm(mensagem)) {
        evento.preventDefault();
    }
});
