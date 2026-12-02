<?php
if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) { http_response_code(404); exit; }
require_once __DIR__.'/catalogo.php';
function preOrcMigrarModulos(PDO $pdo): void
{
    $pdo->exec(file_get_contents(__DIR__.'/../docs/modulos-schema.sql'));
    $pdo->beginTransaction();
    try {
        $registro=$pdo->query('SELECT dados FROM pre_orcamento_catalogo WHERE id=1 FOR UPDATE')->fetchColumn();
        if (!$registro) throw new RuntimeException('Instale o catálogo antes da migração.');
        if ($pdo->query("SELECT 1 FROM pre_orcamento_migracoes WHERE versao='modulos-v2'")->fetchColumn()) { $pdo->commit(); return; }
        $c=atualizarFormatoPreOrcamento(json_decode($registro,true,512,JSON_THROW_ON_ERROR));
        $tipo=$pdo->prepare('INSERT INTO pre_orcamento_tipos_modulo (id,nome,piso,parede,ordem,ativo) VALUES (?,?,?,?,?,1)');
        foreach (PRE_ORC_MODELOS as $area=>$parede) $tipo->execute([$area,"Módulo de $area m²",$area*100,$parede,$area]);
        $unidade=$pdo->prepare('INSERT INTO pre_orcamento_unidades_preco (id,nome,sigla,base) VALUES (?,?,?,?)');
        foreach (['modulo'=>['Por módulo','módulo'],'piso'=>['Por m² de piso','m²'],'parede'=>['Por m² de parede','m²']] as $id=>[$nome,$sigla]) $unidade->execute([$id,$nome,$sigla,$id]);
        $cat=$pdo->prepare('INSERT INTO pre_orcamento_categorias (id,nome,unidade_id,selecao,ordem) VALUES (?,?,?,?,?)');
        $ordem=0;
        foreach (PRE_ORC_GRUPOS as $id=>[$nome,$unidadeNome]) $cat->execute([$id,$nome,$unidadeNome==='m² de piso'?'piso':($unidadeNome==='m² de parede'?'parede':'modulo'),$id==='adicionais'?'multipla':'unica',++$ordem]);
        preOrcGravarComponentes($pdo,$c);
        $pdo->exec("INSERT INTO pre_orcamento_migracoes (versao) VALUES ('modulos-v2')");
        $pdo->exec('UPDATE pre_orcamento_catalogo SET versao=versao+1 WHERE id=1');
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    preOrcMigrarModulos(db(true));
    echo "Migração de módulos concluída. Catálogo existente preservado.\n";
}
