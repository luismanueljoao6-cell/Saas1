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
        'telemovel',
        'celular',
        'mobile',
        'cellphone',
        'phone',
        'morada',
        'endereco',
        'logradouro',
        'codigopostal',
        'postalcode',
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

            if (is_array($valor)) {
                $resultado[$chave] = $this->sanitize($valor);

                continue;
            }

            // Apenas valores JSON simples são aceites. Objetos, modelos Eloquent,
            // recursos e outros tipos podem expor dados sensíveis ao serem serializados.
            if ($valor === null || is_scalar($valor)) {
                $resultado[$chave] = $valor;
            }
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
