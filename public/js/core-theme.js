/* Inicialização síncrona do tema para evitar flash entre tema claro e escuro. */
(() => {
    const chaveTema = 'tema';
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
})();
