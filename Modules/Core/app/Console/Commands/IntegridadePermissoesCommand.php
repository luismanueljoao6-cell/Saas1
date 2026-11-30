<?php

namespace Modules\Core\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\Core\Models\Empresa;
use Modules\Core\Models\User;

/**
 * Integridade dos DADOS de autorização (Spatie com teams = empresa_id). SÓ LEITURA.
 *
 * Não corrige nada e não define nenhuma matriz de papéis: mede o que existe e
 * aponta o que viola o isolamento entre empresas. Complementa
 * core:permissoes-verificar, que diz que empresas ainda não têm as permissões
 * do Core no papel Administrador.
 */
class IntegridadePermissoesCommand extends Command
{
    protected $signature = 'core:permissoes-integridade
        {--empresa= : ID da empresa (por omissão, todas)}
        {--matriz : Mostra, por empresa, os papéis e as permissões que existem hoje}
        {--papel-admin=Administrador : Nome do papel de administrador da empresa}';

    protected $description = 'Integridade dos dados de autorização (só leitura): isolamento por empresa com Spatie teams e administrador por empresa';

    /** Máximo de linhas mostradas por verificação. */
    protected const LIMITE_LINHAS = 20;

    /** @var array<string, string> */
    protected array $tabelas = [];

    protected string $equipa = 'empresa_id';

    protected string $morph = 'model_id';

    protected string $pivotPapel = 'role_id';

    protected string $pivotPermissao = 'permission_id';

    protected string $tipoUtilizador = '';

    protected string $tabelaUtilizadores = 'users';

    public function handle(): int
    {
        $this->tabelas = (array) config('permission.table_names');
        $this->equipa = (string) config('permission.column_names.team_foreign_key', 'empresa_id');
        $this->morph = (string) config('permission.column_names.model_morph_key', 'model_id');
        $this->pivotPapel = (string) (config('permission.column_names.role_pivot_key') ?: 'role_id');
        $this->pivotPermissao = (string) (config('permission.column_names.permission_pivot_key') ?: 'permission_id');

        $utilizador = new User;
        $this->tipoUtilizador = $utilizador->getMorphClass();
        $this->tabelaUtilizadores = $utilizador->getTable();

        $empresaId = $this->option('empresa') !== null ? (int) $this->option('empresa') : null;
        $papelAdmin = (string) $this->option('papel-admin');

        $erros = 0;

        $erros += $this->relatar(
            'Papéis atribuídos numa empresa diferente da do papel',
            $this->atribuicoesComEmpresaDivergente($empresaId),
            erro: true,
        );
        $erros += $this->relatar(
            'Utilizadores com papel atribuído noutra empresa que não a sua',
            $this->utilizadoresComAtribuicaoNoutraEmpresa('model_has_roles', $empresaId),
            erro: true,
        );
        $erros += $this->relatar(
            'Permissões diretas atribuídas noutra empresa que não a do utilizador',
            $this->utilizadoresComAtribuicaoNoutraEmpresa('model_has_permissions', $empresaId),
            erro: true,
        );
        $erros += $this->relatar(
            'Empresas sem administrador ativo',
            $this->empresasSemAdministradorAtivo($empresaId, $papelAdmin),
            erro: true,
        );

        $this->relatar('Papéis sem empresa (globais)', $this->papeisGlobais(), erro: false);
        $this->relatar('Utilizadores ativos sem papel', $this->utilizadoresAtivosSemPapel($empresaId), erro: false);
        $this->relatar(
            'Permissões atribuídas diretamente a utilizadores (política por decidir, issue #67)',
            $this->permissoesDiretasPorEmpresa($empresaId),
            erro: false,
        );

        if ($this->option('matriz')) {
            $this->matriz($empresaId);
        }

        $this->newLine();

        if ($erros === 0) {
            $this->info('✔ Sem violações de isolamento nem de administrador.');

            return self::SUCCESS;
        }

        $this->error("✘ {$erros} violação(ões) encontrada(s). Nada foi alterado (comando só de leitura).");

        return self::FAILURE;
    }

    /** Pivô e papel têm de pertencer à mesma empresa. */
    protected function atribuicoesComEmpresaDivergente(?int $empresaId): array
    {
        $linhas = DB::table("{$this->tabelas['model_has_roles']} as mhr")
            ->join("{$this->tabelas['roles']} as r", 'r.id', '=', "mhr.{$this->pivotPapel}")
            ->whereColumn("mhr.{$this->equipa}", '<>', "r.{$this->equipa}")
            ->when($empresaId, fn ($q) => $q->where(
                fn ($q) => $q->where("mhr.{$this->equipa}", $empresaId)->orWhere("r.{$this->equipa}", $empresaId)
            ))
            ->orderBy("mhr.{$this->morph}")
            ->get([
                'mhr.model_type as tipo',
                "mhr.{$this->morph} as modelo",
                'r.name as papel',
                "r.{$this->equipa} as empresa_papel",
                "mhr.{$this->equipa} as empresa_atribuicao",
            ]);

        return $linhas->map(fn ($l) => sprintf(
            '%s #%s: papel [%s] da empresa %s atribuído na empresa %s',
            class_basename($l->tipo), $l->modelo, $l->papel, $l->empresa_papel, $l->empresa_atribuicao
        ))->all();
    }

    /**
     * A atribuição (papel ou permissão direta) de um utilizador tem de ser feita
     * na empresa a que o próprio utilizador pertence. Super admins (sem empresa)
     * ficam de fora.
     *
     * @param  'model_has_roles'|'model_has_permissions'  $chave
     */
    protected function utilizadoresComAtribuicaoNoutraEmpresa(string $chave, ?int $empresaId): array
    {
        $pivo = $this->tabelas[$chave];

        $linhas = DB::table("{$pivo} as m")
            ->join("{$this->tabelaUtilizadores} as u", function ($join): void {
                $join->on("m.{$this->morph}", '=', 'u.id')->where('m.model_type', '=', $this->tipoUtilizador);
            })
            ->whereNotNull("u.{$this->equipa}")
            ->whereColumn("m.{$this->equipa}", '<>', "u.{$this->equipa}")
            ->when($empresaId, fn ($q) => $q->where(
                fn ($q) => $q->where("u.{$this->equipa}", $empresaId)->orWhere("m.{$this->equipa}", $empresaId)
            ))
            ->orderBy('u.id')
            ->get(['u.id as utilizador', "u.{$this->equipa} as empresa_utilizador", "m.{$this->equipa} as empresa_atribuicao"]);

        return $linhas->map(fn ($l) => sprintf(
            'utilizador #%s (empresa %s) com atribuição na empresa %s',
            $l->utilizador, $l->empresa_utilizador, $l->empresa_atribuicao
        ))->all();
    }

    /** Uma empresa sem administrador ativo fica sem ninguém que a gira. */
    protected function empresasSemAdministradorAtivo(?int $empresaId, string $papelAdmin): array
    {
        $comAdministrador = DB::table("{$this->tabelaUtilizadores} as u")
            ->join("{$this->tabelas['model_has_roles']} as mhr", function ($join): void {
                $join->on("mhr.{$this->morph}", '=', 'u.id')->where('mhr.model_type', '=', $this->tipoUtilizador);
            })
            ->join("{$this->tabelas['roles']} as r", 'r.id', '=', "mhr.{$this->pivotPapel}")
            ->where('r.name', $papelAdmin)
            ->where('u.ativo', true)
            ->whereColumn("r.{$this->equipa}", "u.{$this->equipa}")
            ->whereColumn("mhr.{$this->equipa}", "u.{$this->equipa}")
            ->distinct()
            ->pluck("u.{$this->equipa}")
            ->all();

        return Empresa::query()
            ->when($empresaId, fn ($q, $id) => $q->whereKey($id))
            ->whereNotIn('id', $comAdministrador)
            ->orderBy('id')
            ->get(['id', 'nome_comercial'])
            ->map(fn ($e) => "empresa #{$e->id} ({$e->nome_comercial})")
            ->all();
    }

    /** Papéis sem empresa são visíveis a todas as empresas com teams. */
    protected function papeisGlobais(): array
    {
        return DB::table($this->tabelas['roles'])
            ->whereNull($this->equipa)
            ->orderBy('id')
            ->get(['id', 'name'])
            ->map(fn ($p) => "papel #{$p->id} [{$p->name}]")
            ->all();
    }

    protected function utilizadoresAtivosSemPapel(?int $empresaId): array
    {
        return DB::table("{$this->tabelaUtilizadores} as u")
            ->where('u.ativo', true)
            ->whereNotNull("u.{$this->equipa}")
            ->when($empresaId, fn ($q, $id) => $q->where("u.{$this->equipa}", $id))
            ->whereNotExists(function ($sub): void {
                $sub->selectRaw('1')
                    ->from("{$this->tabelas['model_has_roles']} as mhr")
                    ->whereColumn("mhr.{$this->morph}", 'u.id')
                    ->where('mhr.model_type', $this->tipoUtilizador);
            })
            ->orderBy('u.id')
            ->get(['u.id', "u.{$this->equipa} as empresa"])
            ->map(fn ($u) => "utilizador #{$u->id} (empresa {$u->empresa}) sem papel")
            ->all();
    }

    protected function permissoesDiretasPorEmpresa(?int $empresaId): array
    {
        return DB::table($this->tabelas['model_has_permissions'])
            ->where('model_type', $this->tipoUtilizador)
            ->when($empresaId, fn ($q, $id) => $q->where($this->equipa, $id))
            ->groupBy($this->equipa)
            ->orderBy($this->equipa)
            ->selectRaw("{$this->equipa} as empresa, count(*) as total")
            ->get()
            ->map(fn ($l) => "empresa {$l->empresa}: {$l->total} permissão(ões) direta(s)")
            ->all();
    }

    /**
     * Imprime o resultado de uma verificação e devolve quantas violações conta
     * (só os ERROS contam; os avisos são informação).
     *
     * @param  array<int, string>  $linhas
     */
    protected function relatar(string $titulo, array $linhas, bool $erro): int
    {
        $total = count($linhas);

        if ($total === 0) {
            $this->line("✔ {$titulo}: nenhum");

            return 0;
        }

        $erro ? $this->error("✘ {$titulo} ({$total})") : $this->warn("⚠ {$titulo} ({$total})");

        foreach (array_slice($linhas, 0, self::LIMITE_LINHAS) as $linha) {
            $this->line("    - {$linha}");
        }

        if ($total > self::LIMITE_LINHAS) {
            $this->line('    … e mais '.($total - self::LIMITE_LINHAS));
        }

        return $erro ? $total : 0;
    }

    /** Papéis e permissões que existem HOJE em cada empresa (não é uma matriz nova). */
    protected function matriz(?int $empresaId): void
    {
        $this->newLine();
        $this->info('Matriz atual (o que existe hoje; não é uma proposta):');

        $empresas = Empresa::query()
            ->when($empresaId, fn ($q, $id) => $q->whereKey($id))
            ->orderBy('id')
            ->get(['id', 'nome_comercial']);

        foreach ($empresas as $empresa) {
            $this->line("Empresa #{$empresa->id} — {$empresa->nome_comercial}");

            $papeis = DB::table("{$this->tabelas['roles']} as r")
                ->where("r.{$this->equipa}", $empresa->id)
                ->orderBy('r.name')
                ->get(['r.id', 'r.name']);

            if ($papeis->isEmpty()) {
                $this->line('  (sem papéis)');

                continue;
            }

            foreach ($papeis as $papel) {
                $permissoes = DB::table("{$this->tabelas['role_has_permissions']} as rp")
                    ->join("{$this->tabelas['permissions']} as p", 'p.id', '=', "rp.{$this->pivotPermissao}")
                    ->where("rp.{$this->pivotPapel}", $papel->id)
                    ->orderBy('p.name')
                    ->pluck('p.name')
                    ->all();

                $utilizadores = DB::table($this->tabelas['model_has_roles'])
                    ->where($this->pivotPapel, $papel->id)
                    ->where($this->equipa, $empresa->id)
                    ->count();

                $this->line(sprintf(
                    '  • %s — %d utilizador(es) — %s',
                    $papel->name,
                    $utilizadores,
                    $permissoes === [] ? 'sem permissões' : implode(', ', $permissoes)
                ));
            }
        }
    }
}
