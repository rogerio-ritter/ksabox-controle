<?php
// Executar com PHP CLI, PDO MySQL e o banco local configurado. Dados de teste são revertidos.
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
ini_set('session.save_path', __DIR__.'/../tmp');
require __DIR__.'/../orcamento/propostas.php';
set_error_handler(function($nivel,$texto,$arquivo,$linha) { throw new ErrorException($texto,0,$nivel,$arquivo,$linha); });
$checks=0;
function verificar(bool $ok,string $mensagem): void { global $checks; if (!$ok) throw new RuntimeException($mensagem); $checks++; }
function rejeitar(callable $acao,string $mensagem): void { try { $acao(); } catch (PreOrcErro $e) { verificar(in_array($e->getCode(),[409,422],true),$mensagem); return; } throw new RuntimeException($mensagem); }
$pdo=db(true); $c=carregarCatalogoPreOrcamento($pdo);
$linha=fn($id,$tipo=18,$q=1,$itens=[])=>['linha_id'=>$id,'tipo_modulo_id'=>$tipo,'quantidade'=>$q,'chassi_id'=>'padrao','selecionados'=>$itens];
$a=$linha('a',18,1,['pir','piso']); $b=$linha('b',18,1,['la']);
$r=preOrcCompor($c,[$a,$b],'SC');
verificar(count($r['modulos'])===2 && $r['modulos'][0]['unitario']!==$r['modulos'][1]['unitario'],'Duas configurações do mesmo tipo');
verificar($r['area']===36 && $r['frete']===200000,'Área e frete de duas configurações');
verificar($r['modulos'][0]['unitario']===4040362,'Preço de referência 18 m² + PIR + piso');
verificar(preOrcCompor($c,[$linha('c',27,1,['pir','piso'])],'')['modulos'][0]['unitario']===6038704,'Preço de referência 27 m²');
foreach ([5=>1,6=>2,12=>2,13=>3,40=>3,41=>4] as $q=>$faixa) verificar(preOrcCompor($c,[$linha('a',18,$q)],'')['faixa']===$faixa,'Limite de faixa '.$q);
verificar(preOrcCompor($c,[$a],'PR')['frete']===null,'Frete a cotar');
$entrega=$c; $entrega['fretes']['SC']=['tipo'=>'entrega','precos'=>[12345,12345,12345,12345]];
verificar(preOrcCompor($entrega,[$a,$b],'SC')['frete']===12345,'Frete por entrega uma vez');
rejeitar(fn()=>preOrcCompor($c,[$a,$a],''),'Linha duplicada');
rejeitar(fn()=>preOrcCompor($c,[$linha('a',18,0)],''),'Quantidade zero');
rejeitar(fn()=>preOrcCompor($c,[$linha('a',18,1,['pir','la'])],''),'Seleção única');
foreach (['tipo','categoria','unidade','item','chassi','preco'] as $caso) {
    $x=$c;
    if ($caso==='tipo') $x['tipos'][18]['ativo']=false;
    if ($caso==='categoria') $x['categorias']['parede']['ativo']=false;
    if ($caso==='unidade') $x['unidades']['parede']['ativo']=false;
    if ($caso==='item') $x['itens']['pir']['ativo']=false;
    if ($caso==='chassi') $x['chassis']['padrao']['ativo']=false;
    if ($caso==='preco') unset($x['itens']['pir']['precos'][18][1]);
    rejeitar(fn()=>preOrcCompor($x,[$a],''),'Indisponibilidade: '.$caso);
}
$x=$c; $x['tipos'][99]=['nome'=>'Módulo decimal','piso'=>1850,'parede'=>6412,'ativo'=>true,'ordem'=>99];
$x['chassis']['padrao']['precos'][99]=[10000,10000,10000,10000]; $x['itens']['pir']['precos'][99]=[333,333,333,333];
$decimal=preOrcCompor($x,[$linha('d',99,2,['pir'])],'');
verificar($decimal['area']===37 && $decimal['modulos'][0]['unitario']===31352,'Novo tipo decimal e arredondamento');
$x['unidades']['parede']['nome']='Outro nome';
verificar(preOrcCompor($x,[$linha('d',99,2,['pir'])],'')['total']===$decimal['total'],'Renomear unidade não muda cálculo');
$legado=['modulos'=>[18=>['quantidade'=>1,'itens'=>[['nome'=>'Antigo','unitario'=>123]],'unitario'=>123]]];
verificar(preOrcModulosHistorico($legado)[0]['nome_tipo']==='Módulo de 18 m²','Leitura de histórico legado');
$pdo->beginTransaction();
try {
    // Confere inserção e atualização de configurações sem deixar propostas de teste no banco.
    $pdo->exec("INSERT INTO pre_orcamento_contatos (email,nome,telefone,consentimento_em,consentimento_versao,origem) VALUES ('teste-modulos@example.invalid','Teste','47999999999',NOW(),'1','cadastro')");
    $acesso=['id'=>(int)$pdo->lastInsertId(),'sessao'=>bin2hex(random_bytes(16)),'nome'=>'Teste','email'=>'teste-modulos@example.invalid','telefone'=>'47999999999','cidade'=>'São José','uf'=>'SC','como_conheceu'=>'Indicação'];
    verificar(preOrcOrigem($pdo,$acesso['email'])===null,'Contatos sem confirmação precisam verificar o e-mail');
    preOrcAutorizar($pdo,$acesso+['consentimento_em'=>date('Y-m-d H:i:s')],'codigo');
    verificar(preOrcOrigem($pdo,$acesso['email'])==='codigo','Confirmação atualiza a origem do contato');
    $_SESSION['pre_orc_contato']=['expira'=>time()+3600];
    verificar(preOrcAutorizado()===null,'Sessões do período sem verificação precisam se identificar novamente');
    $entrada=['versao_formato'=>2,'versao'=>$c['versao'],'modulos'=>[$a,$b],'uf'=>'SC'];
    $ref=bin2hex(random_bytes(16));
    $salva=preOrcSalvarProposta($pdo,$acesso,$entrada,$ref); $dados=json_decode($salva['dados'],true,512,JSON_THROW_ON_ERROR);
    verificar(count($dados['modulos'])===2 && $dados['contato']['cidade']==='São José','Salvar composição e contato');
    verificar(preOrcSalvarProposta($pdo,$acesso,$entrada,$ref)['id']===$salva['id'],'Salvar idempotente');
    rejeitar(fn()=>preOrcSalvarProposta($pdo,$acesso,array_replace($entrada,['versao'=>0]),bin2hex(random_bytes(16))),'Versão desatualizada');
    verificar(substr_count(preOrcTextoProposta('PO-TESTE',$dados),'× Módulo de 18 m²')===2,'E-mail com duas configurações');
    $texto=preOrcTextoProposta('PO-TESTE',$dados);
    verificar($texto===preOrcTextoProposta('PO-TESTE',$dados,true),'Mesmo modelo de e-mail para cliente e Comercial');
    foreach ($dados['modulos'] as $m) foreach ($m['itens'] as $item) verificar(!str_contains($texto,$item['nome']),'E-mail sem descrição de componentes');
    $antes=$pdo->query('SELECT dados FROM pre_orcamento_propostas WHERE id='.(int)$salva['id'])->fetchColumn();
    $pdo->exec('UPDATE pre_orcamento_tipos_modulo SET ativo=0 WHERE id=18');
    verificar($pdo->query('SELECT dados FROM pre_orcamento_propostas WHERE id='.(int)$salva['id'])->fetchColumn()===$antes,'Histórico preservado após inativação');
    $pdo->exec('UPDATE pre_orcamento_tipos_modulo SET ativo=1 WHERE id=18');
    $edicao=$c; $edicao['itens']['pir']['precos'][18]=[0,0,0,0];
    verificar(salvarCatalogoPreOrcamento($pdo,$edicao,$c['versao']),'Gravar preços normalizados');
    $atual=carregarCatalogoPreOrcamento($pdo);
    verificar($atual['itens']['pir']['precos'][18]===[0,0,0,0] && $atual['itens']['pir']['precos'][27]===$c['itens']['pir']['precos'][27],'Zero válido e outros tipos preservados');
    verificar(!salvarCatalogoPreOrcamento($pdo,$edicao,$c['versao']),'Concorrência administrativa');
    $atual['itens']['pir']['precos'][18]=[];
    verificar(salvarCatalogoPreOrcamento($pdo,$atual,$atual['versao']),'Retirar preços de um tipo');
    verificar(!preOrcPrecosCompletos(carregarCatalogoPreOrcamento($pdo)['itens']['pir'],18),'Preço ausente não vira zero');
} finally { $pdo->rollBack(); }
echo "$checks verificações de pré-orçamento aprovadas. Dados de teste revertidos.\n";
