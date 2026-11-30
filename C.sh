#!/usr/bin/env bash
#
# CORE-03 — CSP do módulo Core
# Revalida a implementação integrada na main e executa as verificações locais.
#
# Uso:
#   chmod +x corrigir-core-03-csp.sh
#   ./corrigir-core-03-csp.sh
#
# Segurança:
# - Não altera ficheiros da aplicação.
# - Não altera módulos fora do Core.
# - Não ativa CSP Enforce.
# - Não descarta alterações locais.
# - Só atualiza a main quando a working tree está limpa.

set -Eeuo pipefail

REPO_ESPERADO="luismanueljoao6-cell/Saas1"
BRANCH_ESPERADA="main"
COMMIT_PR121="04e1e1f99e425b8a70ef17c050f7a642dbf4c3fd"

erro() {
    printf '\n[ERRO] %s\n' "$*" >&2
    exit 1
}

info() {
    printf '\n[CORE-03] %s\n' "$*"
}

ok() {
    printf '[OK] %s\n' "$*"
}

exigir_comando() {
    command -v "$1" >/dev/null 2>&1 || erro "Comando obrigatório não encontrado: $1"
}

raiz="$(git rev-parse --show-toplevel 2>/dev/null)" || erro "Executa este script dentro do repositório Saas1."
cd "$raiz"

nome_remoto="$(git remote get-url origin 2>/dev/null || true)"
[[ "$nome_remoto" == *"$REPO_ESPERADO"* ]] || erro "O remoto origin não parece ser $REPO_ESPERADO. Remoto encontrado: ${nome_remoto:-nenhum}"

exigir_comando git
exigir_comando php
exigir_comando composer

info "A verificar estado do Git."
branch_atual="$(git branch --show-current)"
[[ "$branch_atual" == "$BRANCH_ESPERADA" ]] || erro "Estás na branch '$branch_atual'. Muda para main antes de executar: git switch main"

if [[ -n "$(git status --porcelain)" ]]; then
    git status --short
    erro "Existem alterações locais. Guarda ou faz commit antes de atualizar a main. Nada foi apagado."
fi
ok "Branch main e working tree limpa."

info "A atualizar referências remotas."
git fetch origin
git pull --ff-only origin main

if ! git merge-base --is-ancestor "$COMMIT_PR121" HEAD; then
    erro "O commit integrado da PR #121 não está presente em HEAD. Confirma a main antes de continuar."
fi
ok "Correções da PR #121 presentes na main."

MIDDLEWARE="Modules/Core/app/Http/Middleware/CabecalhosDeSeguranca.php"
CONFIG="Modules/Core/config/config.php"
TESTE="Modules/Core/tests/Feature/CabecalhosDeSegurancaTest.php"
LAYOUT="Modules/Core/resources/views/layouts/app.blade.php"
JS="resources/js/app.js"
TEMA="public/js/core-theme.js"

for ficheiro in "$MIDDLEWARE" "$CONFIG" "$TESTE" "$LAYOUT" "$JS" "$TEMA"; do
    [[ -f "$ficheiro" ]] || erro "Ficheiro obrigatório em falta: $ficheiro"
done
ok "Ficheiros principais do CORE-03 encontrados."

info "A validar política CSP e configuração segura."
grep -Fq "\"script-src 'self'\"" "$MIDDLEWARE" || erro "script-src não está limitado a 'self'."
if grep -Eq "script-src[^]]*unsafe-inline|script-src[^]]*unsafe-eval|script-src[^]]*cdn\.jsdelivr\.net" "$MIDDLEWARE"; then
    erro "Foi encontrada uma origem ou permissão insegura em script-src."
fi
grep -Fq "'csp_modo' => env('CORE_CSP_MODO', 'report-only')" "$CONFIG" || erro "A configuração por omissão já não é Report-Only."
grep -Fq "report-uri /api/csp-report" "$MIDDLEWARE" || erro "Diretiva de relatórios CSP em falta."
ok "CSP do Core usa script-src 'self' e Report-Only por omissão."

info "A validar separação entre Core e restantes módulos."
grep -Fq "str_starts_with(\$nomeRota, 'core.')" "$MIDDLEWARE" || erro "Filtro de rotas Core em falta."
grep -Fq "str_starts_with(\$nomeRota, 'password.')" "$MIDDLEWARE" || erro "Rotas password.* não estão abrangidas."
grep -Fq "str_starts_with(\$nomeRota, 'verification.')" "$MIDDLEWARE" || erro "Rotas verification.* não estão abrangidas."
grep -Fq "str_starts_with(\$acaoRota, 'Modules\\\\Core\\\\Http\\\\Controllers\\\\')" "$MIDDLEWARE" || erro "Filtro por controller Core em falta."
ok "O middleware identifica rotas e controllers do Core."

info "A validar remoção da dependência Alpine das páginas Core."
grep -Fq '@if (! $rotaCore)' "$LAYOUT" || erro "O carregamento condicional de Alpine não foi encontrado."
grep -Fq 'https://cdn.jsdelivr.net/npm/alpinejs@3.14.9/dist/cdn.min.js' "$LAYOUT" || erro "A compatibilidade Alpine dos módulos ainda não migrados não foi preservada."
grep -Fq 'inicializarMenuCore' "$JS" || erro "Inicialização do menu Core em falta."
grep -Fq 'inicializarConvitesCore' "$JS" || erro "Inicialização dos convites Core em falta."
grep -Fq 'inicializarSelecaoServicos' "$JS" || erro "Inicialização da seleção de serviços em falta."
grep -Fq 'data-core-password-toggle' "$JS" || erro "Alternância de visibilidade da palavra-passe em falta."
ok "Interações Core migradas para JavaScript externo."

info "A validar endpoint de relatórios CSP."
if ! grep -R -n -E --include='*.php' 'csp-report|CspReport|RelatorioCsp|RelatorioCSP' Modules/Core routes app >/dev/null 2>&1; then
    erro "Não foi encontrada referência ao endpoint/controlador de relatórios CSP."
fi
ok "Referência ao endpoint de relatórios CSP encontrada."

info "A executar testes específicos de segurança/CSP."
php artisan test "$TESTE"

info "A executar Pint nos ficheiros PHP alterados pelo CORE-03."
if [[ -x "vendor/bin/pint" ]]; then
    vendor/bin/pint --test \
        "$MIDDLEWARE" \
        "$CONFIG" \
        "$TESTE"
else
    erro "vendor/bin/pint não encontrado. Executa composer install e volta a tentar."
fi

info "A compilar assets frontend."
if [[ -f package-lock.json ]]; then
    exigir_comando npm
    npm ci
    npm run build
elif [[ -f pnpm-lock.yaml ]]; then
    exigir_comando pnpm
    pnpm install --frozen-lockfile
    pnpm run build
elif [[ -f yarn.lock ]]; then
    exigir_comando yarn
    yarn install --frozen-lockfile
    yarn build
else
    erro "Não foi encontrado lockfile npm, pnpm ou yarn; não é possível validar o build frontend."
fi

info "A confirmar que o modo CSP não foi promovido automaticamente."
if grep -Eq '^CORE_CSP_MODO=enforce([[:space:]]|$)' .env 2>/dev/null; then
    printf '[AVISO] .env define CORE_CSP_MODO=enforce.\n'
    printf '[AVISO] O script não alterou o .env. Para manter a fase em observação, define CORE_CSP_MODO=report-only.\n'
else
    ok "Nenhuma configuração local explícita CORE_CSP_MODO=enforce foi detetada."
fi

printf '\n'
printf '%s\n' "============================================================"
printf '%s\n' "CORE-03 — VERIFICAÇÕES CONCLUÍDAS"
printf '%s\n' "============================================================"
printf '%s\n' "Commit de integração: $COMMIT_PR121"
printf '%s\n' "CSP: Report-Only por omissão; Enforce não foi ativado pelo script."
printf '%s\n' "Âmbito: apenas verificações do Core e build global de assets."
printf '%s\n' "Nota: testes automatizados não substituem validação em browser real."
printf '%s\n' "Testar manualmente login, registo, recuperação de palavra-passe,"
printf '%s\n' "2FA, menu, tema, convites e relatórios CSP antes de promover para Enforce."
printf '%s\n' "============================================================"
