<?php
// Entrada autenticada para hospedagens que publicam por FTP e não oferecem CLI.
require_once __DIR__.'/../includes/auth.php';
require_once __DIR__.'/../includes/functions.php';
requireAdmin();
require_once __DIR__.'/migrar-modulos.php';
require_once __DIR__.'/migrar-contatos.php';
$_SESSION['migracao_modulos_csrf'] ??= bin2hex(random_bytes(32));
$erro=null; $sucesso=false;
if ($_SERVER['REQUEST_METHOD']==='POST') {
    try {
        if (!is_string($_POST['csrf']??null)||!hash_equals($_SESSION['migracao_modulos_csrf'],$_POST['csrf'])) throw new RuntimeException('Sessão inválida. Recarregue a página.');
        if (($_POST['backup']??'')!=='1') throw new RuntimeException('Confirme que o backup do banco foi realizado.');
        $pdo=db(true);
        $pdo->exec(file_get_contents(__DIR__.'/../docs/instalar-pre-orcamento.sql'));
        $pdo->exec(file_get_contents(__DIR__.'/../docs/instalar-orcamento-comercial.sql'));
        preOrcMigrarModulos($pdo);
        preOrcMigrarContatos($pdo);
        $sucesso=true;
    } catch (Throwable $e) { error_log((string)$e); $erro='Não foi possível concluir: '.$e->getMessage(); http_response_code(422); }
}
$pageTitle='Atualização do Pré-orçamento';
require __DIR__.'/../layout/header.php';
?>
<section class="bg-white dark:bg-gray-800 rounded-xl shadow-sm p-6 max-w-2xl space-y-4">
<h2 class="text-xl font-semibold">Atualizar os cadastros de módulos</h2>
<?php if ($sucesso): ?><p class="text-green-700 dark:text-green-300" role="status">Migração concluída. Os preços existentes foram preservados.</p><a class="text-blue-600 dark:text-blue-400" href="precos.php">Abrir Preços do Pré-orçamento</a>
<?php else: ?>
<p>Esta atualização cria os cadastros de tipos de módulo, categorias e unidades de preço e importa o catálogo atual. Pode ser repetida sem sobrescrever os cadastros já migrados.</p>
<?php if ($erro): ?><p class="text-red-700 dark:text-red-300" role="alert"><?= h($erro) ?></p><?php endif; ?>
<form method="post" class="space-y-4"><input type="hidden" name="csrf" value="<?= h($_SESSION['migracao_modulos_csrf']) ?>">
<label class="flex gap-2"><input type="checkbox" name="backup" value="1" required> Já fiz um backup completo do banco do servidor.</label>
<button class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg" type="submit">Executar atualização</button></form>
<?php endif; ?></section>
<?php require __DIR__.'/../layout/footer.php'; ?>
