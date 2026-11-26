<?php

require_once __DIR__ . '/fluxo.php';
require_once __DIR__ . '/documento.php';

function preOrcCompor(array $catalogo, mixed $entrada, mixed $uf): array
{
    if (!is_array($entrada) || !is_string($uf) || ($uf !== '' && !in_array($uf, PRE_ORC_UFS, true))) {
        throw new PreOrcErro('Confira a configuração dos módulos e da entrega.', 422);
    }
    $modulos = [];
    $areaTotal = 0;
    $quantidadeTotal = 0;
    foreach (PRE_ORC_MODELOS as $area => $_) {
        $modelo = $entrada[$area] ?? null;
        $quantidade = $modelo['quantidade'] ?? null;
        $escolhas = $modelo['selecionados'] ?? null;
        if (!is_int($quantidade) || $quantidade < 0 || $quantidade > 9999 || !is_array($escolhas)) {
            throw new PreOrcErro('Informe quantidades inteiras entre 0 e 9.999.', 422);
        }
        if (!$quantidade) continue;
        $chassi = $modelo['chassi'] ?? null;
        if (!is_string($chassi) || empty($catalogo['chassis'][$chassi]['ativo'])) {
            throw new PreOrcErro("Selecione um chassi disponível para o módulo de $area m². Se necessário, recarregue a página.", 422);
        }
        $areaTotal += $quantidade * $area;
        $quantidadeTotal += $quantidade;
        $selecionados = [];
        $grupos = [];
        foreach ($escolhas as $id) {
            $item = is_string($id) ? ($catalogo['itens'][$id] ?? null) : null;
            if (!$item || !$item['ativo']) {
                throw new PreOrcErro('Um item selecionado está indisponível. Recarregue a página.', 422);
            }
            $grupo = $item['grupo'];
            if (isset($selecionados[$id]) || ($grupo !== 'adicionais' && isset($grupos[$grupo]))) {
                throw new PreOrcErro('Escolha até um item por categoria em cada módulo.', 422);
            }
            $selecionados[$id] = $item;
            $grupos[$grupo] = true;
        }
        $modulos[$area] = ['quantidade' => $quantidade, 'chassi' => $chassi, 'selecionados' => $selecionados];
    }
    if (!$modulos) {
        throw new PreOrcErro('Adicione pelo menos um módulo.', 422);
    }

    $faixa = 0;
    foreach (PRE_ORC_LIMITES as $limite) {
        if ($areaTotal > $limite) $faixa++;
    }

    $total = 0;
    foreach ($modulos as $area => &$modulo) {
        $chassi = $catalogo['chassis'][$modulo['chassi']];
        $itens = [['id' => 'chassi-' . $modulo['chassi'], 'nome' => $chassi['nome'], 'unitario' => $chassi['precos'][$area][$faixa]]];
        foreach ($modulo['selecionados'] as $id => $item) {
            $taxa = $item['precos'][$area][$faixa];
            $unidade = PRE_ORC_GRUPOS[$item['grupo']][1];
            $valor = match ($unidade) {
                'm² de parede' => intdiv($taxa * PRE_ORC_MODELOS[$area] + 50, 100),
                'm² de piso' => $taxa * $area,
                default => $taxa,
            };
            $itens[] = ['id' => (string) $id, 'nome' => $item['nome'], 'unitario' => $valor];
        }
        unset($modulo['selecionados'], $modulo['chassi']);
        $modulo['itens'] = $itens;
        $modulo['unitario'] = array_sum(array_column($itens, 'unitario'));
        $total += $modulo['unitario'] * $modulo['quantidade'];
    }
    unset($modulo);

    $frete = null;
    if ($uf !== '') {
        $regra = $catalogo['fretes'][$uf] ?? $catalogo['fretes']['outros'];
        $frete = $regra['tipo'] === 'cotar' ? null : $regra['precos'][$faixa] * ($regra['tipo'] === 'modulo' ? $quantidadeTotal : 1);
        $total += $frete ?? 0;
    }
    if ($total > 9007199254740991) {
        throw new PreOrcErro('O total excede o limite do simulador. Reduza as quantidades.', 422);
    }

    return [
        'versao_catalogo' => $catalogo['versao'], 'nome_tabela' => $catalogo['nome_tabela'], 'modulos' => $modulos,
        'area' => $areaTotal, 'faixa' => $faixa + 1, 'destino' => $uf,
        'frete' => $frete, 'total' => $total,
    ];
}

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
    return $contato;
}

function preOrcSalvarProposta(PDO $pdo, array $acesso, array $entrada, string $referencia): array
{
    $existente = preOrcBuscarProposta($pdo, $acesso, $referencia);
    if ($existente) return $existente;

    $catalogo = carregarCatalogoPreOrcamento($pdo);
    if (!$catalogo || ($entrada['versao'] ?? null) !== $catalogo['versao']) {
        throw new PreOrcErro('Os preços foram atualizados. Recarregue a página para montar o orçamento com os valores atuais.', 409);
    }
    $dados = preOrcCompor($catalogo, $entrada['modulos'] ?? null, $entrada['uf'] ?? null);
    if (isset($acesso['usuario_id'])) {
        $dados['contato'] = preOrcContatoComercial($entrada['contato'] ?? null);
        preOrcLimitar($pdo, 'proposta-comercial', (string) $acesso['usuario_id'], 40, 3600);
        $stmt = $pdo->prepare('INSERT INTO pre_orcamento_propostas_comerciais (usuario_id, referencia, dados, total_centavos)
            VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE id = id');
        $chave = [$acesso['usuario_id']];
    } else {
        $dados['contato'] = array_intersect_key($acesso, array_flip(['nome', 'email', 'telefone', 'consentimento_em']));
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

function preOrcTextoProposta(string $numero, array $dados): string
{
    $linhas = [
        'Olá, ' . $dados['contato']['nome'] . '.', '',
        "Segue seu pré-orçamento $numero da Ksabox.", '',
        "Área do projeto: {$dados['area']} m² · Faixa {$dados['faixa']}",
    ];
    if (isset($dados['nome_tabela'])) {
        $linhas[] = "Tabela de preços: {$dados['nome_tabela']}";
    }
    foreach ($dados['modulos'] as $area => $modulo) {
        $linhas[] = '';
        $linhas[] = "{$modulo['quantidade']} × módulo de $area m² · " . moneyBr($modulo['unitario'] / 100) . ' por módulo, sem frete';
        foreach ($modulo['itens'] as $item) {
            $linhas[] = '  ' . $item['nome'];
        }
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
        preOrcEnviarEmail($email, "Pré-orçamento $numero | Ksabox", preOrcTextoProposta($numero, $dados), $pdf, "$numero.pdf");
    } catch (Throwable $e) {
        $pdo->prepare("UPDATE $tabela SET email_tentativa_em = NULL WHERE id = ?")->execute([$proposta['id']]);
        throw $e;
    }
    $pdo->prepare("UPDATE $tabela SET email_enviado_em = NOW() WHERE id = ?")->execute([$proposta['id']]);
}
