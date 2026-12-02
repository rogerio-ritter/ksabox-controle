# Planejamento da refatoração do pré-orçamento

## 1. Objetivo e escopo

Substituir os tipos de módulo, categorias e unidades fixos por cadastros no banco e permitir adicionar várias configurações do mesmo tipo ao orçamento. O fluxo será compartilhado pelo cliente e pelo Comercial.

Este documento é somente o planejamento. Não autoriza nem executa alterações de código, estrutura ou dados. A implementação será feita em etapa posterior. A publicação por FTP fica para o final da refatoração, com lista acumulada e pacote atualizado.

Preservar as mudanças já realizadas: Cidade, UF e Como conheceu a Ksabox obrigatórios no pré-cadastro; páginas administrativas dentro do ambiente do sistema; Simulador abrindo em nova aba.

## 2. Situação atual identificada no código

- `orcamento/catalogo.php`: `PRE_ORC_MODELOS` fixa os tipos em 18 e 27 m², com áreas de parede de 63,50 e 80,87 m². `PRE_ORC_GRUPOS` fixa categorias e suas unidades.
- O catálogo de itens, chassis, preços e frete está em JSON em `pre_orcamento_catalogo`, com controle de versão.
- `orcamento/index.php` cria uma coluna por tipo. `simulador.js` transforma as configurações em objeto indexado pela área.
- `orcamento/propostas.php` percorre os dois modelos fixos e também indexa a composição pela área. Isso impede duas configurações independentes do mesmo tipo.
- O cálculo depende do texto da unidade, como “m² de parede”. Renomear esse texto hoje pode comprometer a regra de cálculo.
- PDF, e-mail e detalhes administrativos também interpretam a chave do módulo como sua área.
- `orcamento-comercial/` reutiliza as telas e os serviços de `orcamento/`. Manter esse compartilhamento.

## 3. Fluxo de elaboração do orçamento

### 3.1 Selecionar e configurar

1. Mostrar o título **Adicione seu módulo ao orçamento**.
2. Exibir uma lista de tipos de módulo ativos e disponíveis para orçamento, inicialmente 18 m² e 27 m².
3. Ao selecionar um tipo e clicar em **+ Adicionar módulo**, abrir seu formulário de configuração. No primeiro acesso, selecionar o tipo de 18 m² e abrir automaticamente sua configuração, com quantidade 1. O usuário poderá cancelar esse primeiro módulo; ele só entra nos totais após confirmação.
4. Exibir quantidade, chassi e componentes agrupados por categoria, mantendo as opções atuais de configuração.
5. Abaixo do último componente, apresentar **Adicionar ao orçamento** e **Cancelar**.
6. Ao confirmar, criar uma linha/cartão no orçamento e liberar a inclusão de outro módulo.

O botão “+” inicia a configuração; o botão final confirma sua inclusão. O formulário em edição é um rascunho e só entra nos totais ao ser confirmado. Mostrar aviso caso a pessoa tente finalizar com uma configuração ainda não confirmada.

### 3.2 Configurações independentes

Cada inclusão recebe um identificador próprio. O tipo e a área não serão a chave da linha.

Exemplo permitido no mesmo orçamento:

| Configuração | Tipo | Quantidade | Componentes |
| --- | --- | --- | --- |
| Módulo 1 | 18 m² | 1 | Parede PIR e piso SPC |
| Módulo 2 | 18 m² | 1 | Parede de lã de rocha e outro piso |
| Módulo 3 | 27 m² | 2 | Configuração própria |

Quantidade significa o número de módulos idênticos daquela configuração. Não agrupar automaticamente duas inclusões do mesmo tipo, mesmo que tenham escolhas iguais.

### 3.3 Revisar e finalizar

- Exibir as configurações em uma lista vertical de cartões, com tipo, quantidade, componentes e subtotal.
- Permitir **Editar**, **Duplicar** e **Remover** cada configuração. Duplicar cria uma linha independente; editar substitui a linha original ao confirmar.
- Permitir retirar um componente opcional com “Não incluir” ou desmarcando a opção, inclusive ao editar um módulo já adicionado. Chassi permanece obrigatório enquanto a configuração for mantida.
- Permitir cancelar o módulo durante a configuração, sem adicioná-lo; ao cancelar uma edição, manter a configuração anterior.
- Ao remover, recalcular área, faixa, valores e frete de todo o orçamento.
- Manter o resumo geral com quantidade total, área total, faixa, frete e total estimado.
- Evitar uma nova tabela com uma coluna por configuração. No Comercial, transformar o comparativo de faixas em informação por configuração, expansível ou em linhas.
- Preservar as ações de visualizar PDF e enviar por e-mail. Alterações após salvar geram nova referência, como no comportamento atual.
- No celular, lista de seleção, editor e cartões devem ocupar a largura disponível, sem rolagem horizontal para configurar.

### 3.4 Cliente e Comercial

Usar o mesmo fluxo e o mesmo motor de cálculo. Preservar a política atual de apresentação: o cliente vê a composição e os valores por configuração/total, enquanto o Comercial vê também os valores dos componentes e comparativos.

No PDF/impressão e no e-mail, ambos os perfis usam o mesmo resumo dos módulos, quantidades, valores por módulo, subtotais, frete e total. Por solicitação posterior, não listar componentes nem seus valores individuais nesses documentos, inclusive ao gerar novamente propostas antigas.

Preservar autenticação, identificação do cliente, autorização de uso dos dados e isolamento das propostas de cada representante. A UF do pré-cadastro identifica o contato; a UF de entrega continua sendo um campo próprio de frete e pode ser diferente.

## 4. Cadastros administrativos

Criar entradas dentro de **Pré-Orçamento**, no mesmo layout, cores, menu, permissões e tema claro/escuro do sistema:

- Tipos de Módulo.
- Categorias.
- Unidades de Preço.
- Preços do Pré-orçamento, adaptado aos cadastros dinâmicos.

Administradores podem criar, editar, ativar e inativar. Listagens administrativas mostram também os inativos, com filtro e identificação visual. O público e o Comercial em novas configurações recebem somente opções disponíveis.

### 4.1 Tipos de módulo

Campos: ID estável, código único, nome, área de piso em m², área de parede em m², ordem de exibição, ativo e datas de criação/alteração.

- A área deve ser decimal, positiva e com precisão definida (proposta: duas casas).
- Não usar a área como identificador: poderão existir dois modelos com a mesma área e características diferentes.
- A área de parede é independente da área de piso e precisa ser informada para o cálculo de componentes por parede.
- Novos tipos devem poder ser cadastrados sem mudança de código ou criação de colunas no banco.
- O cadastro ativo só estará disponível para orçamento quando tiver ao menos um chassi elegível e os preços necessários completos. Mostrar a pendência ao administrador.

### 4.2 Unidades de preço

Campos: ID estável, código único, nome de exibição, sigla, base de cálculo, ativo e datas.

A base de cálculo é um código interno controlado, separado do nome editável:

| Base | Cálculo do componente para uma unidade do módulo |
| --- | --- |
| Por módulo | Preço cadastrado |
| Por m² de piso | Preço × área de piso do tipo |
| Por m² de parede | Preço × área de parede do tipo |

O administrador poderá criar e renomear unidades usando uma dessas bases. Criar novas fórmulas de cálculo não faz parte desta etapa. Renomear uma unidade nunca muda a fórmula. Alterar sua base recalcula somente novas propostas, exige aviso e incrementa a versão do catálogo.

### 4.3 Categorias

Campos: ID estável, código único, nome, unidade de preço padrão, modo de seleção, ordem, ativo e datas.

- A unidade padrão fica vinculada à categoria, preservando a organização atual. Cada item pertence a uma categoria e usa sua unidade.
- Modo de seleção configurável: **uma opção** ou **várias opções**. Migrar as categorias atuais como seleção única, exceto Adicionais, que permite múltiplas escolhas.
- Preservar o caráter opcional atual dos componentes. Chassi continua sendo uma seleção obrigatória própria.
- Ao alterar a unidade de uma categoria, avisar que os preços dos seus itens passarão a usar outra base; exigir revisão de preços antes de disponibilizar a mudança.

### 4.4 Ativo/inativo e dependências

- Tipo inativo não aparece para inclusão de novos módulos.
- Categoria inativa e seus itens não aparecem no configurador.
- Unidade inativa torna indisponíveis as categorias e itens que dependem dela.
- Item/chassi inativo também não aparece, preservando os controles atuais.
- O servidor valida as mesmas condições, mesmo se alguém enviar manualmente uma seleção oculta na tela.
- Não excluir registros referenciados; preferir inativação. Propostas antigas continuam exibindo seus dados e valores originais.
- Se uma opção for inativada durante o preenchimento, informar a indisponibilidade e solicitar revisão da configuração, sem remover silenciosamente escolhas ou descartar o orçamento inteiro.

## 5. Modelo de banco proposto

Usar tabelas específicas do pré-orçamento. Não reaproveitar `categorias` e `unidades` dos cadastros de produtos/estoque: suas regras e usos são diferentes.

| Tabela proposta | Conteúdo principal |
| --- | --- |
| `pre_orcamento_tipos_modulo` | Código, nome, áreas, ordem, ativo |
| `pre_orcamento_unidades_preco` | Código, nome, sigla, base de cálculo, ativo |
| `pre_orcamento_categorias` | Código, nome, unidade FK, modo de seleção, ordem, ativo |
| `pre_orcamento_itens` | Código legado, nome, categoria FK, ordem, ativo |
| `pre_orcamento_chassis` | Código legado, nome, ordem, ativo |
| `pre_orcamento_item_precos` | Item FK, tipo de módulo FK, faixa, preço em centavos |
| `pre_orcamento_chassi_precos` | Chassi FK, tipo de módulo FK, faixa, preço em centavos |

Preços são registros por combinação, com restrição única de item/chassi + tipo + faixa. Não criar colunas “18”, “27” ou uma coluna para cada novo tipo.

Manter `pre_orcamento_catalogo` para nome da tabela, fretes, configurações gerais e versão. Após a migração, as novas tabelas serão a única fonte de tipos, unidades, categorias, itens, chassis e seus preços. O JSON antigo será preservado como origem/backup, sem manter duas fontes editáveis concorrentes.

O carregador monta um catálogo único para o PHP e o JavaScript a partir dessas fontes. Uma alteração em cadastro, disponibilidade, preço ou regra incrementa a versão global na mesma transação. Preservar o controle de concorrência e rejeitar salvamento com catálogo desatualizado, oferecendo atualização com manutenção das escolhas ainda válidas.

Itens/chassis sem preços completos para um tipo não ficam disponíveis para esse tipo. Distinguir preço zero explicitamente cadastrado de preço ausente; nunca converter ausência em zero. Não copiar preços de outro tipo automaticamente.

Manter as tabelas atuais de contatos e propostas públicas/comerciais. Elas já armazenam a composição em JSON; a mudança principal será o formato versionado dessa composição.

## 6. Contrato de dados e histórico

### 6.1 Entrada nova

Enviar uma lista `modulos`, com cada linha contendo `linha_id`, `tipo_modulo_id`, `quantidade`, `chassi_id` e `selecionados`. Dois elementos podem ter o mesmo `tipo_modulo_id`.

Exemplo conceitual:

```json
{
  "versao_formato": 2,
  "versao": 12,
  "uf": "SC",
  "modulos": [
    {"linha_id": "linha-a", "tipo_modulo_id": 1, "quantidade": 1, "chassi_id": 1, "selecionados": [1, 3]},
    {"linha_id": "linha-b", "tipo_modulo_id": 1, "quantidade": 2, "chassi_id": 1, "selecionados": [2, 3]}
  ]
}
```

IDs acima são ilustrativos. O servidor não aceitará preços, áreas ou subtotais enviados pelo navegador como fonte de cálculo. Validará IDs, atividade, associações, quantidades, modo de seleção, versão, limites de tamanho e unicidade de `linha_id`.

### 6.2 Proposta salva

Gravar `versao_formato = 2` e uma lista de configurações com cópia dos nomes, áreas, quantidade, chassi, componentes, categorias, unidades, bases de cálculo, preços da faixa aplicada, valores calculados e subtotais. Preservar nome/versão da tabela, contato, destino, frete, faixa e total.

Incluir Cidade, UF e Como conheceu a Ksabox no retrato do contato público. Na implementação, definir a apresentação desses campos no histórico sem exigir seu preenchimento em propostas antigas.

### 6.3 Compatibilidade

- Propostas sem `versao_formato` seguem o formato legado, indexado por 18/27.
- Criar um adaptador de leitura para apresentar os dois formatos como lista de configurações nos detalhes, PDF e e-mail.
- Não recalcular nem regravar propostas históricas usando o catálogo atual.
- Desativação, renomeação e alteração de área/preço não mudam documentos antigos.
- Novas gravações usam somente o formato novo. Requisições antigas de abas abertas devem receber orientação de atualização, em vez de conversão ambígua.

## 7. Regras de cálculo preservadas

- Área do projeto = soma da área de piso de cada tipo × quantidade de cada configuração confirmada.
- A faixa é determinada pela área total do projeto, e vale para todas as configurações: até 90 m², até 216 m², até 720 m² e acima de 720 m².
- Ao adicionar, editar ou remover uma configuração, recalcular todas as linhas: a mudança de faixa pode alterar os preços de módulos já adicionados. Explicar isso no resumo.
- Chassi é cobrado por módulo, com preço específico por tipo e faixa.
- Componentes usam a base da unidade cadastrada; a quantidade da configuração multiplica o valor por módulo.
- Frete por módulo usa a soma das quantidades; frete por entrega é cobrado uma vez; frete a cotar permanece identificado sem valor inventado.
- Preservar o arredondamento por componente e por módulo antes da multiplicação pela quantidade.
- Dinheiro em centavos inteiros. Áreas em centésimos de m² no cálculo, com conversão explícita dos campos decimais, evitando diferenças entre PHP e JavaScript.
- Remover conversões para inteiro que hoje truncam áreas em detalhes/PDF. Formatar áreas decimais em português.
- Aplicar limites de quantidade, configurações por proposta, tamanho da requisição e total numérico. Proposta inicial: até 100 configurações, quantidade de 1 a 9.999 por configuração, respeitando os limites monetários; conferir o limite atual de 64 KiB da API e ajustar de forma coerente.

## 8. Gestão de preços sem expansão de colunas

Em Preços do Pré-orçamento, usar seleção/filtro por tipo de módulo para consultar e editar preços nas quatro faixas, mantendo listas de chassis e componentes por categoria.

Ao cadastrar um tipo, mostrar os preços pendentes e permitir preenchê-los. Não obrigar uma tabela horizontal com todos os tipos lado a lado. Manter edição de nome da tabela e frete, link Simulador em nova aba e layout administrativo compartilhado.

## 9. Migração e carga inicial

1. Fazer backup completo e registrar contagens/dados de referência.
2. Criar as novas tabelas, índices, chaves estrangeiras e registro de versão da migração.
3. Inserir os dois tipos atuais, com as áreas de piso e parede já usadas em produção.
4. Inserir unidades e categorias correspondentes às constantes atuais, com nomes e modos de seleção preservados.
5. Importar todos os itens, chassis, flags e preços do JSON existente, incluindo registros personalizados e inativos. Não semear somente os valores padrão do código.
6. Preservar nome da tabela, fretes, contatos, propostas e configurações do ambiente.
7. Conferir quantidades e comparar preços/cálculos antes e depois com a mesma composição.
8. Ativar a leitura das novas tabelas somente após a migração completa e validada.

A migração deve poder ser repetida sem duplicar registros ou sobrescrever alterações administrativas. Guardar mapeamento dos códigos legados para os novos IDs. DDL do MariaDB pode provocar commits implícitos: planejar etapas retomáveis, com transação para a importação dos dados, sem prometer rollback automático de toda a migração.

Não executar novamente o `setup.php` geral como migração desta funcionalidade. Criar SQL/instalador específico e compatível com o banco do servidor de destino.

Servidor de produção informado em 02/12/2026: MySQL Community 8.0.46. A migração
dos contatos foi adaptada para consultar INFORMATION_SCHEMA antes de adicionar
colunas. O fluxo e o SQL manual suportam MySQL 8.0 e MariaDB. Verificação de
compatibilidade executada em instância MySQL 8.4.7 local isolada, sem acessar
o banco de produção. Pacote revisado com sufixo mysql8.

## 10. Sequência de implementação

1. Definir esquema, migração, carga inicial e comparações com os dados atuais.
2. Criar os cadastros e suas regras de atividade/dependências no painel.
3. Adaptar o catálogo e a manutenção de preços por tipo.
4. Implementar o motor de cálculo para uma lista de configurações e o novo contrato da API.
5. Adaptar o simulador compartilhado: seletor, editor, lista, edição, duplicação, remoção e resumo.
6. Atualizar gravação, adaptação do histórico, detalhes, PDF e e-mail nos dois perfis.
7. Testar o conjunto e preparar a entrega acumulada para FTP.

Cada etapa deverá deixar explícitos os arquivos alterados. A versão final deve ser publicada como um conjunto coordenado, evitando mistura entre JavaScript, PHP e banco de versões diferentes.

## 11. Arquivos previstos

Esta relação indica impacto esperado, não arquivos já modificados por este planejamento.

| Arquivo/área | Mudança prevista |
| --- | --- |
| `layout/sidebar.php` | Entradas dos novos cadastros no grupo Pré-Orçamento |
| `orcamento/catalogo.php` | Leitura dinâmica, bases de cálculo e versão |
| Novas telas/serviços em `orcamento/` | Cadastros de tipos, categorias e unidades, com validação e autorização |
| `orcamento/precos.php` | Preços por tipo e categorias dinâmicas |
| `orcamento/index.php` | Seletor, editor e lista de configurações |
| `orcamento/simulador.js` | Estado por linha, ações, cálculos e envio da lista |
| `orcamento/simulador.css` | Layout dos novos controles e cartões responsivos |
| `orcamento/propostas.php` | Validação, cálculo, formato novo e leitura histórica |
| `orcamento/api.php` | Contrato, limites e tratamento de catálogo desatualizado |
| `orcamento/documento.php` | PDF por configuração e compatibilidade histórica |
| `orcamento/orcamentos.php` | Detalhes por configuração, inclusive repetição de tipo |
| `orcamento/instalar.php` e novos scripts em `docs/` | Instalação, migração e carga inicial |
| `orcamento-comercial/` | Conferir adaptadores, histórico e PDF; alterar somente onde o compartilhamento não resolver |
| `docs/PRE_ORCAMENTO.md` | Documentação do novo funcionamento |
| `docs/FTP-PRE-CADASTRO.txt` | Manifesto acumulado e ordem de publicação |

`orcamento/fluxo.php` e `orcamento/cadastros.php` serão alterados apenas se a integração com os contatos exigir. Não alterar os cadastros gerais de categorias e unidades do estoque.

## 12. Verificação e critérios de aceite

- Cadastrar um terceiro tipo e usá-lo sem editar PHP/JavaScript nem criar colunas.
- Cadastrar/renomear categorias e unidades sem alterar fórmulas por causa do nome.
- Confirmar que tipos, categorias, unidades, itens e chassis inativos não aparecem em novas configurações e são rejeitados na API.
- Confirmar que ausência de preço não vira preço zero e não permite orçamento incompleto.
- Adicionar duas configurações do mesmo tipo com componentes diferentes e obter linhas e valores independentes no resumo, histórico, PDF e e-mail.
- Testar adicionar, editar, duplicar, cancelar e remover, incluindo a última linha e um rascunho ainda aberto.
- Conferir mudança de faixa ao cruzar 90, 216 e 720 m², incluindo áreas fracionárias.
- Comparar PHP e JavaScript para preço por módulo, piso, parede, quantidades e arredondamentos.
- Testar frete por módulo, por entrega, a cotar e sem destino selecionado.
- Reabrir propostas legadas sem mudança dos valores, inclusive após inativação/renomeação de cadastros.
- Testar concorrência administrativa, versão desatualizada, IDs inválidos e seleções incompatíveis.
- Conferir cliente e Comercial, permissões, isolamento entre representantes e idempotência ao salvar/enviar.
- Conferir desktop/celular, navegação por teclado, identificação dos botões e layout administrativo claro/escuro.
- Conferir migração repetida e preservação de dados personalizados, inativos e registros existentes.

## 13. Publicação por FTP ao final

Atualizar o manifesto acumulado com todos os arquivos das etapas anteriores e desta refatoração. Gerar um novo ZIP somente quando a implementação estiver concluída e validada; o ZIP anterior não representa a versão final.

Registrar requisitos do PHP/MariaDB e dependências efetivamente alteradas. Fazer backup do servidor, usar janela de manutenção, aplicar a migração na ordem documentada e enviar o conjunto completo. Conferir cliente, Comercial, cadastros, preços, histórico e PDF após publicação.

Plano de retorno: manter backup do banco e pacote anterior compatíveis entre si; interromper novas gravações durante a reversão. Não remover imediatamente o catálogo legado nem as tabelas antigas de propostas.

## 14. Decisões propostas para a implementação

O plano adota como padrão: unidade vinculada à categoria; novas unidades limitadas às três bases atuais; chassis mantidos como seleção obrigatória própria; faixa definida pelo total do projeto; configuração em rascunho fora do total; inativos preservados no histórico; e cadastros restritos ao administrador.

Essas decisões tornam o comportamento concreto para revisão. Caso a Ksabox precise de unidade diferente por item, fórmulas adicionais ou componentes obrigatórios por tipo, ajustar o plano antes de implementar essas regras. Não estão incluídos nesta etapa cálculo estrutural, desenho técnico dos módulos, integração com estoque ou alterações no orçamento convencional de `comercial/orcamentos/`.

## 15. Implementação local autorizada e realizada

Após a aprovação do planejamento, a implementação foi iniciada e concluída localmente, incluindo os complementos solicitados: abrir inicialmente o módulo de 18 m² como rascunho, cancelar sua configuração, retirar componentes opcionais e retirar módulos confirmados. A declaração de “somente planejamento” na abertura registra a etapa original deste documento; a autorização posterior abrange esta implementação.

Foram criados os sete cadastros/tabelas de catálogo descritos e uma tabela de controle de migrações. Os identificadores estáveis preservam os códigos legados de componentes, categorias e unidades; tipos usam IDs numéricos independentes da área. As áreas são persistidas em centésimos de m². Nesta versão, as telas não incluem códigos editáveis nem datas de auditoria nos cadastros novos.

A migração local importou os dados atuais com backup prévio. Os testes cobrem configurações repetidas, cancelamento, retirada, faixas, frete, arredondamento, atividade, concorrência, gravação, histórico, uso de novo tipo e PDF. Cliente e Comercial compartilham o configurador e o cálculo. A publicação em servidor/FTP continua pendente, por decisão do usuário, e deve seguir o manifesto acumulado.
