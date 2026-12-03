<?php
require_once __DIR__.'/../orcamento/catalogo.php';
require_once __DIR__.'/../includes/auth.php';
requirePreOrcamentoInterno();
header('Cache-Control: no-store');
$erro=false; $registros=[]; $porPagina=25;
$pagina=filter_input(INPUT_GET,'pagina',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:1;
try {
    $pdo=db(true);
    $total=(int)$pdo->query('SELECT COUNT(*) FROM pre_orcamento_contatos')->fetchColumn();
    $paginas=max(1,(int)ceil($total/$porPagina)); $pagina=min($pagina,$paginas);
    $offset=($pagina-1)*$porPagina;
    $registros=$pdo->query('SELECT nome,email,telefone,cidade,uf,como_conheceu FROM pre_orcamento_contatos ORDER BY id DESC LIMIT '.$porPagina.' OFFSET '.$offset)->fetchAll();
} catch (PDOException $e) { error_log('Cadastros comerciais: '.$e->getMessage()); http_response_code(503); $erro=true; }
?>
<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Cadastros do Pré-orçamento | Ksabox</title><link rel="stylesheet" href="../orcamento/simulador.css?v=<?= filemtime(__DIR__.'/../orcamento/simulador.css') ?>"></head>
<body><main class="wrap">
<header class="intro"><h1>Cadastros do Pré-orçamento</h1><p>Consulte os contatos, a localização e como conheceram a Ksabox.</p>
<nav class="identificado" aria-label="Área comercial"><a href="./">Novo orçamento</a><a href="orcamentos.php">Meus orçamentos</a><?php if (isAdmin()): ?><a href="<?= APP_URL ?>/dashboard.php">Painel</a><?php endif; ?><a href="../logout.php">Sair</a></nav></header>
<section class="panel faixas">
<?php if ($erro): ?><p class="notice" role="alert">Não foi possível carregar os cadastros. Tente novamente mais tarde.</p>
<?php elseif (!$registros): ?><p>Nenhuma pessoa cadastrada.</p>
<?php else: ?>
<div class="faixas-tabela contatos-comerciais"><table><thead><tr><th scope="col">Nome</th><th scope="col">E-mail</th><th scope="col">Telefone</th><th scope="col">Cidade</th><th scope="col">UF</th><th scope="col">Como conheceu a Ksabox</th></tr></thead><tbody>
<?php foreach ($registros as $contato): ?><tr><?php foreach (['nome','email','telefone','cidade','uf','como_conheceu'] as $campo): ?><td><?= h($contato[$campo]??'—') ?></td><?php endforeach; ?></tr><?php endforeach; ?>
</tbody></table></div>
<nav class="identificado" aria-label="Páginas de cadastros"><span><?= $total ?> registros · Página <?= $pagina ?> de <?= $paginas ?></span><?php if ($pagina>1): ?><a rel="prev" href="?pagina=<?= $pagina-1 ?>">Anterior</a><?php endif; ?><?php if ($pagina<$paginas): ?><a rel="next" href="?pagina=<?= $pagina+1 ?>">Próxima</a><?php endif; ?></nav>
<?php endif; ?></section></main></body></html>
