<?php
function preOrcCompor(array $catalogo, mixed $entrada, mixed $uf): array
{
    if (!is_array($entrada) || !array_is_list($entrada) || !$entrada || count($entrada)>100 || !is_string($uf) || ($uf!==''&&!in_array($uf,PRE_ORC_UFS,true))) {
        throw new PreOrcErro('Adicione de 1 a 100 configurações válidas e confira a entrega.',422);
    }
    $c=preOrcCatalogoDisponivel($catalogo);
    $modulos=[]; $area100=0; $quantidadeTotal=0; $ids=[];
    foreach ($entrada as $linha) {
        if (!is_array($linha)) throw new PreOrcErro('Configuração inválida.',422);
        $id=$linha['linha_id']??null; $tipo=$linha['tipo_modulo_id']??null; $q=$linha['quantidade']??null;
        if (!is_string($id)||!preg_match('/\A[a-zA-Z0-9_-]{1,64}\z/',$id)||isset($ids[$id])) throw new PreOrcErro('Identificador de configuração inválido ou repetido.',422);
        $ids[$id]=true;
        if (!is_int($tipo)||!isset($c['tipos'][$tipo])) throw new PreOrcErro('Um tipo de módulo está indisponível. Atualize o catálogo e revise o orçamento.',422);
        if (!is_int($q)||$q<1||$q>9999) throw new PreOrcErro('Informe de 1 a 9.999 módulos por configuração.',422);
        $chassi=$linha['chassi_id']??null;
        if (!is_string($chassi)||!isset($c['chassis'][$chassi])||!preOrcPrecosCompletos($c['chassis'][$chassi],$tipo)) throw new PreOrcErro('Selecione um chassi disponível para este tipo.',422);
        $escolhas=$linha['selecionados']??null;
        if (!is_array($escolhas)||!array_is_list($escolhas)||count($escolhas)>500) throw new PreOrcErro('Seleção de componentes inválida.',422);
        $selecionados=[]; $grupos=[];
        foreach ($escolhas as $itemId) {
            $item=is_string($itemId)?($c['itens'][$itemId]??null):null;
            if (!$item||!preOrcPrecosCompletos($item,$tipo)) throw new PreOrcErro('Um componente está indisponível para este tipo. Revise a configuração.',422);
            $g=$item['grupo'];
            if (isset($selecionados[$itemId]) || ($c['categorias'][$g]['selecao']==='unica'&&isset($grupos[$g]))) throw new PreOrcErro('Respeite o modo de seleção de cada categoria.',422);
            $grupos[$g]=true; $selecionados[$itemId]=$item;
        }
        $area100+=$c['tipos'][$tipo]['piso']*$q;
        $quantidadeTotal+=$q;
        $modulos[]=['linha_id'=>$id,'tipo_modulo_id'=>$tipo,'quantidade'=>$q,'chassi_id'=>$chassi,'selecionados'=>$selecionados];
    }
    $faixa=0;
    foreach (PRE_ORC_LIMITES as $limite) if ($area100>$limite*100) $faixa++;
    $total=0;
    foreach ($modulos as &$m) {
        $tipo=$c['tipos'][$m['tipo_modulo_id']]; $chassi=$c['chassis'][$m['chassi_id']];
        $itens=[['id'=>'chassi-'.$m['chassi_id'],'nome'=>$chassi['nome'],'categoria'=>'Chassi','unidade'=>'Por módulo','base'=>'modulo','taxa'=>$chassi['precos'][$m['tipo_modulo_id']][$faixa],'unitario'=>$chassi['precos'][$m['tipo_modulo_id']][$faixa]]];
        foreach ($m['selecionados'] as $id=>$item) {
            $cat=$c['categorias'][$item['grupo']]; $un=$c['unidades'][$cat['unidade']];
            $taxa=$item['precos'][$m['tipo_modulo_id']][$faixa];
            $base=match($un['base']) { 'parede'=>$tipo['parede'], 'piso'=>$tipo['piso'], default=>100 };
            $valor=intdiv($taxa*$base+50,100);
            $itens[]=['id'=>(string)$id,'nome'=>$item['nome'],'categoria'=>$cat['nome'],'unidade'=>$un['nome'],'base'=>$un['base'],'taxa'=>$taxa,'unitario'=>$valor];
        }
        unset($m['selecionados']);
        $m+=['nome_tipo'=>$tipo['nome'],'area'=>$tipo['piso']/100,'parede'=>$tipo['parede']/100,'itens'=>$itens,'unitario'=>array_sum(array_column($itens,'unitario'))];
        $m['subtotal']=$m['unitario']*$m['quantidade'];
        $total+=$m['subtotal'];
        if ($total>9007199254740991) throw new PreOrcErro('Total acima do limite. Reduza as quantidades.',422);
    }
    unset($m);
    $frete=null;
    if ($uf!=='') {
        $regra=$c['fretes'][$uf]??$c['fretes']['outros'];
        $frete=$regra['tipo']==='cotar'?null:$regra['precos'][$faixa]*($regra['tipo']==='modulo'?$quantidadeTotal:1);
        $total+=$frete??0;
    }
    if ($total>9007199254740991) throw new PreOrcErro('Total acima do limite. Reduza as quantidades.',422);
    return ['versao_formato'=>2,'versao_catalogo'=>$c['versao'],'nome_tabela'=>$c['nome_tabela'],'modulos'=>$modulos,'area'=>$area100/100,'faixa'=>$faixa+1,'destino'=>$uf,'frete'=>$frete,'total'=>$total];
}
