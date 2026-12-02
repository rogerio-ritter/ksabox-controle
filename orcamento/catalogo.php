<?php

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';

const PRE_ORC_MODELOS = [18 => 6350, 27 => 8087]; // Área de parede em centésimos de m².
const PRE_ORC_UFS = ['AC', 'AL', 'AP', 'AM', 'BA', 'CE', 'DF', 'ES', 'GO', 'MA', 'MT', 'MS', 'MG', 'PA', 'PB', 'PR', 'PE', 'PI', 'RJ', 'RN', 'RS', 'RO', 'RR', 'SC', 'SP', 'SE', 'TO'];
const PRE_ORC_FRETES = ['modulo' => 'Por módulo', 'entrega' => 'Por entrega', 'cotar' => 'A cotar'];
const PRE_ORC_FAIXAS = ['Até 90 m²', 'Acima de 90 até 216 m²', 'Acima de 216 até 720 m²', 'Acima de 720 m²'];
const PRE_ORC_LIMITES = [90, 216, 720];
const PRE_ORC_GRUPOS = [
    'parede' => ['Paredes', 'm² de parede'],
    'piso' => ['Piso', 'm² de piso'],
    'forro' => ['Forro', 'm² de piso'],
    'esquadrias' => ['Esquadrias', 'módulo'],
    'montagem' => ['Montagem e içamento', 'módulo'],
    'eletrica' => ['Elétrica', 'módulo'],
    'hidraulica' => ['Hidráulica', 'módulo'],
    'banheiro' => ['Banheiro', 'módulo'],
    'adicionais' => ['Adicionais', 'módulo'],
];

function precosFaixas(float $inicio, float $fim, mixed $anterior = null): array
{
    if ($anterior !== null && $anterior !== (int) round($inicio)) {
        return array_fill(0, 4, $anterior);
    }

    return array_map(static fn ($i) => (int) round($inicio + ($fim - $inicio) * $i / 3), range(0, 3));
}

function atualizarFaixasPreOrcamento(array $catalogo): array
{
    if (isset($catalogo['itens'])) {
        return $catalogo;
    }

    $anterior = $catalogo['precos'] ?? [];
    $fator = 39306 / 24519;
    $catalogo['chassi'] = [
        18 => precosFaixas(2551900, 2399200, $anterior['chassi18'] ?? null),
        27 => precosFaixas(2551900 * $fator, 2399200 * $fator, $anterior['chassi27'] ?? null),
    ];
    $opcoes = [
        'la' => ['parede', 'Isopainel de lã de rocha 75 mm', [38100, 34200]],
        'pir' => ['parede', 'Isopainel PIR 50 mm', [19812, 17784]],
        'piso' => ['piso', 'Piso SPC 4 mm + manta IXPE 1 mm', [12800, 11800]],
        'forro' => ['forro', 'Forro PVC amadeirado', [5060, 4620]],
        'esquadrias' => ['esquadrias', 'Esquadrias de vidro instaladas', [590000, 462000], [730000, 592000]],
        'montagem' => ['montagem', 'Montagem da estrutura e içamento', [795000, 695000], [1192500, 1042500]],
        'eletrica' => ['eletrica', 'Elétrica instalada', [160000, 120000]],
        'hidraulica' => ['hidraulica', 'Hidráulica instalada', [120000, 90000]],
        'banheiro' => ['banheiro', 'Banheiro instalado', [345200, 263500]],
    ];
    $catalogo['itens'] = [];
    foreach ($opcoes as $chave => $opcao) {
        [$grupo, $nome, $faixas18] = $opcao;
        $faixas27 = $opcao[3] ?? $faixas18;
        $codigo18 = isset($opcao[3]) ? $chave . '18' : $chave;
        $codigo27 = isset($opcao[3]) ? $chave . '27' : $chave;
        $catalogo['itens'][$chave] = [
            'grupo' => $grupo, 'nome' => $nome, 'ativo' => true,
            'precos' => [
                18 => precosFaixas($faixas18[0], $faixas18[1], $anterior[$codigo18] ?? null),
                27 => precosFaixas($faixas27[0], $faixas27[1], $anterior[$codigo27] ?? null),
            ],
        ];
    }

    $catalogo['fretes'] ??= ['SC' => ['tipo' => 'modulo', 'valor' => 100000], 'outros' => ['tipo' => 'cotar', 'valor' => null]];
    foreach ($catalogo['fretes'] as $uf => &$frete) {
        $valor = $frete['valor'];
        $frete['precos'] = $uf === 'SC' && $frete['tipo'] === 'modulo' && $valor === 100000
            ? precosFaixas(100000, 25000)
            : ($valor === null ? null : array_fill(0, 4, $valor));
        unset($frete['valor']);
    }
    unset($frete, $catalogo['precos']);

    return $catalogo;
}

function atualizarFormatoPreOrcamento(array $catalogo): array
{
    $catalogo = atualizarFaixasPreOrcamento($catalogo);
    if (!isset($catalogo['chassis'])) {
        $catalogo['chassis'] = [
            'padrao' => ['nome' => 'Chassi padrão', 'ativo' => true, 'precos' => $catalogo['chassi']],
        ];
        unset($catalogo['chassi']);
    }
    $catalogo['nome_tabela'] ??= '11-2026';
    return $catalogo;
}

function carregarCatalogoPreOrcamento(PDO $pdo): ?array
{
    $propria=!$pdo->inTransaction();
    if ($propria) $pdo->beginTransaction();
    try {
    $registro = $pdo->query('SELECT dados, versao FROM pre_orcamento_catalogo WHERE id = 1 LOCK IN SHARE MODE')->fetch();
    if (!$registro) {
        if ($propria) $pdo->commit();
        return null;
    }

    $catalogo = json_decode($registro['dados'], true, 512, JSON_THROW_ON_ERROR);
    $catalogo['versao'] = (int) $registro['versao'];
    $resultado=preOrcCarregarModelo($pdo, atualizarFormatoPreOrcamento($catalogo));
    if ($propria) $pdo->commit();
    return $resultado;
    } catch (Throwable $e) { if ($propria && $pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

function salvarCatalogoPreOrcamento(PDO $pdo, array $catalogo, int $versao): bool
{
    unset($catalogo['versao']);
    $propria=!$pdo->inTransaction();
    if ($propria) $pdo->beginTransaction();
    try {
        $registro=$pdo->query('SELECT dados, versao FROM pre_orcamento_catalogo WHERE id=1 FOR UPDATE')->fetch();
        if ((int)$registro['versao'] !== $versao) { if ($propria) $pdo->rollBack(); return false; }
        preOrcGravarComponentes($pdo,$catalogo);
        $legado=json_decode($registro['dados'],true,512,JSON_THROW_ON_ERROR);
        $legado['fretes']=$catalogo['fretes'];
        $legado['nome_tabela']=$catalogo['nome_tabela'];
        $pdo->prepare('UPDATE pre_orcamento_catalogo SET dados=?, versao=versao+1 WHERE id=1')->execute([json_encode($legado,JSON_THROW_ON_ERROR)]);
        if ($propria) $pdo->commit();
        return true;
    } catch (Throwable $e) { if ($propria && $pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

require_once __DIR__.'/modelo.php';

function valorPreOrcamento(mixed $valor, string $campo): int
{
    if (!is_string($valor) || !preg_match('/\A([0-9]{1,7})(?:[.,]([0-9]{1,2}))?\z/', trim($valor), $partes)) {
        throw new InvalidArgumentException("Informe um valor válido para {$campo}, com até duas casas decimais e sem separador de milhares.");
    }

    return (int) $partes[1] * 100 + (int) str_pad($partes[2] ?? '', 2, '0');
}
