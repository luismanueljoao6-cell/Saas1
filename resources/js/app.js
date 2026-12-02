/**
 * Interações do Core sem Alpine, eval ou código inline.
 * Os módulos ainda não migrados continuam a carregar Alpine no layout partilhado.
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

function inicializarMenuCore() {
    const raiz = document.querySelector('[data-core-menu]');
    if (!raiz) return;

    const painel = raiz.querySelector('[data-core-menu-sidebar]');
    const fundo = raiz.querySelector('[data-core-menu-overlay]');
    const abrir = raiz.querySelector('[data-core-menu-open]');
    const fechar = raiz.querySelector('[data-core-menu-close]');
    if (!painel || !fundo || !abrir || !fechar) return;

    const definirAberto = (aberto) => {
        painel.classList.toggle('translate-x-0', aberto);
        painel.classList.toggle('-translate-x-full', !aberto);
        fundo.hidden = !aberto;
        abrir.setAttribute('aria-expanded', String(aberto));
        document.body.classList.toggle('overflow-hidden', aberto);
    };

    abrir.addEventListener('click', () => definirAberto(true));
    fechar.addEventListener('click', () => definirAberto(false));
    fundo.addEventListener('click', () => definirAberto(false));
    document.addEventListener('keydown', (evento) => {
        if (evento.key === 'Escape') definirAberto(false);
    });
    painel.querySelectorAll('a').forEach((ligacao) => {
        ligacao.addEventListener('click', () => definirAberto(false));
    });
}

function inicializarConvitesCore() {
    const raiz = document.querySelector('[data-core-convite]');
    if (!raiz) return;

    const botao = raiz.querySelector('[data-core-convite-toggle]');
    const formulario = raiz.querySelector('[data-core-convite-form]');
    const rotulo = raiz.querySelector('[data-core-convite-label]');
    if (!botao || !formulario || !rotulo) return;

    const definirAberto = (aberto) => {
        formulario.hidden = !aberto;
        botao.setAttribute('aria-expanded', String(aberto));
        rotulo.textContent = aberto ? '− Fechar' : '+ Convidar utilizador';
    };

    definirAberto(raiz.dataset.inicialAberto === 'true');
    botao.addEventListener('click', () => {
        definirAberto(formulario.hidden);
    });
}

function inicializarSelecaoServicos() {
    const grupo = document.querySelector('[data-core-servicos]');
    if (!grupo) return;

    const caixas = [...grupo.querySelectorAll('[data-core-servico]')];
    const caixaFaturacao = caixas.find((caixa) => caixa.value === 'faturacao');
    const servicosDependentes = caixas.filter((caixa) => ['atelier', 'estudio'].includes(caixa.value));
    if (!caixaFaturacao) return;

    const sincronizar = () => {
        const faturacaoObrigatoria = servicosDependentes.some((caixa) => caixa.checked);
        if (faturacaoObrigatoria) caixaFaturacao.checked = true;
        caixaFaturacao.disabled = faturacaoObrigatoria;
        caixaFaturacao.setAttribute('aria-disabled', String(faturacaoObrigatoria));
    };

    caixas.forEach((caixa) => caixa.addEventListener('change', sincronizar));
    sincronizar();
}

document.addEventListener('click', (evento) => {
    if (!(evento.target instanceof Element)) return;
    const imprimirProforma = evento.target.closest('[data-acao="imprimir-proforma"]');
    if (imprimirProforma) window.print();

    const removerLinhaOrcamento = evento.target.closest('[data-acao="remover-linha-orcamento"]');
    if (removerLinhaOrcamento) removerLinhaOrcamento.closest('.linha-orcamento')?.remove();

    const botaoTema = evento.target.closest('[data-acao="alternar-tema"]');
    if (botaoTema) alternarTema();

    const fecharAviso = evento.target.closest('[data-core-dismiss]');
    if (fecharAviso) fecharAviso.closest('[role="status"], [role="alert"]')?.remove();

    const botaoMostrar = evento.target.closest('[data-core-password-toggle]');
    if (botaoMostrar) {
        const campo = document.getElementById(botaoMostrar.getAttribute('aria-controls'));
        if (campo instanceof HTMLInputElement) {
            const mostrar = campo.type === 'password';
            campo.type = mostrar ? 'text' : 'password';
            botaoMostrar.textContent = mostrar ? 'Ocultar' : 'Mostrar';
            botaoMostrar.setAttribute('aria-pressed', String(mostrar));
        }
    }
});

document.addEventListener('change', (evento) => {
    if (!(evento.target instanceof Element)) return;
    const filtro = evento.target.closest('[data-acao="filtrar-estado"]');
    if (!filtro) return;
    const secao = filtro.closest('section');
    if (!secao) return;
    const estado = filtro.value;
    secao.querySelectorAll('tbody tr[data-estado]').forEach((linha) => {
        linha.hidden = Boolean(estado) && linha.dataset.estado !== estado;
    });
});

document.addEventListener('submit', (evento) => {
    if (!(evento.target instanceof HTMLFormElement)) return;
    const mensagem = evento.target.dataset.confirmar;
    if (mensagem && !window.confirm(mensagem)) evento.preventDefault();
});

inicializarMenuCore();
inicializarSelecaoServicos();
inicializarConvitesCore();
