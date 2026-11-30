# CORE-05 — Permissões e autorização

Estado: **em curso** (passo 1 concluído). A matriz completa, gerada do código, está em
[`core-05-matriz-autorizacao.md`](core-05-matriz-autorizacao.md).

## O que foi verificado na `main`

- Spatie Permission com Teams ligado (`teams = true`, `team_foreign_key = empresa_id`): os papéis
  são por empresa; as permissões são globais (`config/permission.php`).
- `register_permission_check_method = true`: `can()`, `@can` e o `Gate` consultam as permissões do Spatie.
- O middleware `papel:` (`ExigirPapel`) decide pelo **nome** de um papel (`hasAnyRole`); `papel.nao:`
  exclui por nome. Ambos correm depois de `tenant`, que define a empresa em que o Spatie avalia.
- A Faturação protege as rotas por nome de papel (`papel:Administrador`, `papel.nao:Costureira,Engenheiro`).
  O Armazém usa permissões granulares (`permission:armazem.*`).
- No Core, a rota de serviços usa `papel:Administrador` e o menu mostra "Serviços" e "Utilizadores" com
  `hasRole('Administrador')`.
- `AuthorizationInterface` (CORE-01) é um adaptador fino do `Gate` (`allows`, `authorize`).

Os restantes módulos (Atelier, Estúdio, Subscrições) não foram lidos à mão: vê-se na matriz o que
cada rota declara, sem assumir.

## Passo 1 — matriz e baseline (concluído)

- `AutorizacaoMatriz` inventaria as rotas autenticadas e a verificação declarada **na rota**:
  `permissao`, `papel`, `papel-negativo` ou `nenhuma`. "Nenhuma" **não prova que a rota está aberta**:
  o controlador pode autorizar por dentro (Policy, `authorize()`, `FormRequest`). A matriz só mede o que
  se vê na rota.
- `php artisan core:autorizacao-matriz [--formato=tabela|md|json] [--modulo=x] [--atualizar-baseline]`.
- `MatrizAutorizacaoTest` exige que o conjunto de rotas autenticadas sem `permission:`/`can:` seja igual à
  baseline (`Modules/Core/tests/Fixtures/autorizacao-baseline.json`). Uma rota nova com permissão não
  mexe na baseline; uma rota nova sem permissão, ou uma que passe a tê-la, obriga a atualizá-la e o
  diff fica visível na revisão. É uma catraca: o número de rotas sem permissão só pode descer.

## Plano proposto (por fazer)

2. Catálogo de permissões do Core e papel `Administrador` com as permissões dos serviços ativos
   (compatível com `papel:` durante a migração).
3. Rotas e menu do Core passam de nomes de papel para permissões.
4. Policies para os recursos do Core (empresa, utilizadores, convites).
5. Testes: permissões não atravessam empresas (Teams), cache do Spatie, `AuthorizationInterface`.
6. Cada módulo migra de `papel:` para `permission:` no seu próprio PR (Faturação, Atelier, Estúdio).

## Riscos residuais

- A matriz só vê middleware de rota; autorização feita dentro dos controladores não aparece.
- Os papéis por nome continuam em uso nos módulos até migrarem.
- A baseline é gerada com `APP_ENV=testing`; rotas registadas condicionalmente por ambiente podem diferir.
