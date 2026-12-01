<?php

namespace Modules\Core\Contracts;

/**
 * Cofre de segredos POR EMPRESA (credenciais de integrações, tokens, chaves).
 * Cifrado em repouso, isolado pelo tenant do contexto (sem empresa falha),
 * com versões para rotação e auditoria sem nunca registar o valor.
 *
 * O Core protege; quem usa o segredo (ex.: a Faturação) decide quando o lê.
 */
interface SecretStorageInterface
{
    /**
     * Guarda o segredo. Valor igual ao atual não faz nada; valor novo cria a
     * versão seguinte e apaga o valor da anterior.
     */
    public function guardar(string $nome, string $valor): void;

    /**
     * Valor atual, ou null se não existir. Regista um acesso na auditoria
     * (só o nome e a versão); $auditar = false para leituras muito frequentes,
     * cuja criação e rotação continuam sempre registadas.
     */
    public function obter(string $nome, bool $auditar = true): ?string;

    public function existe(string $nome): bool;

    public function versaoAtual(string $nome): ?int;

    /** Remove o segredo (apaga o valor da versão atual; o histórico de versões fica sem valores). */
    public function remover(string $nome): void;
}
