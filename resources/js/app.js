/**
 * Comportamentos globais mínimos do Core.
 * Mantém o tema sem scripts inline nem handlers HTML inline.
 */
const chaveTema = 'tema';

function aplicarTemaInicial() {
    let escuro = false;

    try {
        const guardado = window.localStorage.getItem(chaveTema);
        escuro = guardado
            ? guardado === 'escuro'
            : window.matchMedia('(prefers-color-scheme: dark)').matches;
    } catch {
        escuro = window.matchMedia('(prefers-color-scheme: dark)').matches;
    }

    document.documentElement.classList.toggle('dark', escuro);
}

function alternarTema() {
    const escuro = document.documentElement.classList.toggle('dark');

    try {
        window.localStorage.setItem(chaveTema, escuro ? 'escuro' : 'claro');
    } catch {
        // O tema continua funcional durante a sessão mesmo sem acesso ao storage.
    }
}

aplicarTemaInicial();

document.addEventListener('click', (evento) => {
    const botao = evento.target.closest('[data-acao="alternar-tema"]');

    if (botao) {
        alternarTema();
    }
});
