# API do SaaS1 — convenções para módulos

O Core fornece autenticação, contexto multiempresa e limites transversais. Cada módulo declara apenas as suas rotas e regras de autorização.

## Rotas

- Ficheiro: `Modules/<Modulo>/routes/api.php` (montado pelo provider do módulo sob o prefixo `/api`).
- Endpoints novos devem usar `/api/v1/...`. Alterações incompatíveis exigem nova versão e período de migração.
- Rotas privadas usam a sequência `auth:sanctum`, `tenant`, `throttle:api` e, depois, a permissão específica.
- O middleware `tenant` determina a empresa a partir do utilizador autenticado. Nunca aceitar `empresa_id` do corpo, query string ou cabeçalhos como fonte de autoridade.
- Webhooks de terceiros validam a assinatura do emissor e aplicam limites próprios; não reutilizam autenticação de utilizador.

## Respostas

- Pedidos em `/api/*` recebem JSON mesmo sem `Accept: application/json`.
- Respostas esperadas: 401 sem autenticação, 403 sem autorização, 422 para validação e 429 quando excedido o limite.
- Usar API Resources ou seleção explícita de campos. Não devolver modelos Eloquent completos nem segredos.

## Tokens Sanctum

- A expiração global fica desativada por omissão para não invalidar tokens já emitidos (`SANCTUM_EXPIRATION` pode ser configurada após uma política de migração).
- Prefixo padrão: `saas1_` (`SANCTUM_TOKEN_PREFIX`).
- A emissão de tokens deve ser feita por fluxo autenticado e protegido por 2FA; não criar endpoint público de emissão sem desenho de produto e testes próprios.

## Limites

- `throttle:api`: 60 pedidos por minuto por utilizador autenticado.
- O IP é usado apenas como fallback quando não existe identidade autenticada.
- Endpoints caros ou sensíveis devem declarar limitadores próprios com `RateLimiter::for(...)`.
