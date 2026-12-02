<?php

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
requireLogin();
header('Cache-Control: no-store');

function preOrcListar(PDO $pdo, string $consulta, string $contagem): array
{
    $porPagina = 25;
    $total = (int) $pdo->query($contagem)->fetchColumn();
    $paginas = max(1, (int) ceil($total / $porPagina));
    $pagina = filter_input(INPUT_GET, 'pagina', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $pagina = min($pagina ?: 1, $paginas);
    $offset = ($pagina - 1) * $porPagina;
    $registros = $pdo->query("$consulta LIMIT $porPagina OFFSET $offset")->fetchAll();
    return compact('registros', 'total', 'pagina', 'paginas');
}

function preOrcPaginacao(array $lista, string $rotulo, array $parametros = []): void
{
    $pagina = $lista['pagina'];
    $paginas = $lista['paginas'];
    ?>
    <nav class="flex flex-wrap items-center justify-between gap-3 px-4 py-3 border-t border-gray-200 dark:border-gray-700 text-sm" aria-label="<?= h($rotulo) ?>">
        <p class="text-gray-500 dark:text-gray-400"><?= $lista['total'] ?> <?= $lista['total'] === 1 ? 'registro' : 'registros' ?></p>
        <?php if ($paginas > 1): ?>
        <div class="flex items-center gap-3">
            <?php if ($pagina > 1): ?><a class="text-blue-700 dark:text-blue-300 hover:underline" rel="prev" href="?<?= h(http_build_query(array_replace($parametros,['pagina'=>$pagina-1]))) ?>">Anterior</a><?php endif; ?>
            <span>Página <?= $pagina ?> de <?= $paginas ?></span>
            <?php if ($pagina < $paginas): ?><a class="text-blue-700 dark:text-blue-300 hover:underline" rel="next" href="?<?= h(http_build_query(array_replace($parametros,['pagina'=>$pagina+1]))) ?>">Próxima</a><?php endif; ?>
        </div>
        <?php endif; ?>
    </nav>
    <?php
}
