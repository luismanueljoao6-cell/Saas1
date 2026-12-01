# CORE-06 — Auditoria da API e da comunicação modular (passo 1)

## Estado inicial verificado na `main`

- A API do Core expõe `GET /api/core/empresa`, protegida por `auth:sanctum` e `tenant`.
- A rota de relatório CSP é pública por desenho, limita o corpo recebido e aplica `throttle:30,1`.
- O webhook da ProxyPay usa validação de assinatura no módulo Subscrições.
- O bootstrap força respostas JSON em `/api/*`.
- O Sanctum está instalado como dependência, mas não existia `config/sanctum.php`; por isso não havia prefixo configurado nem política explícita de expiração global.
- A rota autenticada não declarava um limitador próprio e não existia teste dedicado à API.

## Alterações deste passo

1. Publica `config/sanctum.php` com expiração global desativada por omissão (preserva tokens existentes) e prefixo `saas1_` (`SANCTUM_TOKEN_PREFIX`). A validade dos novos tokens será definida no fluxo de emissão, com política de migração explícita.
2. Regista `ApiServiceProvider` no Core e define `throttle:api`: 60 pedidos por minuto por utilizador autenticado; usa IP como fallback sem identidade.
3. Executa o limitador depois de `auth:sanctum` e `tenant`. Esta ordem é necessária: se o throttle correr antes da autenticação, todos os utilizadores atrás do mesmo IP partilham o mesmo contador.
4. Acrescenta testes para 401 em JSON, isolamento da empresa, prefixo, compatibilidade de tokens existentes e limites por utilizador, incluindo dois utilizadores a partilhar o mesmo IP.
5. Documenta as convenções transversais em `docs/api.md`.

## Decisões de produto ainda pendentes

- Não foi criado endpoint para emitir tokens. A emissão deve ser desenhada com autenticação, 2FA, limite próprio e identificação do dispositivo.
- As abilities dos tokens devem ser derivadas das permissões do utilizador e nunca conceder mais acesso do que o utilizador tem.
- A rota atual ainda não está versionada. Como não foi identificada uma app cliente em produção, a migração para `/api/v1/core/empresa` deve ser feita antes de publicar clientes externos, não nesta alteração.

## Fora deste passo

- Contratos de DTO e eventos para comunicação entre módulos.
- Endpoint de emissão/revogação de tokens e gestão de dispositivos.
- Interface administrativa para gerir tokens e sessões API.

## Dados

A alteração é aditiva. Não apaga empresas, utilizadores, tokens existentes ou outros dados. A instalação não aplica expiração retroativa/global a tokens existentes. A política de validade será aplicada no fluxo de emissão futuro.
