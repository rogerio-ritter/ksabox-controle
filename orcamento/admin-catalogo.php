<?php
require_once __DIR__.'/catalogo.php';
require_once __DIR__.'/../includes/auth.php';
requireAdmin();
$secoes=['tipos'=>['Tipos de Módulo','pre_orcamento_tipos_modulo'],'categorias'=>['Categorias do Pré-orçamento','pre_orcamento_categorias'],'unidades'=>['Unidades de Preço','pre_orcamento_unidades_preco']];
if (!isset($secao,$secoes[$secao])) { http_response_code(404); exit; }
[$pageTitle,$tabela]=$secoes[$secao];
$pdo=db(true);
$_SESSION['modulos_csrf'] ??= bin2hex(random_bytes(32));
$csrf=$_SESSION['modulos_csrf'];
$erro=null;
$id=is_string($_GET['id'] ?? null)?$_GET['id']:'';
$novo=isset($_GET['novo']);
try { $c=carregarCatalogoPreOrcamento($pdo); if (!$c) throw new RuntimeException('Catálogo ausente.'); }
catch (Throwable $e) {
    error_log((string)$e); http_response_code(503);
    require __DIR__.'/../layout/header.php';
    echo '<p role="alert" class="bg-white dark:bg-gray-800 rounded-xl p-5">O catálogo precisa ser atualizado. <a class="text-blue-600 dark:text-blue-400 underline" href="migracao.php">Abrir atualização do pré-orçamento</a></p>';
    require __DIR__.'/../layout/footer.php'; return;
}
$colecao=['tipos'=>'tipos','categorias'=>'categorias','unidades'=>'unidades'][$secao];
$registro=$id!=='' ? ($c[$colecao][$id] ?? null) : null;
if ($id!=='' && !$registro) { http_response_code(404); $erro='Registro não encontrado.'; }
$campo='w-full rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 px-3 py-2 text-sm focus:ring-2 focus:ring-blue-500';
$botao='inline-flex items-center gap-2 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-sm font-medium px-4 py-2';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    try {
        if (!is_string($_POST['csrf']??null) || !hash_equals($csrf,$_POST['csrf'])) throw new InvalidArgumentException('Sessão inválida. Recarregue a página.');
        if (!$novo && !$registro) throw new InvalidArgumentException('Registro não encontrado.');
        $nome=is_string($_POST['nome']??null)?trim($_POST['nome']):'';
        if (!preg_match('/\A[^\p{C}]{1,100}\z/u',$nome)) throw new InvalidArgumentException('Informe um nome de até 100 caracteres.');
        $ativo=isset($_POST['ativo'])?1:0;
        $ordem=filter_var($_POST['ordem']??0,FILTER_VALIDATE_INT);
        if ($ordem===false || abs($ordem)>100000) throw new InvalidArgumentException('Informe uma ordem válida.');
        $dados=['nome'=>$nome,'ativo'=>$ativo];
        if ($secao==='tipos') {
            foreach (['piso','parede'] as $area) {
                $valor=valorPreOrcamento($_POST[$area]??null,'a área de '.$area);
                if ($valor<=0 || $valor>100000000) throw new InvalidArgumentException('Informe áreas positivas de até 1.000.000 m².');
                $dados[$area]=$valor;
            }
            $dados['ordem']=$ordem;
        } elseif ($secao==='categorias') {
            if (!is_string($_POST['unidade']??null) || !isset($c['unidades'][$_POST['unidade']])) throw new InvalidArgumentException('Selecione uma unidade de preço.');
            if (!in_array($_POST['selecao']??null,['unica','multipla'],true)) throw new InvalidArgumentException('Selecione o modo de seleção.');
            $dados+=['unidade_id'=>$_POST['unidade'],'selecao'=>$_POST['selecao'],'ordem'=>$ordem];
        } else {
            $sigla=is_string($_POST['sigla']??null)?trim($_POST['sigla']):'';
            if (!preg_match('/\A[^\p{C}]{1,20}\z/u',$sigla)) throw new InvalidArgumentException('Informe uma sigla de até 20 caracteres.');
            if (!in_array($_POST['base']??null,['modulo','piso','parede'],true)) throw new InvalidArgumentException('Selecione uma base de cálculo.');
            $dados+=['sigla'=>$sigla,'base'=>$_POST['base']];
        }
        $mudouBase=$registro && (($secao==='unidades' && $registro['base']!==$dados['base']) || ($secao==='categorias' && $registro['unidade']!==$dados['unidade_id']));
        if ($mudouBase && !isset($_POST['confirmar_base'])) throw new InvalidArgumentException('Confirme a revisão de preços para alterar a unidade/base.');
        $pdo->beginTransaction();
        $versao=(int)$pdo->query('SELECT versao FROM pre_orcamento_catalogo WHERE id=1 FOR UPDATE')->fetchColumn();
        if ((string)$versao!==($_POST['versao']??'')) throw new InvalidArgumentException('O catálogo mudou. Recarregue a página antes de salvar.');
        if ($novo) {
            if ($secao!=='tipos') $dados=['id'=>bin2hex(random_bytes(12))]+$dados;
            $campos=array_keys($dados);
            $pdo->prepare('INSERT INTO '.$tabela.' ('.implode(',',$campos).') VALUES ('.implode(',',array_fill(0,count($campos),'?')).')')->execute(array_values($dados));
        } else {
            $sets=array_map(fn($k)=>$k.'=?',array_keys($dados));
            $pdo->prepare('UPDATE '.$tabela.' SET '.implode(',',$sets).' WHERE id=?')->execute([...array_values($dados),$id]);
        }
        if ($mudouBase) {
            $where=$secao==='categorias'?'c.id=?':'c.unidade_id=?';
            $pdo->prepare('DELETE p FROM pre_orcamento_item_precos p JOIN pre_orcamento_itens i ON i.id=p.componente_id JOIN pre_orcamento_categorias c ON c.id=i.categoria_id WHERE '.$where)->execute([$id]);
        }
        $pdo->exec('UPDATE pre_orcamento_catalogo SET versao=versao+1 WHERE id=1');
        $pdo->commit();
        $_SESSION['catalogo_aviso']=$mudouBase?'Cadastro salvo. Preencha novamente os preços dos itens afetados.':'Cadastro salvo.';
        header('Location: '.$secao.'.php',true,303); exit;
    } catch (InvalidArgumentException $e) { if ($pdo->inTransaction()) $pdo->rollBack(); $erro=$e->getMessage(); http_response_code(422); }
    catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); error_log((string)$e); $erro='Não foi possível salvar o cadastro.'; http_response_code(503); }
}
$form=$_SERVER['REQUEST_METHOD']==='POST'?$_POST:($registro??[]);
if ($_SERVER['REQUEST_METHOD']!=='POST' && $secao==='tipos') foreach (['piso','parede'] as $k) if (isset($form[$k])) $form[$k]=number_format($form[$k]/100,2,',','');
$status=is_string($_GET['status']??null)?$_GET['status']:'';
require __DIR__.'/../layout/header.php';
?>
<div class="flex flex-wrap justify-between items-center gap-3 mb-6">
<div><h2 class="text-xl font-semibold"><?= h($pageTitle) ?></h2><p class="text-sm text-gray-500 dark:text-gray-400 mt-1">Cadastros inativos ficam disponíveis no histórico e não aparecem em novas configurações.</p></div>
<a class="<?= $botao ?>" href="?novo=1"><i class="fas fa-plus"></i> Adicionar</a></div>
<?php if ($erro): ?><p class="mb-4 bg-red-50 dark:bg-red-900/30 text-red-700 dark:text-red-300 rounded-lg p-4" role="alert"><?= h($erro) ?></p><?php endif; ?>
<?php if (isset($_SESSION['catalogo_aviso'])): ?><p class="mb-4 bg-green-50 dark:bg-green-900/30 text-green-700 dark:text-green-300 rounded-lg p-4" role="status"><?= h($_SESSION['catalogo_aviso']) ?></p><?php unset($_SESSION['catalogo_aviso']); endif; ?>
<?php if ($novo || $registro): ?>
<form method="post" class="bg-white dark:bg-gray-800 rounded-xl shadow-sm p-5 space-y-4 mb-6">
<input type="hidden" name="csrf" value="<?= h($csrf) ?>"><input type="hidden" name="versao" value="<?= $c['versao'] ?>">
<h3 class="font-semibold"><?= $novo?'Novo cadastro':'Editar cadastro' ?></h3>
<div><label class="block text-sm mb-1" for="nome">Nome</label><input class="<?= $campo ?>" id="nome" name="nome" required maxlength="100" value="<?= h($form['nome']??'') ?>"></div>
<?php if ($secao==='tipos'): ?>
<div class="grid sm:grid-cols-2 gap-4"><?php foreach (['piso'=>'Área de piso (m²)','parede'=>'Área de parede (m²)'] as $k=>$rotulo): ?>
<div><label class="block text-sm mb-1" for="<?= $k ?>"><?= $rotulo ?></label><input class="<?= $campo ?>" id="<?= $k ?>" name="<?= $k ?>" inputmode="decimal" required value="<?= h($form[$k]??'') ?>"></div>
<?php endforeach; ?></div>
<p class="text-sm text-gray-500 dark:text-gray-400">Depois de cadastrar um tipo, informe seus preços em Preços do Pré-orçamento. Só aparecerá no simulador quando tiver um chassi ativo com as quatro faixas preenchidas.</p>
<?php elseif ($secao==='categorias'): ?>
<div><label class="block text-sm mb-1" for="unidade">Unidade de preço</label><select class="<?= $campo ?>" id="unidade" name="unidade" required><option value="">Selecione</option>
<?php foreach ($c['unidades'] as $uid=>$u): ?><option value="<?= h($uid) ?>" <?= ($form['unidade']??'')===$uid?'selected':'' ?>><?= h($u['nome']) ?><?= $u['ativo']?'':' (inativa)' ?></option><?php endforeach; ?></select></div>
<div><label class="block text-sm mb-1" for="selecao">Seleção de componentes</label><select class="<?= $campo ?>" id="selecao" name="selecao"><option value="unica">Uma opção</option><option value="multipla" <?= ($form['selecao']??'')==='multipla'?'selected':'' ?>>Várias opções</option></select></div>
<?php else: ?>
<div><label class="block text-sm mb-1" for="sigla">Sigla</label><input class="<?= $campo ?>" id="sigla" name="sigla" required maxlength="20" value="<?= h($form['sigla']??'') ?>"></div>
<div><label class="block text-sm mb-1" for="base">Base de cálculo</label><select class="<?= $campo ?>" id="base" name="base"><?php foreach (['modulo'=>'Por módulo','piso'=>'Por m² de piso','parede'=>'Por m² de parede'] as $k=>$nome): ?><option value="<?= $k ?>" <?= ($form['base']??'')===$k?'selected':'' ?>><?= $nome ?></option><?php endforeach; ?></select></div>
<?php endif; ?>
<?php if ($secao!=='unidades'): ?><div><label class="block text-sm mb-1" for="ordem">Ordem de exibição</label><input class="<?= $campo ?>" id="ordem" name="ordem" type="number" min="-100000" max="100000" value="<?= h((string)($form['ordem']??0)) ?>"></div><?php endif; ?>
<label class="flex items-center gap-2"><input type="checkbox" name="ativo" <?= (!empty($form['ativo']) || ($novo && $_SERVER['REQUEST_METHOD']!=='POST' && $secao!=='tipos'))?'checked':'' ?>> Ativo</label>
<?php if (!$novo && $secao!=='tipos'): ?><label class="flex items-start gap-2 text-sm text-amber-700 dark:text-amber-300"><input type="checkbox" name="confirmar_base"> Se eu alterar a unidade/base, confirmo que os preços afetados serão retirados do simulador até serem preenchidos novamente.</label><?php endif; ?>
<div class="flex gap-4 items-center"><button class="<?= $botao ?>" type="submit">Salvar</button><a class="text-blue-600 dark:text-blue-400" href="<?= $secao ?>.php">Cancelar</a></div>
</form>
<?php endif; ?>
<div class="bg-white dark:bg-gray-800 rounded-xl shadow-sm overflow-hidden">
<form method="get" class="p-4 border-b border-gray-200 dark:border-gray-700 flex gap-3 items-center"><label for="status">Exibir</label><select class="<?= $campo ?> max-w-xs" id="status" name="status"><option value="">Todos</option><option value="ativo" <?= $status==='ativo'?'selected':'' ?>>Ativos</option><option value="inativo" <?= $status==='inativo'?'selected':'' ?>>Inativos</option></select><button class="<?= $botao ?>">Filtrar</button></form>
<div class="overflow-x-auto"><table class="w-full text-sm text-left"><thead class="bg-gray-50 dark:bg-gray-700 text-gray-500 dark:text-gray-300"><tr><th class="p-4">Nome</th><th class="p-4">Detalhes</th><th class="p-4">Situação</th><th class="p-4">Ações</th></tr></thead><tbody class="divide-y divide-gray-200 dark:divide-gray-700">
<?php foreach ($c[$colecao] as $rid=>$r): if (($status==='ativo'&&!$r['ativo'])||($status==='inativo'&&$r['ativo'])) continue; ?>
<tr><td class="p-4 font-medium"><?= h($r['nome']) ?></td><td class="p-4"><?php if ($secao==='tipos'): ?><?= preOrcArea($r['piso']/100) ?> m² de piso · <?= preOrcArea($r['parede']/100) ?> m² de parede<?php if ($r['ativo']&&!isset(preOrcCatalogoDisponivel($c)['tipos'][$rid])): ?><span class="block text-amber-600 dark:text-amber-300">Pendente: cadastrar preços de um chassi ativo</span><?php endif; ?><?php elseif ($secao==='categorias'): ?><?= h($c['unidades'][$r['unidade']]['nome']) ?> · <?= $r['selecao']==='unica'?'Uma opção':'Várias opções' ?><?php else: ?><?= h($r['sigla']) ?> · <?= h(['modulo'=>'Por módulo','piso'=>'Por m² de piso','parede'=>'Por m² de parede'][$r['base']]) ?><?php endif; ?></td><td class="p-4"><?= $r['ativo']?'Ativo':'Inativo' ?></td><td class="p-4"><a class="text-blue-600 dark:text-blue-400 hover:underline" href="?id=<?= h((string)$rid) ?>">Editar</a></td></tr>
<?php endforeach; ?></tbody></table></div></div>
<?php require __DIR__.'/../layout/footer.php'; ?>
