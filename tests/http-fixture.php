<?php
if (PHP_SAPI!=='cli') exit;
ini_set('session.save_path',__DIR__.'/../tmp');
require __DIR__.'/../includes/auth.php';
$pdo=db(true); $action=$argv[1]; $prefix=$argv[2];
if (!preg_match('/\ATEST-REF-[a-f0-9]{10}\z/',$prefix)) throw new RuntimeException('Prefixo inválido');
if ($action==='prepare') {
    $_SESSION['user']=$pdo->query("SELECT id,nome,email,tipo,tema FROM usuarios WHERE ativo=1 AND tipo='administrador' LIMIT 1")->fetch();
    $admin=session_id(); session_write_close();
    $pdo->prepare("INSERT INTO usuarios (nome,email,senha,tipo) VALUES (?,?,?,'comercial')")->execute([$prefix,$prefix.'@example.invalid',password_hash(bin2hex(random_bytes(20)),PASSWORD_DEFAULT)]);
    $uid=$pdo->lastInsertId();
    session_id(bin2hex(random_bytes(16))); session_start();
    $_SESSION['user']=['id'=>$uid,'nome'=>$prefix,'email'=>$prefix.'@example.invalid','tipo'=>'comercial','tema'=>'claro'];
    $comercial=session_id(); session_write_close();
    $pdo->prepare("INSERT INTO usuarios (nome,email,senha,tipo) VALUES (?,?,?,'colaborador')")->execute([$prefix,$prefix.'-colaborador@example.invalid',password_hash(bin2hex(random_bytes(20)),PASSWORD_DEFAULT)]);
    session_id(bin2hex(random_bytes(16))); session_start();
    $_SESSION['user']=['id'=>$pdo->lastInsertId(),'nome'=>$prefix,'email'=>$prefix.'-colaborador@example.invalid','tipo'=>'colaborador','tema'=>'claro'];
    $colaborador=session_id(); session_write_close();
    session_id(bin2hex(random_bytes(16))); session_start(); $_SESSION=[];
    $publico=session_id(); session_write_close();
    echo json_encode(compact('admin','comercial','colaborador','publico'));
} elseif ($action==='clean') {
    $pdo->beginTransaction();
    $pdo->prepare('DELETE p FROM pre_orcamento_propostas p JOIN pre_orcamento_contatos c ON c.id=p.contato_id WHERE c.nome=?')->execute([$prefix]);
    $pdo->prepare('DELETE FROM pre_orcamento_contatos WHERE nome=? AND email=?')->execute([$prefix,strtolower($prefix).'@example.invalid']);
    $pdo->prepare('DELETE p FROM pre_orcamento_propostas_comerciais p JOIN usuarios u ON u.id=p.usuario_id WHERE u.nome=?')->execute([$prefix]);
    $pdo->prepare("DELETE FROM pre_orcamento_propostas_comerciais WHERE JSON_UNQUOTE(JSON_EXTRACT(dados,'$.contato.nome'))=?")->execute([$prefix]);
    foreach (['item'=>'itens','chassi'=>'chassis'] as $singular=>$plural) {
        $pdo->prepare('DELETE p FROM pre_orcamento_'.$singular.'_precos p JOIN pre_orcamento_'.$plural.' c ON c.id=p.componente_id WHERE c.nome=?')->execute([$prefix]);
        $pdo->prepare('DELETE FROM pre_orcamento_'.$plural.' WHERE nome=?')->execute([$prefix]);
    }
    foreach (['item','chassi'] as $singular) $pdo->prepare('DELETE p FROM pre_orcamento_'.$singular.'_precos p JOIN pre_orcamento_tipos_modulo t ON t.id=p.tipo_id WHERE t.nome=?')->execute([$prefix]);
    foreach (['categorias','unidades_preco','tipos_modulo'] as $table) $pdo->prepare('DELETE FROM pre_orcamento_'.$table.' WHERE nome=?')->execute([$prefix]);
    $pdo->prepare('DELETE o FROM orcamentos o JOIN clientes c ON c.id=o.cliente_id WHERE c.nome=?')->execute([$prefix]);
    $pdo->prepare('DELETE FROM clientes WHERE nome=?')->execute([$prefix]);
    $pdo->prepare('DELETE FROM produtos WHERE nome IN (?, ?, ?)')->execute([$prefix . ' disponível', $prefix . ' serviço', $prefix . ' interno']);
    $pdo->prepare('DELETE FROM categorias WHERE nome=?')->execute([$prefix]);
    $pdo->prepare('DELETE FROM tabela_precos WHERE nome=?')->execute([$prefix]);
    $pdo->prepare('DELETE FROM usuarios WHERE nome=?')->execute([$prefix]);
    $pdo->exec('UPDATE pre_orcamento_catalogo SET versao=versao+1 WHERE id=1');
    $pdo->commit();
    echo "Fixtures HTTP removidas.\n";
}
