<?php

namespace Modules\Core\Services;

/**
 * Remove dados pessoais e segredos antes de persistir propriedades de auditoria.
 */
class AuditPropertySanitizer
{
    private const CHAVES_SENSIVEIS = [
        'nif',
        'email',
        'telefone',
        'phone',
        'morada',
        'address',
    ];

    /**
     * @param  array<string|int, mixed>  $properties
     * @return array<string|int, mixed>
     */
    public function sanitize(array $properties): array
    {
        $resultado = [];

        foreach ($properties as $chave => $valor) {
            $normalizada = is_string($chave)
                ? preg_replace('/[^a-z0-9]/', '', strtolower($chave))
                : null;

            if ($normalizada !== null && $this->chaveSensivel($normalizada)) {
                continue;
            }

            $resultado[$chave] = is_array($valor)
                ? $this->sanitize($valor)
                : $valor;
        }

        return $resultado;
    }

    private function chaveSensivel(string $chave): bool
    {
        if (in_array($chave, ['empresaid', 'escopo'], true)) {
            return true;
        }

        foreach (self::CHAVES_SENSIVEIS as $fragmento) {
            if (str_contains($chave, $fragmento)) {
                return true;
            }
        }

        return preg_match(
            '/password|token|secret|credential|recoverycode|authorization|cookie|session|privatekey|apikey|twofactor|otp/',
            $chave,
        ) === 1;
    }
}
