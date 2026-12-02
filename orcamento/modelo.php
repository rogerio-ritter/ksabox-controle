<?php
// Persistência do catálogo dinâmico. Áreas em centésimos de m², dinheiro em centavos.
function preOrcCarregarModelo(PDO $pdo, array $catalogo): array
{
    $catalogo['tipos'] = [];
    foreach ($pdo->query('SELECT * FROM pre_orcamento_tipos_modulo ORDER BY ordem, id') as $r) {
        $catalogo['tipos'][(int)$r['id']] = ['nome'=>$r['nome'], 'piso'=>(int)$r['piso'], 'parede'=>(int)$r['parede'], 'ativo'=>(bool)$r['ativo'], 'ordem'=>(int)$r['ordem']];
    }
    $catalogo['unidades'] = [];
    foreach ($pdo->query('SELECT * FROM pre_orcamento_unidades_preco ORDER BY nome') as $r) {
        $catalogo['unidades'][$r['id']] = ['nome'=>$r['nome'], 'sigla'=>$r['sigla'], 'base'=>$r['base'], 'ativo'=>(bool)$r['ativo']];
    }
    $catalogo['categorias'] = [];
    foreach ($pdo->query('SELECT * FROM pre_orcamento_categorias ORDER BY ordem, id') as $r) {
        $catalogo['categorias'][$r['id']] = ['nome'=>$r['nome'], 'unidade'=>$r['unidade_id'], 'selecao'=>$r['selecao'], 'ativo'=>(bool)$r['ativo'], 'ordem'=>(int)$r['ordem']];
    }
    foreach (['itens'=>'item','chassis'=>'chassi'] as $colecao=>$singular) {
        $catalogo[$colecao] = [];
        foreach ($pdo->query('SELECT * FROM pre_orcamento_'.$colecao.' ORDER BY nome, id') as $r) {
            $catalogo[$colecao][$r['id']] = ['nome'=>$r['nome'], 'ativo'=>(bool)$r['ativo'], 'precos'=>[]];
            if ($colecao === 'itens') $catalogo[$colecao][$r['id']]['grupo'] = $r['categoria_id'];
        }
        foreach ($pdo->query('SELECT * FROM pre_orcamento_'.$singular.'_precos ORDER BY faixa') as $r) {
            $catalogo[$colecao][$r['componente_id']]['precos'][(int)$r['tipo_id']][(int)$r['faixa']] = (int)$r['centavos'];
        }
    }
    $catalogo['formato'] = 2;
    return $catalogo;
}

function preOrcPrecosCompletos(array $componente, int $tipo): bool
{
    $p = $componente['precos'][$tipo] ?? [];
    return count($p) === 4 && array_keys($p) === [0,1,2,3];
}

function preOrcCatalogoDisponivel(array $c): array
{
    $c['unidades']=array_filter($c['unidades'],fn($u)=>$u['ativo']);
    $c['categorias'] = array_filter($c['categorias'], fn($g) => $g['ativo'] && !empty($c['unidades'][$g['unidade']]['ativo']));
    $c['itens'] = array_filter($c['itens'], fn($i) => $i['ativo'] && isset($c['categorias'][$i['grupo']]));
    $c['chassis'] = array_filter($c['chassis'], fn($i) => $i['ativo']);
    $c['tipos'] = array_filter($c['tipos'], function($t, $id) use ($c) {
        if (!$t['ativo']) return false;
        foreach ($c['chassis'] as $chassi) if (preOrcPrecosCompletos($chassi, (int)$id)) return true;
        return false;
    }, ARRAY_FILTER_USE_BOTH);
    return $c;
}

function preOrcGravarComponentes(PDO $pdo, array $c): void
{
    foreach (['itens'=>'item','chassis'=>'chassi'] as $colecao=>$singular) {
        $sql = $colecao === 'itens'
            ? 'INSERT INTO pre_orcamento_itens (id,nome,ativo,categoria_id) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE nome=VALUES(nome),ativo=VALUES(ativo),categoria_id=VALUES(categoria_id)'
            : 'INSERT INTO pre_orcamento_chassis (id,nome,ativo) VALUES (?,?,?) ON DUPLICATE KEY UPDATE nome=VALUES(nome),ativo=VALUES(ativo)';
        $stmt = $pdo->prepare($sql);
        $preco = $pdo->prepare('INSERT INTO pre_orcamento_'.$singular.'_precos (componente_id,tipo_id,faixa,centavos) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE centavos=VALUES(centavos)');
        foreach ($c[$colecao] as $id=>$r) {
            $args = [(string)$id,$r['nome'],(int)$r['ativo']];
            if ($colecao === 'itens') $args[]=$r['grupo'];
            $stmt->execute($args);
            $pdo->prepare('DELETE FROM pre_orcamento_'.$singular.'_precos WHERE componente_id=?')->execute([(string)$id]);
            foreach ($r['precos'] as $tipo=>$faixas) {
                foreach ($faixas as $faixa=>$valor) if ($valor !== null) $preco->execute([(string)$id,$tipo,$faixa,$valor]);
            }
        }
    }
}

function preOrcArea(int|float $area): string
{
    return rtrim(rtrim(number_format($area, 2, ',', '.'), '0'), ',');
}

function preOrcModulosHistorico(array $dados): array
{
    if (($dados['versao_formato'] ?? 1) === 2) return $dados['modulos'];
    $lista=[];
    foreach ($dados['modulos'] as $area=>$m) {
        $m['nome_tipo']='Módulo de '.preOrcArea((float)$area).' m²';
        $m['area']=(float)$area;
        $lista[]=$m;
    }
    return $lista;
}
