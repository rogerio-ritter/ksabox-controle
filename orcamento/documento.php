<?php

function preOrcGerarPdf(array $proposta, array $dados, bool $comercial = false): string
{
    $autoload = __DIR__ . '/vendor/autoload.php';
    if (!is_file($autoload)) {
        throw new PreOrcErro('A geração do PDF está indisponível no momento.', 503);
    }
    require_once $autoload;

    $numero = preOrcNumero((int) $proposta['id'], $comercial);
    $contato = $dados['contato'];
    $destino = $dados['destino'];
    $frete = $dados['frete'];
    $pendente = $destino !== '' && $frete === null;
    $logo = base64_encode(file_get_contents(__DIR__ . '/../assets/img/logo-orc.svg'));

    ob_start();
    ?>
    <!doctype html>
    <html lang="pt-BR">
    <head>
        <meta charset="utf-8">
        <title>Pré-orçamento <?= h($numero) ?> | Ksabox</title>
        <style>
            @page { margin: 16mm; }
            body { color: #222720; font: 10pt 'DejaVu Sans', sans-serif; }
            header { border-bottom: 1px solid #dedfd5; padding-bottom: 14pt; margin-bottom: 16pt; }
            h1 { font-size: 21pt; margin: 10pt 0 2pt; }
            h2 { font-size: 12pt; margin: 15pt 0 4pt; page-break-after: avoid; }
            tr { page-break-inside: avoid; }
            p { margin: 3pt 0; }
            .meta, .nota { color: #52594f; }
            table { width: 100%; border-collapse: collapse; table-layout: fixed; }
            thead { background: #edf2e7; }
            th, td { text-align: left; padding: 6pt 8pt; border-bottom: 1px solid #dedfd5; word-wrap: break-word; }
            .resumo { page-break-inside: avoid; margin-top: 14pt; padding: 9pt 10pt; background: #edf2e7; }
            .resumo strong { color: #285139; }
            .nota { margin-top: 8pt; font-size: 9pt; }
        </style>
    </head>
    <body>
        <header>
            <img src="data:image/svg+xml;base64,<?= $logo ?>" alt="Ksabox" width="120">
            <h1>Pré-orçamento <?= h($numero) ?></h1>
            <p class="meta">Salvo em <?= h(dateTimeBr($proposta['criado_em'])) ?></p>
        </header>
        <p><strong><?= h($contato['nome']) ?></strong></p>
        <p><?= h($contato['email']) ?> · <?= h($contato['telefone']) ?></p>
        <p>Área total de <?= h(preOrcArea($dados['area'])) ?> m² · Faixa <?= (int) $dados['faixa'] ?></p>
        <?php if (isset($dados['nome_tabela'])): ?>
        <p><strong>Tabela de preços:</strong> <?= h($dados['nome_tabela']) ?></p>
        <?php endif; ?>

        <?php foreach (preOrcModulosHistorico($dados) as $indice => $modulo): ?>
        <h2><?= h(preg_replace('/\s*m(?:²|2)(?![\p{L}\p{N}])/u', 'm2', $modulo['nome_tipo'])) ?> - Quantidade: <?= (int) $modulo['quantidade'] ?></h2>
        <table>
            <thead><tr><th scope="col">Valor por módulo, sem frete</th><th scope="col">Subtotal da configuração</th></tr></thead>
            <tbody>
                <tr><td><?= moneyBr($modulo['unitario'] / 100) ?></td><td><?= moneyBr($modulo['unitario']*$modulo['quantidade']/100) ?></td></tr>
            </tbody>
        </table>
        <?php endforeach; ?>

        <section class="resumo">
            <p><?= $destino === '' ? 'Frete não incluído.' : 'Frete para ' . h($destino) . ': ' . ($pendente ? 'a cotar' : 'incluído no total') ?></p>
            <p><strong><?= $pendente ? 'Subtotal sem frete' : 'Total estimado' ?>: <?= moneyBr($proposta['total_centavos'] / 100) ?></strong></p>
        </section>
        <p class="nota">Valores estimados. Para orçamento final, condições de pagamento e prazo de entrega, sujeitos à confirmação do projeto e das condições de entrega.</p>
        <p class="nota">Entre em contato para obter informações sobre condições de pagamento e prazo de entrega.</p>
        <p class="nota">Email: sales@ksabox.com.br</p>
        <p class="nota">Whatsapp: (41) 98428-2703</p>
    </body>
    </html>
    <?php
    $html = ob_get_clean();
    $dompdf = new \Dompdf\Dompdf(['isRemoteEnabled' => false, 'isJavascriptEnabled' => false]);
    $dompdf->setPaper('A4');
    $dompdf->loadHtml($html, 'UTF-8');
    $dompdf->render();
    return $dompdf->output();
}
