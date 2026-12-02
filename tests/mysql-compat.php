<?php
// Teste isolado: cria e remove apenas um banco temporário com nome aleatório.
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
ini_set('session.save_path',__DIR__.'/../tmp');
require __DIR__.'/../orcamento/propostas.php';
require __DIR__.'/../orcamento/migrar-modulos.php';
require __DIR__.'/../orcamento/migrar-contatos.php';
$pdo=new PDO(getenv('TEST_MYSQL_DSN')?:'mysql:host=127.0.0.1;port=18346;charset=utf8mb4',getenv('TEST_MYSQL_USER')?:'root',getenv('TEST_MYSQL_PASS')?:'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$banco='ksabox_compat_'.bin2hex(random_bytes(6));
$checks=0;
function conferirMysql(bool $ok,string $mensagem): void { global $checks; if (!$ok) throw new RuntimeException($mensagem); $checks++; }
$pdo->exec('CREATE DATABASE `'.$banco.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$banco.'`');
    $pdo->exec("CREATE TABLE usuarios (id INT PRIMARY KEY, tipo ENUM('administrador','colaborador') NOT NULL DEFAULT 'administrador') ENGINE=InnoDB");
    $pdo->exec("INSERT INTO usuarios VALUES (1,'colaborador')");
    $pdo->exec(file_get_contents(__DIR__.'/../docs/instalar-pre-orcamento.sql'));
    $pdo->exec("INSERT INTO pre_orcamento_contatos (email,nome,telefone,consentimento_em,consentimento_versao,origem) VALUES ('preservar@example.invalid','Contato existente','47999999999',NOW(),'1','codigo')");
    $antes=$pdo->query('SELECT * FROM pre_orcamento_contatos WHERE id=1')->fetch();
    $c=json_decode($pdo->query('SELECT dados FROM pre_orcamento_catalogo WHERE id=1')->fetchColumn(),true,512,JSON_THROW_ON_ERROR);
    $c['itens']['pir']['precos'][18]=[12345,12000,11000,10000];
    $c['itens']['eletrica']['ativo']=false;
    $pdo->prepare('UPDATE pre_orcamento_catalogo SET dados=? WHERE id=1')->execute([json_encode($c,JSON_THROW_ON_ERROR)]);
    $legado=$pdo->query('SELECT dados FROM pre_orcamento_catalogo WHERE id=1')->fetchColumn();
    preOrcMigrarContatos($pdo);
    $pdo->prepare('UPDATE pre_orcamento_contatos SET cidade=?,uf=?,como_conheceu=? WHERE id=1')->execute(['São José','SC','Indicação']);
    preOrcMigrarContatos($pdo);
    $depois=$pdo->query('SELECT * FROM pre_orcamento_contatos WHERE id=1')->fetch();
    foreach ($antes as $chave=>$valor) conferirMysql($depois[$chave]===$valor,'Contato original alterado: '.$chave);
    conferirMysql($depois['cidade']==='São José','Campo já preenchido foi alterado');
    // Executa também a alternativa manual do phpMyAdmin, duas vezes.
    $sql=preg_replace('/^--.*$/m','',file_get_contents(__DIR__.'/../docs/atualizar-pre-cadastro.sql'));
    for ($vez=0;$vez<2;$vez++) foreach (explode(';',$sql) as $comando) {
        if (trim($comando)==='') continue;
        $stmt=$pdo->query($comando);
        if ($stmt->columnCount()) $stmt->fetchAll();
        $stmt->closeCursor();
    }
    conferirMysql($pdo->query('SELECT cidade FROM pre_orcamento_contatos WHERE id=1')->fetchColumn()==='São José','SQL manual sobrescreveu dados');
    $pdo->exec(file_get_contents(__DIR__.'/../docs/instalar-orcamento-comercial.sql'));
    conferirMysql($pdo->query('SELECT tipo FROM usuarios WHERE id=1')->fetchColumn()==='colaborador','Perfil original alterado');
    preOrcMigrarModulos($pdo);
    $novo=carregarCatalogoPreOrcamento($pdo);
    conferirMysql($novo['itens']['pir']['precos'][18]===[12345,12000,11000,10000],'Preço personalizado não preservado');
    conferirMysql(!$novo['itens']['eletrica']['ativo'],'Inativo não preservado');
    conferirMysql($legado===$pdo->query('SELECT dados FROM pre_orcamento_catalogo WHERE id=1')->fetchColumn(),'Catálogo legado alterado');
    $linha=['linha_id'=>'a','tipo_modulo_id'=>18,'quantidade'=>1,'chassi_id'=>'padrao','selecionados'=>['pir']];
    $entrada=['versao_formato'=>2,'versao'=>$novo['versao'],'modulos'=>[$linha,array_replace($linha,['linha_id'=>'b','selecionados'=>['la']])],'uf'=>'SC'];
    $acesso=['id'=>1,'sessao'=>bin2hex(random_bytes(16)),'nome'=>'Contato existente','email'=>'preservar@example.invalid','telefone'=>'47999999999'];
    $ref=bin2hex(random_bytes(16));
    $salva=preOrcSalvarProposta($pdo,$acesso,$entrada,$ref);
    conferirMysql(count(json_decode($salva['dados'],true)['modulos'])===2,'Composição repetida não salva');
    conferirMysql(preOrcSalvarProposta($pdo,$acesso,$entrada,$ref)['id']===$salva['id'],'Salvar não idempotente');
    $snapshot=$salva['dados'];
    preOrcMigrarModulos($pdo);
    conferirMysql(carregarCatalogoPreOrcamento($pdo)['versao']===$novo['versao'],'Migração repetida alterou versão');
    conferirMysql($pdo->query('SELECT dados FROM pre_orcamento_propostas WHERE id='.(int)$salva['id'])->fetchColumn()===$snapshot,'Proposta alterada pela migração');
    $comercial=preOrcSalvarProposta($pdo,['usuario_id'=>1],$entrada+['contato'=>['nome'=>'Teste','email'=>'teste@example.invalid','telefone'=>'47999999999']],bin2hex(random_bytes(16)));
    conferirMysql((int)$comercial['total_centavos']===(int)$salva['total_centavos'],'Comercial calculou outro total');
    $novo['itens']['pir']['precos'][18]=[22222,22222,22222,22222];
    conferirMysql(salvarCatalogoPreOrcamento($pdo,$novo,$novo['versao']),'Manutenção de preços falhou');
    conferirMysql(carregarCatalogoPreOrcamento($pdo)['itens']['pir']['precos'][18][0]===22222,'Preço editado não salvo');
    echo $checks.' verificações aprovadas em '.$pdo->getAttribute(PDO::ATTR_SERVER_VERSION).". Banco de teste isolado.\n";
} finally {
    if ($pdo->inTransaction()) $pdo->rollBack();
    $pdo->exec('DROP DATABASE `'.$banco.'`');
}
