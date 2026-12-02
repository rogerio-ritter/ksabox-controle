<?php

require_once __DIR__ . '/painel.php';
require_once __DIR__ . '/propostas.php';
$comercial=($_GET['origem']??'')==='comercial';
if ($comercial) requireAdmin();
$origem=$comercial?'comercial':'publico';
$tabela=$comercial?'pre_orcamento_propostas_comerciais':'pre_orcamento_propostas';

$detalhar = isset($_GET['id']);
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$pagina = filter_input(INPUT_GET, 'pagina', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$lista = null;
$proposta = null;
$erro = null;

try {
    $pdo = db(true);
    if ($detalhar) {
        $stmt = $pdo->prepare('SELECT id, dados, total_centavos, criado_em, email_enviado_em FROM '.$tabela.' WHERE id = ?');
        $stmt->execute([$id ?: 0]);
        $proposta = $stmt->fetch();
        if (!$proposta) {
            http_response_code(404);
            $erro = 'Pré-orçamento não encontrado.';
        } else {
            $dados = json_decode($proposta['dados'], true, 512, JSON_THROW_ON_ERROR);
        }
    } else {
        $lista = preOrcListar(
            $pdo,
            $comercial ? "SELECT p.id, JSON_UNQUOTE(JSON_EXTRACT(p.dados, '$.contato.nome')) AS nome,
                    p.total_centavos,p.criado_em,p.email_enviado_em,u.nome AS responsavel
             FROM pre_orcamento_propostas_comerciais p JOIN usuarios u ON u.id=p.usuario_id ORDER BY p.id DESC" :
            "SELECT p.id, COALESCE(JSON_UNQUOTE(JSON_EXTRACT(p.dados, '$.contato.nome')), c.nome) AS nome,
                    p.total_centavos, p.criado_em, p.email_enviado_em
             FROM pre_orcamento_propostas p JOIN pre_orcamento_contatos c ON c.id = p.contato_id
             ORDER BY p.id DESC",
            'SELECT COUNT(*) FROM '.$tabela
        );
    }
} catch (PDOException | JsonException $e) {
    error_log('Orçamentos do pré-orçamento: ' . $e->getMessage());
    http_response_code(503);
    $erro = 'Não foi possível carregar os orçamentos. Tente novamente mais tarde.';
}

$pageTitle = 'Orçamentos do Pré-orçamento';
require_once __DIR__ . '/../layout/header.php';
?>
<?php if (isAdmin()): ?>
<nav class="flex flex-wrap gap-4 mb-5 text-sm" aria-label="Origem dos pré-orçamentos">
    <a class="text-blue-600 dark:text-blue-400 hover:underline" href="?origem=publico" <?= !$comercial?'aria-current="page"':'' ?>>Clientes do site</a>
    <a class="text-blue-600 dark:text-blue-400 hover:underline" href="?origem=comercial" <?= $comercial?'aria-current="page"':'' ?>>Equipe comercial e administradores</a>
    <a class="text-blue-600 dark:text-blue-400 hover:underline" href="<?= APP_URL ?>/orcamento-comercial/" target="_blank" rel="noopener noreferrer">Novo pré-orçamento</a>
</nav>
<?php endif; ?>
<?php if ($detalhar): ?>
<div class="flex gap-4 mb-4 text-sm"><a class="text-blue-700 dark:text-blue-300 hover:underline" href="orcamentos.php?origem=<?= $origem ?>&amp;pagina=<?= $pagina?:1 ?>">Voltar aos orçamentos</a>
<?php if ($proposta): ?><a class="text-blue-700 dark:text-blue-300 hover:underline" href="pdf-painel.php?origem=<?= $origem ?>&amp;id=<?= (int)$proposta['id'] ?>" target="_blank" rel="noopener noreferrer">Visualizar PDF (nova aba)</a><?php endif; ?></div>
<?php endif; ?>

<?php if ($erro): ?>
<p class="rounded-xl bg-white dark:bg-gray-800 p-4 text-sm" role="alert"><?= h($erro) ?></p>
<?php elseif ($detalhar):
    $contato = $dados['contato'];
    $destino = $dados['destino'];
    $frete = $dados['frete'];
    $pendente = $destino !== '' && $frete === null;
?>
<section class="mb-4 rounded-xl shadow-sm bg-white dark:bg-gray-800 p-4">
    <h2 class="text-xl font-semibold mb-3"><?= h(preOrcNumero((int) $proposta['id'],$comercial)) ?></h2>
    <dl class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 text-sm">
        <div><dt class="text-gray-500 dark:text-gray-400">Nome</dt><dd><?= h($contato['nome']) ?></dd></div>
        <div><dt class="text-gray-500 dark:text-gray-400">E-mail</dt><dd class="break-all"><?= h($contato['email']) ?></dd></div>
        <div><dt class="text-gray-500 dark:text-gray-400">Telefone</dt><dd><?= h($contato['telefone']) ?></dd></div>
        <?php foreach (['cidade'=>'Cidade','uf'=>'UF','como_conheceu'=>'Como conheceu a Ksabox'] as $campo=>$rotulo): ?><div><dt class="text-gray-500 dark:text-gray-400"><?= $rotulo ?></dt><dd><?= h($contato[$campo]??'—') ?></dd></div><?php endforeach; ?>
        <div><dt class="text-gray-500 dark:text-gray-400">Salvo em</dt><dd><?= h(dateTimeBr($proposta['criado_em'])) ?></dd></div>
        <div><dt class="text-gray-500 dark:text-gray-400">Envio por e-mail</dt><dd><?= $proposta['email_enviado_em'] ? h(dateTimeBr($proposta['email_enviado_em'])) : 'Sem envio' ?></dd></div>
        <div><dt class="text-gray-500 dark:text-gray-400">Área do projeto</dt><dd><?= h(preOrcArea($dados['area'])) ?> m² · Faixa <?= (int) $dados['faixa'] ?></dd></div>
        <?php if (isset($dados['nome_tabela'])): ?>
        <div><dt class="text-gray-500 dark:text-gray-400">Tabela de preços</dt><dd><?= h($dados['nome_tabela']) ?></dd></div>
        <?php endif; ?>
    </dl>
</section>

<div class="grid gap-4 lg:grid-cols-2 mb-4">
    <?php foreach (preOrcModulosHistorico($dados) as $indice => $modulo): ?>
    <section class="rounded-xl shadow-sm bg-white dark:bg-gray-800 p-4">
        <h3 class="font-semibold mb-3"><?= $indice+1 ?>. <?= (int) $modulo['quantidade'] ?> × <?= h($modulo['nome_tipo']) ?></h3>
        <dl class="divide-y divide-gray-200 dark:divide-gray-700 text-sm">
            <?php foreach ($modulo['itens'] as $item): ?>
            <div class="flex justify-between gap-4 py-2">
                <dt><?= h($item['nome']) ?></dt>
                <dd class="whitespace-nowrap"><?= moneyBr($item['unitario'] / 100) ?></dd>
            </div>
            <?php endforeach; ?>
            <div class="flex justify-between gap-4 py-2 font-semibold">
                <dt>Total por módulo</dt>
                <dd class="whitespace-nowrap"><?= moneyBr($modulo['unitario'] / 100) ?></dd>
            </div>
            <div class="flex justify-between gap-4 py-2 font-semibold"><dt>Subtotal da configuração</dt><dd><?= moneyBr($modulo['unitario']*$modulo['quantidade']/100) ?></dd></div>
        </dl>
    </section>
    <?php endforeach; ?>
</div>

<dl class="rounded-xl shadow-sm bg-white dark:bg-gray-800 p-4 text-sm">
    <div class="flex justify-between gap-4 pb-2">
        <dt>Frete<?= $destino !== '' ? ' · ' . h($destino) : '' ?></dt>
        <dd><?= $destino === '' ? 'Sem frete' : ($pendente ? 'A cotar' : moneyBr($frete / 100)) ?></dd>
    </div>
    <div class="flex justify-between gap-4 pt-2 border-t border-gray-200 dark:border-gray-700 font-semibold">
        <dt><?= $pendente ? 'Subtotal sem frete' : 'Total estimado' ?></dt>
        <dd class="whitespace-nowrap"><?= moneyBr($proposta['total_centavos'] / 100) ?></dd>
    </div>
</dl>
<?php else: ?>
<div class="mb-6">
    <h2 class="text-xl font-semibold text-gray-800 dark:text-white">Orçamentos do Pré-orçamento</h2>
    <p class="text-sm text-gray-500 dark:text-gray-400 mt-1"><?= $comercial?'Propostas criadas pela equipe comercial e pelos administradores.':'Propostas criadas pelos clientes no site.' ?></p>
</div>
<div class="rounded-xl shadow-sm bg-white dark:bg-gray-800">
    <div class="overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead class="bg-gray-50 dark:bg-gray-700 text-gray-600 dark:text-gray-300">
                <tr>
                    <th scope="col" class="px-4 py-3">Número</th>
                    <th scope="col" class="px-4 py-3">Nome</th>
                    <th scope="col" class="px-4 py-3">Salvo em</th>
                    <th scope="col" class="px-4 py-3 text-right">Valor estimado</th>
                    <th scope="col" class="px-4 py-3">Envio por e-mail</th>
                    <?php if ($comercial): ?><th scope="col" class="px-4 py-3">Responsável</th><?php endif; ?>
                    <th scope="col" class="px-4 py-3">PDF</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                <?php if (!$lista['registros']): ?>
                <tr><td colspan="<?= $comercial?7:6 ?>" class="p-6 text-center text-gray-500 dark:text-gray-400">Nenhum pré-orçamento salvo.</td></tr>
                <?php endif; ?>
                <?php foreach ($lista['registros'] as $registro): ?>
                <tr>
                    <th scope="row" class="px-4 py-3 font-medium whitespace-nowrap">
                        <a class="text-blue-700 dark:text-blue-300 hover:underline" href="?origem=<?= $origem ?>&amp;id=<?= (int) $registro['id'] ?>&amp;pagina=<?= $lista['pagina'] ?>"><?= h(preOrcNumero((int) $registro['id'],$comercial)) ?></a>
                    </th>
                    <td class="px-4 py-3"><?= h($registro['nome']) ?></td>
                    <td class="px-4 py-3 whitespace-nowrap"><?= h(dateTimeBr($registro['criado_em'])) ?></td>
                    <td class="px-4 py-3 text-right whitespace-nowrap"><?= moneyBr($registro['total_centavos'] / 100) ?></td>
                    <td class="px-4 py-3 whitespace-nowrap"><?= $registro['email_enviado_em'] ? h(dateTimeBr($registro['email_enviado_em'])) : 'Sem envio' ?></td>
                    <?php if ($comercial): ?><td class="px-4 py-3"><?= h($registro['responsavel']) ?></td><?php endif; ?>
                    <td class="px-4 py-3"><a class="text-blue-600 dark:text-blue-400 hover:underline" href="pdf-painel.php?origem=<?= $origem ?>&amp;id=<?= (int)$registro['id'] ?>" target="_blank" rel="noopener noreferrer">PDF<span class="sr-only"> (nova aba)</span></a></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php preOrcPaginacao($lista, 'Páginas de orçamentos',['origem'=>$origem]); ?>
</div>
<?php endif; ?>
<?php require_once __DIR__ . '/../layout/footer.php'; ?>
