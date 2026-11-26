<?php

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/catalogo.php';
requireAdmin();
header('Cache-Control: no-store');

$locais = ['SC' => 'Santa Catarina', 'outros' => 'Demais estados'] + array_combine(PRE_ORC_UFS, PRE_ORC_UFS);
$_SESSION['pre_orcamento_csrf'] ??= bin2hex(random_bytes(32));
$csrf = $_SESSION['pre_orcamento_csrf'];
$salvo = $_SESSION['pre_orcamento_salvo'] ?? false;
unset($_SESSION['pre_orcamento_salvo']);
$catalogo = null;
$erro = null;
$editar = is_string($_GET['editar'] ?? null) ? $_GET['editar'] : '';
$editandoTabela = $editar === 'tabela';
$chassi = $_GET['chassi'] ?? ($editar === 'chassi' ? 'padrao' : '');
$chassi = is_string($chassi) ? $chassi : '';
$destino = is_string($_GET['frete'] ?? null) && isset($locais[$_GET['frete']]) ? $_GET['frete'] : '';

function lerFaixas(mixed $valores, string $descricao): array
{
    $precos = [];
    foreach (PRE_ORC_FAIXAS as $i => $_) {
        $precos[] = valorPreOrcamento(is_array($valores) ? ($valores[$i] ?? null) : null, $descricao . ', faixa ' . ($i + 1));
    }
    return $precos;
}

function lerItem(bool $chassi = false): array
{
    $nome = is_string($_POST['nome'] ?? null) ? trim($_POST['nome']) : '';
    $grupo = $_POST['grupo'] ?? null;
    if ($nome === '' || strlen($nome) > 160) {
        throw new InvalidArgumentException($chassi ? 'Informe o nome do chassi.' : 'Informe o nome do item.');
    }
    if (!$chassi && (!is_string($grupo) || !isset(PRE_ORC_GRUPOS[$grupo]))) {
        throw new InvalidArgumentException('Informe o nome do item e selecione uma categoria.');
    }
    $precos = [];
    foreach (PRE_ORC_MODELOS as $area => $_) {
        $precos[$area] = lerFaixas($_POST['taxas'][$area] ?? null, "o modelo de {$area} m²");
    }
    $item = ['nome' => $nome, 'ativo' => isset($_POST['ativo']), 'precos' => $precos];
    if (!$chassi) $item['grupo'] = $grupo;
    return $item;
}

function lerFrete(string $destino, string $nome): ?array
{
    $tipo = $_POST['tipo'] ?? null;
    if ($tipo === 'padrao' && $destino !== 'SC' && $destino !== 'outros') {
        return null;
    }
    if (!is_string($tipo) || !isset(PRE_ORC_FRETES[$tipo])) {
        throw new InvalidArgumentException("Selecione a modalidade de frete para {$nome}.");
    }
    return ['tipo' => $tipo, 'precos' => $tipo === 'cotar' ? null : lerFaixas($_POST['frete'] ?? null, "o frete de {$nome}")];
}

try {
    $pdo = db(true);
    $catalogo = carregarCatalogoPreOrcamento($pdo);
    if ($catalogo && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $token = $_POST['csrf'] ?? null;
        if (!is_string($token) || !hash_equals($csrf, $token)) {
            http_response_code(403);
            throw new InvalidArgumentException('Sessão inválida. Recarregue a página e tente novamente.');
        }

        $novo = $catalogo;
        if ($editandoTabela) {
            $nomeTabela = is_string($_POST['nome_tabela'] ?? null) ? trim($_POST['nome_tabela']) : '';
            if (!preg_match('/\A[^\p{C}\p{Zl}\p{Zp}]{1,60}\z/u', $nomeTabela)) {
                throw new InvalidArgumentException('Informe um nome para a tabela de preços com até 60 caracteres.');
            }
            $novo['nome_tabela'] = $nomeTabela;
        } elseif ($destino !== '') {
            $frete = lerFrete($destino, $locais[$destino]);
            if ($frete === null) {
                unset($novo['fretes'][$destino]);
            } else {
                $novo['fretes'][$destino] = $frete;
            }
        } elseif ($chassi === 'novo' || isset($catalogo['chassis'][$chassi])) {
            $id = $chassi === 'novo' ? bin2hex(random_bytes(8)) : $chassi;
            $novo['chassis'][$id] = lerItem(true);
            if (!in_array(true, array_column($novo['chassis'], 'ativo'), true)) {
                throw new InvalidArgumentException('Mantenha pelo menos um chassi disponível no simulador.');
            }
        } elseif ($editar === 'novo' || isset($catalogo['itens'][$editar])) {
            $id = $editar === 'novo' ? bin2hex(random_bytes(8)) : $editar;
            $novo['itens'][$id] = lerItem();
        } else {
            throw new InvalidArgumentException('Selecione o que deseja editar.');
        }

        $versao = filter_var($_POST['versao'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!salvarCatalogoPreOrcamento($pdo, $novo, $versao ?: 0)) {
            http_response_code(409);
            $catalogo = carregarCatalogoPreOrcamento($pdo);
            throw new InvalidArgumentException('O catálogo foi atualizado em outra sessão. Confira os valores atuais antes de salvar.');
        }
        $_SESSION['pre_orcamento_salvo'] = true;
        header('Location: precos.php', true, 303);
        exit;
    }
} catch (InvalidArgumentException $e) {
    if (!in_array(http_response_code(), [403, 409], true)) http_response_code(422);
    $erro = $e->getMessage();
} catch (PDOException | JsonException $e) {
    error_log('Pré-orçamento: ' . $e->getMessage());
    http_response_code(503);
    $erro = 'Não foi possível acessar o catálogo. Tente novamente.';
}

if (!$catalogo) {
    http_response_code(503);
    $erro = 'O catálogo está indisponível. Verifique a instalação do pré-orçamento.';
}

function mostrarFaixas(string $prefixo, string $titulo, ?array $valores, mixed $editados, bool $obrigatorio): void
{
    $id = str_replace(['[', ']'], ['-', ''], $prefixo);
    ?>
    <fieldset class="model admin-rates">
        <legend><?= h($titulo) ?></legend>
        <div class="admin-fields">
            <?php foreach (PRE_ORC_FAIXAS as $i => $faixa):
                $editado = is_array($editados) ? ($editados[$i] ?? null) : null;
                $valor = is_string($editado) ? $editado : (isset($valores[$i]) ? number_format($valores[$i] / 100, 2, ',', '') : '');
            ?>
            <div>
                <label for="<?= h($id) ?>-<?= $i ?>">Faixa <?= $i + 1 ?><small><?= h($faixa) ?></small></label>
                <input id="<?= h($id) ?>-<?= $i ?>" name="<?= h($prefixo) ?>[<?= $i ?>]" inputmode="decimal" maxlength="10" value="<?= h($valor) ?>" <?= $obrigatorio ? 'required' : '' ?>>
            </div>
            <?php endforeach; ?>
        </div>
    </fieldset>
    <?php
}

$editandoChassi = $chassi === 'novo' || isset($catalogo['chassis'][$chassi]);
$colecao = $editandoChassi ? 'chassis' : 'itens';
$item = $catalogo[$colecao][$editandoChassi ? $chassi : $editar] ?? ['nome' => '', 'grupo' => 'piso', 'ativo' => true, 'precos' => []];
$emEdicao = $editandoTabela || $destino !== '' || $editandoChassi || $editar === 'novo' || isset($catalogo['itens'][$editar]);
$entrada = http_response_code() === 422 ? $_POST : [];
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Preços do pré-orçamento | Ksabox</title>
    <link rel="stylesheet" href="simulador.css">
</head>
<body>
<main class="wrap">
    <header class="intro admin-head">
        <h1>Preços do pré-orçamento</h1>
        <nav aria-label="Links do pré-orçamento"><a href="./">Simulador</a> · <a href="../dashboard.php">Painel</a></nav>
    </header>
    <?php if ($salvo): ?><p class="success" role="status">Catálogo salvo.</p><?php endif; ?>
    <?php if ($erro): ?><p class="notice" role="alert"><?= h($erro) ?></p><?php endif; ?>
    <?php if ($catalogo && $emEdicao): ?>
    <form method="post" class="admin-form">
        <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
        <input type="hidden" name="versao" value="<?= $catalogo['versao'] ?>">
        <section class="panel">
        <?php if ($editandoTabela): ?>
            <h2>Identificação da tabela de preços</h2>
            <p>Use um nome como 11-2026. Ele aparecerá nos pré-orçamentos salvos a partir desta alteração.</p>
            <label for="nome-tabela">Nome da tabela</label>
            <input id="nome-tabela" name="nome_tabela" required maxlength="60" value="<?= h(is_string($entrada['nome_tabela'] ?? null) ? $entrada['nome_tabela'] : $catalogo['nome_tabela']) ?>">
        <?php elseif ($destino !== ''):
            $frete = $catalogo['fretes'][$destino] ?? ['tipo' => 'padrao', 'precos' => null];
            $tipos = in_array($destino, ['SC', 'outros'], true) ? PRE_ORC_FRETES : ['padrao' => 'Usar regra dos demais estados'] + PRE_ORC_FRETES;
        ?>
            <h2>Frete · <?= h($locais[$destino]) ?></h2>
            <p>Preencha o valor em reais nas quatro faixas para frete por módulo ou por entrega.</p>
            <label for="tipo">Modalidade</label>
            <select id="tipo" name="tipo">
                <?php foreach ($tipos as $codigo => $rotulo): ?>
                <option value="<?= $codigo ?>" <?= ($entrada['tipo'] ?? $frete['tipo']) === $codigo ? 'selected' : '' ?>><?= h($rotulo) ?></option>
                <?php endforeach; ?>
            </select>
            <?php mostrarFaixas('frete', 'Preços do frete (R$)', $frete['precos'], $entrada['frete'] ?? null, false); ?>
        <?php else: ?>
            <h2><?= $editandoChassi ? ($chassi === 'novo' ? 'Novo chassi' : 'Editar chassi') : ($editar === 'novo' ? 'Novo item' : 'Editar item') ?></h2>
            <div class="admin-fields">
                <div>
                    <label for="nome"><?= $editandoChassi ? 'Nome do chassi' : 'Nome do item' ?></label>
                    <input id="nome" name="nome" required maxlength="100" <?= $editandoChassi ? 'placeholder="Ex.: Chassi 3 mm"' : '' ?> value="<?= h(is_string($entrada['nome'] ?? null) ? $entrada['nome'] : $item['nome']) ?>">
                </div>
                <?php if (!$editandoChassi): ?>
                <div>
                    <label for="grupo">Categoria e unidade de preço</label>
                    <select id="grupo" name="grupo">
                        <?php foreach (PRE_ORC_GRUPOS as $codigo => [$nome, $unidade]): ?>
                        <option value="<?= $codigo ?>" <?= ($entrada['grupo'] ?? $item['grupo']) === $codigo ? 'selected' : '' ?>><?= h("$nome · R$ por $unidade") ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>
            </div>
            <label class="check"><input type="checkbox" name="ativo" <?= ($entrada ? isset($entrada['ativo']) : $item['ativo']) ? 'checked' : '' ?>> Disponível no simulador</label>
            <p>Informe os valores em reais, sem separador de milhares. Se o preço for igual nos dois modelos, repita-o.</p>
            <?php foreach (PRE_ORC_MODELOS as $area => $_):
                mostrarFaixas("taxas[$area]", "Módulo de $area m²", $item['precos'][$area] ?? null, $entrada['taxas'][$area] ?? null, true);
            endforeach; ?>
        <?php endif; ?>
        </section>
        <button type="submit" class="primary">Salvar</button>
        <a class="admin-back" href="precos.php">Voltar ao catálogo</a>
    </form>
    <?php elseif ($catalogo): ?>
    <div class="admin-form">
        <section class="panel">
            <div class="admin-head">
                <h2>Tabela de preços</h2>
                <a class="primary" href="?editar=tabela">Alterar nome</a>
            </div>
            <strong><?= h($catalogo['nome_tabela']) ?></strong>
        </section>
        <section class="panel">
            <div class="admin-head">
                <h2>Chassis</h2>
                <a class="primary" href="?chassi=novo">Adicionar chassi</a>
            </div>
            <p>Cada modelo exige um chassi. Os preços são por módulo.</p>
            <ul class="admin-list">
                <?php foreach ($catalogo['chassis'] as $id => $opcao): ?>
                <li><a href="?chassi=<?= h((string) $id) ?>"><?= h($opcao['nome']) ?></a><span><?= $opcao['ativo'] ? 'Disponível' : 'Inativo' ?></span></li>
                <?php endforeach; ?>
            </ul>
        </section>
        <section class="panel">
            <div class="admin-head">
                <h2>Materiais e serviços</h2>
                <a class="primary" href="?editar=novo">Adicionar item</a>
            </div>
            <ul class="admin-list">
                <?php foreach (PRE_ORC_GRUPOS as $grupo => [$nome, $unidade]): ?>
                    <?php foreach ($catalogo['itens'] as $id => $opcao): ?>
                        <?php if ($opcao['grupo'] !== $grupo) continue; ?>
                        <li><a href="?editar=<?= h((string) $id) ?>"><?= h($opcao['nome']) ?></a><span><?= h($nome) ?><?= $opcao['ativo'] ? '' : ' · Inativo' ?></span></li>
                    <?php endforeach; ?>
                <?php endforeach; ?>
            </ul>
        </section>
        <section class="panel">
            <h2>Frete</h2>
            <ul class="frete-links">
                <?php foreach ($locais as $codigo => $nome): ?>
                <li><a href="?frete=<?= $codigo ?>"><?= h($nome) ?></a></li>
                <?php endforeach; ?>
            </ul>
        </section>
    </div>
    <?php endif; ?>
</main>
</body>
</html>
