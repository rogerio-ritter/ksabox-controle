'use strict';

const catalogo = JSON.parse(document.getElementById('catalogo').textContent);
const moeda = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });
const numero = new Intl.NumberFormat('pt-BR');
const formatar = centavos => moeda.format(centavos / 100);
const projeto = document.getElementById('projeto');
const camposCliente = Array.from(projeto.querySelectorAll('[data-cliente]'));
const modelos = Array.from(projeto.querySelectorAll('.model'), bloco => ({
    bloco,
    area: Number(bloco.dataset.area),
    quantidade: bloco.querySelector('input[type=number]'),
    chassi: bloco.querySelector('[data-chassi]'),
    escolhas: Array.from(bloco.querySelectorAll('[data-item]')),
}));
const visualizarBotao = document.getElementById('visualizar-proposta');
const enviarBotao = document.getElementById('enviar-proposta');
const abrirPdf = document.getElementById('abrir-pdf');
const visualizadorPdf = document.getElementById('visualizador-pdf');
const arquivoPdf = document.getElementById('arquivo-pdf');
const statusProposta = document.getElementById('resultado-proposta');
let configuracao = null;
let assinatura = '';
let referencia = catalogo.referencia;
let propostaSalva = null;
let processando = false;
let referenciaUsada = false;

function atualizarAcoes() {
    visualizarBotao.disabled = !configuracao || processando;
    enviarBotao.disabled = !configuracao || processando || Boolean(propostaSalva?.enviado);
}

function mostrarStatus(mensagem, erro = false) {
    statusProposta.textContent = mensagem;
    statusProposta.classList.toggle('notice', erro);
}

function componentes({ area, chassi, selecionados }, faixa) {
    const { nome, precos } = catalogo.chassis[chassi];
    const base = { id: `chassi-${chassi}`, nome, valor: precos[area][faixa] };
    const opcoes = selecionados.map(id => {
        const item = catalogo.itens[id];
        const taxa = item.precos[area][faixa];
        const unidade = catalogo.unidades[item.grupo];
        let valor = taxa;
        if (unidade === 'm² de parede') valor = Math.round(taxa * catalogo.paredes[area] / 100);
        if (unidade === 'm² de piso') valor = taxa * area;
        return { id, nome: item.nome, valor };
    });
    return [base, ...opcoes];
}

function calcular(modulos, uf, faixa) {
    const itens = new Map();
    const unidades = modulos.reduce((soma, modelo) => soma + modelo.quantidade, 0);

    for (const modulo of modulos) {
        if (!modulo.quantidade) continue;
        for (const { id, nome, valor } of componentes(modulo, faixa)) {
            itens.set(id, { nome, valor: (itens.get(id)?.valor ?? 0) + valor * modulo.quantidade });
        }
    }

    const frete = uf ? (catalogo.fretes[uf] ?? catalogo.fretes.outros) : null;
    const fretePendente = frete?.tipo === 'cotar';
    if (frete) {
        const valor = frete.precos?.[faixa];
        itens.set('frete', {
            nome: 'Frete',
            valor: fretePendente ? null : valor * (frete.tipo === 'modulo' ? unidades : 1),
        });
    }
    const total = Array.from(itens.values()).reduce((soma, { valor }) => soma + (valor ?? 0), 0);
    return { itens, unidades, total, fretePendente };
}

function renderizarComparativo(modulos, faixaAtual) {
    const tabela = document.getElementById('comparativo');
    tabela.replaceChildren();
    for (const [faixa, intervalo] of catalogo.faixas.entries()) {
        const linha = tabela.insertRow();
        const cabecalho = document.createElement('th');
        cabecalho.scope = 'row';
        cabecalho.textContent = `Faixa ${faixa + 1} · ${intervalo}`;
        if (faixa === faixaAtual) {
            linha.classList.add('faixa-ativa');
            cabecalho.textContent += ' (aplicada)';
        }
        linha.append(cabecalho);
        for (const modulo of modulos) {
            const valor = componentes(modulo, faixa).reduce((soma, item) => soma + item.valor, 0);
            linha.insertCell().textContent = formatar(valor);
        }
    }
}

function atualizar() {
    const valido = modelos.every(({ quantidade }) => quantidade.validity.valid);
    const modulos = modelos.map(({ area, quantidade, chassi, escolhas }) => ({
        area,
        quantidade: quantidade.valueAsNumber,
        chassi: chassi.value,
        selecionados: escolhas.filter(campo => campo.value && (campo.type !== 'checkbox' || campo.checked)).map(campo => campo.value),
    }));
    const areaTotal = modulos.reduce((soma, modulo) => soma + modulo.area * modulo.quantidade, 0);
    const indice = catalogo.limites.findIndex(limite => areaTotal <= limite);
    const faixa = indice === -1 ? catalogo.limites.length : indice;
    const temProjeto = valido && areaTotal > 0;
    const uf = document.getElementById('uf').value;
    const resultado = temProjeto ? calcular(modulos, uf, faixa) : null;
    const media = resultado && catalogo.comercial ? `${formatar(resultado.total / areaTotal)}/m²` : '';
    const rotuloFaixa = temProjeto ? `Faixa ${faixa + 1}` : '—';
    configuracao = temProjeto ? { uf, modulos: Object.fromEntries(modulos.map(modulo => [modulo.area, {
        quantidade: modulo.quantidade,
        chassi: modulo.quantidade ? modulo.chassi : null,
        selecionados: modulo.quantidade ? modulo.selecionados : [],
    }])) } : null;
    if (configuracao && catalogo.comercial) {
        const contato = Object.fromEntries(camposCliente.map(campo => [campo.dataset.cliente, campo.value.trim()]));
        configuracao = Object.values(contato).every(Boolean) ? { ...configuracao, contato } : null;
    }
    const novaAssinatura = JSON.stringify(configuracao);
    if (novaAssinatura !== assinatura) {
        assinatura = novaAssinatura;
        if (referenciaUsada) {
            referencia = Array.from(crypto.getRandomValues(new Uint8Array(16)), byte => byte.toString(16).padStart(2, '0')).join('');
            referenciaUsada = false;
            propostaSalva = null;
            visualizadorPdf.hidden = true;
            arquivoPdf.removeAttribute('src');
            mostrarStatus('');
        }
    }
    atualizarAcoes();

    for (const modulo of modulos) {
        const itens = componentes(modulo, temProjeto ? faixa : 0);
        const valor = itens.reduce((soma, item) => soma + item.valor, 0);
        if (catalogo.comercial) document.getElementById(`chassi-${modulo.area}`).textContent = formatar(itens[0].valor);
        document.getElementById(`preco-modulo-${modulo.area}`).textContent = `${formatar(valor)} por módulo, sem frete`;
    }
    if (catalogo.comercial) {
        renderizarComparativo(modulos, temProjeto ? faixa : -1);
        document.getElementById('media').textContent = media || '—';
    }

    document.getElementById('quantidade-invalida').hidden = valido;
    document.getElementById('vazio').hidden = temProjeto || !valido;
    document.getElementById('rotulo-total').textContent = resultado?.fretePendente ? 'Subtotal sem frete' : 'Total estimado';
    document.getElementById('total').textContent = resultado ? formatar(resultado.total) : '—';
    document.getElementById('area').textContent = resultado ? `${numero.format(areaTotal)} m²` : '—';
    document.getElementById('faixa-topo').textContent = rotuloFaixa;
    document.getElementById('resumo-area').textContent = resultado
        ? `${numero.format(areaTotal)} m² · ${rotuloFaixa}${media ? ' · ' + media : ''} · ${numero.format(resultado.unidades)} ${resultado.unidades === 1 ? 'módulo' : 'módulos'}`
        : '';

    const lista = document.getElementById('itens');
    lista.replaceChildren();
    if (!resultado) return;

    for (const [id, { nome, valor }] of resultado.itens) {
        if (!catalogo.comercial) {
            const item = document.createElement('li');
            item.textContent = id === 'frete' ? `Frete ${valor === null ? 'a cotar' : 'incluído'}` : nome;
            lista.append(item);
            continue;
        }
        const linha = document.createElement('div');
        const titulo = document.createElement('dt');
        const preco = document.createElement('dd');
        titulo.textContent = nome;
        preco.textContent = valor === null ? 'A cotar' : formatar(valor);
        linha.append(titulo, preco);
        lista.append(linha);
    }
}

async function solicitarProposta(acao, referenciaAtual, selecao = {}) {
    const resposta = await fetch('api.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ ...selecao, acao, csrf: catalogo.csrf, versao: catalogo.versao, referencia: referenciaAtual }),
    });
    const dados = await resposta.json();
    if (!resposta.ok) throw new Error(dados.message);
    return dados;
}

async function executarProposta(acao) {
    if (!configuracao || processando) return;
    const atual = referencia;
    referenciaUsada = true;
    processando = true;
    atualizarAcoes();
    mostrarStatus('Salvando pré-orçamento…');
    try {
        const salva = propostaSalva ?? await solicitarProposta('salvar', atual, configuracao);
        if (atual !== referencia) return;
        propostaSalva = salva;

        if (acao === 'visualizar') {
            const url = 'pdf.php?ref=' + atual;
            abrirPdf.href = url;
            if (arquivoPdf.getAttribute('src') !== url) arquivoPdf.src = url;
            visualizadorPdf.hidden = false;
            mostrarStatus(`Pré-orçamento ${salva.numero} salvo · ${formatar(salva.total)}.`);
            return;
        }

        mostrarStatus('Enviando por e-mail…');
        const envio = await solicitarProposta('enviar', atual);
        if (atual !== referencia) return;
        propostaSalva.enviado = true;
        mostrarStatus(envio.teste ? 'Envio simulado no ambiente de teste. Nenhum e-mail saiu do servidor.'
            : `Pré-orçamento ${salva.numero} enviado para o e-mail informado.`);
    } catch (erro) {
        if (atual === referencia) mostrarStatus(erro.message || 'Não foi possível concluir. Tente novamente.', true);
    } finally {
        processando = false;
        atualizarAcoes();
    }
}

visualizarBotao.hidden = false;
enviarBotao.hidden = false;
visualizarBotao.addEventListener('click', () => executarProposta('visualizar'));
enviarBotao.addEventListener('click', () => executarProposta('enviar'));

for (const { bloco, quantidade } of modelos) {
    for (const botao of bloco.querySelectorAll('[data-passo]')) {
        botao.hidden = false;
        botao.addEventListener('click', () => {
            const atual = quantidade.validity.valid ? quantidade.valueAsNumber : 0;
            quantidade.value = Math.min(Number(quantidade.max), Math.max(0, atual + Number(botao.dataset.passo)));
            atualizar();
        });
    }
}

projeto.addEventListener('input', atualizar);
projeto.addEventListener('submit', evento => evento.preventDefault());
atualizar();
