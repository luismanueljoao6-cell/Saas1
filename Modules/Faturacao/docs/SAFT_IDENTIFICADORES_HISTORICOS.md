# Desenho dos identificadores históricos SAF-T (AO) — FATURAÇÃO-11

## Objectivo

Definir a identidade dos registos Customer e Product exportados em SAF-T AO 1.01_01, preservando a correspondência entre documentos, snapshots fiscais e MasterFiles ao longo do tempo.

Esta fase é exclusivamente de desenho. Não altera modelos, migrations, snapshots existentes, emissão fiscal nem XML.

## Princípios obrigatórios

1. O identificador exportado não pode depender do cadastro actual no momento da exportação.
2. O mesmo snapshot deve produzir sempre o mesmo identificador.
3. Alterações posteriores de nome, NIF, morada, código, descrição, unidade ou classificação não podem reescrever a identidade histórica de documentos já emitidos.
4. O identificador tem de ser único dentro do ficheiro SAF-T e respeitar os limites do XSD: CustomerID até 30 caracteres; ProductCode até 60 caracteres.
5. A identidade inclui o contexto da empresa. Nunca pode haver associação cruzada entre empresas.
6. Colisões têm de ser detectadas e causar erro explícito; não se pode escolher silenciosamente outro registo.
7. Não preencher snapshots antigos a partir dos cadastros actuais. Documentos legados incompletos ficam identificados e a exportação deve bloquear quando faltar um dado obrigatório.

## Proposta para CustomerID

### Identidade

A identidade histórica do adquirente deve representar a versão fiscal efectivamente congelada no documento, e não apenas a chave primária do cliente.

A chave de entrada proposta para o cálculo determinístico é composta por identificador da empresa, identificador interno do cliente quando exista, nome congelado, NIF congelado, país congelado e morada congelada após existir representação estruturada.

Para consumidor final sem cliente persistente, a origem deve ser um identificador explícito do registo genérico da empresa ou uma identidade de operação definida na emissão. Não agregar automaticamente pessoas diferentes apenas por terem NIF vazio.

### Formato proposto

Gerar um identificador opaco com prefixo reservado e resumo criptográfico truncado, por exemplo C seguido de caracteres hexadecimais. O comprimento final será fixado abaixo ou igual a 30 caracteres e coberto por testes.

A serialização de entrada deve ser canónica: chaves em ordem fixa, codificação UTF-8, normalização Unicode definida e representação inequívoca de valores nulos/vazios. Não usar concatenação ambígua de campos.

### Persistência

O CustomerID calculado deve ser gravado no snapshot fiscal no momento da emissão, juntamente com a versão do algoritmo. O exportador deve ler esse valor do snapshot; não o recalcular a partir do cadastro.

Documentos antigos sem o identificador não recebem um ID retroactivo baseado no cadastro actual. Devem ser classificados como legado sem identidade SAF-T e bloqueados na exportação, salvo procedimento de migração aprovado com fonte histórica verificável.

## Proposta para ProductCode

### Identidade

A identidade histórica do produto deve representar os atributos do produto congelados na linha do documento: empresa, produto interno quando exista, código congelado, descrição congelada, unidade congelada, classificação SAF-T explícita e ProductNumberCode depois de definida a sua origem.

A identidade não pode usar controla_stock como substituto de ProductType. O modelo actual não contém classificação SAF-T explícita.

Linhas sem produto associado precisam de regra própria e aprovada. Não criar produtos fictícios nem assumir automaticamente que são serviços.

### Formato proposto

Gerar um identificador opaco com prefixo reservado e resumo criptográfico truncado, por exemplo P seguido de caracteres hexadecimais. O comprimento final deve ser inferior ou igual a 60 caracteres.

A serialização, normalização, detecção de colisões e versionamento do algoritmo devem seguir as mesmas garantias definidas para CustomerID.

### Persistência

O ProductCode SAF-T e a versão do algoritmo devem ser congelados no snapshot da linha no momento da emissão. O exportador deve construir MasterFiles a partir dos produtos históricos efectivamente referenciados nos documentos do período.

Não reutilizar directamente o código interno como identificador SAF-T sem garantir unicidade, estabilidade e limites do XSD.

## Consumidor final

O XSD prevê o registo genérico Consumidor final com NIF 999999999. A implementação deve separar cliente cadastrado sem NIF, consumidor final genérico previsto no esquema e cliente com NIF válido.

A regra exacta de consolidação deve evitar apagar a identidade necessária à auditoria. Se a emissão não guardar dados suficientes para identificar a operação segundo a regra aprovada, o exportador deve bloquear e reportar a lacuna.

## Campos obrigatórios ainda sem origem aprovada

Os identificadores, por si só, não resolvem os campos obrigatórios seguintes:
- Customer: AccountID, morada estruturada, SelfBillingIndicator.
- Product: ProductType e ProductNumberCode.
- Invoice Line: ProductCode referenciado, ProductDescription, UnitOfMeasure e TaxPointDate.
- Header e DocumentStatus: campos de entidade fiscal, validação e origem já assinalados na matriz XSD.

Não usar valores vazios, constantes arbitrárias, controla_stock, códigos internos ou dados actuais como substitutos silenciosos.

## Contrato proposto para o futuro serviço

Um serviço dedicado deverá receber o snapshot e o contexto da empresa, sem consultar o cadastro actual para reconstruir dados históricos; validar versão e campos; canonicalizar atributos; gerar IDs dentro dos limites; devolver versão do algoritmo e atributos de origem; detectar colisões; recusar snapshots legados incompletos; e ser testado com isolamento multiempresa, alterações cadastrais posteriores, normalização Unicode, valores nulos, colisões simuladas e repetição da exportação.

## Plano de implementação proposto

1. Aprovar a semântica dos consumidores finais e a identidade das linhas sem produto.
2. Definir as fontes para AccountID, SelfBillingIndicator, ProductType, ProductNumberCode e TaxPointDate.
3. Definir a estrutura de morada fiscal estruturada e o tratamento de snapshots legados.
4. Implementar o gerador determinístico e testes unitários de limites, estabilidade e colisão.
5. Acrescentar os campos aos snapshots apenas para novas emissões, sem alterar documentos emitidos.
6. Adaptar MasterFiles e documentos para usar exclusivamente os identificadores congelados.
7. Validar o XML completo contra o XSD exacto 1.01_01 e executar regressão MySQL/SQLite, multiempresa e concorrência.

## Critérios de aceitação

- Mesmo snapshot e mesma versão do algoritmo produzem sempre o mesmo ID.
- Alterar o cadastro depois da emissão não altera o ID nem os dados exportados.
- IDs não colidem entre empresas nem entre versões fiscais distintas do mesmo registo.
- CustomerID respeita 30 caracteres; ProductCode respeita 60.
- Cada referência documental corresponde a exactamente um registo MasterFiles.
- Snapshots antigos não são enriquecidos com dados actuais.
- Dados obrigatórios sem origem aprovada provocam bloqueio explícito.
- Nenhuma alteração é apresentada como homologação ou aceitação pela AGT.

## Limites

Este desenho é uma proposta técnica para orientar a implementação. Não altera o comportamento do sistema e não declara conformidade SAF-T, homologação ou aceitação AGT.