# CORE-05 — Permissões e autorização

Estado: **em curso** (passos 1 e 2 concluídos). A matriz completa, gerada do código, está em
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

## Passo 3c — integridade dos dados de autorização (só leitura)

A matriz do passo 1 mede as **rotas**; este passo mede os **dados** que decidem quem pode o quê.
Com o Spatie em Teams (papéis por empresa), um papel ou uma permissão direta atribuídos na empresa
errada fazem uma permissão valer onde não devia, sem que nenhuma rota o mostre.

`php artisan core:permissoes-integridade [--empresa=ID] [--matriz] [--papel-admin=Administrador]`

Não altera nada e não define nenhuma matriz de papéis (issue #67). Complementa
`core:permissoes-verificar`, que diz que empresas ainda não têm as permissões do Core.

| Verificação | Gravidade |
|---|---|
| Papel atribuído numa empresa diferente da do próprio papel | erro |
| Utilizador com papel atribuído noutra empresa que não a sua | erro |
| Permissão direta atribuída noutra empresa que não a do utilizador | erro |
| Empresa sem administrador ativo | erro |
| Papéis sem empresa (globais) | aviso |
| Utilizadores ativos sem papel | aviso |
| Permissões atribuídas diretamente a utilizadores (por empresa) | aviso |

`--matriz` mostra, por empresa, os papéis e as permissões que existem **hoje** (não é uma proposta).
O código de saída é 1 se houver pelo menos um erro, para poder entrar em CI ou monitorização.

Limites: cobre `User`; os super admins (sem empresa) ficam de fora de propósito; a `--matriz` faz uma
consulta por papel (é uma ferramenta de diagnóstico, não de runtime).
