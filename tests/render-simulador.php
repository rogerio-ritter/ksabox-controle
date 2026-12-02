<?php
if (PHP_SAPI!=='cli') exit;
ini_set('session.save_path',__DIR__.'/../tmp');
require __DIR__.'/../includes/auth.php';
$_SERVER['REQUEST_METHOD']='GET';
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
if (($argv[1]??'')==='comercial') $usuarioComercial=1;
else $_SESSION['pre_orc_contato']=['nome'=>'Teste','email'=>'teste@example.invalid','expira'=>time()+3600,'verificacao_email'=>true];
require __DIR__.'/../orcamento/index.php';
