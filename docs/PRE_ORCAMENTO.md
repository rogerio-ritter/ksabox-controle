# Pré-orçamento de módulos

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

O representante entra em `/orcamento-comercial/`, preenche os dados do cliente e monta a proposta com o mesmo catálogo. A área mostra os valores por componente durante o cálculo. Em **Meus orçamentos**, cada representante consulta as propostas que salvou. PDFs e e-mails apresentam os componentes, os valores por módulo e o total. O simulador público também apresenta os componentes sem seus preços individuais.

## Acesso e envio de e-mail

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
