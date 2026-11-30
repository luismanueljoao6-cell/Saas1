#!/usr/bin/env bash
# CORE-05 — PASSO 4: Policies para os recursos do Core (empresa, utilizadores, convites)
#
# Problema: a regra "mesma empresa + permissão" está repetida à mão em 5 sítios,
# cada um com a sua variante:
#   EmpresaController::autorizarAcessoAEmpresa · AtualizarEmpresaRequest::authorize ·
#   ConvidarUtilizadorRequest::authorize · UtilizadorController (index, revogarConvite,
#   alternarAtivo, reporDoisFatores).
# Num dos casos (User sem BelongsToTenant) é a ÚNICA barreira entre empresas e o
# comentário no código diz "nunca deve ser removida".
#
# Correção: a regra passa a viver em Policies (Gate), e os controladores/FormRequests
# limitam-se a perguntar. COMPORTAMENTO PRESERVADO: mesmos 403, mesmas mensagens,
# mesmas rotas (a baseline da matriz não muda). As re-verificações sob bloqueio
# dentro das transações do UtilizadorController ficam como estão (defesa em profundidade).
# O fallback do Administrador continua em Acesso (passo 3b, por fazer).
#
#   EmpresaPolicy::gerirDefinicoes(empresa)   UtilizadorPolicy::listar / convidar
#   UtilizadorPolicy::gerir(alvo)             UtilizadorPolicy::reporDoisFatores(alvo)
#   ConvitePolicy::revogar(convite)
#
# Branch nova a partir da main atual: core/05-policies-core-20261130.
# Correr na raiz do repositório:
#   bash core05-passo4-policies-core.sh
set -euo pipefail

BRANCH_NOVA="core/05-policies-core-20261130"
PR_CORE05=109
PROVIDER="Modules/Core/app/Providers/CoreServiceProvider.php"
DOC="docs/auditorias/core-05-autorizacao.md"

CTRL_UTIL="Modules/Core/app/Http/Controllers/UtilizadorController.php"
CTRL_UTIL_BLOB="4590dec42fa072a8341b1aff2a9a94e94bc8e791"
CTRL_EMP="Modules/Core/app/Http/Controllers/EmpresaController.php"
CTRL_EMP_BLOB="cb4efab11217b9f14974bf7b852c0331c2d1ce50"
REQ_EMP="Modules/Core/app/Http/Requests/AtualizarEmpresaRequest.php"
REQ_EMP_BLOB="d8355f4423cd0a8b3aae4e92eb220b88273f354a"
REQ_CONV="Modules/Core/app/Http/Requests/ConvidarUtilizadorRequest.php"
REQ_CONV_BLOB="d4bb0571f01bbb50d9e53b13f6ff4303c7eb3321"

falhar() { echo "❌ $*" >&2; exit 1; }
escrever() { mkdir -p "$(dirname "$1")"; cat > "$1"; echo "  + $1"; }

# ---------------------------------------------------------------------------
# 0. Verificação de repositório, branch e PR (SEMPRE antes de tocar em ficheiros)
# ---------------------------------------------------------------------------
echo "== 0. Verificação de repositório, branch e PR =="

raiz="$(git rev-parse --show-toplevel 2>/dev/null)" || falhar "Isto não é um repositório git."
cd "$raiz"
[ -f artisan ] && [ -d Modules/Core ] || falhar "Corre isto na raiz do Saas1 (não encontrei artisan e Modules/Core)."
git remote get-url origin | grep -qi 'luismanueljoao6-cell/Saas1' \
  || falhar "O remote 'origin' não é luismanueljoao6-cell/Saas1."
command -v gh >/dev/null 2>&1 || falhar "Preciso do 'gh' (GitHub CLI) para confirmar o estado dos PRs."

git fetch origin --prune --quiet
git show-ref --verify --quiet refs/remotes/origin/main || falhar "origin/main não existe."

atual="$(git rev-parse --abbrev-ref HEAD)"
echo "ℹ Branch atual: $atual"

# Este script muda de branch: não pode haver trabalho por commitar a perder-se.
estado="$(git status --porcelain | grep -v -E '^\?\? [^/]+\.sh$' || true)"
[ -z "$estado" ] || { echo "$estado" >&2; falhar "Há alterações por commitar em '$atual' (acima). Faz commit/stash antes: este script muda de branch."; }

# Nada pode perder-se: nem a branch atual nem a main LOCAL têm trabalho que a origin/main não tenha.
if [ "$atual" != "main" ]; then
  if ! git merge-base --is-ancestor HEAD origin/main; then
    echo "❌ A branch '$atual' tem commits que NÃO estão na origin/main:" >&2
    git log --oneline origin/main..HEAD | head -15 >&2
    falhar "Não mudo de branch para não deixar trabalho para trás. Diz-me o que fazer a estes commits."
  fi
  echo "✔ '$atual' não tem nada que a main não tenha."
fi
if git show-ref --verify --quiet refs/heads/main; then
  if ! git merge-base --is-ancestor main origin/main; then
    echo "❌ A main LOCAL tem commits que a origin/main NÃO tem:" >&2
    git log --oneline origin/main..main | head -15 >&2
    falhar "Não mudo de branch nem faço pull. Diz-me o que fazer a estes commits."
  fi
fi

git show-ref --verify --quiet "refs/heads/$BRANCH_NOVA" && falhar "A branch $BRANCH_NOVA já existe localmente. Não a recrio: diz-me o que lá está."
git show-ref --verify --quiet "refs/remotes/origin/$BRANCH_NOVA" && falhar "A branch $BRANCH_NOVA já existe no GitHub. Não a recrio: diz-me o que lá está."

git checkout main
git pull --ff-only origin main
echo "✔ main @ $(git rev-parse --short HEAD)"

merge109="$(gh pr view "$PR_CORE05" --json mergeCommit --jq '.mergeCommit.oid // ""')" \
  || falhar "Não consegui ler o PR #$PR_CORE05."
[ -n "$merge109" ] || falhar "O PR #$PR_CORE05 não está integrado."
git cat-file -e "${merge109}^{commit}" 2>/dev/null && git merge-base --is-ancestor "$merge109" HEAD \
  || falhar "O merge do #$PR_CORE05 (${merge109:0:7}) NÃO está na main. Não avanço; diz-me."
echo "✔ CORE-05 passos 1 a 3 (#$PR_CORE05) estão na main"

# Guarda de integridade: só altero ficheiros que sejam exatamente os que li.
for par in "$CTRL_UTIL:$CTRL_UTIL_BLOB" "$CTRL_EMP:$CTRL_EMP_BLOB" "$REQ_EMP:$REQ_EMP_BLOB" "$REQ_CONV:$REQ_CONV_BLOB"; do
  ficheiro="${par%%:*}"; esperado="${par##*:}"
  atual_blob="$(git rev-parse "HEAD:$ficheiro")"
  [ "$atual_blob" = "$esperado" ] \
    || falhar "$ficheiro mudou na main desde que o li (esperado ${esperado:0:7}, atual ${atual_blob:0:7}). Não altero às cegas; diz-me."
done
echo "✔ Os 4 ficheiros a alterar são exatamente os que li"

[ ! -e Modules/Core/app/Policies ] || falhar "Modules/Core/app/Policies já existe na main. Não avanço; diz-me."

if [ -d vendor ]; then composer install --no-interaction --no-progress >/dev/null; else composer install --no-interaction; fi

git checkout -b "$BRANCH_NOVA" main
echo "✔ Branch: $BRANCH_NOVA @ $(git rev-parse --short HEAD) (a partir da main; ainda sem PR)"

# ---------------------------------------------------------------------------
# 1. Policies
# ---------------------------------------------------------------------------
echo "== 1. Policies =="

escrever Modules/Core/app/Policies/EmpresaPolicy.php <<'PHP'
<?php

namespace Modules\Core\Policies;

use Illuminate\Auth\Access\Response;
use Modules\Core\Models\Empresa;
use Modules\Core\Models\User;
use Modules\Core\Support\Acesso;
use Modules\Core\Support\PapeisCore;

/**
 * Definições da empresa.
 *
 * O binding de Empresa não tem TenantScope: esta policy é a barreira que impede
 * ver ou alterar as definições de outra empresa. As mensagens são as que o
 * controlador já devolvia.
 */
class EmpresaPolicy
{
    public function gerirDefinicoes(User $utilizador, Empresa $empresa): Response
    {
        if ($utilizador->empresa_id === null || (int) $empresa->id !== (int) $utilizador->empresa_id) {
            return Response::deny('Não tens acesso a esta empresa.');
        }

        return Acesso::pode($utilizador, PapeisCore::EMPRESA_GERIR)
            ? Response::allow()
            : Response::deny('Só um administrador pode ver as definições da empresa.');
    }
}
PHP

escrever Modules/Core/app/Policies/UtilizadorPolicy.php <<'PHP'
<?php

namespace Modules\Core\Policies;

use Modules\Core\Models\User;
use Modules\Core\Support\Acesso;
use Modules\Core\Support\PapeisCore;

/**
 * Utilizadores da empresa.
 *
 * User não usa BelongsToTenant (ver nota no model), por isso o route model
 * binding NÃO filtra por empresa: as habilidades que recebem um utilizador-alvo
 * (gerir, reporDoisFatores) verificam SEMPRE a mesma empresa. É a única barreira
 * entre empresas para estas ações — não a retirar.
 *
 * Os nomes das habilidades não coincidem de propósito com nomes de permissões
 * (core.utilizadores.*): o Spatie regista um Gate::before que responderia a esses
 * nomes sem passar por aqui (e sem o fallback transitório de Acesso).
 */
class UtilizadorPolicy
{
    public function listar(User $utilizador): bool
    {
        return Acesso::pode($utilizador, PapeisCore::UTILIZADORES_VER);
    }

    public function convidar(User $utilizador): bool
    {
        return Acesso::pode($utilizador, PapeisCore::UTILIZADORES_CONVIDAR);
    }

    public function gerir(User $utilizador, User $alvo): bool
    {
        return $this->mesmaEmpresa($utilizador, $alvo)
            && Acesso::pode($utilizador, PapeisCore::UTILIZADORES_GERIR);
    }

    /**
     * Repor o 2FA de OUTRO utilizador da mesma empresa. Repor o da própria conta
     * faz-se na página de segurança, com a palavra-passe e o código.
     */
    public function reporDoisFatores(User $utilizador, User $alvo): bool
    {
        return $utilizador->isNot($alvo) && $this->gerir($utilizador, $alvo);
    }

    protected function mesmaEmpresa(User $utilizador, User $alvo): bool
    {
        return $utilizador->empresa_id !== null
            && (int) $utilizador->empresa_id === (int) $alvo->empresa_id;
    }
}
PHP

escrever Modules/Core/app/Policies/ConvitePolicy.php <<'PHP'
<?php

namespace Modules\Core\Policies;

use Modules\Core\Models\Convite;
use Modules\Core\Models\User;
use Modules\Core\Support\Acesso;
use Modules\Core\Support\PapeisCore;

/**
 * Convites da empresa.
 *
 * O binding do Convite já é filtrado pela TenantScope (convite de outra empresa
 * dá 404); a verificação de empresa aqui é a segunda barreira e não deve sair.
 */
class ConvitePolicy
{
    public function revogar(User $utilizador, Convite $convite): bool
    {
        return $utilizador->empresa_id !== null
            && (int) $utilizador->empresa_id === (int) $convite->empresa_id
            && Acesso::pode($utilizador, PapeisCore::UTILIZADORES_CONVIDAR);
    }
}
PHP

# ---------------------------------------------------------------------------
# 2. Ligar os controladores e FormRequests às Policies (comportamento preservado)
# ---------------------------------------------------------------------------
echo "== 2. Controladores, FormRequests e provider =="

escrever Modules/Core/app/Http/Controllers/EmpresaController.php <<'PHP'
<?php

namespace Modules\Core\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Modules\Core\Http\Requests\AtualizarEmpresaRequest;
use Modules\Core\Models\Empresa;
use Modules\Core\Repositories\Contracts\EmpresaRepositoryInterface;
use Throwable;

class EmpresaController extends Controller
{
    public function __construct(protected EmpresaRepositoryInterface $empresaRepository) {}

    public function editar(Empresa $empresa): View
    {
        // Isolamento entre empresas (o binding de Empresa não tem TenantScope) e
        // permissão de gerir a empresa — a mesma regra que o FormRequest exige
        // para gravar, para que ninguém veja o que não pode alterar.
        Gate::authorize('gerirDefinicoes', $empresa);

        return view('core::empresas.definicoes', ['empresa' => $empresa]);
    }

    public function atualizar(AtualizarEmpresaRequest $request, Empresa $empresa): RedirectResponse
    {
        try {
            $dados = $request->validated();
            $configuracoesFiscais = $dados['configuracoes_fiscais'] ?? [];
            unset($dados['configuracoes_fiscais']);

            if ($configuracoesFiscais !== []) {
                $atuais = (array) ($empresa->configuracoes ?? []);
                $atuais['faturacao'] = array_replace(
                    (array) ($atuais['faturacao'] ?? []),
                    [
                        'regime_iva' => $configuracoesFiscais['regime_iva'] ?? ($atuais['faturacao']['regime_iva'] ?? 'geral'),
                        'taxa_iva_padrao' => isset($configuracoesFiscais['taxa_iva_padrao'])
                            ? number_format((float) $configuracoesFiscais['taxa_iva_padrao'], 2, '.', '')
                            : ($atuais['faturacao']['taxa_iva_padrao'] ?? config('faturacao.taxa_iva_geral')),
                        'motivos_isencao_ativos' => array_values(array_unique($configuracoesFiscais['motivos_isencao_ativos'] ?? [])),
                    ],
                );
                $dados['configuracoes'] = $atuais;
            }

            $this->empresaRepository->atualizar($empresa, $dados);
        } catch (Throwable $e) {
            Log::error('Falha ao atualizar definições da empresa', [
                'empresa_id' => $empresa->id,
                'erro' => $e->getMessage(),
            ]);

            return back()->withInput()->with('erro', 'Não foi possível guardar as alterações. Tenta novamente.');
        }

        return back()->with('sucesso', 'Dados da empresa atualizados.');
    }
}
PHP

python3 - <<'PY'
import pathlib
import re
import sys


def trocar(texto, antigo, novo, onde, vezes=1):
    n = texto.count(antigo)
    if n != vezes:
        sys.exit(f"ERRO: em {onde} o bloco esperado aparece {n}x (esperava {vezes}x); o ficheiro mudou. Diz-me.")
    return texto.replace(antigo, novo)


# ---- UtilizadorController ---------------------------------------------------
caminho = "Modules/Core/app/Http/Controllers/UtilizadorController.php"
p = pathlib.Path(caminho)
t = p.read_text(encoding="utf-8")

if "Gate::authorize('reporDoisFatores'" in t:
    print(f"  = já aplicado: {caminho}")
else:
    t = trocar(
        t,
        "use Illuminate\\Support\\Facades\\DB;\n",
        "use Illuminate\\Support\\Facades\\DB;\nuse Illuminate\\Support\\Facades\\Gate;\n",
        caminho,
    )
    t = trocar(
        t,
        "        $this->garantirPermissao($request->user(), PapeisCore::UTILIZADORES_VER);\n",
        "        Gate::authorize('listar', User::class);\n",
        caminho,
    )
    t = trocar(
        t,
        """        $this->garantirPermissao($admin, PapeisCore::UTILIZADORES_CONVIDAR);

        // O binding já é filtrado pela TenantScope (convite de outra empresa
        // = 404); esta verificação é a segunda barreira e não deve sair.
        abort_unless((int) $admin->empresa_id === (int) $convite->empresa_id, 403);
""",
        """        // O binding já é filtrado pela TenantScope (convite de outra empresa
        // = 404); a policy (permissão + mesma empresa) é a segunda barreira e não deve sair.
        Gate::authorize('revogar', $convite);
""",
        caminho,
    )
    t = trocar(
        t,
        """        $this->garantirPermissao($admin, PapeisCore::UTILIZADORES_GERIR);

        // User não usa BelongsToTenant (ver nota no model), por isso o
        // route model binding NÃO filtra por empresa — esta verificação
        // explícita é a única barreira contra desativar alguém de outra
        // empresa, e nunca deve ser removida.
        abort_unless($admin->empresa_id === $utilizador->empresa_id, 403);
""",
        """        // User não usa BelongsToTenant (ver nota no model), por isso o
        // route model binding NÃO filtra por empresa — a policy (permissão +
        // mesma empresa) é a única barreira contra desativar alguém de outra
        // empresa, e nunca deve ser removida.
        Gate::authorize('gerir', $utilizador);
""",
        caminho,
    )
    t = trocar(
        t,
        """        abort_unless($admin->isNot($utilizador), 403);
        abort_unless((int) $admin->empresa_id === (int) $utilizador->empresa_id, 403);
""",
        """        // Permissão, mesma empresa e nunca a própria conta (repor o 2FA da própria
        // conta faz-se na página de segurança, com a palavra-passe e o código).
        Gate::authorize('reporDoisFatores', $utilizador);
""",
        caminho,
    )
    t = trocar(
        t,
        """
    protected function garantirPermissao(User $utilizador, string $permissao): void
    {
        abort_unless(Acesso::pode($utilizador, $permissao), 403);
    }
""",
        "",
        caminho,
    )
    if "garantirPermissao" in t:
        sys.exit(f"ERRO: ainda há referências a garantirPermissao em {caminho}.")
    p.write_text(t, encoding="utf-8")
    print(f"  + patch: {caminho}")


# ---- AtualizarEmpresaRequest ---------------------------------------------------
caminho = "Modules/Core/app/Http/Requests/AtualizarEmpresaRequest.php"
p = pathlib.Path(caminho)
t = p.read_text(encoding="utf-8")

if "gerirDefinicoes" in t:
    print(f"  = já aplicado: {caminho}")
else:
    t = trocar(
        t,
        """        // Só um administrador da própria empresa pode editar as definições.
        return $utilizador !== null
            && $empresa !== null
            && (int) $utilizador->empresa_id === (int) $empresa->id
            && Acesso::pode($utilizador, PapeisCore::EMPRESA_GERIR);
""",
        """        // Só quem gere a empresa, e só a sua própria (EmpresaPolicy::gerirDefinicoes).
        return $utilizador !== null
            && $empresa !== null
            && Gate::forUser($utilizador)->allows('gerirDefinicoes', $empresa);
""",
        caminho,
    )
    t = trocar(
        t,
        "use Illuminate\\Support\\Facades\\DB;\n",
        "use Illuminate\\Support\\Facades\\DB;\nuse Illuminate\\Support\\Facades\\Gate;\n",
        caminho,
    )
    t = trocar(t, "use Modules\\Core\\Support\\Acesso;\n", "", caminho)
    t = trocar(t, "use Modules\\Core\\Support\\PapeisCore;\n", "", caminho)
    p.write_text(t, encoding="utf-8")
    print(f"  + patch: {caminho}")


# ---- ConvidarUtilizadorRequest -------------------------------------------------
caminho = "Modules/Core/app/Http/Requests/ConvidarUtilizadorRequest.php"
p = pathlib.Path(caminho)
t = p.read_text(encoding="utf-8")

if "allows('convidar'" in t:
    print(f"  = já aplicado: {caminho}")
else:
    t = trocar(
        t,
        "        return Acesso::pode($this->user(), PapeisCore::UTILIZADORES_CONVIDAR);\n",
        "        return Gate::forUser($this->user())->allows('convidar', User::class);\n",
        caminho,
    )
    t = trocar(
        t,
        "use Illuminate\\Foundation\\Http\\FormRequest;\nuse Modules\\Core\\Support\\Acesso;\nuse Modules\\Core\\Support\\PapeisCore;\n",
        "use Illuminate\\Foundation\\Http\\FormRequest;\nuse Illuminate\\Support\\Facades\\Gate;\nuse Modules\\Core\\Models\\User;\n",
        caminho,
    )
    p.write_text(t, encoding="utf-8")
    print(f"  + patch: {caminho}")


# ---- CoreServiceProvider: registar as policies --------------------------------
caminho = "Modules/Core/app/Providers/CoreServiceProvider.php"
p = pathlib.Path(caminho)
t = p.read_text(encoding="utf-8")

if "registerPolicies" in t:
    print(f"  = já aplicado: {caminho}")
else:
    t, n1 = re.subn(
        r"(use Illuminate\\Support\\Facades\\Event;\n)",
        lambda m: m.group(1) + "use Illuminate\\Support\\Facades\\Gate;\n",
        t,
        count=1,
    )
    t, n2 = re.subn(
        r"(use Modules\\Core\\Http\\Middleware\\VerificarSubscricaoAtiva;\n)",
        lambda m: (
            m.group(1)
            + "use Modules\\Core\\Models\\Convite;\n"
            + "use Modules\\Core\\Models\\Empresa;\n"
            + "use Modules\\Core\\Models\\User;\n"
        ),
        t,
        count=1,
    )
    t, n3 = re.subn(
        r"(use Modules\\Core\\Notifications\\NotificationDispatcher;\n)",
        lambda m: (
            m.group(1)
            + "use Modules\\Core\\Policies\\ConvitePolicy;\n"
            + "use Modules\\Core\\Policies\\EmpresaPolicy;\n"
            + "use Modules\\Core\\Policies\\UtilizadorPolicy;\n"
        ),
        t,
        count=1,
    )
    t, n4 = re.subn(
        r"(        \$this->registerMiddlewareAliases\(\);\n)",
        lambda m: m.group(1) + "        $this->registerPolicies();\n",
        t,
        count=1,
    )
    t, n5 = re.subn(
        r"(    protected function registerMenuItems\(\): void\n)",
        lambda m: """    /**
     * Policies do Core (CORE-05 passo 4). Registadas à mão, e não por descoberta
     * automática, para a ligação modelo -> policy ficar visível num só sítio.
     */
    protected function registerPolicies(): void
    {
        Gate::policy(Empresa::class, EmpresaPolicy::class);
        Gate::policy(User::class, UtilizadorPolicy::class);
        Gate::policy(Convite::class, ConvitePolicy::class);
    }

"""
        + m.group(1),
        t,
        count=1,
    )
    if 0 in (n1, n2, n3, n4, n5):
        sys.exit(f"ERRO: âncoras não encontradas em {caminho} ({n1},{n2},{n3},{n4},{n5}). O provider mudou; diz-me.")
    p.write_text(t, encoding="utf-8")
    print(f"  + patch: {caminho}")


# ---- documentação -----------------------------------------------------------
doc = pathlib.Path("docs/auditorias/core-05-autorizacao.md")
t = doc.read_text(encoding="utf-8")

if "## Passo 4" in t:
    print(f"  = já aplicado: {doc}")
else:
    t = t.rstrip("\n") + """

## Passo 4 — Policies do Core (concluído)

A regra "mesma empresa + permissão" estava repetida à mão em 5 sítios (`EmpresaController`,
`AtualizarEmpresaRequest`, `ConvidarUtilizadorRequest` e três métodos do `UtilizadorController`), cada um
com a sua variante. Passa a viver em Policies, registadas em `CoreServiceProvider::registerPolicies()`:

| Policy | Habilidade | Regra |
|---|---|---|
| `EmpresaPolicy` | `gerirDefinicoes(empresa)` | a empresa é a do utilizador **e** `core.empresa.gerir` |
| `UtilizadorPolicy` | `listar` | `core.utilizadores.ver` |
| `UtilizadorPolicy` | `convidar` | `core.utilizadores.convidar` |
| `UtilizadorPolicy` | `gerir(alvo)` | mesma empresa **e** `core.utilizadores.gerir` |
| `UtilizadorPolicy` | `reporDoisFatores(alvo)` | `gerir` **e** o alvo não é o próprio |
| `ConvitePolicy` | `revogar(convite)` | mesma empresa **e** `core.utilizadores.convidar` |

- **Comportamento preservado:** mesmos 403 e mesmas mensagens; nenhuma rota muda (a baseline da matriz
  não se altera). As re-verificações sob bloqueio dentro das transações do `UtilizadorController` ficam.
- Todas passam por `Acesso::pode`, por isso o fallback transitório do Administrador (passo 3b) continua num
  só sítio e sai de uma vez.
- `User` não usa `BelongsToTenant`: `gerir` e `reporDoisFatores` verificam sempre a mesma empresa; é a única
  barreira entre empresas para essas ações.
- Os nomes das habilidades **não coincidem** com nomes de permissões (`core.utilizadores.*`) de propósito: o
  Spatie regista um `Gate::before` que responderia a esses nomes sem passar pela policy.
"""
    doc.write_text(t, encoding="utf-8")
    print(f"  + patch: {doc}")
PY

# ---------------------------------------------------------------------------
# 3. Testes
# ---------------------------------------------------------------------------
echo "== 3. Testes =="

escrever Modules/Core/tests/Feature/PoliciesCoreTest.php <<'PHP'
<?php

namespace Modules\Core\Tests\Feature;

use Illuminate\Contracts\Auth\Access\Gate as GateContract;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Modules\Core\Models\Convite;
use Modules\Core\Models\Empresa;
use Modules\Core\Models\User;
use Modules\Core\Policies\ConvitePolicy;
use Modules\Core\Policies\EmpresaPolicy;
use Modules\Core\Policies\UtilizadorPolicy;
use Modules\Core\Support\PapeisCore;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * As regras "mesma empresa + permissão" do Core vivem nas Policies. Estes testes
 * fixam as decisões diretamente no Gate; o comportamento HTTP continua coberto
 * pelos testes de utilizadores, convites e definições da empresa.
 */
class PoliciesCoreTest extends TestCase
{
    use RefreshDatabase;

    private static int $nif = 630000000;

    private static int $seq = 0;

    protected function empresa(): Empresa
    {
        $nif = (string) self::$nif++;

        return Empresa::create(['nome_comercial' => 'Empresa '.$nif, 'nif' => $nif]);
    }

    protected function utilizador(Empresa $empresa): User
    {
        $n = ++self::$seq;

        return User::create([
            'empresa_id' => $empresa->id,
            'name' => 'Utilizador '.$n,
            'email' => 'policy'.$n.'@teste.test',
            'password' => 'Senha-Forte-123!',
            'ativo' => true,
        ]);
    }

    protected function administrador(Empresa $empresa): User
    {
        $utilizador = $this->utilizador($empresa);

        app(PermissionRegistrar::class)->setPermissionsTeamId($empresa->id);
        $papel = Role::firstOrCreate(['name' => 'Administrador', 'guard_name' => 'web', 'empresa_id' => $empresa->id]);
        PapeisCore::provisionar($empresa->id);
        $utilizador->assignRole($papel);

        return $utilizador->fresh();
    }

    /** @param  array<int, string>  $permissoesDiretas */
    protected function operador(Empresa $empresa, array $permissoesDiretas = []): User
    {
        $utilizador = $this->utilizador($empresa);

        app(PermissionRegistrar::class)->setPermissionsTeamId($empresa->id);
        $utilizador->assignRole(Role::firstOrCreate(['name' => 'Operador', 'guard_name' => 'web', 'empresa_id' => $empresa->id]));

        foreach ($permissoesDiretas as $permissao) {
            $utilizador->givePermissionTo(Permission::firstOrCreate(['name' => $permissao, 'guard_name' => 'web']));
        }

        return $utilizador->fresh();
    }

    /** O Gate avaliado como o utilizador, na empresa dele (como faz o middleware tenant). */
    protected function como(User $utilizador): GateContract
    {
        app(PermissionRegistrar::class)->setPermissionsTeamId($utilizador->empresa_id);

        return Gate::forUser($utilizador);
    }

    public function test_as_policies_estao_registadas(): void
    {
        $this->assertInstanceOf(EmpresaPolicy::class, Gate::getPolicyFor(Empresa::class));
        $this->assertInstanceOf(UtilizadorPolicy::class, Gate::getPolicyFor(User::class));
        $this->assertInstanceOf(ConvitePolicy::class, Gate::getPolicyFor(Convite::class));
    }

    public function test_listar_e_convidar_dependem_da_permissao_e_nao_do_nome_do_papel(): void
    {
        $empresa = $this->empresa();
        $admin = $this->administrador($empresa);
        $semPermissoes = $this->operador($empresa);
        $soVer = $this->operador($empresa, [PapeisCore::UTILIZADORES_VER]);

        $this->assertTrue($this->como($admin)->allows('listar', User::class));
        $this->assertTrue($this->como($admin)->allows('convidar', User::class));

        $this->assertFalse($this->como($semPermissoes)->allows('listar', User::class));
        $this->assertFalse($this->como($semPermissoes)->allows('convidar', User::class));

        // Permissão direta, sem papel de administrador: vê, mas não convida.
        $this->assertTrue($this->como($soVer)->allows('listar', User::class));
        $this->assertFalse($this->como($soVer)->allows('convidar', User::class));
    }

    public function test_gerir_exige_permissao_e_a_mesma_empresa(): void
    {
        $a = $this->empresa();
        $b = $this->empresa();
        $adminA = $this->administrador($a);
        $colegaA = $this->operador($a);
        $utilizadorB = $this->operador($b);

        $this->assertTrue($this->como($adminA)->allows('gerir', $colegaA));
        // Mesmo com a permissão, outra empresa nunca.
        $this->assertFalse($this->como($adminA)->allows('gerir', $utilizadorB));
        // Sem permissão, nem na própria empresa.
        $this->assertFalse($this->como($colegaA)->allows('gerir', $adminA));
    }

    public function test_repor_dois_fatores_exige_gerir_e_nunca_a_propria_conta(): void
    {
        $a = $this->empresa();
        $b = $this->empresa();
        $adminA = $this->administrador($a);
        $colegaA = $this->operador($a);
        $utilizadorB = $this->operador($b);

        $this->assertTrue($this->como($adminA)->allows('reporDoisFatores', $colegaA));
        $this->assertFalse($this->como($adminA)->allows('reporDoisFatores', $adminA));
        $this->assertFalse($this->como($adminA)->allows('reporDoisFatores', $utilizadorB));
        $this->assertFalse($this->como($colegaA)->allows('reporDoisFatores', $adminA));
    }

    public function test_definicoes_da_empresa_so_da_propria_empresa_e_com_permissao(): void
    {
        $a = $this->empresa();
        $b = $this->empresa();
        $adminA = $this->administrador($a);
        $operadorA = $this->operador($a);

        $this->assertTrue($this->como($adminA)->allows('gerirDefinicoes', $a));

        $outraEmpresa = $this->como($adminA)->inspect('gerirDefinicoes', $b);
        $this->assertTrue($outraEmpresa->denied());
        $this->assertSame('Não tens acesso a esta empresa.', $outraEmpresa->message());

        $semPermissao = $this->como($operadorA)->inspect('gerirDefinicoes', $a);
        $this->assertTrue($semPermissao->denied());
        $this->assertSame('Só um administrador pode ver as definições da empresa.', $semPermissao->message());
    }

    public function test_revogar_convite_exige_permissao_e_a_mesma_empresa(): void
    {
        $a = $this->empresa();
        $b = $this->empresa();
        $adminA = $this->administrador($a);
        $operadorA = $this->operador($a);

        // Em memória: a policy só lê empresa_id (o binding real é filtrado pela TenantScope).
        $conviteA = new Convite;
        $conviteA->empresa_id = $a->id;
        $conviteB = new Convite;
        $conviteB->empresa_id = $b->id;

        $this->assertTrue($this->como($adminA)->allows('revogar', $conviteA));
        $this->assertFalse($this->como($adminA)->allows('revogar', $conviteB));
        $this->assertFalse($this->como($operadorA)->allows('revogar', $conviteA));
    }

    public function test_um_utilizador_sem_empresa_nunca_passa_nas_habilidades_com_alvo(): void
    {
        $a = $this->empresa();
        $colegaA = $this->operador($a);

        $semEmpresa = new User;
        $semEmpresa->empresa_id = null;

        $this->assertFalse(Gate::forUser($semEmpresa)->allows('gerir', $colegaA));
        $this->assertFalse(Gate::forUser($semEmpresa)->allows('reporDoisFatores', $colegaA));
        $this->assertFalse(Gate::forUser($semEmpresa)->allows('gerirDefinicoes', $a));
    }
}
PHP

# ---------------------------------------------------------------------------
# 4. Sintaxe, formatação e testes (aborta ANTES do commit se algo falhar)
# ---------------------------------------------------------------------------
echo "== 4. Sintaxe, formatação e testes =="

[ "$(git rev-parse --abbrev-ref HEAD)" = "$BRANCH_NOVA" ] || falhar "Branch mudou durante o script."

for f in Modules/Core/app/Policies/*.php "$CTRL_UTIL" "$CTRL_EMP" "$REQ_EMP" "$REQ_CONV" "$PROVIDER" Modules/Core/tests/Feature/PoliciesCoreTest.php; do
  php -l "$f"
done

if grep -rn --include='*.php' 'garantirPermissao\|autorizarAcessoAEmpresa' Modules app routes tests 2>/dev/null; then
  falhar "Ainda há referências aos helpers removidos (acima)."
fi

vendor/bin/pint --dirty

echo "-- Policies do Core --"
php artisan test Modules/Core/tests/Feature/PoliciesCoreTest.php

echo "-- Comportamento HTTP que as policies protegem --"
php artisan test Modules/Core/tests/Feature/UtilizadoresEPapeisTest.php \
                 Modules/Core/tests/Feature/ConvitesAdministracaoTest.php \
                 Modules/Core/tests/Feature/AcessoCoreTest.php \
                 Modules/Core/tests/Feature/MatrizAutorizacaoTest.php

echo "-- Suite do Core --"
php artisan test --exclude-group=auditoria Modules/Core/tests

echo "== Commit =="
git add Modules/Core "$DOC"
git commit -m "refactor(core): policies para os recursos do Core (CORE-05 passo 4)

A regra 'mesma empresa + permissão' estava repetida à mão em 5 sítios
(EmpresaController, AtualizarEmpresaRequest, ConvidarUtilizadorRequest e três
métodos do UtilizadorController), cada um com a sua variante. Passa a viver em
EmpresaPolicy, UtilizadorPolicy e ConvitePolicy, registadas no provider.

Comportamento preservado: mesmos 403 e mesmas mensagens, nenhuma rota muda (a
baseline da matriz não se altera). As re-verificações sob bloqueio nas
transações do UtilizadorController ficam. Todas passam por Acesso::pode, por
isso o fallback do Administrador (passo 3b) continua num só sítio.

User não usa BelongsToTenant: gerir e reporDoisFatores verificam sempre a mesma
empresa. Os nomes das habilidades não coincidem com nomes de permissões, para
o Gate::before do Spatie não as responder sem passar pela policy."

# ---------------------------------------------------------------------------
# 5. Suite completa, módulo a módulo
# ---------------------------------------------------------------------------
echo "== 5. Suite por módulo =="

falhas=()
for dir in tests Modules/*/tests; do
  [ -d "$dir" ] || continue
  log="$(mktemp)"
  if php artisan test --exclude-group=auditoria --no-ansi "$dir" >"$log" 2>&1; then
    resumo="$(grep -E '^\s*Tests:' "$log" | tail -1 | sed 's/^ *//')"
    echo "  ✔ $dir — ${resumo:-ok}"
  else
    echo "  ✘ $dir"
    falhas+=("$dir")
    grep -E 'FAIL|⨯|Fatal|Premature|Tests:' "$log" | head -15 | sed 's/^/      /'
  fi
done

if [ "${#falhas[@]}" -ne 0 ]; then
  echo
  echo "⚠ Falharam: ${falhas[*]}"
  echo "  O commit ficou LOCAL em $BRANCH_NOVA; não fiz push."
  echo "  Envia-me as linhas FAIL acima e corrijo antes de publicar."
  exit 1
fi

git push -u origin "$BRANCH_NOVA"

# ---------------------------------------------------------------------------
# 6. PR em rascunho
# ---------------------------------------------------------------------------
if [ -z "$(gh pr list --head "$BRANCH_NOVA" --state open --json number --jq '.[0].number // empty' 2>/dev/null || true)" ]; then
  corpo="$(mktemp)"
  cat > "$corpo" <<'MD'
## Objetivo
CORE-05, passo 4: policies para os recursos do Core (empresa, utilizadores, convites), como previsto em `docs/auditorias/core-05-autorizacao.md`.

## Problema
A regra "mesma empresa + permissão" estava repetida à mão em 5 sítios (`EmpresaController`, `AtualizarEmpresaRequest`, `ConvidarUtilizadorRequest` e três métodos do `UtilizadorController`), cada um com a sua variante. Num dos casos (`User` sem `BelongsToTenant`) é a única barreira entre empresas.

## Alteração
`EmpresaPolicy`, `UtilizadorPolicy` e `ConvitePolicy`, registadas em `CoreServiceProvider::registerPolicies()`. Controladores e FormRequests passam a perguntar ao Gate.

**Comportamento preservado:** mesmos 403 e mesmas mensagens; nenhuma rota muda (a baseline da matriz não se altera); as re-verificações sob bloqueio nas transações do `UtilizadorController` ficam. Tudo passa por `Acesso::pode`, por isso o fallback do Administrador (passo 3b) continua num só sítio.

Os nomes das habilidades não coincidem com nomes de permissões de propósito: o `Gate::before` do Spatie responderia a esses nomes sem passar pela policy.

## Testes
`PoliciesCoreTest` (7 testes: registo, permissão vs papel, mesma empresa, repor 2FA nunca a própria conta, definições da empresa com mensagens, convite, utilizador sem empresa). Os testes HTTP existentes (utilizadores, convites, acesso, matriz) continuam verdes. Suite local (SQLite) verde por módulo; MySQL e auditoria de dependências ficam a cargo do CI.

## Riscos residuais
- O fallback do Administrador mantém-se até ao passo 3b.
- Os módulos (Faturação, Atelier, Estúdio) continuam a autorizar por nome de papel até migrarem (passo 6, dependente das decisões da #67).

## Critérios de aceitação
- [ ] CI verde (qualidade, testes-mysql, composer-audit) no HEAD final
- [ ] Sem alteração de rotas nem da baseline da matriz
MD
  gh pr create --draft --base main --head "$BRANCH_NOVA" \
    --title "[CORE-05] Policies do Core (passo 4)" \
    --body-file "$corpo" \
    || echo "⚠ Não consegui criar o PR com o gh; cria-o no GitHub (base: main, head: $BRANCH_NOVA)."
else
  echo "✔ O PR desta branch já existe; o push atualizou-o."
fi

echo
echo "✅ Tudo verde. Enviado para $BRANCH_NOVA ($(git rev-parse --short HEAD))."
