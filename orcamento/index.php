<?php

require_once __DIR__ . '/fluxo.php';
header('Cache-Control: no-store');

$erro = null;
$catalogo = null;
$comercial = isset($usuarioComercial);
$arquivos = $comercial ? '../orcamento/' : '';
$privacidade = !$comercial && isset($_GET['privacidade']);
$urlPrivacidade = getenv('PRE_ORC_PRIVACIDADE_URL');
if (!$urlPrivacidade || !preg_match('~^https?://~i', $urlPrivacidade) || !filter_var($urlPrivacidade, FILTER_VALIDATE_URL)) {
    $urlPrivacidade = '?privacidade=1';
}
try {
    if (!$comercial && !$privacidade && $_SERVER['REQUEST_METHOD'] === 'POST') {
        preOrcVerificarToken($_POST['csrf'] ?? null);
        $acao = $_POST['acao'] ?? '';
        if ($acao === 'trocar') {
            unset($_SESSION['pre_orc_pendente'], $_SESSION['pre_orc_contato'], $_SESSION['pre_orc_token']);
        } else {
            $pdo = db(true);
            if ($acao === 'identificar') {
                if (preOrcAutorizado()) throw new PreOrcErro('Use Trocar meus dados para iniciar outro atendimento.', 409);
                $contatoNovo = preOrcContato($_POST);
                preOrcLimitar($pdo, 'inicio-ip', $_SERVER['REMOTE_ADDR'] ?? '', 40, 900);
                $origem = preOrcOrigem($pdo, $contatoNovo['email']);
                if ($origem) {
                    preOrcAutorizar($pdo, $contatoNovo, $origem);
                } else {
                    unset($_SESSION['pre_orc_pendente']);
                    preOrcSolicitarCodigo($pdo, $contatoNovo);
                }
            } elseif ($acao === 'confirmar') {
                preOrcConfirmar($pdo, $_POST['codigo'] ?? null);
            } elseif ($acao === 'reenviar' && isset($_SESSION['pre_orc_pendente'])) {
                $pendente = $_SESSION['pre_orc_pendente'];
                if ($pendente['reenviar'] > time()) {
                    throw new PreOrcErro('Aguarde um minuto após o último envio para solicitar outro código.', 429);
                }
                preOrcSolicitarCodigo($pdo, $pendente['contato']);
            } else {
                throw new PreOrcErro('Inicie novamente o pré-orçamento.', 422);
            }
        }
        header('Location: ./', true, 303);
        exit;
    }
} catch (PreOrcErro $e) {
    http_response_code($e->getCode());
    $erro = $e->getMessage();
} catch (PDOException $e) {
    error_log('Pré-orçamento: ' . $e->getMessage());
    http_response_code(503);
    $erro = 'Não foi possível continuar. Tente novamente mais tarde.';
}

$contato = $comercial ? null : preOrcAutorizado();
$pendente = $_SESSION['pre_orc_pendente'] ?? null;
$csrf = preOrcToken();
try {
    if (($comercial || $contato) && !$privacidade) {
        $catalogo = carregarCatalogoPreOrcamento(db(true));
    }
} catch (PDOException | JsonException $e) {
    error_log('Pré-orçamento: ' . $e->getMessage());
}

if (($comercial || $contato) && !$catalogo && !$privacidade) {
    http_response_code(503);
}
$opcoes = array_filter($catalogo['itens'] ?? [], static fn ($item) => $item['ativo']);
$chassis = array_filter($catalogo['chassis'] ?? [], static fn ($chassi) => $chassi['ativo']);
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Pré-orçamento de módulos | Ksabox</title>
    <link rel="icon" href="../assets/img/favicon.svg">
    <link rel="stylesheet" href="<?= $arquivos ?>simulador.css?v=<?= filemtime(__DIR__ . '/simulador.css') ?>">
    <?php if ($catalogo): ?>
    <script id="catalogo" type="application/json"><?= json_encode([
        'chassis' => $chassis,
        'itens' => $opcoes,
        'fretes' => $catalogo['fretes'],
        'paredes' => PRE_ORC_MODELOS,
        'unidades' => array_map(static fn ($grupo) => $grupo[1], PRE_ORC_GRUPOS),
        'faixas' => PRE_ORC_FAIXAS,
        'limites' => PRE_ORC_LIMITES,
        'versao' => $catalogo['versao'],
        'comercial' => $comercial,
        'csrf' => $csrf,
        'referencia' => bin2hex(random_bytes(16)),
    ], JSON_HEX_TAG | JSON_THROW_ON_ERROR) ?></script>
    <script src="<?= $arquivos ?>simulador.js?v=<?= filemtime(__DIR__ . '/simulador.js') ?>" defer></script>
    <?php endif; ?>
</head>
<body>
<?php if ($privacidade): ?>
<main class="wrap fluxo">
    <div class="intro"><h1>Privacidade no pré-orçamento</h1></div>
    <section class="panel etapa">
        <p><?= h(PRE_ORC_CONSENTIMENTO) ?></p>
        <p>O pré-orçamento da Ksabox usa seu nome, e-mail e telefone para identificar seu atendimento. Quando necessário, usamos seu e-mail para enviar um código de acesso. Ao salvar o pré-orçamento, registramos também a composição e os valores estimados. A cópia é enviada para o endereço informado quando você solicita o envio.</p>
        <a href="./">Voltar ao pré-orçamento</a>
    </section>
</main>
<?php elseif (!$comercial && !$contato): ?>
<main class="wrap fluxo">
    <img src="../assets/img/logo-orc.svg" alt="Ksabox" width="129" height="29">
    <div class="intro">
        <p class="passo">Etapa <?= $pendente ? '2' : '1' ?> de 3</p>
        <h1><?= $pendente ? 'Confirme seu e-mail' : 'Pré-orçamento de módulos' ?></h1>
        <p><?= $pendente ? 'Digite o código de acesso para continuar.' : 'Informe seus dados para montar seu pré-orçamento.' ?></p>
    </div>
    <section class="panel etapa">
        <?php if ($erro): ?><p class="notice" role="alert"><?= h($erro) ?></p><?php endif; ?>
        <?php if ($pendente): ?>
        <p><?= preOrcModoTeste() ? 'Modo de teste local. Use o código 1234.' : 'Código enviado para ' . h($pendente['contato']['email']) . '.' ?></p>
        <form method="post">
            <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
            <input type="hidden" name="acao" value="confirmar">
            <label for="codigo">Código de acesso</label>
            <input id="codigo" name="codigo" class="codigo" type="text" required inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{4,6}" maxlength="6" autofocus>
            <button class="primary" type="submit">Confirmar código</button>
        </form>
        <form class="acoes-etapa" method="post">
            <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
            <button class="link-button" type="submit" name="acao" value="reenviar">Reenviar código</button>
            <button class="link-button" type="submit" name="acao" value="trocar">Alterar meus dados</button>
        </form>
        <?php else: ?>
        <form class="contato-form" method="post">
            <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
            <input type="hidden" name="acao" value="identificar">
            <div>
                <label for="nome">Nome</label>
                <input id="nome" name="nome" autocomplete="name" maxlength="100" required value="<?= h(is_string($_POST['nome'] ?? null) ? $_POST['nome'] : '') ?>">
            </div>
            <div>
                <label for="email">E-mail</label>
                <input id="email" name="email" type="email" autocomplete="email" maxlength="254" required value="<?= h(is_string($_POST['email'] ?? null) ? $_POST['email'] : '') ?>">
            </div>
            <div>
                <label for="telefone">Telefone com DDD</label>
                <input id="telefone" name="telefone" type="tel" autocomplete="tel" maxlength="30" required value="<?= h(is_string($_POST['telefone'] ?? null) ? $_POST['telefone'] : '') ?>">
            </div>
            <div class="consentimento">
                <label class="check"><input type="checkbox" required name="consentimento" value="1" <?= ($_POST['consentimento'] ?? '') === '1' ? 'checked' : '' ?>>
                    <span><?= h(PRE_ORC_CONSENTIMENTO) ?> Saiba mais em nossa <a href="<?= h($urlPrivacidade) ?>" target="_blank" rel="noopener noreferrer">Política de Privacidade</a>.</span>
                </label>
            </div>
            <button class="primary" type="submit">Continuar</button>
        </form>
        <?php endif; ?>
    </section>
</main>
<?php elseif ($catalogo): ?>
<header class="price-bar">
    <div class="wrap price-layout">
        <img src="../assets/img/logo-orc.svg" alt="Ksabox" width="129" height="29">
        <div class="price-stats" aria-hidden="true">
            <span><small>Área do projeto</small><b id="area">—</b></span>
            <span><small>Faixa aplicada</small><b id="faixa-topo">—</b></span>
            <?php if ($comercial): ?><span><small>Preço médio</small><b id="media">—</b></span><?php endif; ?>
        </div>
        <div class="price" role="status" aria-atomic="true">
            <span id="rotulo-total">Total estimado</span>
            <strong id="total">—</strong>
        </div>
    </div>
</header>
<main class="wrap">
    <div class="intro">
        <?php if (!$comercial): ?><p class="passo">Etapa 3 de 3</p><?php endif; ?>
        <h1><?= $comercial ? 'Orçamento comercial' : 'Pré-orçamento de módulos' ?></h1>
        <p>Escolha o que entra em cada módulo. O preço segue a área total do projeto.</p>
        <?php if ($comercial): ?>
        <nav class="identificado" aria-label="Área comercial">
            <a href="orcamentos.php">Meus orçamentos</a>
            <a href="../logout.php">Sair</a>
        </nav>
        <?php else: ?>
        <form class="identificado" method="post">
            <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
            <span><?= h($contato['nome']) ?> · <?= h($contato['email']) ?></span>
            <button class="link-button" type="submit" name="acao" value="trocar">Trocar meus dados</button>
        </form>
        <?php endif; ?>
    </div>
    <noscript><p class="notice">Ative o JavaScript no navegador para calcular o pré-orçamento.</p></noscript>
    <div class="project-grid">
        <form id="projeto" autocomplete="off">
            <?php if ($comercial): ?>
            <section class="panel dados-cliente" aria-labelledby="cliente-titulo">
                <h2 id="cliente-titulo">Dados do cliente</h2>
                <div class="admin-fields">
                    <div><label for="cliente-nome">Nome</label><input id="cliente-nome" data-cliente="nome" maxlength="100" required></div>
                    <div><label for="cliente-email">E-mail</label><input id="cliente-email" data-cliente="email" inputmode="email" maxlength="254" required></div>
                    <div><label for="cliente-telefone">Telefone</label><input id="cliente-telefone" data-cliente="telefone" type="tel" maxlength="30" required></div>
                </div>
            </section>
            <?php endif; ?>
            <section aria-label="Configuração dos módulos">
                <div class="model-list">
                    <?php foreach (PRE_ORC_MODELOS as $area => $parede): ?>
                    <section class="panel model" data-area="<?= $area ?>" aria-labelledby="modelo-<?= $area ?>">
                        <div class="model-head">
                            <div>
                                <h2 id="modelo-<?= $area ?>">Módulo de <?= $area ?> m²</h2>
                                <p class="model-price" id="preco-modulo-<?= $area ?>"></p>
                            </div>
                            <div class="model-quantity">
                                <label for="q<?= $area ?>">Quantidade</label>
                                <div class="quantity">
                                    <button type="button" data-passo="-1" aria-label="Remover um módulo de <?= $area ?> m²" hidden>−</button>
                                    <input id="q<?= $area ?>" type="number" min="0" max="9999" step="1" inputmode="numeric" value="<?= $area === 18 ? 1 : 0 ?>" required>
                                    <button type="button" data-passo="1" aria-label="Adicionar um módulo de <?= $area ?> m²" hidden>+</button>
                                </div>
                            </div>
                        </div>
                        <div class="model-option chassi">
                            <label for="tipo-chassi-<?= $area ?>">Chassi <small>Obrigatório</small></label>
                            <select id="tipo-chassi-<?= $area ?>" data-chassi required>
                                <?php foreach ($chassis as $id => $chassi): ?>
                                <option value="<?= h((string) $id) ?>"><?= h($chassi['nome']) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?php if ($comercial): ?><output id="chassi-<?= $area ?>" for="tipo-chassi-<?= $area ?>"></output><?php endif; ?>
                        </div>
                        <?php foreach (PRE_ORC_GRUPOS as $grupo => [$nome]):
                            $opcoesGrupo = array_filter($opcoes, static fn ($item) => $item['grupo'] === $grupo);
                            if (!$opcoesGrupo) continue;
                        ?>
                        <?php if ($grupo === 'adicionais'): ?>
                        <fieldset class="model-option adicionais">
                            <legend><?= h($nome) ?></legend>
                            <?php foreach ($opcoesGrupo as $id => $item): ?>
                            <label class="check"><input type="checkbox" value="<?= h((string) $id) ?>" data-item> <?= h($item['nome']) ?></label>
                            <?php endforeach; ?>
                        </fieldset>
                        <?php else: ?>
                        <div class="model-option">
                            <label for="<?= $grupo ?>-<?= $area ?>"><?= h($nome) ?></label>
                            <select id="<?= $grupo ?>-<?= $area ?>" data-item>
                                <option value="">Não incluir</option>
                                <?php foreach ($opcoesGrupo as $id => $item): ?>
                                <option value="<?= h((string) $id) ?>"><?= h($item['nome']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php endif; ?>
                        <?php endforeach; ?>
                    </section>
                    <?php endforeach; ?>
                </div>
                <p class="notice" id="quantidade-invalida" role="alert" hidden>Informe entre 0 e 9.999 módulos por modelo, em números inteiros.</p>
            </section>
            <section class="panel entrega" aria-labelledby="entrega-titulo">
                <h2 id="entrega-titulo">Entrega</h2>
                <label for="uf">Estado da obra</label>
                <select id="uf">
                    <option value="">Não incluir frete</option>
                    <?php foreach (PRE_ORC_UFS as $uf): ?>
                    <option value="<?= $uf ?>"><?= $uf === 'SC' ? 'SC — Santa Catarina' : $uf ?></option>
                    <?php endforeach; ?>
                </select>
            </section>
        </form>
        <aside class="panel resumo" aria-labelledby="resumo-titulo">
            <h2 id="resumo-titulo">Composição do preço</h2>
            <p id="resumo-area" class="resumo-area"></p>
            <p id="vazio" hidden>Adicione pelo menos um módulo para calcular o preço.</p>
            <?php if ($comercial): ?>
            <dl id="itens" class="itens"></dl>
            <?php else: ?>
            <ul id="itens" class="itens itens-publicos"></ul>
            <?php endif; ?>
            <p class="resumo-nota">Valores estimados. Para orçamento final, condições de pagamento e prazo de entrega, sujeitos à confirmação do projeto e das condições de entrega.</p>
            <p class="resumo-nota">Entre em contato para obter informações sobre condições de pagamento e prazo de entrega.</p>
            <p class="resumo-nota">Email: sales@ksabox.com.br</p>
            <p class="resumo-nota">Whatsapp: (41) 98428-2703</p>

        </aside>
        <?php if ($comercial): ?>
        <details class="panel faixas">
            <summary>Comparar preços por faixa</summary>
            <p>Valores por módulo para os itens escolhidos acima, sem frete.</p>
            <div class="faixas-tabela">
                <table>
                    <thead><tr><th scope="col">Área total</th><th scope="col">Módulo 18 m²</th><th scope="col">Módulo 27 m²</th></tr></thead>
                    <tbody id="comparativo"></tbody>
                </table>
            </div>
        </details>
        <?php endif; ?>
        <section class="panel fechamento" aria-labelledby="fechamento-titulo">
            <h2 id="fechamento-titulo">Seu pré-orçamento</h2>
            <?php if ($comercial): ?>
            <p>Preencha os dados do cliente para visualizar o PDF ou enviar uma cópia por e-mail.</p>
            <?php else: ?>
            <p>Visualize o PDF ou envie uma cópia para <?= h($contato['email']) ?>.</p>
            <?php endif; ?>
            <div class="acoes-etapa">
                <button class="primary" type="button" id="visualizar-proposta" hidden>Visualizar PDF</button>
                <button class="secondary" type="button" id="enviar-proposta" hidden>Enviar por e-mail</button>
            </div>
            <p id="resultado-proposta" role="status"></p>
            <div id="visualizador-pdf" class="visualizador-pdf" hidden>
                <a id="abrir-pdf" class="link-button" target="_blank" rel="noopener">Abrir PDF em nova aba</a>
                <iframe id="arquivo-pdf" title="PDF do pré-orçamento"></iframe>
            </div>
        </section>
    </div>
</main>
<?php else: ?>
<main class="wrap intro">
    <img src="../assets/img/logo-orc.svg" alt="Ksabox" width="129" height="29">
    <h1>Pré-orçamento de módulos</h1>
    <p>O simulador está temporariamente indisponível.</p>
</main>
<?php endif; ?>
</body>
</html>
