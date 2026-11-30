(function () {
    'use strict';

    window.novaFatura = function (taxaIvaGeral, linhasIniciais = []) {
        return {
            linhas: linhasIniciais.length > 0
                ? linhasIniciais
                : [{ descricao: '', quantidade: 1, preco_unitario: 0, taxa_iva: taxaIvaGeral, motivo_isencao: '' }],
            adicionarLinha() {
                this.linhas.push({ descricao: '', quantidade: 1, preco_unitario_base: null, preco_unitario: 0, taxa_iva: taxaIvaGeral, operation_type: 'SG', motivo_isencao: '' });
            },
            removerLinha(indice) {
                this.linhas.splice(indice, 1);
            },
            totalSemIva() {
                return this.linhas.reduce((soma, linha) => soma + (Number(linha.quantidade) || 0) * (Number(linha.preco_unitario) || 0), 0);
            },
            totalDescontos() {
                return this.linhas.reduce((soma, linha) => soma + Math.max(0, (Number(linha.preco_unitario_base ?? linha.preco_unitario) || 0) - (Number(linha.preco_unitario) || 0)) * (Number(linha.quantidade) || 0), 0);
            },
            totalIva() {
                return this.linhas.reduce((soma, linha) => {
                    const base = (Number(linha.quantidade) || 0) * (Number(linha.preco_unitario) || 0);
                    return soma + base * ((Number(linha.taxa_iva) || 0) / 100);
                }, 0);
            },
            totalGeral() {
                return this.totalSemIva() + this.totalIva();
            },
            formatar(valor) {
                return valor.toLocaleString('pt-PT', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' AOA';
            },
            antesDeSubmeter() {
                // O servidor continua a ser a única autoridade para calcular e gravar os totais.
            },
        };
    };

    window.pedidoForm = function () {
        return { materiais: [] };
    };
})();
