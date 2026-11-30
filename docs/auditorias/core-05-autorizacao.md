# CORE-05 — Permissões e autorização

Estado: **em curso** (passos 1 a 4 concluídos; o 3b e a migração dos módulos por fazer). A matriz completa, gerada do código, está em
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

## Passo 2 — catálogo de permissões do Core e provisionamento aditivo (concluído)

- `PapeisCore::PERMISSOES`: `core.empresa.gerir`, `core.servicos.gerir`, `core.utilizadores.ver`,
  `core.utilizadores.convidar`, `core.utilizadores.gerir`. No Spatie com Teams as permissões são globais;
  quem as tem é decidido pelo papel **de cada empresa**, por isso o que o Administrador da empresa A tem
  nunca vale na B (teste `test_as_permissoes_do_core_nao_atravessam_empresas`).
- `PapeisCore::provisionar($empresaId)`: cria as permissões e dá-as ao papel `Administrador` dessa empresa.
  Aditivo e idempotente (`givePermissionTo`): nunca retira nada. Corre no registo de empresa, dentro da
  mesma transação.
- `php artisan core:permissoes-sincronizar [--empresa=ID]`: o mesmo para as empresas que já existem
  (ignora as eliminadas). **Tem de correr uma vez em cada ambiente antes do passo 3**, que passa as rotas
  do Core de `papel:` para `permission:`; sem isso os administradores antigos ficariam sem acesso.
- **Defeito encontrado e corrigido:** `PapeisEstudio::provisionar` usava `syncPermissions` nos papéis,
  o que **substitui** todas as permissões do papel. Ao registar uma empresa com Estúdio, ao ativá-lo mais
  tarde ou ao correr `core:provisionar-servicos`, o Administrador podia ficar só com as permissões do
  Estúdio e perder as do Armazém (e, a partir deste passo, as do Core). Passa a `givePermissionTo` nos
  três papéis, o que também preserva permissões personalizadas. Há um PR antigo sobre o mesmo assunto
  (#57, em rascunho). Teste de integração: `ProvisionamentoPermissoesEntreModulosTest`.
- Nenhuma rota, menu ou verificação de acesso muda neste passo; a baseline da matriz não se altera.

## Plano proposto (por fazer)

3. Rotas e menu do Core passam de nomes de papel para permissões.
4. Policies para os recursos do Core (empresa, utilizadores, convites).
5. Testes: permissões não atravessam empresas (Teams), cache do Spatie, `AuthorizationInterface`.
6. Cada módulo migra de `papel:` para `permission:` no seu próprio PR (Faturação, Atelier, Estúdio).

## Riscos residuais

- A matriz só vê middleware de rota; autorização feita dentro dos controladores não aparece.
- Os papéis por nome continuam em uso nos módulos até migrarem.
- A baseline é gerada com `APP_ENV=testing`; rotas registadas condicionalmente por ambiente podem diferir.

## Passo 3 — rotas, menu e controladores do Core por permissão (fallback transitório)

Padrão **expandir/contrair**, para nunca deixar um administrador antigo sem acesso:

- `Support\Acesso::pode($utilizador, $permissao)` = `can($permissao)` **ou** papel Administrador.
  O papel só entra enquanto o passo 3b não o retira.
- Novo middleware `acesso:<permissão>` (`ExigirAcesso`). Rotas do Core: `/servicos` → `core.servicos.gerir`;
  `/utilizadores` → `ver`; convidar e revogar convite → `convidar`; ativar/desativar → `gerir`; definições da
  empresa → `core.empresa.gerir`. As verificações dentro dos controladores e dos `FormRequest` ficam
  (defesa em profundidade) e passam a usar `Acesso`. O menu (`Navegacao` e `MenuRegistry`) também.
- A matriz conta `acesso:` como decisão por permissão: 7 rotas saem da baseline (a catraca desceu).
- **Não é preciso** correr `core:permissoes-sincronizar` antes de integrar. Sem o fallback seria.
- `php artisan core:permissoes-verificar` (só leitura) diz que empresas ainda não têm as permissões
  no papel Administrador.

Efeito visível: o super admin deixa de ver "Serviços" e "Utilizadores" no menu; já recebia 403 nessas páginas.

**Passo 3b (por fazer):** correr `core:permissoes-sincronizar` e `core:permissoes-verificar` em cada
ambiente; quando passar, retirar `|| hasRole(Administrador)` de `Acesso` e alinhar os testes que criam o
Administrador à mão (`Role::firstOrCreate` + `assignRole`) para usarem `PapeisCore::provisionar`.

## Passo 4 — Policies do Core (concluído)

O último nível da autorização — este utilizador, nesta empresa, sobre **este objeto** — estava
repetido à mão nos controladores (`abort_unless($admin->empresa_id === $alvo->empresa_id, 403)` em
quatro sítios, uns com a permissão antes, outros sem). Passa para Policies registadas no
`CoreServiceProvider`:

| Policy | Ability | Regra |
|---|---|---|
| `EmpresaPolicy` | `gerir` | mesma empresa **e** `core.empresa.gerir` |
| `UserPolicy` | `verLista` | `core.utilizadores.ver` |
| `UserPolicy` | `gerir` | `core.utilizadores.gerir` **e** mesma empresa |
| `UserPolicy` | `reporDoisFatores` | não é a própria conta **e** `gerir` |
| `ConvitePolicy` | `revogar` | `core.utilizadores.convidar` **e** mesma empresa |

- `EmpresaController`, `AtualizarEmpresaRequest` e `UtilizadorController` usam `Gate::authorize(...)` /
  `Gate::forUser(...)->allows(...)`. O estado HTTP continua 403; `EmpresaPolicy` mantém as mensagens
  de antes. A verificação do `FormRequest` e a do controlador passam a ser **a mesma regra**.
- As verificações dentro das transações de `UtilizadorController` (releitura do administrador sob
  bloqueio) **ficam**: são uma segunda verificação, sob lock, de propósito.
- As Policies usam `Acesso::pode` (permissão **ou** papel Administrador): o fallback do passo 3 vale
  também aqui e sai no passo 3b. `test_o_administrador_sem_permissoes_ainda_passa_pelo_fallback_transitorio`
  fixa isso e tem de ser removido/invertido nesse passo.
- `AuthorizationInterface` (`allows`/`authorize`) serve estas abilities a qualquer módulo.
- Testes (`PoliticasCoreTest`): abilities com um papel "Gestor" sem ser Administrador (prova o caminho por
  permissão), recusa entre empresas, e a **troca de empresa no mesmo processo** (o papel da A não vale na B).
- Não muda rotas, menu nem a baseline da matriz.
