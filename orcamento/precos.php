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
$tipoPreco=(int)($_GET['tipo']??0);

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
    global $catalogo, $tipoPreco, $editar;
    $nome = is_string($_POST['nome'] ?? null) ? trim($_POST['nome']) : '';
    $grupo = $_POST['grupo'] ?? null;
    if ($nome === '' || mb_strlen($nome) > 160 || preg_match('/\p{C}/u',$nome)) {
        throw new InvalidArgumentException($chassi ? 'Informe o nome do chassi.' : 'Informe o nome do item.');
    }
    if (!$chassi && (!is_string($grupo) || !isset($catalogo['categorias'][$grupo]))) {
        throw new InvalidArgumentException('Informe o nome do item e selecione uma categoria.');
    }
    $anterior=$chassi?($catalogo['chassis'][$GLOBALS['chassi']]??[]):($catalogo['itens'][$editar]??[]);
    $precos=$anterior['precos']??[];
    if (!$chassi && isset($anterior['grupo']) && $anterior['grupo']!==$grupo) $precos=[];
    $faixas=$_POST['taxas'][$tipoPreco]??[];
    $vazios=is_array($faixas) && count($faixas)===4 && count(array_filter($faixas,fn($v)=>is_string($v)&&trim($v)===''))===4;
    $precos[$tipoPreco]=$vazios?[]:lerFaixas($faixas,'o tipo selecionado');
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
    if (!isset($catalogo['tipos'][$tipoPreco])) $tipoPreco=(int)array_key_first($catalogo['tipos']);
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
        header('Location: precos.php?tipo='.$tipoPreco, true, 303);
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
    <fieldset class="border border-gray-200 dark:border-gray-700 rounded-lg p-4 my-4">
        <legend class="text-sm font-semibold px-1"><?= h($titulo) ?></legend>
        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
            <?php foreach (PRE_ORC_FAIXAS as $i => $faixa):
                $editado = is_array($editados) ? ($editados[$i] ?? null) : null;
                $valor = is_string($editado) ? $editado : (isset($valores[$i]) ? number_format($valores[$i] / 100, 2, ',', '') : '');
            ?>
            <div>
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1" for="<?= h($id) ?>-<?= $i ?>">Faixa <?= $i + 1 ?><small class="block text-xs text-gray-500 dark:text-gray-400"><?= h($faixa) ?></small></label>
                <input class="w-full px-3 py-2 text-sm border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 dark:text-white focus:outline-none focus:ring-2 focus:ring-blue-500" id="<?= h($id) ?>-<?= $i ?>" name="<?= h($prefixo) ?>[<?= $i ?>]" inputmode="decimal" maxlength="10" value="<?= h($valor) ?>" <?= $obrigatorio ? 'required' : '' ?>>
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
$pageTitle = 'Preços do Pré-orçamento';
require_once __DIR__ . '/../layout/header.php';
?>
<div class="flex flex-wrap items-center justify-between gap-3 mb-6">
    <div>
        <h2 class="text-xl font-semibold text-gray-800 dark:text-white">Preços do Pré-orçamento</h2>
        <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">Gerencie a tabela de preços, chassis, materiais, serviços e frete.</p>
    </div>
    <a href="<?= APP_URL ?>/orcamento/" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-2 bg-blue-600 hover:bg-blue-700 text-white text-sm font-medium px-4 py-2 rounded-lg">
        <i class="fas fa-external-link-alt" aria-hidden="true"></i> Simulador
        <span class="sr-only">(abre em nova aba)</span>
    </a>
</div>
<?php if ($catalogo && !$editandoTabela && $destino===''): ?>
<form method="get" class="mb-5 flex flex-wrap items-center gap-3">
    <?php if ($editar!==''): ?><input type="hidden" name="editar" value="<?= h($editar) ?>"><?php endif; ?>
    <?php if ($chassi!==''): ?><input type="hidden" name="chassi" value="<?= h($chassi) ?>"><?php endif; ?>
    <label for="tipo-preco" class="text-sm font-medium">Preços do tipo de módulo</label>
    <select id="tipo-preco" name="tipo" class="rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 px-3 py-2 text-sm">
    <?php foreach ($catalogo['tipos'] as $tid=>$t): ?><option value="<?= $tid ?>" <?= $tid===$tipoPreco?'selected':'' ?>><?= h($t['nome']) ?><?= $t['ativo']?'':' (inativo)' ?></option><?php endforeach; ?>
    </select><button class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-lg text-sm">Selecionar</button>
    <p class="text-sm text-gray-500 dark:text-gray-400">Cada componente exige as quatro faixas para aparecer neste tipo. Deixe todas vazias para indisponibilizá-lo.</p>
</form>
<?php endif; ?>
    <?php if ($salvo): ?><p class="mb-4 p-4 rounded-lg bg-green-50 dark:bg-green-900/30 text-green-700 dark:text-green-300 text-sm" role="status">Catálogo salvo.</p><?php endif; ?>
    <?php if ($erro): ?><p class="mb-4 p-4 rounded-lg bg-red-50 dark:bg-red-900/30 text-red-700 dark:text-red-300 text-sm" role="alert"><?= h($erro) ?></p><?php endif; ?>
    <?php if ($catalogo && $emEdicao): ?>
    <form method="post" class="space-y-4 pb-6">
        <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
        <input type="hidden" name="versao" value="<?= $catalogo['versao'] ?>">
        <section class="bg-white dark:bg-gray-800 rounded-xl shadow-sm p-4 lg:p-6 space-y-4">
        <?php if ($editandoTabela): ?>
            <h2 class="text-lg font-semibold text-gray-800 dark:text-white">Identificação da tabela de preços</h2>
            <p>Use um nome como 11-2026. Ele aparecerá nos pré-orçamentos salvos a partir desta alteração.</p>
            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1" for="nome-tabela">Nome da tabela</label>
            <input class="w-full px-3 py-2 text-sm border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 dark:text-white focus:outline-none focus:ring-2 focus:ring-blue-500" id="nome-tabela" name="nome_tabela" required maxlength="60" value="<?= h(is_string($entrada['nome_tabela'] ?? null) ? $entrada['nome_tabela'] : $catalogo['nome_tabela']) ?>">
        <?php elseif ($destino !== ''):
            $frete = $catalogo['fretes'][$destino] ?? ['tipo' => 'padrao', 'precos' => null];
            $tipos = in_array($destino, ['SC', 'outros'], true) ? PRE_ORC_FRETES : ['padrao' => 'Usar regra dos demais estados'] + PRE_ORC_FRETES;
        ?>
            <h2 class="text-lg font-semibold text-gray-800 dark:text-white">Frete · <?= h($locais[$destino]) ?></h2>
            <p>Preencha o valor em reais nas quatro faixas para frete por módulo ou por entrega.</p>
            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1" for="tipo">Modalidade</label>
            <select class="w-full px-3 py-2 text-sm border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 dark:text-white focus:outline-none focus:ring-2 focus:ring-blue-500" id="tipo" name="tipo">
                <?php foreach ($tipos as $codigo => $rotulo): ?>
                <option value="<?= $codigo ?>" <?= ($entrada['tipo'] ?? $frete['tipo']) === $codigo ? 'selected' : '' ?>><?= h($rotulo) ?></option>
                <?php endforeach; ?>
            </select>
            <?php mostrarFaixas('frete', 'Preços do frete (R$)', $frete['precos'], $entrada['frete'] ?? null, false); ?>
        <?php else: ?>
            <h2 class="text-lg font-semibold text-gray-800 dark:text-white"><?= $editandoChassi ? ($chassi === 'novo' ? 'Novo chassi' : 'Editar chassi') : ($editar === 'novo' ? 'Novo item' : 'Editar item') ?></h2>
            <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1" for="nome"><?= $editandoChassi ? 'Nome do chassi' : 'Nome do item' ?></label>
                    <input class="w-full px-3 py-2 text-sm border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 dark:text-white focus:outline-none focus:ring-2 focus:ring-blue-500" id="nome" name="nome" required maxlength="160" <?= $editandoChassi ? 'placeholder="Ex.: Chassi 3 mm"' : '' ?> value="<?= h(is_string($entrada['nome'] ?? null) ? $entrada['nome'] : $item['nome']) ?>">
                </div>
                <?php if (!$editandoChassi): ?>
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1" for="grupo">Categoria e unidade de preço</label>
                    <select class="w-full px-3 py-2 text-sm border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 dark:text-white focus:outline-none focus:ring-2 focus:ring-blue-500" id="grupo" name="grupo">
                        <?php foreach ($catalogo['categorias'] as $codigo => $categoria): ?>
                        <option value="<?= h($codigo) ?>" <?= ($entrada['grupo'] ?? $item['grupo']) === $codigo ? 'selected' : '' ?>><?= h($categoria['nome'].' · '.$catalogo['unidades'][$categoria['unidade']]['nome']) ?><?= $categoria['ativo']?'':' (inativa)' ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>
            </div>
            <label class="flex items-center gap-2 text-sm"><input class="w-4 h-4 rounded border-gray-300 text-blue-600 focus:ring-blue-500" type="checkbox" name="ativo" <?= ($entrada ? isset($entrada['ativo']) : $item['ativo']) ? 'checked' : '' ?>> Disponível no simulador</label>
            <p>Informe os valores em reais, sem separador de milhares. Para editar outro tipo, use o seletor acima. Ao trocar a categoria deste item, os preços dos outros tipos precisarão ser preenchidos novamente.</p>
            <?php mostrarFaixas("taxas[$tipoPreco]", $catalogo['tipos'][$tipoPreco]['nome'], $item['precos'][$tipoPreco] ?? null, $entrada['taxas'][$tipoPreco] ?? null, false); ?>
        <?php endif; ?>
        </section>
        <button type="submit" class="inline-flex items-center justify-center bg-blue-600 hover:bg-blue-700 text-white text-sm font-medium px-4 py-2 rounded-lg">Salvar</button>
        <a class="inline-block ml-3 text-sm text-blue-600 dark:text-blue-400 hover:underline" href="precos.php?tipo=<?= $tipoPreco ?>">Voltar ao catálogo</a>
    </form>
    <?php elseif ($catalogo): ?>
    <div class="space-y-4 pb-6">
        <section class="bg-white dark:bg-gray-800 rounded-xl shadow-sm p-4 lg:p-6 space-y-4">
            <div class="flex flex-wrap justify-between items-center gap-3">
                <h2 class="text-lg font-semibold text-gray-800 dark:text-white">Tabela de preços</h2>
                <a class="inline-flex items-center justify-center bg-blue-600 hover:bg-blue-700 text-white text-sm font-medium px-4 py-2 rounded-lg" href="?editar=tabela">Alterar nome</a>
            </div>
            <strong><?= h($catalogo['nome_tabela']) ?></strong>
        </section>
        <section class="bg-white dark:bg-gray-800 rounded-xl shadow-sm p-4 lg:p-6 space-y-4">
            <div class="flex flex-wrap justify-between items-center gap-3">
                <h2 class="text-lg font-semibold text-gray-800 dark:text-white">Chassis</h2>
                <a class="inline-flex items-center justify-center bg-blue-600 hover:bg-blue-700 text-white text-sm font-medium px-4 py-2 rounded-lg" href="?tipo=<?= $tipoPreco ?>&amp;chassi=novo">Adicionar chassi</a>
            </div>
            <p>Cada modelo exige um chassi. Os preços são por módulo.</p>
            <ul class="divide-y divide-gray-200 dark:divide-gray-700">
                <?php foreach ($catalogo['chassis'] as $id => $opcao): ?>
                <li class="flex flex-wrap items-center justify-between gap-2 py-3 text-sm"><a class="text-blue-600 dark:text-blue-400 hover:underline" href="?tipo=<?= $tipoPreco ?>&amp;chassi=<?= h((string) $id) ?>"><?= h($opcao['nome']) ?></a><span class="text-gray-500 dark:text-gray-400"><?= $opcao['ativo'] ? (preOrcPrecosCompletos($opcao,$tipoPreco)?'Disponível':'Preços pendentes neste tipo') : 'Inativo' ?></span></li>
                <?php endforeach; ?>
            </ul>
        </section>
        <section class="bg-white dark:bg-gray-800 rounded-xl shadow-sm p-4 lg:p-6 space-y-4">
            <div class="flex flex-wrap justify-between items-center gap-3">
                <h2 class="text-lg font-semibold text-gray-800 dark:text-white">Materiais e serviços</h2>
                <a class="inline-flex items-center justify-center bg-blue-600 hover:bg-blue-700 text-white text-sm font-medium px-4 py-2 rounded-lg" href="?tipo=<?= $tipoPreco ?>&amp;editar=novo">Adicionar item</a>
            </div>
            <ul class="divide-y divide-gray-200 dark:divide-gray-700">
                <?php foreach ($catalogo['categorias'] as $grupo => $categoria): $nome=$categoria['nome']; ?>
                    <?php foreach ($catalogo['itens'] as $id => $opcao): ?>
                        <?php if ($opcao['grupo'] !== $grupo) continue; ?>
                        <li class="flex flex-wrap items-center justify-between gap-2 py-3 text-sm"><a class="text-blue-600 dark:text-blue-400 hover:underline" href="?tipo=<?= $tipoPreco ?>&amp;editar=<?= h((string) $id) ?>"><?= h($opcao['nome']) ?></a><span class="text-gray-500 dark:text-gray-400"><?= h($nome) ?><?= !$opcao['ativo'] ? ' · Inativo' : (preOrcPrecosCompletos($opcao,$tipoPreco)?'':' · Preços pendentes neste tipo') ?></span></li>
                    <?php endforeach; ?>
                <?php endforeach; ?>
            </ul>
        </section>
        <section class="bg-white dark:bg-gray-800 rounded-xl shadow-sm p-4 lg:p-6 space-y-4">
            <h2 class="text-lg font-semibold text-gray-800 dark:text-white">Frete</h2>
            <ul class="flex flex-wrap gap-2">
                <?php foreach ($locais as $codigo => $nome): ?>
                <li class="flex flex-wrap items-center justify-between gap-2 py-3 text-sm"><a class="text-blue-600 dark:text-blue-400 hover:underline" href="?frete=<?= $codigo ?>"><?= h($nome) ?></a></li>
                <?php endforeach; ?>
            </ul>
        </section>
    </div>
    <?php endif; ?>
<?php require_once __DIR__ . '/../layout/footer.php'; ?>
