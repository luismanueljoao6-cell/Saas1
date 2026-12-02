# Referências oficiais e técnicas — Fase 1

**Datas de consulta:** 2026-11-17, 2026-11-18 e 2026-12-02  
**Commit analisado:** `87c854322e255e79195fcd20c8ae7df881f79fbf` (head da PR #58 na primeira auditoria; actualizações documentais posteriores identificam a consulta de 02/12/2026)  
**Regra:** só se regista aqui o que foi efectivamente consultado. Nada é inferido nem inventado.

Hierarquia aplicável (missão da Fase 1): 1) legislação angolana; 2) especificações e documentação oficial da AGT; 3) repositórios oficiais da AGT; 4) testes e comportamentos comprovados no SaaS1; 5) referências comerciais.

## 1. Organização GitHub «AGT-Angola» — NÃO VERIFICADA

Tentativas em 2026-11-17:

- `GET https://github.com/AGT-Angola` → erro de cliente (página não devolvida).
- API de pesquisa do GitHub, consulta `org:AGT-Angola` → «os recursos não existem ou não há permissão para os ver».

Consequência: **nenhum repositório, versão, endpoint ou campo foi registado a partir desta origem.**  
Acção pendente (decisão do responsável): confirmar o URL exacto da organização, ou confirmar que a AGT não publica repositórios no GitHub. Enquanto isso, a fonte de nível 2 é a documentação do Quiosque AGT (secção 2).

## 2. Documentação oficial AGT — herdada, a reverificar

Citada na decisão técnica `decisao-alocacoes-paymentReceipt.md` (2026-11-16); **não foi reconsultada nesta sessão**:

- Serviço «Registar Factura»: https://quiosqueagt.minfin.gov.ao/doc-agt/doc-agt/2/servicos/servicos_solicitar_registo.html
- Serviço «Consultar Factura»: https://quiosqueagt.minfin.gov.ao/doc-agt/doc-agt/2/servicos/servicos_consultar.html

Estado: **reverificar antes de usar como evidência** em `matriz-requisitos-agt.md` (versão, data e excerto por requisito).

## 3. XSD do SAF-T (AO) — fonte secundária de terceiros

| Campo | Valor |
|---|---|
| Repositório | https://github.com/assoft-portugal/SAF-T-AO (terceiro, **não é da AGT**) |
| Licença | MIT |
| Afirmação do README | «XSD Oficial do Governo de Angola para uso no SAF-T AO» |
| Ficheiro | `XSD/SAFTAO1.01_01.xsd` (125 559 bytes) |
| Blob SHA (git) | `7ed8c7ef3f013b035e7f1bfdd98359b0a15bb610` |
| Commit do repositório | `ed86c7d5a5ab21cf5ebb410507a5de04a86663f3` |
| targetNamespace | `urn:OECD:StandardAuditFile-Tax:AO_1.01_01` |
| Versão declarada no XSD | `1.01_01` |

O hash foi **reconfirmado em 2026-11-18** descarregando o ficheiro do commit fixado e comparando com `git hash-object`.

Classificação: **nível 5 até ser confrontado com o ficheiro publicado pela AGT.** A origem é uma afirmação do próprio repositório de terceiros. Serve para validação técnica provisória; **não** prova conformidade nem aceitação pela AGT.

## 4. Estado da validação XSD no SaaS1 (evidência no código)

- `Modules/Faturacao/config/config.php`: `saft_xsd_path` aponta para `storage/app/faturacao/saft/SAF-T-AO.xsd`. Esse ficheiro **não está no repositório** (a pasta `storage/app/faturacao/` é ignorada pelo Git).
- `Modules/Faturacao/tests/Feature/SafTValidadorXsdTest.php`: usa XSDs **sintéticos** gerados no teste (`xs:anyType`, `xs:string`). Nenhum teste validava um SAF-T gerado pelo exportador contra o XSD real.
- `SafTExportService` descreve-se como «ESTRUTURA PROVISÓRIA: não validada contra o XSD oficial».
- O `README.md` raiz lista «Validação do SAF-T (AO) contra o XSD oficial da AGT» como passo por fazer.

**Conclusão:** o requisito «validar os ficheiros contra os schemas oficiais» **não está comprovado**. Estado: PENDENTE. Ver `saft-ao.md`.

## 5. Evidência de execução da CI (head `87c8543`)

Fonte: execuções de verificação da PR #58 (API do GitHub, 2026-11-17).

| Job | Resultado |
|---|---|
| `qualidade` | success (terminou 11:52:06Z) |
| `testes-mysql` | success (terminou 11:56:13Z) |
| `composer-audit` | success (terminou 11:51:25Z) |

Limitações conhecidas (leitura de `.github/workflows/ci.yml`):

- A quantidade de testes executados **não foi obtida** (o registo dos jobs não estava acessível). Não declarar contagens sem evidência; usar `bash fase1-bloco1-saft-xsd.sh --suite` para a obter.
- O Pint corre **só nos ficheiros PHP alterados** pela PR (lint incremental).
- Os dois jobs principais excluem o grupo `auditoria` e executam-no por lista de nomes. Os 10 testes de `AuditoriaSubscricoesTest` estavam todos listados, mas `test_servico_recusa_retoma_de_renovacao_de_subscricao_vencida` corria **só em SQLite**; o Bloco 1 acrescenta-o ao passo MySQL.
- Estes resultados vêm exclusivamente da CI do GitHub: a auditoria estática não executou testes.

## 6. Referência comercial (Vendus)

Não consultada. Quando for, registar só como comparação de boas práticas (nível 5), nunca como regra fiscal.

## 7. Código do IVA — Lei n.º 14/23, de 28 de Dezembro (consulta em 2026-12-02)

Texto consultado: https://lex.ao/docs/assembleia-nacional/2023/lei-n-o-14-23-de-28-de-dezembro/  
A página identifica a publicação no Diário da República, I Série, n.º 246, de 28 de Dezembro de 2023. A consulta foi feita à reprodução do diploma na Lex.AO; **não foi obtida nesta revisão uma cópia oficial autenticada do Diário da República**, pelo que a implementação fiscal continua a exigir validação documental/contabilística.

Disposições relevantes confirmadas no texto consultado:

- **Artigo 19.º, n.º 1:** taxa geral de 14%; taxa de 7% para o regime simplificado. O mesmo artigo prevê taxas específicas para operações/sectores determinados, que não devem ser confundidas com uma taxa geral da empresa.
- **Artigo 34.º, n.º 4:** a liquidação do IVA na factura compete exclusivamente aos sujeitos passivos do regime geral.
- **Artigos 69.º-A a 69.º-C:** definem o enquadramento e obrigações do regime simplificado; as facturas devem conter a menção «IVA - Regime Simplificado» e o imposto do regime é apurado sobre o volume de negócios efectivamente recebido, incluindo adiantamentos/pagamentos antecipados.
- **Artigo 64.º, n.º 4:** as facturas dos sujeitos passivos do regime de exclusão devem conter a menção «IVA - Regime de Exclusão».
- **Artigo 62.º:** o regime geral depende dos critérios de enquadramento e dos requisitos cumulativos ali previstos; não basta uma preferência escolhida no software.

Consequência técnica observada na `main` em 2026-12-02:

- `ConfiguracaoFiscalEmpresa::obter()` lê `regime_iva`, mas devolve-o como preferência sem o aplicar à emissão.
- `ValidacaoLinhas::validarTaxa()` valida a taxa contra `faturacao.taxas_iva_permitidas` global e, com AGT activa, contra o mapa de códigos; não verifica o regime fiscal da empresa.
- `FaturaService` chama a validação comum das linhas, pelo que a configuração do regime não impede, por si só, que uma empresa configurada como simplificada/exclusão emita uma linha com taxa geral, se a taxa estiver globalmente permitida.
- A interface e o pedido do Core permitem guardar `geral`, `simplificado`, `exclusao` e `transitorio`; a emissão não transforma essas escolhas em regras fiscais efectivas.

**Conclusão:** existe uma lacuna P0 de conformidade. Não corrigir com a regra simplista «bloquear toda a emissão» nem aplicando automaticamente 7% como IVA de linha: o texto consultado distingue a liquidação na factura (regime geral) do apuramento do regime simplificado sobre recebimentos. A solução exige modelo fiscal próprio por regime, menções obrigatórias, cálculo/reconciliação dos recebimentos e confirmação do enquadramento actual de `transitorio` com contabilista/documentação oficial. Até lá, não declarar a emissão fiscalmente conforme para esses regimes.


## 8. Facturação Electrónica — Schema 2 (consulta em 2026-12-02)

**Fonte primária operacional:** Portal do Parceiro da AGT, documentação actualmente publicada sob `/doc-agt/doc-agt/2/`:

- Introdução: https://portaldoparceiro.minfin.gov.ao/doc-agt/doc-agt/2/index.html
- Serviços especificados: https://portaldoparceiro.minfin.gov.ao/doc-agt/doc-agt/2/servicos/especificados.html
- Registar factura: https://portaldoparceiro.minfin.gov.ao/doc-agt/doc-agt/2/servicos/servicos_solicitar_registo.html
- Obter estado: https://portaldoparceiro.minfin.gov.ao/doc-agt/doc-agt/2/servicos/servicos_obter_estado.html
- Listar facturas: https://portaldoparceiro.minfin.gov.ao/doc-agt/doc-agt/2/servicos/servicos_listar.html

A página inicial do Portal informa que o Schema 2 foi implementado a partir de 1 de Setembro, que o Schema 1 deixou de ser suportado, que houve actualização do arredondamento até 10 casas decimais e inclusão de factura de exportação. O portal não explicita nessa nota curta a que campos se aplica a precisão de 10 casas; não a aplicar indiscriminadamente a todos os totais monetários.

Requisitos lidos na documentação Schema 2:

- `schemaVersion = "2.0"`; submissão com `submissionUUID`, NIF, timestamp ISO 8601 e `softwareInfo`.
- `numberOfEntries` é inteiro e cada pedido `registarFactura` admite no máximo 30 documentos.
- Assinaturas JWS com RS256 e codificação Base64URL, tanto para software como para documento e pedidos assinados.
- O registo devolve `requestID`; a validação é posterior, consultada por `obterEstado`. A resposta distingue processamento prematuro, em curso, concluído e cancelado; existem limites de repetição (incluindo HTTP 429/E98).
- Para documentos AR, RC e RG, a documentação Schema 2 indica `paymentReceipt` com `sourceDocuments`; cada registo inclui `lineNo`, `sourceDocumentID` e um único valor `debitAmount` ou `creditAmount`. A linha referida é a linha do documento de origem regularizada.
- A documentação especifica regras diferentes de arredondamento por campo: `debitAmount` por excesso ao cêntimo, `creditAmount` truncado, `taxContribution` com máximo de duas casas e arredondamento por excesso; totais fiscais principais também têm limites próprios. Confirmar a versão técnica descarregável mais recente antes de fechar os testes de arredondamento.
- A documentação inclui objecto `currency` para pagamentos em divisa e exportação.

**Comparação com o SaaS1 na main consultada em 2026-12-02:**

- Já usa Schema 2.0, `numberOfEntries` inteiro, lote máximo configurado em 30, JWS/RS256, UUID, hash do payload para impedir reutilização do UUID com corpo diferente, controlo de retries e consulta diferida por `requestID`.
- `AgtSerieService` já envia `schemaVersion = 2.0` e pede séries geradas pela AGT, em linha com o artigo 4.º do Decreto Executivo n.º 683/25.
- Lacuna importante: `AgtDocumentoBuilder::recibo()` gera apenas um `sourceDocuments` com `lineNo = 1` e o total líquido da factura. Ainda não representa a alocação do recebimento a cada linha de origem. O código também bloqueia RC, embora a documentação Schema 2 liste AR, RC e RG como tipos com `paymentReceipt`. A estrutura e a regra de negócio devem ser implementadas e homologadas antes de desbloquear RC/AR.
- `AgtDocumentoBuilder` rejeita documentos cuja moeda não seja AOA; a factura de exportação e o objecto `currency` continuam fora do suporte demonstrado.
- O código actual não deve ser declarado conforme ao Schema 2 completo só porque o envelope de submissão já usa a versão 2.0.

## 9. Repositórios GitHub consultados — classificação de confiança

A pesquisa não identificou um repositório comunitário que possa substituir a especificação oficial da AGT ou provar certificação. Usar os projectos apenas para os domínios indicados:

| Repositório | Utilidade legítima | Limite / decisão |
|---|---|---|
| https://github.com/assoft-portugal/SAF-T-AO | XSD SAF-T (AO), histórico de versões e discussões técnicas de produtores | Terceiro, não é repositório da AGT. O XSD 1.01_01 e o seu estado declarado não provam que seja o schema mais recente publicado pela AGT; confrontar o hash e versão com o portal oficial. |
| https://github.com/anvimaa/agt-fe-sdk | Exemplo de cliente REST/JWS e organização de integração | Projecto comunitário muito inicial; package 0.0.1, script de testes não implementado e payload ainda com `schemaVersion 1.0`. Não reutilizar como integração de produção/Schema 2. |
| https://github.com/sonusainiemulator/angola-saft-perfex | Exemplo histórico de integração SAF-T com Perfex CRM | Implementação legada; assinatura RSA-SHA1 e gestão da chave privada em opções da aplicação. Não reutilizar como referência criptográfica ou de segurança. |
| https://github.com/bitubi-solutions/saftao-spec | Checklist e discussão comunitária de campos SAF-T | A própria documentação identifica-se como rascunho e declara não ter obtido as fontes directamente da AGT. Não é fonte normativa. |
| https://github.com/Catxioca/vendaja-angola | Ideias de produto/POS e fluxos de negócio | Projecto pequeno, sem prova de homologação AGT; usar apenas como inspiração de UX/arquitectura, não como referência fiscal. |

**Hierarquia final:** Diário da República e documentação técnica actual do Portal do Parceiro/AGT > documentação oficial de homologação e respostas formais da AGT > testes de integração próprios executados em HML > repositórios comunitários (apenas como comparação).


## 10. Calendário de obrigatoriedade e validação do software (consulta em 2026-12-02)

- **Decreto Presidencial n.º 71/25, artigos 16.º e 17.º:** os sujeitos passivos dos regimes Geral e Simplificado estão sujeitos à facturação electrónica; os contribuintes do regime de Exclusão podem aderir mediante pedido à AGT. O software deve ser validado ou disponibilizado pela AGT e deve transmitir os dados em tempo real. Uma falha de comunicação superior a 60 dias obriga o sistema a bloquear novas emissões.
- **Fase 1:** desde 01-01-2026 para Grandes Contribuintes e fornecedores do Estado, independentemente do regime de IVA.
- **Fase 2:** comunicado da AGT de 02-10-2026, reiterado publicamente em Novembro de 2026, indica 01-01-2027 para os restantes contribuintes dos regimes Geral e Simplificado. Fonte secundária de confirmação da notícia da AGT: RNA, 24-11-2026 — https://rna.ao/rna.ao/2026/11/24/facturacao-electronica-passa-a-ser-obrigatoria-em-angola-a-partir-de-janeiro-de-2027/
- O Portal do Parceiro mantém a lista/documentação de software certificado e as actualizações Schema 2: https://portaldoparceiro.minfin.gov.ao/

**Consequência para o SaaS1:** CI verde, payloads tecnicamente válidos e testes de homologação não equivalem a certificação. Antes de oferecer o produto como software de facturação electrónica validado, é necessário obter a validação AGT para o produto/versão, número de validação, credenciais de produção e prova documental. Não foi obtida nesta auditoria prova de certificação do SaaS1.
