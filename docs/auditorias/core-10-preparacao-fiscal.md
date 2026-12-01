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
- Cofre por empresa: tabela `empresa_segredos` (valor cifrado com `APP_KEY`, versões, FK `RESTRICT`), modelo com `valor` em `$hidden`, isolado por `BelongsToTenant`.
- `guardar` (idempotente; valor novo = versão nova e apaga o valor da anterior), `obter`, `existe`, `versaoAtual`, `remover`. Sem empresa no contexto, falha.
- Auditoria de criação, rotação, remoção e leitura com **nome e versão, nunca o valor**. Leituras muito frequentes podem usar `obter($nome, auditar: false)`.
- Ainda não há ligação à Faturação: as chaves continuam nos ficheiros.

## Passos seguintes
2. **Idempotência genérica** no Core (chave + hash do pedido + resultado), hoje cada módulo tem a sua.
3. **Faturação** lê a chave privada do cofre com recuperação para o ficheiro e comando de migração (PR da Faturação; o Core não decide quando a chave é usada).
4. **Testes de integração** com a Faturação (contrato, isolamento de documentos, filas) e revisão do perfil empresarial.

## Riscos residuais
- A cifra usa `APP_KEY`: perdê-la torna os segredos ilegíveis, e rodá-la exige recifrar. Documentar em operações antes de migrar chaves fiscais.
- Quem tem acesso à base de dados **e** à `APP_KEY` lê os segredos; para chaves de assinatura fiscal avaliar KMS/HSM mais tarde.
