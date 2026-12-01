<?php

namespace Modules\Core\Contracts;

/**
 * Segredos por empresa (chaves privadas, tokens, credenciais de integração).
 *
 * O Core só guarda e protege; quem os USA (por exemplo, a Faturação a assinar
 * documentos) decide o que significam. Funciona sempre dentro do contexto de
 * uma empresa: sem empresa definida falha, em vez de adivinhar.
 *
 * Garantias: cifrados em repouso, isolados por empresa, versionados (rotação),
 * nunca incluídos em logs, auditoria, APIs ou serialização do model, e cada
 * escrita, leitura e revogação deixa um evento de auditoria SEM o valor.
 *
 * O nome é uma referência estável: minúsculas, dígitos, '.', '_' e '-'
 * (3 a 100 caracteres), ex.: 'faturacao.chave_privada'.
 */
interface SecretStorageInterface
{
    /** Guarda uma nova versão (a anterior fica inativa) e devolve o número da versão. */
    public function guardar(string $nome, string $valor): int;

    /** Valor da versão ativa, ou da versão indicada; null se não existir ou estiver revogada. */
    public function obter(string $nome, ?int $versao = null): ?string;

    /** Existe uma versão ativa? */
    public function existe(string $nome): bool;

    /** Número da versão ativa, ou null. */
    public function versaoAtual(string $nome): ?int;

    /** Apaga o valor de uma versão e desativa-a. Irreversível e idempotente. */
    public function revogar(string $nome, int $versao): void;
}
