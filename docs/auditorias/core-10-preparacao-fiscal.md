# CORE-10 — Preparação para a integração fiscal (passo 1: segredos por empresa)

Auditoria por leitura da `main`; testes executados no Codespace (ver o PR). O Core **não** declara
conformidade com a AGT e não implementa regras fiscais: só fornece infraestrutura à Faturação.

## O que já existe
- Identificação da empresa no Core: `nome_legal`, `nome_comercial`, `nif`, `regime_fiscal`, `morada`, `municipio`, `provincia`, `telefone`, `email`; preferências fiscais da Faturação em `empresas.configuracoes['faturacao']`.
- NIF e nome legal bloqueados depois de haver documentos emitidos (CORE-04).
- Auditoria central (`AuditLoggerInterface`, CORE-08) e isolamento por empresa (CORE-02).

## Lacuna encontrada
As chaves privadas **por empresa** da Faturação são ficheiros PEM em disco (`{chaves_dir}/{NIF}.pem`): sem cifra
própria da aplicação, sem versões geridas pelo Core, sem auditoria de leitura e com o nome do ficheiro igual ao NIF.
As credenciais da AGT e a chave do software são globais (`.env`), do produtor, e ficam fora do âmbito por empresa.

## Passo 1 (este PR): `SecretStorageInterface`
- Cofre por empresa: tabela `empresa_segredos` (valor cifrado com `APP_KEY`, versões, FK `RESTRICT`), modelo com `valor` em `$hidden`, isolado por `BelongsToTenant`. Uma impressão (HMAC truncado) identifica o valor sem o expor.
- `guardar` é idempotente: o mesmo valor que já é a versão ativa não cria versão nem evento; um valor novo cria a versão seguinte e a anterior fica **inativa mas legível por versão**, para a sobreposição durante a rotação. `obter($nome, $versao?)`, `existe`, `versaoAtual`, `revogar($nome, $versao)` (apaga o valor; irreversível; idempotente). Sem empresa no contexto, falha.
- Auditoria pelo contrato `AuditLoggerInterface` (`segredo.guardado`, `segredo.lido`, `segredo.revogado`) com **nome e versão, nunca o valor**. **Não existe maneira de ler sem auditar**: um parâmetro para o evitar seria um desvio à auditoria de acessos sensíveis. O autor é o utilizador autenticado da mesma empresa; comandos e jobs não têm autor.
- Testes: `SegredosEmpresaTest` (cifra, isolamento, revogação, auditoria com registo falso) e `SegredosEmpresaIntegracaoTest` (AuditLogger real: o valor nunca chega ao `activity_log`; idempotência; valor igual noutra empresa).
- Ainda não há ligação à Faturação: as chaves continuam nos ficheiros.

## Passos seguintes
2. **Idempotência genérica** no Core (chave + hash do pedido + resultado), hoje cada módulo tem a sua.
3. **Faturação** lê a chave privada do cofre com recuperação para o ficheiro e comando de migração (PR da Faturação; o Core não decide quando a chave é usada).
4. **Testes de integração** com a Faturação (contrato, isolamento de documentos, filas) e revisão do perfil empresarial.

## Riscos residuais
- A cifra usa `APP_KEY`: perdê-la torna os segredos ilegíveis, e rodá-la exige recifrar. Documentar em operações antes de migrar chaves fiscais.
- Quem tem acesso à base de dados **e** à `APP_KEY` lê os segredos; para chaves de assinatura fiscal avaliar KMS/HSM mais tarde.
- As versões antigas ficam legíveis por versão até serem revogadas: quem rotaciona deve revogar a anterior quando acabar a sobreposição (uma revogação automática opcional pode vir depois).
- Cada leitura gera um evento de auditoria. Se a Faturação ler a chave a cada documento o volume cresce: avaliar guardar o valor em memória durante o pedido, no lado da Faturação, sem tocar na auditoria.


## Rotação do APP_KEY

Depois de definir a nova `APP_KEY`, mantém a chave anterior em `APP_PREVIOUS_KEYS` até concluir a operação. Executa primeiro `php artisan core:segredos-recifrar --simular` para detetar registos que nenhuma chave consegue abrir. Depois executa `php artisan core:segredos-recifrar` (ou `--empresa=ID` para limitar a uma empresa). O comando só reescreve payloads cifrados com chaves anteriores; registos já cifrados com a chave atual e com impressão correta são ignorados. Cada registo é relido sob bloqueio transacional, e falhas ficam intactas e provocam código de saída 1. Só retira a chave anterior de `APP_PREVIOUS_KEYS` depois de uma execução real terminar sem falhas.

A rotação de `APP_KEY` também invalida sessões e cookies existentes. Não executar a rotação em produção sem janela de manutenção, cópia de segurança testada e plano de recuperação.
