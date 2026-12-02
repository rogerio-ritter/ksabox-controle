<?php

require_once __DIR__ . '/fluxo.php';
require_once __DIR__ . '/documento.php';

require_once __DIR__.'/calculo.php';

function preOrcBuscarProposta(PDO $pdo, array $acesso, string $referencia): ?array
{
    if (isset($acesso['usuario_id'])) {
        $stmt = $pdo->prepare('SELECT id, dados, total_centavos, criado_em, email_enviado_em
            FROM pre_orcamento_propostas_comerciais WHERE usuario_id = ? AND referencia = ?');
        $stmt->execute([$acesso['usuario_id'], $referencia]);
    } else {
        $stmt = $pdo->prepare('SELECT id, dados, total_centavos, criado_em, email_enviado_em FROM pre_orcamento_propostas
            WHERE referencia = ? AND contato_id = ? AND sessao = ?');
        $stmt->execute([$referencia, $acesso['id'], $acesso['sessao']]);
    }
    return $stmt->fetch() ?: null;
}

function preOrcContatoComercial(mixed $entrada): array
{
    if (!is_array($entrada)) throw new PreOrcErro('Informe o nome, e-mail e telefone do cliente.', 422);
    $contato = [];
    foreach (['nome' => 100, 'email' => 254, 'telefone' => 30] as $campo => $limite) {
        $valor = is_string($entrada[$campo] ?? null) ? trim($entrada[$campo]) : '';
        if ($valor === '' || preg_match('/[\r\n\x00]/', $valor) || mb_strlen($valor) > $limite) {
            throw new PreOrcErro('Confira o nome, e-mail e telefone do cliente.', 422);
        }
        $contato[$campo] = $valor;
    }
    if (!filter_var($contato['email'],FILTER_VALIDATE_EMAIL)) throw new PreOrcErro('Informe um e-mail válido para o cliente.',422);
    return $contato;
}

function preOrcSalvarProposta(PDO $pdo, array $acesso, array $entrada, string $referencia): array
{
    $propria=!$pdo->inTransaction();
    if ($propria) $pdo->beginTransaction();
    try {
        $salva=preOrcSalvarPropostaInterna($pdo,$acesso,$entrada,$referencia);
        if ($propria) $pdo->commit();
        return $salva;
    } catch (Throwable $e) { if ($propria && $pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

function preOrcSalvarPropostaInterna(PDO $pdo, array $acesso, array $entrada, string $referencia): array
{
    $existente = preOrcBuscarProposta($pdo, $acesso, $referencia);
    if ($existente) return $existente;

    if (($entrada['versao_formato'] ?? null) !== 2) throw new PreOrcErro('Atualize a página para usar o novo configurador.',409);
    $catalogo = carregarCatalogoPreOrcamento($pdo);
    if (!$catalogo || ($entrada['versao'] ?? null) !== $catalogo['versao']) {
        throw new PreOrcErro('O catálogo foi atualizado. Use Atualizar catálogo e revise as configurações antes de concluir.', 409);
    }
    $dados = preOrcCompor($catalogo, $entrada['modulos'] ?? null, $entrada['uf'] ?? null);
    if (isset($acesso['usuario_id'])) {
        $dados['contato'] = preOrcContatoComercial($entrada['contato'] ?? null);
        preOrcLimitar($pdo, 'proposta-comercial', (string) $acesso['usuario_id'], 40, 3600);
        $stmt = $pdo->prepare('INSERT INTO pre_orcamento_propostas_comerciais (usuario_id, referencia, dados, total_centavos)
            VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE id = id');
        $chave = [$acesso['usuario_id']];
    } else {
        $dados['contato'] = array_intersect_key($acesso, array_flip(['nome', 'email', 'telefone', 'cidade', 'uf', 'como_conheceu', 'consentimento_em']));
        $dados['contato']['consentimento_versao'] = PRE_ORC_CONSENTIMENTO_VERSAO;
        preOrcLimitar($pdo, 'proposta-sessao', $acesso['sessao'], 40, 3600);
        $stmt = $pdo->prepare('INSERT INTO pre_orcamento_propostas (contato_id, sessao, referencia, dados, total_centavos)
            VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE id = id');
        $chave = [$acesso['id'], $acesso['sessao']];
    }
    $stmt->execute([...$chave, $referencia, json_encode($dados, JSON_THROW_ON_ERROR), $dados['total']]);
    $salva = preOrcBuscarProposta($pdo, $acesso, $referencia);
    if (!$salva) throw new PreOrcErro('Não foi possível salvar. Atualize a página e tente novamente.', 409);
    return $salva;
}

function preOrcNumero(int $id, bool $comercial = false): string
{
    return ($comercial ? 'PC-' : 'PO-') . str_pad((string) $id, 6, '0', STR_PAD_LEFT);
}

function preOrcTextoProposta(string $numero, array $dados, bool $comercial = false): string
{
    $linhas = [
        'Olá, ' . $dados['contato']['nome'] . '.', '',
        "Segue seu pré-orçamento $numero da Ksabox.", '',
        'Área do projeto: '.preOrcArea($dados['area'])." m² · Faixa {$dados['faixa']}",
    ];
    if (isset($dados['nome_tabela'])) {
        $linhas[] = "Tabela de preços: {$dados['nome_tabela']}";
    }
    foreach (preOrcModulosHistorico($dados) as $modulo) {
        $linhas[] = '';
        $linhas[] = "{$modulo['quantidade']} × {$modulo['nome_tipo']} · " . moneyBr($modulo['unitario'] / 100) . ' por módulo, sem frete';
        $linhas[] = 'Subtotal da configuração: '.moneyBr($modulo['unitario']*$modulo['quantidade']/100);
    }
    $destino = $dados['destino'];
    $frete = $dados['frete'];
    $linhas[] = '';
    $linhas[] = $destino === '' ? 'Frete não incluído.' : "Frete para $destino: " . ($frete === null ? 'a cotar' : 'incluído no total');
    $linhas[] = ($destino !== '' && $frete === null ? 'Subtotal sem frete: ' : 'Total estimado: ') . moneyBr($dados['total'] / 100);
    $linhas[] = '';
    $linhas[] = 'Valores estimados. Para orçamento final, condições de pagamento e prazo de entrega, sujeitos à confirmação do projeto e das condições de entrega.';
    $linhas[] = 'Entre em contato para obter informações sobre condições de pagamento e prazo de entrega.';
    $linhas[] = 'Email: sales@ksabox.com.br';
    $linhas[] = 'Whatsapp: (41) 98428-2703';
    return implode("\r\n", $linhas);
}

function preOrcEnviarProposta(PDO $pdo, array $acesso, string $referencia): void
{
    $proposta = preOrcBuscarProposta($pdo, $acesso, $referencia);
    if (!$proposta) throw new PreOrcErro('Salve um pré-orçamento nesta sessão antes de enviar.', 404);
    if ($proposta['email_enviado_em']) return;

    $dados = json_decode($proposta['dados'], true, 512, JSON_THROW_ON_ERROR);
    $email = $dados['contato']['email'];
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new PreOrcErro('Informe um endereço de e-mail válido para enviar ao cliente.', 422);
    }
    preOrcLimitar($pdo, 'proposta-email', strtolower($email), 5, 3600);
    $comercial = isset($acesso['usuario_id']);
    if ($comercial) {
        preOrcLimitar($pdo, 'envio-comercial', (string) $acesso['usuario_id'], 40, 3600);
    } else {
        preOrcLimitar($pdo, 'proposta-ip', $_SERVER['REMOTE_ADDR'] ?? '', 25, 3600);
    }
    $numero = preOrcNumero((int) $proposta['id'], $comercial);
    $tabela = $comercial ? 'pre_orcamento_propostas_comerciais' : 'pre_orcamento_propostas';
    $stmt = $pdo->prepare("UPDATE $tabela SET email_tentativa_em = NOW()
        WHERE id = ? AND email_enviado_em IS NULL
          AND (email_tentativa_em IS NULL OR email_tentativa_em < NOW() - INTERVAL 5 MINUTE)");
    $stmt->execute([$proposta['id']]);
    if (!$stmt->rowCount()) throw new PreOrcErro('Já existe um envio em andamento. Aguarde alguns minutos.', 409);

    try {
        $pdf = preOrcGerarPdf($proposta, $dados, $comercial);
        preOrcEnviarEmail($email, "Pré-orçamento $numero | Ksabox", preOrcTextoProposta($numero, $dados, $comercial), $pdf, "$numero.pdf");
    } catch (Throwable $e) {
        $pdo->prepare("UPDATE $tabela SET email_tentativa_em = NULL WHERE id = ?")->execute([$proposta['id']]);
        throw $e;
    }
    $pdo->prepare("UPDATE $tabela SET email_enviado_em = NOW() WHERE id = ?")->execute([$proposta['id']]);
}
