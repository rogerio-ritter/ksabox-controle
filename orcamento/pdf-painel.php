<?php
require_once __DIR__.'/../includes/auth.php';
requireLogin();
require_once __DIR__.'/propostas.php';
ini_set('display_errors','0');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
$comercial=($_GET['origem']??'')==='comercial';
if ($comercial) requireAdmin();
try {
    $id=filter_input(INPUT_GET,'id',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    $tabela=$comercial?'pre_orcamento_propostas_comerciais':'pre_orcamento_propostas';
    $stmt=db(true)->prepare('SELECT id,dados,total_centavos,criado_em FROM '.$tabela.' WHERE id=?');
    $stmt->execute([$id?:0]); $proposta=$stmt->fetch();
    if (!$proposta) throw new PreOrcErro('Pré-orçamento não encontrado.',404);
    session_write_close();
    $dados=json_decode($proposta['dados'],true,512,JSON_THROW_ON_ERROR);
    $pdf=preOrcGerarPdf($proposta,$dados,$comercial);
    $nome=preOrcNumero((int)$proposta['id'],$comercial).'.pdf';
    header('Content-Type: application/pdf'); header('Content-Disposition: inline; filename="'.$nome.'"'); echo $pdf;
} catch (PreOrcErro $e) { http_response_code($e->getCode()); header('Content-Type: text/plain; charset=utf-8'); echo $e->getMessage(); }
catch (Throwable $e) { error_log('PDF do painel: '.$e->getMessage()); http_response_code(503); header('Content-Type: text/plain; charset=utf-8'); echo 'Não foi possível gerar o PDF. Tente novamente mais tarde.'; }
