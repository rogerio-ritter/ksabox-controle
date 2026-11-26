<?php

require_once __DIR__ . '/propostas.php';
ini_set('display_errors', '0');
header('Cache-Control: no-store');
header('Content-Type: application/json; charset=utf-8');

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        header('Allow: POST');
        throw new PreOrcErro('Método não permitido.', 405);
    }
    $entrada = json_decode(file_get_contents('php://input', false, null, 0, 65537), true);
    if (!is_array($entrada)) throw new PreOrcErro('Envie uma configuração válida.', 422);
    preOrcVerificarToken($entrada['csrf'] ?? null);
    $comercial = isset($usuarioComercial);
    $acesso = $comercial ? ['usuario_id' => $usuarioComercial] : preOrcAutorizado();
    if (!$acesso) throw new PreOrcErro('Identifique-se novamente para continuar.', 401);
    $referencia = $entrada['referencia'] ?? null;
    if (!is_string($referencia) || !preg_match('/\A[a-f0-9]{32}\z/', $referencia)) {
        throw new PreOrcErro('Referência inválida. Atualize a página.', 422);
    }

    $pdo = db(true);
    if (($entrada['acao'] ?? null) === 'salvar') {
        $proposta = preOrcSalvarProposta($pdo, $acesso, $entrada, $referencia);
        jsonResponse([
            'success' => true, 'numero' => preOrcNumero((int) $proposta['id'], $comercial),
            'total' => (int) $proposta['total_centavos'],
            'enviado' => $proposta['email_enviado_em'] !== null,
        ]);
    }
    if (($entrada['acao'] ?? null) === 'enviar') {
        preOrcEnviarProposta($pdo, $acesso, $referencia);
        jsonResponse(['success' => true, 'teste' => preOrcModoTeste()]);
    }
    throw new PreOrcErro('Ação inválida.', 422);
} catch (PreOrcErro $e) {
    jsonResponse(['success' => false, 'message' => $e->getMessage()], $e->getCode());
} catch (Throwable $e) {
    error_log('Pré-orçamento: ' . $e->getMessage());
    jsonResponse(['success' => false, 'message' => 'Não foi possível concluir a operação. Tente novamente.'], 503);
}
