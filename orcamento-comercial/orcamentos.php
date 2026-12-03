<?php

require_once __DIR__ . '/../orcamento/propostas.php';
$usuario = requirePreOrcamentoInterno();
header('Cache-Control: no-store');

$registros = [];
$erro = false;
$antes = filter_input(INPUT_GET, 'antes', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
try {
    $stmt = db(true)->prepare("SELECT id, referencia, total_centavos, criado_em, email_enviado_em,
        JSON_UNQUOTE(JSON_EXTRACT(dados, '$.contato.nome')) AS cliente
        FROM pre_orcamento_propostas_comerciais
        WHERE usuario_id = ? AND (? IS NULL OR id < ?) ORDER BY id DESC LIMIT 26");
    $stmt->execute([$usuario, $antes, $antes]);
    $registros = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log('Orçamentos comerciais: ' . $e->getMessage());
    http_response_code(503);
    $erro = true;
}
$temMais = count($registros) === 26;
if ($temMais) array_pop($registros);
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Meus orçamentos | Ksabox</title>
    <link rel="stylesheet" href="../orcamento/simulador.css">
</head>
<body>
<main class="wrap">
    <header class="intro">
        <h1>Meus orçamentos</h1>
        <nav class="identificado" aria-label="Área comercial"><a href="./">Novo orçamento</a><a href="cadastros.php">Cadastros</a><?php if (isAdmin()): ?><a href="<?= APP_URL ?>/orcamento/orcamentos.php?origem=comercial">Todos os pré-orçamentos</a><a href="<?= APP_URL ?>/dashboard.php">Painel</a><?php endif; ?><a href="../logout.php">Sair</a></nav>
    </header>
    <section class="panel faixas">
        <?php if ($erro): ?>
        <p class="notice" role="alert">Não foi possível carregar os orçamentos. Tente novamente mais tarde.</p>
        <?php elseif (!$registros): ?>
        <p>Nenhum orçamento encontrado.</p>
        <?php else: ?>
        <div class="faixas-tabela historico-comercial">
            <table>
                <thead><tr><th scope="col">Orçamento</th><th scope="col">Cliente</th><th scope="col">Salvo em</th><th scope="col">Total</th><th scope="col">E-mail</th></tr></thead>
                <tbody>
                    <?php foreach ($registros as $registro): ?>
                    <tr>
                        <td><a href="pdf.php?ref=<?= h($registro['referencia']) ?>" target="_blank" rel="noopener noreferrer"><?= h(preOrcNumero((int) $registro['id'], true)) ?> · PDF<span class="sr-only"> (nova aba)</span></a></td>
                        <td><?= h($registro['cliente']) ?></td>
                        <td><?= h(dateTimeBr($registro['criado_em'])) ?></td>
                        <td><?= moneyBr($registro['total_centavos'] / 100) ?></td>
                        <td><?= $registro['email_enviado_em'] ? 'Enviado' : 'Pendente' ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
        <?php if ($antes || $temMais): ?>
        <nav class="identificado" aria-label="Páginas de orçamentos">
            <?php if ($antes): ?><a href="orcamentos.php">Mais recentes</a><?php endif; ?>
            <?php if ($temMais): ?><a href="?antes=<?= (int) end($registros)['id'] ?>">Mais antigos</a><?php endif; ?>
        </nav>
        <?php endif; ?>
    </section>
</main>
</body>
</html>
