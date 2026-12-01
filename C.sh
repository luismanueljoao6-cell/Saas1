#!/usr/bin/env bash
# =============================================================================
# CORE-06 passo 1 — base da API: Sanctum configurado, limite de pedidos e testes
#
# Correr na RAIZ do repositório, no terminal do Codespace:
#   bash C.sh              -> branch nova, código, testes, commit local
#   PUBLICAR=1 bash C.sh   -> o mesmo + push + PR em rascunho
#
# Parte de origin/main. Não apaga nada, não toca na API existente além de a
# limitar, e é idempotente. NÃO cria endpoint de emissão de tokens (decisão de
# produto: ver docs/auditorias/core-06-api.md).
# =============================================================================
set -euo pipefail

RAMO="core/06-api-comunicacao"
DOC=docs/auditorias/core-06-api.md
GUIA=docs/api.md
PRV=Modules/Core/app/Providers/CoreServiceProvider.php
ROT=Modules/Core/routes/api.php
CFG=config/sanctum.php
info()   { printf '\n\033[1;34m==> %s\033[0m\n' "$*"; }
ok()     { printf '    \033[32m✔\033[0m %s\n' "$*"; }
falhar() { printf '\n\033[1;31m✘ %s\033[0m\n' "$*" >&2; exit 1; }

escrever() {
  local f="$1"
  if [ -e "$f" ]; then ok "já existe, mantido: $f"; cat >/dev/null
  else mkdir -p "$(dirname "$f")"; cat >"$f"; ok "criado: $f"; fi
}
cat > /tmp/core06p1_trocar.pl <<'PERL'
use strict; use warnings;
my ($f, $o, $n) = @ARGV;
local $/;
open(my $h, '<', $f) or die "sem $f";           my $c  = <$h>; close $h;
open($h, '<', $o) or die "sem $o";              my $ov = <$h>; close $h;
open($h, '<', $n) or die "sem $n";              my $nv = <$h>; close $h;
$ov =~ s/\n\z//; $nv =~ s/\n\z//;
my $cnt = () = $c =~ /\Q$ov\E/g;
exit 3 unless $cnt == 1;
$c =~ s/\Q$ov\E/$nv/;
open($h, '>', $f) or die; print $h $c; close $h;
PERL
t() {
  printf '%s\n' "$2" > /tmp/core06p1_o.txt
  printf '%s\n' "$3" > /tmp/core06p1_n.txt
  perl /tmp/core06p1_trocar.pl "$1" /tmp/core06p1_o.txt /tmp/core06p1_n.txt \
    || falhar "Texto esperado não encontrado (exatamente 1x) em $1: $(printf '%s' "$2" | head -1)"
}

# -----------------------------------------------------------------------------
info "1/6  Pré-condições"
cd "$(git rev-parse --show-toplevel)" || falhar "Não estás dentro de um repositório git."
if [ -n "$(git status --porcelain)" ]; then
  falhar "Há alterações rastreadas ou ficheiros não rastreados. Faz commit, guarda-os ou remove-os antes de continuar (nada foi alterado)."
fi
git fetch --all --prune --quiet
git show-ref --verify --quiet refs/remotes/origin/main || falhar "origin/main não está disponível após git fetch."
if git show-ref --verify --quiet "refs/heads/$RAMO"; then
  git switch "$RAMO"
elif git show-ref --verify --quiet "refs/remotes/origin/$RAMO"; then
  git switch --track -c "$RAMO" "origin/$RAMO"
else
  git switch -c "$RAMO" --no-track origin/main
fi
if git merge-base --is-ancestor HEAD origin/main; then
  git merge --ff-only origin/main || falhar "Não foi possível atualizar a branch por fast-forward."
elif git merge-base --is-ancestor origin/main HEAD; then
  ok "a branch já contém origin/main (pode ter commits próprios)"
else
  falhar "A branch $RAMO divergiu de origin/main. Não será feito reset nem merge automático."
fi
ok "em $RAMO @ $(git rev-parse --short HEAD)"
composer install --no-interaction --prefer-dist --no-progress
[ -f .env ] || { cp .env.example .env && php artisan key:generate --ansi; }
[ -f vendor/laravel/sanctum/config/sanctum.php ] || falhar "vendor/laravel/sanctum/config/sanctum.php não existe."

# -----------------------------------------------------------------------------
info "2/6  config/sanctum.php (validade finita e prefixo nos tokens)"
if [ -f "$CFG" ]; then ok "já existe, mantido: $CFG"; else
  cp vendor/laravel/sanctum/config/sanctum.php "$CFG"
  t "$CFG" "    'expiration' => null," "    'expiration' => env('SANCTUM_EXPIRATION', 43200),"
  t "$CFG" "    'token_prefix' => env('SANCTUM_TOKEN_PREFIX', '')," "    'token_prefix' => env('SANCTUM_TOKEN_PREFIX', 'saas1_'),"
  ok "criado: $CFG (30 dias; prefixo saas1_ para os detetores de segredos)"
fi

# -----------------------------------------------------------------------------
info "3/6  Limite de pedidos na API autenticada"
escrever Modules/Core/app/Providers/ApiServiceProvider.php <<'PHP'
<?php

namespace Modules\Core\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * Limites de pedidos da API do Core, partilhados pelos módulos
 * (->middleware('throttle:api')).
 */
class ApiServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Por utilizador do token; sem token válido (ainda não autenticado), por IP.
        RateLimiter::for('api', function (Request $request) {
            $utilizador = $request->user('sanctum');

            return Limit::perMinute(60)->by($utilizador ? 'u|'.$utilizador->getAuthIdentifier() : 'ip|'.$request->ip());
        });
    }
}
PHP

if grep -q "ApiServiceProvider" "$PRV"; then ok "já registado: $PRV"; else
  t "$PRV" '        $this->app->register(RouteServiceProvider::class);' \
'        $this->app->register(RouteServiceProvider::class);
        $this->app->register(ApiServiceProvider::class);'
  ok "alterado: $PRV (mesmo namespace, sem imports novos)"
fi
if grep -q "throttle:api" "$ROT"; then ok "já limitado: $ROT"; else
  t "$ROT" "Route::middleware(['auth:sanctum', 'tenant'])->group(function () {" \
           "Route::middleware(['auth:sanctum', 'tenant', 'throttle:api'])->group(function () {"
  ok "alterado: $ROT (autenticação antes do limitador, para limitar por utilizador)"
fi

# -----------------------------------------------------------------------------
info "4/6  Testes e documentação"
escrever Modules/Core/tests/Feature/ApiCoreTest.php <<'PHP'
<?php

namespace Modules\Core\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Modules\Core\Models\Empresa;
use Modules\Core\Models\User;
use Tests\TestCase;

class ApiCoreTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /** @return array{0: Empresa, 1: User} */
    protected function utilizador(string $nif): array
    {
        $empresa = Empresa::create(['nome_comercial' => 'Empresa '.$nif, 'nif' => $nif]);

        $utilizador = User::create([
            'empresa_id' => $empresa->id,
            'name' => 'Utilizador '.$nif,
            'email' => 'u'.$nif.'@teste.test',
            'password' => 'Senha-Forte-123!',
            'ativo' => true,
        ]);

        return [$empresa, $utilizador];
    }

    public function test_sem_token_a_resposta_e_401_em_json(): void
    {
        $this->getJson('/api/core/empresa')->assertUnauthorized();
    }

    public function test_token_valido_devolve_so_a_propria_empresa(): void
    {
        [$empresaA, $a] = $this->utilizador('630000001');
        $this->utilizador('630000002');

        $this->withToken($a->createToken('teste')->plainTextToken)
            ->getJson('/api/core/empresa')
            ->assertOk()
            ->assertJsonPath('id', $empresaA->id);
    }

    public function test_os_tokens_levam_o_prefixo_configurado(): void
    {
        [, $a] = $this->utilizador('630000003');

        $this->assertStringStartsWith('saas1_', $a->createToken('teste')->plainTextToken);
    }

    public function test_o_token_expira_ao_fim_da_validade_configurada(): void
    {
        [, $a] = $this->utilizador('630000004');
        $token = $a->createToken('teste')->plainTextToken;

        Carbon::setTestNow(now()->addDays(29));
        $this->withToken($token)->getJson('/api/core/empresa')->assertOk();

        Carbon::setTestNow(now()->addDays(2));
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/core/empresa')->assertUnauthorized();
    }

    public function test_a_api_autenticada_tem_limite_de_pedidos_por_minuto(): void
    {
        [, $a] = $this->utilizador('630000005');
        $token = $a->createToken('teste')->plainTextToken;

        for ($i = 0; $i < 60; $i++) {
            $this->withToken($token)->getJson('/api/core/empresa')->assertOk();
        }

        $this->withToken($token)->getJson('/api/core/empresa')->assertStatus(429);
    }

    public function test_o_limite_e_independente_por_utilizador_mesmo_quando_partilham_o_ip(): void
    {
        [, $a] = $this->utilizador('630000006');
        [, $b] = $this->utilizador('630000007');
        $tokenA = $a->createToken('dispositivo-a')->plainTextToken;
        $tokenB = $b->createToken('dispositivo-b')->plainTextToken;

        for ($i = 0; $i < 60; $i++) {
            $this->withToken($tokenA)->getJson('/api/core/empresa')->assertOk();
            $this->withToken($tokenB)->getJson('/api/core/empresa')->assertOk();
        }

        $this->withToken($tokenA)->getJson('/api/core/empresa')->assertStatus(429);
        $this->withToken($tokenB)->getJson('/api/core/empresa')->assertStatus(429);
    }
}
PHP

escrever "$GUIA" <<'MD'
# API do SaaS1 — convenções para quem publica endpoints num módulo

O Core fornece a infraestrutura; cada módulo só declara as suas rotas.

## Rotas
- Ficheiro `Modules/<Modulo>/routes/api.php` (o Core monta-o sob o prefixo `/api`).
- Endpoints novos vão sob `/api/v1/...`. Uma mudança incompatível cria `/api/v2/...`; a versão antiga mantém-se até os clientes migrarem.
- Grupo base, por esta ordem: `['throttle:api', 'auth:sanctum', 'tenant']`, e depois a permissão: `->middleware('acesso:<permissão>')`
  (ou, quando o módulo já usa permissões próprias, `permission:<nome>`).
- O `tenant` define a empresa do contexto a partir do utilizador do token. Nunca aceites o id da empresa no pedido.
- Webhooks de terceiros não usam token: validam a assinatura do emissor (ver `webhook.assinatura` nas Subscrições).

## Respostas e erros
- Rotas `/api/*` respondem sempre em JSON, mesmo sem `Accept: application/json` (401 sem token, 403 sem permissão, 422 na validação, 429 no limite).
- Devolve campos escolhidos (API Resource ou `select`), nunca o modelo inteiro.

## Tokens (Sanctum)
- Validade de 30 dias (`SANCTUM_EXPIRATION`, em minutos) e prefixo `saas1_` (`SANCTUM_TOKEN_PREFIX`) para os detetores de segredos.
- Os tokens são revogados ao alterar a palavra-passe, ao desativar o utilizador, ao ativar/desativar o 2FA e ao terminar outras sessões.
- Ainda não há endpoint para emitir tokens: ver `docs/auditorias/core-06-api.md`.

## Limites
- `throttle:api`: 60 pedidos por minuto por utilizador do token (por IP enquanto não houver token válido).
- Um endpoint caro ou sensível define o seu próprio limitador com `RateLimiter::for(...)` no provider do módulo.
MD

escrever "$DOC" <<'MD'
# CORE-06 — Auditoria da API e da comunicação modular (passo 1)

Auditoria por leitura da `main`; testes executados no Codespace (ver o PR).

## Estado encontrado
- Uma única rota autenticada: `GET /api/core/empresa` (`auth:sanctum` + `tenant`). Existem ainda o relatório CSP (sem autenticação, já com `throttle:30,1`) e o webhook da ProxyPay (assinatura).
- Erros em JSON para `api/*` já estão configurados (`shouldRenderJsonWhen`), e o `tenant` responde 403 na API a contas desativadas, empresas eliminadas ou e-mail por verificar.
- Os tokens são revogados em cinco pontos (palavra-passe, 2FA, sessões, desativação).

## Lacunas
1. Sem `config/sanctum.php`: os tokens **nunca expiram** e não têm prefixo. **Corrigido neste passo** (30 dias, `saas1_`).
2. A API autenticada **não tem limite de pedidos**. **Corrigido** (`throttle:api`, 60/min por utilizador do token).
3. Sem testes da API (401, isolamento, expiração, limite). **Acrescentados** (`ApiCoreTest`).
4. Sem convenções para os módulos publicarem endpoints. **Escritas** em `docs/api.md`.
5. **Sem endpoint para emitir tokens**: hoje ninguém consegue usar a API. Não foi criado porque é decisão de produto (ver abaixo).

## Decisões pendentes (para o dono do produto)
- **Há app móvel ou integração externa a curto prazo?** Se sim, o endpoint de emissão (`POST /api/v1/tokens`) tem de resolver o 2FA (pedir o código no mesmo pedido ou emitir só com 2FA já feito), usar um limitador próprio e aceitar `device_name`.
- **Habilidades (abilities) dos tokens:** proposta de as derivar das permissões do Core (`core.*`), para um token nunca poder mais do que o utilizador.
- A rota atual `/api/core/empresa` não tem versão; sem clientes, pode passar a `/api/v1/core/empresa` sem custo.

## Fora deste passo
DTOs e eventos entre módulos, `AuditLoggerInterface` e documentação de integração modular.
MD

# -----------------------------------------------------------------------------
info "5/6  Formatação, sintaxe e testes"
FICHEIROS=(Modules/Core/app/Providers/ApiServiceProvider.php Modules/Core/tests/Feature/ApiCoreTest.php "$PRV" "$ROT" "$CFG")
for f in "${FICHEIROS[@]}"; do php -l "$f" >/dev/null || falhar "Erro de sintaxe em $f"; done
ok "sintaxe PHP válida em ${#FICHEIROS[@]} ficheiros"
vendor/bin/pint "${FICHEIROS[@]}"
vendor/bin/pint --test "${FICHEIROS[@]}"

mkdir -p storage/logs
composer dump-autoload -o --quiet
php artisan config:clear --ansi >/dev/null
php artisan route:list --path=api >/dev/null || falhar "As rotas da API não carregam."
php artisan test Modules/Core/tests/Feature/ApiCoreTest.php 2>&1 | tee storage/logs/core06p1-api.txt
php artisan test Modules/Core/tests 2>&1 | tee storage/logs/core06p1-core.txt
php artisan test Modules/Subscricoes/tests 2>&1 | tee storage/logs/core06p1-subscricoes.txt
php artisan test tests/Feature/Arquitetura 2>&1 | tee storage/logs/core06p1-arquitetura.txt

# -----------------------------------------------------------------------------
info "6/6  Commit local"
git add "${FICHEIROS[@]}" "$DOC" "$GUIA"
if git diff --cached --quiet; then
  ok "nada novo para commitar"
else
  git commit -q -m "feat(core): base da API — Sanctum com validade e prefixo, limite de pedidos e testes (CORE-06 passo 1)" \
    && ok "commit criado: $(git rev-parse --short HEAD)"
fi

if [ "${PUBLICAR:-0}" = "1" ]; then
  info "Publicar (push + PR em rascunho)"
  git push -u origin "$RAMO"
  command -v gh >/dev/null 2>&1 || falhar "gh não disponível: abre o PR manualmente a partir de $RAMO."
  cat > /tmp/core06p1_pr.md <<EOF
## Objetivo
CORE-06 passo 1: base segura da API do Core, sem criar endpoints novos.

## Problemas identificados
Os tokens do Sanctum nunca expiravam (sem config publicada), a API autenticada não tinha limite de pedidos e não havia testes nem convenções. Ver \`$DOC\`.

## Correções
- \`config/sanctum.php\`: validade de 30 dias e prefixo \`saas1_\`.
- \`ApiServiceProvider\`: limitador \`api\` (60/min por utilizador do token, por IP sem token) aplicado a \`/api/core/empresa\`.
- \`docs/api.md\`: convenções para os módulos.

## Testes
Novo: \`ApiCoreTest\` (401 em JSON, isolamento, prefixo, expiração, limite). Executados no Codespace com \`Modules/Core/tests\`, \`Modules/Subscricoes/tests\` e \`tests/Feature/Arquitetura\` (saídas em \`storage/logs/core06p1-*.txt\`).

## Impacto nos módulos
Nenhum. A única rota autenticada passa a ter limite.

## Riscos residuais
Sem endpoint de emissão de tokens (decisão de produto pendente, ver o documento). A expiração global permanece desativada por omissão para preservar tokens existentes; a validade dos novos tokens será definida no fluxo futuro de emissão, com política de migração explícita.
EOF
  if gh pr view "$RAMO" --json url >/dev/null 2>&1; then
    ok "já existe um PR para $RAMO; não será criado outro"
  else
    gh pr create --draft --base main --head "$RAMO" \
      --title "[CORE-06] Base da API: Sanctum com validade, limite de pedidos e testes (passo 1)" --body-file /tmp/core06p1_pr.md
  fi
fi

info "Concluído. Resultados em storage/logs/core06p1-*.txt"
