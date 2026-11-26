<?php

require_once __DIR__ . '/painel.php';

$lista = null;
try {
    $lista = preOrcListar(
        db(true),
        'SELECT nome, email, telefone FROM pre_orcamento_contatos ORDER BY id DESC',
        'SELECT COUNT(*) FROM pre_orcamento_contatos'
    );
} catch (PDOException $e) {
    error_log('Cadastros do pré-orçamento: ' . $e->getMessage());
    http_response_code(503);
}

$pageTitle = 'Cadastros do Pré-orçamento';
require_once __DIR__ . '/../layout/header.php';
?>
<h2 class="mb-4 text-xl font-semibold">Pessoas cadastradas no pré-orçamento</h2>

<?php if ($lista === null): ?>
<p class="rounded-xl bg-white dark:bg-gray-800 p-4 text-sm" role="alert">Não foi possível carregar os cadastros. Tente novamente mais tarde.</p>
<?php else: ?>
<div class="rounded-xl shadow-sm bg-white dark:bg-gray-800">
    <div class="overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead class="bg-gray-50 dark:bg-gray-700 text-gray-600 dark:text-gray-300">
                <tr>
                    <th scope="col" class="px-4 py-3">Nome</th>
                    <th scope="col" class="px-4 py-3">E-mail</th>
                    <th scope="col" class="px-4 py-3">Telefone</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                <?php if (!$lista['registros']): ?>
                <tr><td colspan="3" class="p-6 text-center text-gray-500 dark:text-gray-400">Nenhuma pessoa cadastrada.</td></tr>
                <?php endif; ?>
                <?php foreach ($lista['registros'] as $contato): ?>
                <tr>
                    <th scope="row" class="px-4 py-3 font-medium"><?= h($contato['nome']) ?></th>
                    <td class="px-4 py-3"><?= h($contato['email']) ?></td>
                    <td class="px-4 py-3 whitespace-nowrap"><?= h($contato['telefone']) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php preOrcPaginacao($lista, 'Páginas de cadastros'); ?>
</div>
<?php endif; ?>
<?php require_once __DIR__ . '/../layout/footer.php'; ?>
