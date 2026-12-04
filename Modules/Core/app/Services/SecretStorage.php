<?php

namespace Modules\Core\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\Core\Contracts\AuditLoggerInterface;
use Modules\Core\Contracts\SecretStorageInterface;
use Modules\Core\Contracts\TenantContextInterface;
use Modules\Core\Models\Empresa;
use Modules\Core\Models\EmpresaSegredo;

class SecretStorage implements SecretStorageInterface
{
    public function __construct(
        protected TenantContextInterface $tenant,
        protected AuditLoggerInterface $auditoria,
    ) {}

    public function guardar(string $nome, string $valor): int
    {
        $this->validarNome($nome);

        if ($valor === '') {
            throw new InvalidArgumentException('O valor do segredo não pode estar vazio.');
        }

        $empresaId = $this->tenant->requireTenant();

        [$segredo, $criado] = DB::transaction(function () use ($nome, $valor, $empresaId) {
            // Serializa rotações simultâneas da empresa: o número da versão sai de um max().
            Empresa::query()->lockForUpdate()->findOrFail($empresaId);

            $impressao = $this->impressao($valor);

            // Idempotente: guardar outra vez o MESMO valor não cria versão nova nem ruído de
            // auditoria (a impressão é um HMAC; só se compara com a versão ativa desta empresa).
            $ativo = EmpresaSegredo::query()
                ->where('nome', $nome)
                ->where('ativo', true)
                ->whereNull('revogado_em')
                ->orderByDesc('versao')
                ->first();

            if ($ativo !== null && hash_equals((string) $ativo->impressao, $impressao)) {
                return [$ativo, false];
            }

            $versao = ((int) EmpresaSegredo::query()->where('nome', $nome)->max('versao')) + 1;

            EmpresaSegredo::query()->where('nome', $nome)->where('ativo', true)->update(['ativo' => false]);

            $novo = EmpresaSegredo::create([
                'empresa_id' => $empresaId,
                'nome' => $nome,
                'versao' => $versao,
                'valor' => $valor,
                'impressao' => $impressao,
                'ativo' => true,
                'criado_por' => $this->autor($empresaId)?->getKey(),
            ]);

            return [$novo, true];
        });

        if ($criado) {
            $this->auditar('segredo.guardado', $segredo, $empresaId);
        }

        return (int) $segredo->versao;
    }

    public function obter(string $nome, ?int $versao = null): ?string
    {
        $this->validarNome($nome);
        $empresaId = $this->tenant->requireTenant();

        $consulta = EmpresaSegredo::query()
            ->where('nome', $nome)
            ->whereNull('revogado_em')
            ->whereNotNull('valor');

        $segredo = $versao === null
            ? $consulta->where('ativo', true)->orderByDesc('versao')->first()
            : $consulta->where('versao', $versao)->first();

        if ($segredo === null) {
            return null;
        }

        $this->auditar('segredo.lido', $segredo, $empresaId);

        return $segredo->valor;
    }

    public function existe(string $nome): bool
    {
        return $this->versaoAtual($nome) !== null;
    }

    public function versaoAtual(string $nome): ?int
    {
        $this->validarNome($nome);
        $this->tenant->requireTenant();

        $versao = EmpresaSegredo::query()
            ->where('nome', $nome)
            ->where('ativo', true)
            ->whereNull('revogado_em')
            ->max('versao');

        return $versao === null ? null : (int) $versao;
    }

    public function revogar(string $nome, int $versao): void
    {
        $this->validarNome($nome);
        $empresaId = $this->tenant->requireTenant();

        $segredo = DB::transaction(function () use ($nome, $versao) {
            $segredo = EmpresaSegredo::query()
                ->where('nome', $nome)
                ->where('versao', $versao)
                ->lockForUpdate()
                ->first();

            // Idempotente: não existe ou já estava revogado.
            if ($segredo === null || $segredo->revogado_em !== null) {
                return null;
            }

            $segredo->forceFill(['valor' => null, 'ativo' => false, 'revogado_em' => now()])->save();

            return $segredo;
        });

        if ($segredo !== null) {
            $this->auditar('segredo.revogado', $segredo, $empresaId);
        }
    }

    /** O evento diz QUE segredo e QUE versão, nunca o valor nem a impressão. */
    protected function auditar(string $evento, EmpresaSegredo $segredo, int $empresaId): void
    {
        $this->auditoria->record(
            $evento,
            ['referencia' => $segredo->nome, 'versao' => (int) $segredo->versao],
            $segredo,
            $this->autor($empresaId),
        );
    }

    /** Só conta como autor um utilizador da mesma empresa (comandos e jobs não têm autor). */
    protected function autor(int $empresaId): ?Model
    {
        $utilizador = auth()->user();

        return $utilizador instanceof Model && (int) $utilizador->getAttribute('empresa_id') === $empresaId
            ? $utilizador
            : null;
    }

    /** Impressão HMAC usada pelo cofre e pelo comando de rotação do APP_KEY. */
    public function impressao(string $valor): string
    {
        return substr(hash_hmac('sha256', $valor, (string) config('app.key')), 0, 16);
    }

    protected function validarNome(string $nome): void
    {
        if (! preg_match('/^[a-z0-9][a-z0-9._-]{2,99}$/', $nome)) {
            throw new InvalidArgumentException(
                'O nome do segredo só pode ter minúsculas, dígitos, ponto, sublinhado e hífen (3 a 100 caracteres).'
            );
        }
    }
}
