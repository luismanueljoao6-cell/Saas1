<?php

namespace Modules\Core\Services;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\Core\Contracts\AuditLoggerInterface;
use Modules\Core\Contracts\SecretStorageInterface;
use Modules\Core\Contracts\TenantContextInterface;
use Modules\Core\Models\EmpresaSegredo;

class SecretStorage implements SecretStorageInterface
{
    public function __construct(
        private readonly TenantContextInterface $tenant,
        private readonly AuditLoggerInterface $auditoria,
    ) {}

    public function guardar(string $nome, string $valor): void
    {
        $this->validarNome($nome);

        if ($valor === '') {
            throw new InvalidArgumentException('O valor do segredo não pode ser vazio.');
        }

        $this->tenant->requireTenant();

        DB::transaction(function () use ($nome, $valor): void {
            $atual = $this->atual($nome, bloquear: true);

            if ($atual !== null && hash_equals((string) $atual->valor, $valor)) {
                return;
            }

            $versao = (int) EmpresaSegredo::query()->where('nome', $nome)->max('versao') + 1;

            $atual?->forceFill(['valor' => null, 'substituido_em' => now()])->save();

            $novo = EmpresaSegredo::create([
                'empresa_id' => $this->tenant->requireTenant(),
                'nome' => $nome,
                'versao' => $versao,
                'valor' => $valor,
            ]);

            $this->auditoria->record(
                $atual === null ? 'segredo.criado' : 'segredo.rotacionado',
                ['nome' => $nome, 'versao' => $versao],
                $novo,
            );
        });
    }

    public function obter(string $nome, bool $auditar = true): ?string
    {
        $this->validarNome($nome);
        $this->tenant->requireTenant();

        $segredo = $this->atual($nome);

        if ($segredo === null) {
            return null;
        }

        if ($auditar) {
            $this->auditoria->record('segredo.lido', ['nome' => $nome, 'versao' => $segredo->versao], $segredo);
        }

        return $segredo->valor;
    }

    public function existe(string $nome): bool
    {
        $this->validarNome($nome);
        $this->tenant->requireTenant();

        return $this->atual($nome) !== null;
    }

    public function versaoAtual(string $nome): ?int
    {
        $this->validarNome($nome);
        $this->tenant->requireTenant();

        return $this->atual($nome)?->versao;
    }

    public function remover(string $nome): void
    {
        $this->validarNome($nome);
        $this->tenant->requireTenant();

        DB::transaction(function () use ($nome): void {
            $atual = $this->atual($nome, bloquear: true);

            if ($atual === null) {
                return;
            }

            $atual->forceFill(['valor' => null, 'substituido_em' => now()])->save();

            $this->auditoria->record('segredo.removido', ['nome' => $nome, 'versao' => $atual->versao], $atual);
        });
    }

    private function atual(string $nome, bool $bloquear = false): ?EmpresaSegredo
    {
        $consulta = EmpresaSegredo::query()->where('nome', $nome)->whereNull('substituido_em');

        if ($bloquear) {
            $consulta->lockForUpdate();
        }

        return $consulta->first();
    }

    private function validarNome(string $nome): void
    {
        if (! preg_match('/^[a-z0-9][a-z0-9._-]{0,99}$/', $nome)) {
            throw new InvalidArgumentException('O nome do segredo é inválido (minúsculas, números, ponto, hífen e sublinhado; até 100 caracteres).');
        }
    }
}
