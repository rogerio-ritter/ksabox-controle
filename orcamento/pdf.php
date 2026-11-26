<?php

require_once __DIR__ . '/propostas.php';
ini_set('display_errors', '0');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

try {
    $comercial = isset($usuarioComercial);
    $acesso = $comercial ? ['usuario_id' => $usuarioComercial] : preOrcAutorizado();
    if (!$acesso) throw new PreOrcErro('Identifique-se novamente para visualizar o PDF.', 401);
    $referencia = $_GET['ref'] ?? null;
    if (!is_string($referencia) || !preg_match('/\A[a-f0-9]{32}\z/', $referencia)) {
        throw new PreOrcErro('Pré-orçamento não encontrado.', 404);
    }

    $proposta = preOrcBuscarProposta(db(true), $acesso, $referencia);
    if (!$proposta) throw new PreOrcErro('Pré-orçamento não encontrado.', 404);
    session_write_close();

    $dados = json_decode($proposta['dados'], true, 512, JSON_THROW_ON_ERROR);
    $pdf = preOrcGerarPdf($proposta, $dados, $comercial);
    $nome = preOrcNumero((int) $proposta['id'], $comercial) . '.pdf';
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="' . $nome . '"');
    echo $pdf;
} catch (PreOrcErro $e) {
    http_response_code($e->getCode());
    header('Content-Type: text/plain; charset=utf-8');
    echo $e->getMessage();
} catch (Throwable $e) {
    error_log('PDF do pré-orçamento: ' . $e->getMessage());
    http_response_code(503);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Não foi possível gerar o PDF. Tente novamente mais tarde.';
}
