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
    $corpo=file_get_contents('php://input', false, null, 0, 262145);
    if (strlen($corpo)>262144) throw new PreOrcErro('O orçamento excede o limite de tamanho. Reduza as configurações.',413);
    $entrada = json_decode($corpo, true);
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
    if (($entrada['acao'] ?? null)==='catalogo') {
        $c=preOrcCatalogoDisponivel(carregarCatalogoPreOrcamento($pdo));
        jsonResponse(['success'=>true,'catalogo'=>[
            'tipos'=>(object)$c['tipos'],'categorias'=>(object)$c['categorias'],'unidades'=>(object)$c['unidades'],
            'itens'=>(object)$c['itens'],'chassis'=>(object)$c['chassis'],'fretes'=>$c['fretes'],'versao'=>$c['versao']
        ]]);
    }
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
    jsonResponse(['success' => false, 'message' => $e->getMessage(),
        'atualizar_catalogo'=>$e->getCode()===409 && (str_contains($e->getMessage(),'catálogo') || str_contains($e->getMessage(),'novo configurador'))], $e->getCode());
} catch (Throwable $e) {
    error_log('Pré-orçamento: ' . $e->getMessage());
    jsonResponse(['success' => false, 'message' => 'Não foi possível concluir a operação. Tente novamente.'], 503);
}
