<?php
// Ponte CLI para comparar o cálculo do navegador com o serviço PHP.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
ini_set('session.save_path', __DIR__.'/../tmp');
require __DIR__.'/../orcamento/propostas.php';
$json = file_get_contents('php://stdin');
$entrada = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
$resultado = preOrcCompor(carregarCatalogoPreOrcamento(db(true)), $entrada['modulos'], $entrada['uf']);
echo json_encode($resultado, JSON_THROW_ON_ERROR);
