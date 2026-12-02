<?php

namespace Modules\Core\Services;

use DomainException;
use Illuminate\Support\Facades\DB;
use Modules\Core\Contracts\AuditLoggerInterface;
use Modules\Core\Models\ConcessaoPermissao;
use Modules\Core\Models\Empresa;
use Modules\Core\Models\User;
use Modules\Core\Support\PapeisCore;
use Spatie\Permission\Models\Permission;

/**
 * Concede e revoga permissões individuais sem criar pivots diretos do Spatie.
 *
 * A empresa é bloqueada durante a operação para serializar alterações de
 * autorização; o ator é revalidado dentro da transação e só delega capacidades
 * que possui, que são delegáveis e que cabem no papel do destinatário.
 */
final class ServicoConcessaoPermissoes
{
    public function __construct(
        private readonly TenantManager $tenants,
        private readonly AuditLoggerInterface $auditoria,
    ) {}

    public function conceder(User $ator, User $alvo, string $nomePermissao, ?string $motivo = null): ConcessaoPermissao
    {
        $empresaId = (int) $ator->empresa_id;

        if ($empresaId < 1 || (int) $alvo->empresa_id !== $empresaId || (int) $ator->id === (int) $alvo->id) {
            throw new DomainException('O destinatário tem de ser outro utilizador da mesma empresa.');
        }

        if (! in_array($nomePermissao, PapeisCore::PERMISSOES_DELEGAVEIS, true)) {
            throw new DomainException('Esta permissão não pode ser concedida individualmente.');
        }

        $motivo = $this->normalizarMotivo($motivo);

        return $this->tenants->comEmpresa($empresaId, function () use ($ator, $alvo, $nomePermissao, $motivo, $empresaId) {
            return DB::transaction(function () use ($ator, $alvo, $nomePermissao, $motivo, $empresaId) {
                Empresa::query()->lockForUpdate()->findOrFail($empresaId);

                $atorAtual = User::query()
                    ->where('empresa_id', $empresaId)
                    ->lockForUpdate()
                    ->findOrFail($ator->id);

                $alvoAtual = User::query()
                    ->where('empresa_id', $empresaId)
                    ->lockForUpdate()
                    ->findOrFail($alvo->id);

                $this->validarAtorDelegador($atorAtual, $nomePermissao);

                if (! $alvoAtual->ativo || $alvoAtual->hasRole('Administrador')) {
                    throw new DomainException('Não é permitido conceder permissões a esta conta.');
                }

                if (! $this->papelPodeReceber($alvoAtual, $nomePermissao)) {
                    throw new DomainException('A permissão ultrapassa o limite operacional do papel do destinatário.');
                }

                if ($alvoAtual->getPermissionsViaRoles()->contains('name', $nomePermissao)) {
                    throw new DomainException('O destinatário já recebe esta permissão através do seu papel.');
                }

                $permissao = Permission::query()
                    ->where('name', $nomePermissao)
                    ->where('guard_name', 'web')
                    ->firstOrFail();

                $concessao = ConcessaoPermissao::query()->updateOrCreate(
                    [
                        'utilizador_id' => $alvoAtual->id,
                        'permissao_id' => $permissao->id,
                    ],
                    [
                        'concedida_por_id' => $atorAtual->id,
                        'revogada_por_id' => null,
                        'ativa' => true,
                        'motivo' => $motivo,
                        'concedida_em' => now(),
                        'revogada_em' => null,
                    ],
                );

                $this->auditoria->record(
                    'permissao.individual.concedida',
                    [
                        'empresa_id' => $empresaId,
                        'utilizador_id' => $alvoAtual->id,
                        'permissao' => $nomePermissao,
                        'concedida_por_id' => $atorAtual->id,
                        'motivo' => $motivo,
                    ],
                    $concessao,
                    $atorAtual,
                    'autorizacao',
                );

                return $concessao;
            });
        });
    }

    public function revogar(User $ator, ConcessaoPermissao $concessao): void
    {
        $empresaId = (int) $ator->empresa_id;

        if ($empresaId < 1 || (int) $concessao->empresa_id !== $empresaId) {
            throw new DomainException('A concessão não pertence à empresa do ator.');
        }

        $this->tenants->comEmpresa($empresaId, function () use ($ator, $concessao, $empresaId): void {
            DB::transaction(function () use ($ator, $concessao, $empresaId): void {
                Empresa::query()->lockForUpdate()->findOrFail($empresaId);

                $atorAtual = User::query()
                    ->where('empresa_id', $empresaId)
                    ->lockForUpdate()
                    ->findOrFail($ator->id);

                $concessaoAtual = ConcessaoPermissao::query()
                    ->where('empresa_id', $empresaId)
                    ->lockForUpdate()
                    ->findOrFail($concessao->id);

                $nomePermissao = (string) $concessaoAtual->permissao()->value('name');
                $this->validarAtorDelegador($atorAtual, $nomePermissao);

                if (! $concessaoAtual->ativa) {
                    return;
                }

                $concessaoAtual->forceFill([
                    'ativa' => false,
                    'revogada_por_id' => $atorAtual->id,
                    'revogada_em' => now(),
                ])->save();

                $this->auditoria->record(
                    'permissao.individual.revogada',
                    [
                        'empresa_id' => $empresaId,
                        'utilizador_id' => $concessaoAtual->utilizador_id,
                        'permissao' => $nomePermissao,
                        'revogada_por_id' => $atorAtual->id,
                    ],
                    $concessaoAtual,
                    $atorAtual,
                    'autorizacao',
                );
            });
        });
    }

    private function validarAtorDelegador(User $ator, string $nomePermissao): void
    {
        if (! $ator->ativo
            || ! $ator->can(PapeisCore::UTILIZADORES_PERMISSOES_DELEGAR)
            || ! $ator->can($nomePermissao)) {
            throw new DomainException('O ator não possui autorização atual para delegar esta permissão.');
        }
    }

    private function papelPodeReceber(User $alvo, string $nomePermissao): bool
    {
        foreach ($alvo->getRoleNames() as $papel) {
            if (in_array($nomePermissao, PapeisCore::PERMISSOES_POR_PAPEL[$papel] ?? [], true)) {
                return true;
            }
        }

        return false;
    }

    private function normalizarMotivo(?string $motivo): ?string
    {
        $motivo = $motivo === null ? null : trim($motivo);

        if ($motivo === '') {
            return null;
        }

        if ($motivo !== null && mb_strlen($motivo) > 500) {
            throw new DomainException('O motivo não pode ultrapassar 500 caracteres.');
        }

        return $motivo;
    }
}
