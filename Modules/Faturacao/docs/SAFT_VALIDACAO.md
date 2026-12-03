# Validação do SAF-T (AO) — estado da implementação

## O que está provado e o que não está

| Camada | Quem faz | Estado |
|---|---|---|
| Coerência interna dos documentos (totais, IVA, hash, numeração, códigos fiscais) | `SafTPreValidacao` | Automática; bloqueia a geração quando encontra erros |
| XML bem formado | `DOMDocument` | Verificável na geração e nos testes |
| Conformidade estrutural com o XSD oficial | `SafTValidadorXsd` | **Por provar**: o XSD oficial vigente não está disponível no repositório |
| Aceitação pela AGT | homologação/submissão oficial | **Por provar** |

Passar na pré-validação interna ou produzir XML bem formado **não** significa conformidade SAF-T (AO), certificação do software ou aceitação pela AGT.

## O que o exportador inclui atualmente

O exportador gera os blocos `Header`, `MasterFiles` e `SourceDocuments`, incluindo:

- `SalesInvoices`: facturas e notas de crédito/débito emitidas no período;
- `Payments`: recibos RC/RG incluídos no período;
- `TaxTable` e `DocumentTotals`;
- informação de hash e versão da chave, quando existente.

Os recibos **já são exportados** em `Payments`. A estrutura concreta desse bloco continua provisória e depende de validação contra o XSD oficial; não se deve confundir a presença do bloco com conformidade.

## Snapshots fiscais

Desde a versão 3 do snapshot, novas emissões de facturas e notas de crédito/débito congelam:

- identificação e morada do adquirente no momento da emissão;
- identificação do produto associado à linha (código, descrição e unidade), quando existe;
- descrição, quantidade, preço, taxa, valores e fundamento fiscal da linha;
- dados do emitente e configuração fiscal usada.

Os snapshots históricos anteriores à alteração não são preenchidos retroactivamente com dados actuais do cadastro. Isso evitará apresentar como histórico um dado que pode ter sido alterado depois da emissão. As linhas sem produto associado continuam válidas como linhas de serviço/descrição livre, sujeitas aos requisitos do XSD que vier a ser confirmado.

## Como validar contra o XSD oficial

1. Obtém a versão vigente do XSD directamente nas especificações oficiais da AGT e confirma a sua versão/âmbito.
2. Guarda-o em `storage/app/faturacao/saft/SAF-T-AO.xsd` ou define `FATURACAO_SAFT_XSD_PATH`.
3. Corre:

   ```bash
   php artisan faturacao:saft-validar <empresa_id> 2026-01-01 2026-12-31 --guardar=/tmp/saft.xml
   # ou, com outro XSD: --xsd=/caminho/SAF-T-AO.xsd
   ```

4. Analisa todos os erros e valida também um conjunto representativo de documentos reais, incluindo facturas, notas de crédito/débito, recibos, isenções e documentos anulados.

O comando devolve erro se faltar o XSD, se falharem as regras fiscais internas ou se o XML não for conforme ao XSD configurado.

## Namespace

O `xmlns` do ficheiro é, por ordem: `faturacao.saft_namespace` (`FATURACAO_SAFT_NAMESPACE`) ou o `targetNamespace` do XSD configurado, se existir. Sem nenhum dos dois, o ficheiro não leva namespace. A compatibilidade de `elementFormDefault` só fica demonstrada pela validação contra o XSD correcto.

## Pontos ainda por fechar

- Confirmar a versão oficial vigente do XSD SAF-T (AO), namespace e sequência/cardinalidade de todos os elementos.
- Alinhar cabeçalho, moradas estruturadas, tabelas mestras, estados, linhas, impostos e totais com esse XSD.
- Confirmar o mapeamento oficial dos tipos de documento e dos pagamentos, incluindo anulações.
- Definir a origem fiscal dos dados de produto para documentos históricos sem snapshot.
- Confirmar o âmbito e as regras aplicáveis ao ficheiro de facturação (SAF-T F); não o confundir com SAF-T C (contabilidade) nem com ficheiro de inventário.

## Fora do âmbito desta validação técnica

Regimes de IVA, diferenciação por região, retenções na fonte e tabelas fiscais oficiais exigem legislação em vigor e confirmação contabilística/AGT. Não se devem inventar códigos, estados, campos ou regras para fazer o XML parecer válido.
