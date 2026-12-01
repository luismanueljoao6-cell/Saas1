# CORE-06 — Auditoria da API e da comunicação modular

Estado: **em curso** (passos 1 a 3). Convenções para módulos em [`docs/api.md`](../api.md).

## Passo 1 — base segura (PR #126)

### Estado inicial verificado na `main`

- A API do Core expõe `GET /api/core/empresa`, protegida por `auth:sanctum` e `tenant`.
- A rota de relatório CSP é pública por desenho, limita o corpo recebido e aplica `throttle:30,1`.
- O webhook da ProxyPay usa validação de assinatura no módulo Subscrições.
- O bootstrap força respostas JSON em `/api/*`.
- O Sanctum está instalado como dependência, mas não existia `config/sanctum.php`; por isso não havia prefixo configurado nem política explícita de expiração global.
- A rota autenticada não declarava um limitador próprio e não existia teste dedicado à API.

### Alterações

1. Publica `config/sanctum.php` com expiração global desativada por omissão (preserva tokens existentes) e prefixo `saas1_` (`SANCTUM_TOKEN_PREFIX`).
2. Regista `ApiServiceProvider` no Core e define `throttle:api`: 60 pedidos por minuto por utilizador autenticado; usa IP como fallback sem identidade.
3. Executa o limitador depois de `auth:sanctum` e `tenant`. Esta ordem é necessária: se o throttle correr antes da autenticação, todos os utilizadores atrás do mesmo IP partilham o mesmo contador.
4. Acrescenta testes para 401 em JSON, isolamento da empresa, prefixo, compatibilidade de tokens existentes e limites por utilizador, incluindo dois utilizadores a partilhar o mesmo IP.
5. Documenta as convenções transversais em `docs/api.md`.

## Passo 2 — emissão e gestão de tokens (PR #130)

- Emissão autenticada: 2FA ativo, palavra-passe atual e código TOTP de uso único (`throttle:5,1`).
- Abilities calculadas no servidor a partir das permissões efetivas do utilizador na empresa atual; campos enviados pelo cliente são ignorados.
- Validade individual por `CORE_API_TOKEN_EXPIRATION_DAYS` (30 por omissão, entre 1 e 365). Nenhum token anterior é apagado nem alterado por migração.
- Listagem de metadados, revogação individual e revogação global, só da própria conta.
- Ativar ou desativar o 2FA revoga os tokens existentes; alterar a palavra-passe e a reposição administrativa do 2FA já revogavam.
- `api.permissao:<permissão>` (`ExigirPermissaoApi`) exige a permissão atual do utilizador **e** a ability explícita no token; recusa tokens transitórios e `*`.
- O segredo em claro é devolvido uma única vez, em resposta sem cache.

## Passo 3 — o primeiro token

**Defeito encontrado.** `POST /api/core/tokens` exige `auth:sanctum`, e o grupo `api` não tem sessão: o `RouteServiceProvider` do Core monta `routes/api.php` só com o grupo `api` e o `bootstrap/app.php` não usa `statefulApi()`. Sem um token já emitido (só possível pelo tinker), ninguém chegava ao endpoint. Os testes não o apanhavam porque criam o token inicial com `createToken()`.

**Correção.**

- `Services\ApiTokenService` concentra as regras de emissão (2FA, palavra-passe, TOTP, abilities, validade). O `TokenApiController` passou a usá-lo, sem mudar a resposta da API.
- Página `conta/seguranca/tokens` (`core.seguranca.tokens.*`, `auth` + `tenant`): emitir, listar, revogar um e revogar todos, com a mesma exigência de 2FA, palavra-passe e código. Ligada a partir de `conta/seguranca`.
- A baseline da matriz de autorização ganha 4 rotas da própria conta, sem permissão por desenho (como o resto de `conta/seguranca`).
- Testes: `TokensContaWebTest`.

**Alternativa rejeitada.** Ligar `statefulApi()` para a API aceitar o cookie de sessão obrigaria a configurar CSRF e `SANCTUM_STATEFUL_DOMAINS` por ambiente e a escrever o cliente JavaScript; a página web reutiliza a sessão e o 2FA que já existem.

## Ainda por fazer

- Nenhuma rota de negócio usa `api.permissao` ainda: `GET /api/core/empresa` e a gestão de tokens são da própria conta. A primeira API de módulo deve usá-la.
- Versionar a rota existente (`/api/v1/core/empresa`) antes de publicar clientes externos. Não foi identificada app cliente em produção.
- Contratos de DTO e eventos para comunicação entre módulos.
- Identificação do dispositivo ou da app em cada token e revogação por dispositivo.
- Tokens criados fora do fluxo (por exemplo, no tinker) trazem `*` e são recusados por `api.permissao`.

## Dados

As alterações são aditivas. Não apagam empresas, utilizadores nem tokens existentes.
