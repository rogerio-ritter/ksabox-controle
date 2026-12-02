# Pré-orçamento de módulos

## Catálogo dinâmico e configurações independentes

Administradores podem criar propostas pelo menu **Pré-orçamento → Novo
pré-orçamento**, que abre o mesmo configurador da equipe comercial em nova aba.
No painel **Orçamentos**, as abas **Clientes do site** e **Equipe comercial e
administradores** permitem consultar propostas e seus PDFs. Os PDFs abrem em
nova aba. O administrador consulta toda a equipe; “Meus orçamentos” mantém as
propostas do usuário conectado. Comerciais continuam sem acesso às propostas
de outros usuários pela área individual.

Na área comercial, **Cadastros** mostra os mesmos contatos do pré-orçamento
consultados pelo administrador: nome, e-mail, telefone, cidade, UF e como
conheceram a Ksabox. Essa consulta não libera cadastros gerais nem configurações
administrativas. A atualização de perfis não exige alteração do banco.

PDF/impressão e e-mail usam o mesmo modelo resumido para cliente e Comercial:
tipos de módulo, quantidades, valores por módulo, subtotais, frete e total.
Não apresentam a descrição nem os preços dos componentes item a item.
Essa apresentação também vale ao gerar documentos de propostas antigas.

O catálogo agora usa cadastros de **Tipos de Módulo**, **Categorias** e
**Unidades de Preço** no menu Pré-Orçamento. Cada cadastro tem ativo/inativo.
Categorias podem permitir uma ou várias escolhas e usam uma unidade de preço
com base por módulo, m² de piso ou m² de parede. Os nomes são editáveis sem
alterar a fórmula de cálculo.

No simulador público e no Comercial, o módulo de 18 m² abre inicialmente para
configuração. Ele só entra no total depois de **Adicionar ao orçamento**.
É possível cancelar essa configuração, adicionar outros tipos, repetir o mesmo
tipo com componentes diferentes, editar, duplicar e retirar módulos. Componentes
opcionais podem ser retirados diretamente do cartão ou desmarcados na edição.
O chassi continua obrigatório enquanto o módulo for mantido.

Os preços são editados por tipo de módulo, nas quatro faixas. Um componente sem
as quatro faixas preenchidas não aparece naquele tipo; preço zero preenchido é
válido. Um tipo precisa de um chassi ativo com preços completos para aparecer.
Novos tipos são cadastrados inicialmente inativos para permitir preparar preços.
Alterar a unidade de uma categoria ou a base de uma unidade exige confirmação
e retira os preços dos componentes afetados até serem preenchidos novamente.

A faixa considera a área total de todas as configurações confirmadas; adicionar
ou retirar um módulo pode alterar os preços das outras configurações. Áreas
fracionárias são aceitas e os cálculos monetários usam centavos inteiros.

### Migração desta versão

PHP 8.1 ou superior e PDO MySQL são necessários. A migração suporta MySQL 8.0+
(produção informada: 8.0.46) e MariaDB. Faça backup do banco.
Na instalação local/CLI, execute `php orcamento/instalar.php`. Para uma base que
já tenha o pré-orçamento instalado, `php orcamento/migrar-modulos.php` executa
somente a migração do catálogo dinâmico.

Na hospedagem com FTP, envie os arquivos em uma janela de manutenção e acesse
`/orcamento/migracao.php` autenticado como administrador. Essa página cria as
tabelas necessárias, importa o catálogo existente e atualiza o pré-cadastro.
São necessários também `docs/modulos-schema.sql`,
`docs/instalar-pre-orcamento.sql`, `docs/instalar-orcamento-comercial.sql` e
`docs/atualizar-pre-cadastro.sql`. Não execute o setup geral nesta atualização.

A migração pode ser repetida. Ela preserva os preços atuais, inclusive
personalizações e inativos, e não recalcula propostas antigas. Os documentos
novos usam uma lista versionada de configurações; o histórico também lê o
formato anterior. A tabela JSON antiga é mantida para compatibilidade e backup,
mas os componentes e seus preços passam a ser editados nas tabelas novas.

Os campos novos dos contatos são migrados por `migrar-contatos.php`, consultando
`INFORMATION_SCHEMA` antes de usar `ADD COLUMN`; assim não dependem da sintaxe
`ADD COLUMN IF NOT EXISTS` do MariaDB. O SQL manual de pré-cadastro também foi
adaptado para os dois servidores. `tests/mysql-compat.php` testa a migração e a
persistência em um banco temporário isolado; use `TEST_MYSQL_DSN`,
`TEST_MYSQL_USER` e `TEST_MYSQL_PASS` para indicar uma instância de testes.
Não configure esse teste com credenciais de produção.

Consulte `FTP-PRE-CADASTRO.txt` para a lista acumulada de arquivos. Envie também
`orcamento/vendor/` se as dependências do Composer ainda não estiverem no
servidor. Não copie `.env`, `tmp/`, `tests/` ou backups para a hospedagem.

### Verificações automatizadas

`php tests/pre-orcamento.php` verifica regras, persistência, histórico e
concorrência usando transações revertidas no banco local. Para os testes de DOM,
instale jsdom com `npm install --prefix tmp/js-tests --ignore-scripts jsdom`,
configure `NODE_PATH` para `tmp/js-tests/node_modules` e execute
`node tests/simulador.cjs`. Defina `TEST_PHP` se necessário para indicar o PHP.
Esses testes não fazem envio real de e-mail.
`node tests/http.cjs` verifica também os formulários administrativos, os preços,
a API e o PDF pelo servidor PHP local temporário. Cria cadastros identificados
como TEST-REF e os remove ao concluir; execute somente no ambiente local.

O simulador público está em `/orcamento/`. No painel, **Pré-orçamento → Orçamentos** abre a lista de pré-orçamentos salvos e o detalhe de cada composição. **Pré-orçamento → Cadastros** lista nome, e-mail e telefone dos contatos. As duas listas exigem login. **Pré-orçamento → Preços do Pré-orçamento** fica disponível para administradores.

## Instalação

Publique a pasta `orcamento/` e as mudanças de `layout/sidebar.php` e `includes/db.php`. Na raiz do projeto, execute com o PHP do servidor:

```sh
php orcamento/instalar.php
composer --working-dir=orcamento install --no-dev
```

O comando usa a conexão da aplicação e cria as tabelas de catálogo, contatos, propostas e limites de envio. Também atualiza o formato antigo do catálogo para as quatro faixas. Ele pode ser repetido. Preços alterados no cadastro anterior são mantidos nas quatro faixas até que a Ksabox os ajuste.

## Área do representante

Em uma instalação que já tem o pré-orçamento, importe também `instalar-orcamento-comercial.sql` no banco da aplicação. Ele habilita o perfil **Comercial** e cria o histórico dos representantes. Em **Cadastros → Usuários**, um administrador pode cadastrar as contas com esse perfil.

O representante entra em `/orcamento-comercial/`, preenche os dados do cliente e monta a proposta com o mesmo catálogo. A área mostra os valores por componente durante o cálculo. Em **Meus orçamentos**, cada representante consulta as propostas que salvou. PDFs e e-mails dos dois perfis apresentam somente o resumo dos módulos, quantidades, valores e total, sem listar componentes. O simulador público apresenta os componentes durante a configuração, sem seus preços individuais.

## Acesso e envio de e-mail

A confirmação por código foi reativada para a publicação
(`PRE_ORC_VERIFICAR_EMAIL = true` em `orcamento/fluxo.php`). Contatos novos e
contatos criados durante a suspensão (`origem = cadastro`) precisam confirmar o
código antes de acessar o configurador. A confirmação atualiza a origem do contato.
Sessões abertas durante a suspensão precisam se identificar novamente.
Clientes ativos já reconhecidos e contatos anteriormente confirmados mantêm o
fluxo de reconhecimento existente. O envio do código e da proposta depende da
configuração de e-mail de produção; o teste local simula o transporte.

- O visitante informa nome, e-mail e telefone e marca a autorização. O sistema reconhece e-mails dos clientes ativos e dos contatos que já concluíram o acesso. Os demais recebem um código temporário. Cada sessão pública pode salvar e enviar os próprios pré-orçamentos.
- Configure `PRE_ORC_EMAIL_REMETENTE` no `.env` de produção com um endereço autorizado pela hospedagem. Quando `PRE_ORC_SMTP_HOST` está definido, o módulo usa SMTP autenticado para enviar o código e a proposta com PDF. Sem essa variável, usa `mail()` do PHP.
- Para SMTP, copie do painel de e-mail o servidor de saída, a porta, o tipo de criptografia e as credenciais da caixa de envio. A extensão OpenSSL do PHP é necessária. Exemplo para a porta 465 com SSL/TLS implícito.

  ```dotenv
  PRE_ORC_EMAIL_REMETENTE=orcamentos@ksabox.com.br
  PRE_ORC_SMTP_HOST=smtp.exemplo.com.br
  PRE_ORC_SMTP_PORTA=465
  PRE_ORC_SMTP_SEGURANCA=ssl
  PRE_ORC_SMTP_USUARIO=orcamentos@ksabox.com.br
  PRE_ORC_SMTP_SENHA=senha_da_caixa
  ```

  Para a porta 587 com STARTTLS, use `PRE_ORC_SMTP_SEGURANCA=tls`. Em publicação por FTP, envie também a pasta `orcamento/vendor/` atualizada pelo Composer.

- No WampServer local, use `PRE_ORC_EMAIL_MODO=teste` ou crie o arquivo local ignorado pelo Git `orcamento/modo-teste.local.php`, contendo apenas `<?php`, para aceitar **1234** e simular o envio. O modo só é aceito com `APP_URL` e requisição locais. No endereço público, o código é aleatório e vale por dez minutos.
- Configure `PRE_ORC_PRIVACIDADE_URL` com o endereço completo da política oficial do site. Sem esse valor, o link abre o aviso de privacidade do próprio pré-orçamento.
- **Visualizar PDF** e **Enviar por e-mail** salvam o pré-orçamento primeiro. O servidor recalcula o total e guarda a versão do catálogo, a composição, o frete e o contato com a data da autorização. A visualização e o PDF anexado ao e-mail usam esse registro, inclusive se os preços mudarem depois.

## Preços iniciais e cálculo

- Em **Preços do Pré-orçamento → Tabela de preços**, altere o nome do catálogo atual, por exemplo de **11-2026** para **12-2026**. Cada novo pré-orçamento guarda o nome que estava em uso ao ser salvo e o exibe no painel, no PDF e no e-mail.
- Os valores iniciais vêm das quatro faixas do HTML recebido. A área total dos módulos define a faixa aplicada ao projeto inteiro: até 90 m², até 216 m², até 720 m² e acima de 720 m². As taxas do catálogo são arredondadas em centavos.
- Cada modelo começa com um chassi selecionado. Escolha um chassi por modelo no simulador e, quando houver itens em **Adicionais**, marque quantos quiser.
- Em **Preços do Pré-orçamento → Chassis**, edite uma opção existente ou clique em **Adicionar chassi**. Informe o nome da variante, como **Chassi 3 mm**, e o preço por módulo nas quatro faixas para 18 m² e 27 m². Para desativar uma variante, desmarque **Disponível no simulador**. Mantenha pelo menos um chassi disponível.
- Para incluir um produto, abra **Adicionar item**, informe nome e categoria e preencha as quatro faixas para cada modelo. Por exemplo, um piso novo usa a categoria **Piso** e preço por m² de piso. Para retirar uma opção do simulador, desmarque **Disponível no simulador**.
- Piso e forro usam a área do módulo. Paredes usam 63,50 m² por módulo de 18 m² ou 80,87 m² por módulo de 27 m². A parede é arredondada em centavos por módulo antes de multiplicar pela quantidade.
- Os demais componentes têm preço por módulo. Os valores dos módulos e a média por m² são estimativas. O preço médio inclui o frete quando ele está definido.
- O frete é opcional no simulador. O padrão inicial de Santa Catarina segue de R$ 1.000 a R$ 250 por módulo conforme a faixa. Os demais estados começam com frete a cotar. Cada UF pode usar o padrão ou ter regra própria por módulo, por entrega ou a cotar.
- Os preços salvos são carregados ao abrir ou recarregar a página pública.
