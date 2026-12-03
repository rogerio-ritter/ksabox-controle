<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';
requireLogin(permitirComercial: true);

$comercial = isComercial();
$filtroAutor = filtroAutorOrcamento();
$usuarioId = (int)currentUser()['id'];
$method = $_SERVER['REQUEST_METHOD'];
$input  = getInput();
$id     = (int)($_GET['id'] ?? $input['id'] ?? 0);

/* ──────────────────────────────────────────────── GET ──────── */
if ($method === 'GET') {

    /* Selects: clientes, tabelas, produtos com formação de preço */
    if (isset($_GET['selects'])) {
        $clientes = db()->query(
            "SELECT id, nome FROM clientes WHERE ativo=1 ORDER BY nome"
        )->fetchAll();

        $tabelas = db()->query(
            "SELECT id, nome, multiplicador FROM tabela_precos WHERE ativo=1 ORDER BY nome"
        )->fetchAll();

        $camposProduto = $comercial ? 'c.perc_ipi, fp.valor_venda, p.tipo_produto' : '
                   c.perc_ipi,
                   fp.valor_venda, fp.perc_material,
                   fp.custo_unitario, fp.icms_custo_unitario,
                   fp.perc_desp_admin, fp.perc_desp_fixas,
                   fp.perc_comissao_venda, fp.perc_pos_venda,
                   fp.perc_icms_venda,
                   fp.perc_imp_interno_material, fp.perc_imp_interno_servico,
                   fp.valor_montagem';
        $filtroProduto = $comercial ? 'AND p.disponivel_comercial = 1' : '';
        $produtos = db()->query("
            SELECT p.id, p.nome, p.unidade_sigla,
                   $camposProduto
            FROM produtos p
            JOIN categorias c ON c.id = p.categoria_id
            JOIN formacao_precos fp ON fp.produto_id = p.id
            WHERE p.ativo = 1 $filtroProduto
            ORDER BY p.nome
        ")->fetchAll();

        if ($comercial) {
            foreach ($produtos as &$produto) {
                $produto['precos'] = [];
                foreach ($tabelas as $tabela) {
                    $produto['precos'][$tabela['id']] = round((float)$produto['valor_venda'] * (float)$tabela['multiplicador'], 2);
                }
                unset($produto['valor_venda']);
            }
            unset($produto);
            $tabelas = array_map(static fn($tabela) => ['id' => $tabela['id'], 'nome' => $tabela['nome']], $tabelas);
        }

        jsonResponse(['success' => true, 'clientes' => $clientes, 'tabelas' => $tabelas, 'produtos' => $produtos]);
    }

    /* Orçamento com itens */
    if ($id) {
        $stmt = db()->prepare("
            SELECT o.*, c.nome AS cliente_nome,
                   tp.nome AS tabela_nome" . ($comercial ? '' : ', tp.multiplicador') . "
            FROM orcamentos o
            JOIN clientes c  ON c.id  = o.cliente_id
            JOIN tabela_precos tp ON tp.id = o.tabela_preco_id
            WHERE o.id = ? $filtroAutor
        ");
        $stmt->execute([$id]);
        $orc = $stmt->fetch();
        if (!$orc) jsonResponse(['success' => false, 'message' => 'Não encontrado.'], 404);

        $stmt2 = db()->prepare("
            SELECT oi.*, p.nome AS produto_nome, p.unidade_sigla
            FROM orcamento_itens oi
            JOIN produtos p ON p.id = oi.produto_id
            WHERE oi.orcamento_id = ?
            ORDER BY oi.id
        ");

        $stmt2->execute([$id]);
        $itens = $stmt2->fetchAll();

        if ($comercial) {
            foreach ($itens as &$item) {
                unset($item['perc_material'], $item['perc_margem_liquida']);
            }
            unset($item);
        }
        jsonResponse(['success' => true, 'data' => $orc, 'itens' => $itens]);
    }

    /* Listagem com filtros */
    $q      = '%' . trim($_GET['q'] ?? '') . '%';
    $status = trim($_GET['status'] ?? '');
    $sql    = "SELECT o.id, o.numero, o.data_criacao, o.validade, o.status,
                      o.subtotal, o.total_geral, c.nome AS cliente_nome, u.nome AS autor_nome
               FROM orcamentos o
               JOIN clientes c ON c.id = o.cliente_id
               LEFT JOIN usuarios u ON u.id = o.usuario_id
               WHERE (o.numero LIKE ? OR c.nome LIKE ?) $filtroAutor";
    $params = [$q, $q];
    if ($status) { $sql .= ' AND o.status = ?'; $params[] = $status; }
    $sql .= ' ORDER BY o.id DESC';
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    jsonResponse(['success' => true, 'data' => $stmt->fetchAll()]);
}

if ($id && $comercial) {
    $stmt = db()->prepare("SELECT 1 FROM orcamentos o WHERE o.id = ? $filtroAutor");
    $stmt->execute([$id]);
    if (!$stmt->fetchColumn()) {
        jsonResponse(['success' => false, 'message' => 'Orçamento não encontrado.'], 404);
    }
}

/* ──────────────────── POST: duplicar orçamento ─────────────── */
if ($method === 'POST' && ($_GET['action'] ?? '') === 'duplicar') {
    if (!$id) jsonResponse(['success' => false, 'message' => 'ID inválido.'], 400);

    $pdo = db();
    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare("SELECT o.* FROM orcamentos o WHERE o.id=? $filtroAutor FOR UPDATE");
        $stmt->execute([$id]);
        $orc = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$orc) {
            $pdo->rollBack();
            jsonResponse(['success' => false, 'message' => 'Orçamento não encontrado.'], 404);
        }

        $itens = $pdo->prepare("
            SELECT produto_id, quantidade, valor_unitario, perc_desconto, perc_material, perc_margem_liquida
            FROM orcamento_itens
            WHERE orcamento_id=?
            ORDER BY id
        ");
        $itens->execute([$id]);
        $itensOriginais = $itens->fetchAll(PDO::FETCH_ASSOC);
        $formacoes = $comercial ? buscarFormacoesOrcamento($pdo, $itensOriginais, true) : [];

        $novoNumero = gerarNumeroOrcamento();
        $campos = [
            'numero', 'cliente_id', 'tabela_preco_id', 'data_criacao', 'validade', 'status',
            'observacoes', 'subtotal_material', 'subtotal_servico', 'subtotal', 'total_ipi',
            'tipo_desconto', 'desconto_valor', 'desconto_percentual', 'total_geral',
            'prazo_entrega', 'condicao_pagamento', 'condicao_entrega', 'condicoes_gerais'
        ];
        $vals = [];
        foreach ($campos as $campo) {
            $vals[] = $campo === 'numero' ? $novoNumero : $orc[$campo];
        }

        $holders = implode(',', array_fill(0, count($campos), '?'));
        $pdo->prepare("INSERT INTO orcamentos (usuario_id," . implode(',', $campos) . ") VALUES (?,$holders)")
            ->execute([$usuarioId, ...$vals]);
        $novoId = (int)$pdo->lastInsertId();

        $insItem = $pdo->prepare("
            INSERT INTO orcamento_itens
            (orcamento_id, produto_id, quantidade, valor_unitario, perc_desconto, perc_material, perc_margem_liquida)
            VALUES (?,?,?,?,?,?,?)
        ");
        foreach ($itensOriginais as $item) {
            if ($comercial) {
                $formacao = $formacoes[$item['produto_id']];
                $item['perc_material'] = percentualMaterialComercial($formacao['tipo_produto']);
                $valorEfetivo = (float)$item['valor_unitario'] * (1 - (float)$item['perc_desconto'] / 100);
                $item['perc_margem_liquida'] = calcMargemItemPHP($valorEfetivo, $item['perc_material'], $formacao);
            }
            $insItem->execute([
                $novoId,
                $item['produto_id'],
                $item['quantidade'],
                $item['valor_unitario'],
                $item['perc_desconto'],
                $item['perc_material'],
                $item['perc_margem_liquida'],
            ]);
        }

        if ($comercial) atualizarTotaisOrcamento($pdo, $novoId);
        $pdo->commit();
        jsonResponse([
            'success' => true,
            'id' => $novoId,
            'numero' => $novoNumero,
            'message' => "Orçamento duplicado como $novoNumero."
        ]);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($e instanceof DomainException) {
            jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
        }
        $mensagem = $comercial ? 'Não foi possível duplicar o orçamento.' : 'Erro ao duplicar: ' . $e->getMessage();
        jsonResponse(['success' => false, 'message' => $mensagem], 500);
    }
}

/* ──────────────────── POST: alterar status ────────────────── */
if ($method === 'POST' && ($_GET['action'] ?? '') === 'status') {
    $novo   = trim($input['status'] ?? '');
    $validos = ['Rascunho', 'Enviado', 'Aprovado', 'Rejeitado', 'Cancelado'];
    if (!$id || !in_array($novo, $validos))
        jsonResponse(['success' => false, 'message' => 'Dados inválidos.'], 422);
    db()->prepare("UPDATE orcamentos o SET status=? WHERE o.id=? $filtroAutor")->execute([$novo, $id]);
    jsonResponse(['success' => true, 'message' => "Status alterado para \"$novo\"."]);
}

/* ──────────────────── POST: salvar orçamento ───────────────── */
if ($method === 'POST') {
    $cliente_id      = (int)($input['cliente_id']      ?? 0);
    $tabela_id       = (int)($input['tabela_preco_id'] ?? 0);
    $data_criacao    = trim($input['data_criacao']      ?? date('Y-m-d'));
    $validade        = trim($input['validade']          ?? '') ?: null;
    $status          = trim($input['status']            ?? 'Rascunho');
    $observacoes     = trim($input['observacoes']       ?? '') ?: null;
    $prazo           = trim($input['prazo_entrega']     ?? '') ?: null;
    $cond_pag        = trim($input['condicao_pagamento'] ?? '') ?: null;
    $cond_ent        = trim($input['condicao_entrega']  ?? '') ?: null;
    $conds_gerais    = trim($input['condicoes_gerais']  ?? '') ?: null;
    $items           = $input['items'] ?? [];

    if (!$cliente_id) jsonResponse(['success' => false, 'message' => 'Cliente é obrigatório.'], 422);
    if (!$tabela_id)  jsonResponse(['success' => false, 'message' => 'Tabela de preço é obrigatória.'], 422);
    if (!is_array($items) || !$items) jsonResponse(['success' => false, 'message' => 'Adicione pelo menos um item.'], 422);

    $validos = ['Rascunho', 'Enviado', 'Aprovado', 'Rejeitado', 'Cancelado'];
    if (!in_array($status, $validos)) $status = 'Rascunho';

    $pdo = db();
    $pdo->beginTransaction();
    try {
        if ($id) {
            $stmt = $pdo->prepare("SELECT 1 FROM orcamentos o WHERE o.id=? $filtroAutor FOR UPDATE");
            $stmt->execute([$id]);
            if (!$stmt->fetchColumn()) {
                $pdo->rollBack();
                jsonResponse(['success' => false, 'message' => 'Orçamento não encontrado.'], 404);
            }
        }
        $formacoes = buscarFormacoesOrcamento($pdo, $items, $comercial);
        /* ---- Cabeçalho ---- */
        $campos = "cliente_id,tabela_preco_id,data_criacao,validade,status,observacoes,
                   prazo_entrega,condicao_pagamento,condicao_entrega,condicoes_gerais";
        $vals   = [$cliente_id, $tabela_id, $data_criacao, $validade, $status, $observacoes,
                   $prazo, $cond_pag, $cond_ent, $conds_gerais];

        if ($id) {
            $sets = implode(',', array_map(fn($c) => trim($c).'=?', explode(',', $campos)));
            $pdo->prepare("UPDATE orcamentos SET $sets WHERE id=?")->execute([...$vals, $id]);
            $orcId = $id;
            $pdo->prepare("DELETE FROM orcamento_itens WHERE orcamento_id=?")->execute([$orcId]);
        } else {
            $numero  = gerarNumeroOrcamento();
            $holders = implode(',', array_fill(0, count($vals) + 2, '?'));
            $pdo->prepare("INSERT INTO orcamentos (numero,usuario_id,$campos) VALUES ($holders)")
                ->execute([$numero, $usuarioId, ...$vals]);
            $orcId = (int)$pdo->lastInsertId();
        }

        /* ---- Itens ---- */
        $insItem = $pdo->prepare(
            "INSERT INTO orcamento_itens
             (orcamento_id,produto_id,quantidade,valor_unitario,perc_desconto,perc_material,perc_margem_liquida)
             VALUES (?,?,?,?,?,?,?)"
        );
        foreach ($items as $item) {
            $pid      = (int)($item['produto_id']     ?? 0);
            $qtd      = (float)($item['quantidade']   ?? 0);
            $vlr      = (float)($item['valor_unitario'] ?? 0);
            $percDesc = min(100.0, max(0.0, (float)($item['perc_desconto'] ?? 0)));
            if (!$pid || $qtd <= 0 || $vlr <= 0) {
                if ($comercial) throw new DomainException('Informe produto, quantidade e valor válidos em todos os itens.');
                continue;
            }
            $formacao = $formacoes[$pid] ?? null;
            $pMat = $comercial ? percentualMaterialComercial($formacao['tipo_produto']) : (float)($item['perc_material'] ?? 0);
            $vlrEfetivo = $vlr * (1 - $percDesc / 100);
            $margem = calcMargemItemPHP($vlrEfetivo, $pMat, $formacao);
            $insItem->execute([$orcId, $pid, $qtd, $vlr, $percDesc, $pMat, $margem]);
        }

        atualizarTotaisOrcamento($pdo, $orcId);

        $pdo->commit();
        jsonResponse(['success' => true, 'id' => $orcId,
            'message' => $id ? 'Orçamento atualizado com sucesso.' : 'Orçamento criado com sucesso.']);

    } catch (Throwable $e) {
        $pdo->rollBack();
        if ($e instanceof DomainException) {
            jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
        }
        $mensagem = $comercial ? 'Não foi possível salvar o orçamento.' : 'Erro ao salvar: ' . $e->getMessage();
        jsonResponse(['success' => false, 'message' => $mensagem], 500);
    }
}

/* ─────────────────────── DELETE ────────────────────────────── */
if ($method === 'DELETE') {
    if (!$id) jsonResponse(['success' => false, 'message' => 'ID inválido.'], 400);
    try {
        db()->prepare("DELETE o FROM orcamentos o WHERE o.id=? $filtroAutor")->execute([$id]);
        jsonResponse(['success' => true, 'message' => 'Orçamento excluído com sucesso.']);
    } catch (PDOException) {
        jsonResponse(['success' => false, 'message' => 'Não foi possível excluir o orçamento.'], 422);
    }
}

jsonResponse(['success' => false, 'message' => 'Método não permitido.'], 405);

/* ──────────── Helpers ─────────────────────────────────────── */
function percentualMaterialComercial(string $tipoProduto): float {
    return $tipoProduto === 'servico' ? 0.0 : 100.0;
}

function buscarFormacoesOrcamento(PDO $pdo, array $itens, bool $comercial): array {
    $ids = array_values(array_unique(array_filter(array_map(static fn($item) => (int)($item['produto_id'] ?? 0), $itens))));
    if (!$ids) return [];

    $marcadores = implode(',', array_fill(0, count($ids), '?'));
    $filtroProduto = $comercial ? 'AND p.ativo = 1 AND p.disponivel_comercial = 1 FOR UPDATE' : '';
    $stmt = $pdo->prepare(
        "SELECT fp.produto_id, p.tipo_produto, fp.custo_unitario, fp.icms_custo_unitario,
                fp.perc_desp_admin, fp.perc_desp_fixas, fp.perc_comissao_venda, fp.perc_pos_venda,
                fp.perc_icms_venda, fp.perc_imp_interno_material, fp.perc_imp_interno_servico, fp.valor_montagem
         FROM formacao_precos fp
         JOIN produtos p ON p.id = fp.produto_id
         WHERE fp.produto_id IN ($marcadores) $filtroProduto"
    );
    $stmt->execute($ids);
    $formacoes = array_column($stmt->fetchAll(), null, 'produto_id');
    if ($comercial && count($formacoes) !== count($ids)) {
        throw new DomainException('O orçamento contém um produto indisponível para o comercial.');
    }
    return $formacoes;
}

function atualizarTotaisOrcamento(PDO $pdo, int $orcId): void {
    /* ---- Totais (usa GENERATED COLUMNS do MySQL) ---- */
    $totStmt = $pdo->prepare("
        SELECT COALESCE(SUM(oi.valor_material),0) AS subtotal_material,
               COALESCE(SUM(oi.valor_servico),0)  AS subtotal_servico,
               COALESCE(SUM(oi.valor_total),0)    AS subtotal
        FROM orcamento_itens oi WHERE oi.orcamento_id=?
    ");
    $totStmt->execute([$orcId]);
    $tots = $totStmt->fetch();

    $ipiStmt = $pdo->prepare("
        SELECT COALESCE(SUM(oi.valor_material * c.perc_ipi / 100), 0) AS total_ipi
        FROM orcamento_itens oi
        JOIN produtos p  ON p.id  = oi.produto_id
        JOIN categorias c ON c.id = p.categoria_id
        WHERE oi.orcamento_id=? AND c.perc_ipi > 0
    ");
    $ipiStmt->execute([$orcId]);
    $totalIPI = (float)$ipiStmt->fetchColumn();

    $subtotal   = (float)$tots['subtotal'];
    $totalGeral = $subtotal + $totalIPI;

    $pdo->prepare("UPDATE orcamentos SET subtotal_material=?,subtotal_servico=?,subtotal=?,
                   total_ipi=?,desconto_valor=0,desconto_percentual=0,tipo_desconto='percentual',total_geral=? WHERE id=?")
        ->execute([$tots['subtotal_material'], $tots['subtotal_servico'], $subtotal,
                   $totalIPI, $totalGeral, $orcId]);
}

/* $vlr já é o valor efetivo com desconto aplicado */
function calcMargemItemPHP(float $vlr, float $pMat, ?array $f): float {
    if (!$f || $vlr <= 0) return 0.0;
    $vMat  = $vlr * $pMat / 100;
    $vSrv  = $vlr - $vMat;
    $desp  = $vlr * ((float)$f['perc_desp_admin'] + (float)$f['perc_desp_fixas']
                   + (float)$f['perc_comissao_venda'] + (float)$f['perc_pos_venda']
                   + (float)$f['perc_icms_venda']) / 100
           + $vMat * (float)$f['perc_imp_interno_material'] / 100
           + $vSrv * (float)$f['perc_imp_interno_servico']  / 100
           + (float)($f['valor_montagem'] ?? 0)
           - (float)($f['icms_custo_unitario'] ?? 0);
    return $vlr > 0 ? (($vlr - (float)$f['custo_unitario'] - $desp) / $vlr) * 100 : 0.0;
}
