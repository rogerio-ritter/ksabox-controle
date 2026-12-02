'use strict';
let catalogo = JSON.parse(document.getElementById('catalogo').textContent);
const el = id => document.getElementById(id);
const moeda = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });
const numero = new Intl.NumberFormat('pt-BR', { maximumFractionDigits: 2 });
const formatar = c => moeda.format(c / 100);
const camposCliente = Array.from(el('projeto').querySelectorAll('[data-cliente]'));
let modulos = [], rascunho = null, configuracao = null, assinatura = '', referencia = catalogo.referencia;
let propostaSalva = null, processando = false, referenciaUsada = false, desatualizado = false;
const novoId = () => Array.from(crypto.getRandomValues(new Uint8Array(16)), b => b.toString(16).padStart(2, '0')).join('');
function criar(tag, texto, classe) {
    const n = document.createElement(tag);
    if (texto !== undefined) n.textContent = texto;
    if (classe) n.className = classe;
    return n;
}
function status(m, erro = false) { el('resultado-proposta').textContent = m; el('resultado-proposta').classList.toggle('notice', erro); }
function completos(item, tipo) { return item && [0, 1, 2, 3].every(f => Number.isSafeInteger(item.precos?.[tipo]?.[f])); }
function componentes(m, faixa) {
    const t = catalogo.tipos[m.tipo_modulo_id], chassi = catalogo.chassis[m.chassi_id];
    if (!t || !completos(chassi, m.tipo_modulo_id)) throw new Error('Tipo ou chassi indisponível. Edite ou retire esta configuração.');
    const itens = [{ id: `chassi-${m.chassi_id}`, nome: chassi.nome, valor: chassi.precos[m.tipo_modulo_id][faixa] }];
    const vistos = new Set(), grupos = new Set();
    for (const id of m.selecionados) {
        const item = catalogo.itens[id], cat = catalogo.categorias[item?.grupo], unidade = catalogo.unidades[cat?.unidade];
        if (!item || !cat || !unidade || !completos(item, m.tipo_modulo_id)) throw new Error('Componente indisponível. Edite esta configuração.');
        if (vistos.has(id) || (cat.selecao === 'unica' && grupos.has(item.grupo))) throw new Error('O modo de seleção da categoria mudou. Edite esta configuração.');
        vistos.add(id); grupos.add(item.grupo);
        const base = unidade.base === 'parede' ? t.parede : unidade.base === 'piso' ? t.piso : 100;
        itens.push({ id, nome: item.nome, valor: Number((BigInt(item.precos[m.tipo_modulo_id][faixa]) * BigInt(base) + 50n) / 100n) });
    }
    return itens;
}
function faixaProjeto(lista) {
    const area100 = lista.reduce((s, m) => s + (catalogo.tipos[m.tipo_modulo_id]?.piso ?? 0) * m.quantidade, 0);
    const i = catalogo.limites.findIndex(l => area100 <= l * 100);
    return { area100, faixa: i === -1 ? catalogo.limites.length : i };
}
const tiposOrdenados = () => Object.entries(catalogo.tipos).sort((a, b) => a[1].ordem - b[1].ordem || Number(a[0]) - Number(b[0]));
const tipoSelecionado = () => el('tipo-modulo').querySelector('input:checked')?.value;
function selecionarTipo(id) { for (const radio of el('tipo-modulo').querySelectorAll('input')) radio.checked = radio.value === String(id); }
function preencherTipos() {
    const atual = tipoSelecionado();
    el('tipo-modulo').replaceChildren();
    for (const [id, t] of tiposOrdenados()) {
        const label = criar('label', undefined, 'tipo-modulo-opcao'), radio = criar('input');
        radio.type = 'radio'; radio.name = 'tipo_modulo'; radio.value = id;
        label.append(radio, document.createTextNode(t.nome)); el('tipo-modulo').append(label);
    }
    selecionarTipo(catalogo.tipos[atual] ? atual : tiposOrdenados()[0]?.[0]);
    el('sem-tipos').hidden = Object.keys(catalogo.tipos).length > 0;
    el('novo-modulo').disabled = !Object.keys(catalogo.tipos).length;
}
function abrirEditor(m = null, editarId = null, foco = true) {
    if (rascunho) { status('Conclua ou cancele a configuração aberta antes de iniciar outra.', true); el('editor-titulo').focus(); return; }
    const tipo = m?.tipo_modulo_id ?? Number(tipoSelecionado()), t = catalogo.tipos[tipo];
    if (!t) { status('Este tipo está indisponível. Retire a configuração ou escolha outro módulo.', true); return; }
    const chassis = Object.entries(catalogo.chassis).filter(([, c]) => completos(c, tipo));
    rascunho = { modulo: m ? structuredClone(m) : { linha_id: novoId(), tipo_modulo_id: tipo, quantidade: 1, chassi_id: chassis[0]?.[0] ?? '', selecionados: [] }, editarId };
    el('editor-modulo').hidden = false; el('quantidade-modulo').disabled = false; el('quantidade-modulo').value = rascunho.modulo.quantidade;
    el('editor-titulo').textContent = t.nome; el('erro-editor').textContent = '';
    el('confirmar-modulo').textContent = editarId ? 'Salvar alterações do módulo' : 'Adicionar ao orçamento';
    el('cancelar-modulo').textContent = editarId ? 'Cancelar edição' : 'Cancelar módulo';
    const campos = el('componentes-editor'); campos.replaceChildren();
    const div = criar('div', undefined, 'model-option chassi'), label = criar('label', 'Chassi (obrigatório)'), select = criar('select');
    label.htmlFor = 'editor-chassi'; select.id = 'editor-chassi'; select.required = true;
    for (const [id, c] of chassis) select.append(new Option(c.nome, id));
    if (!chassis.some(([id]) => id === rascunho.modulo.chassi_id)) select.append(new Option('Chassi indisponível — selecione outro', rascunho.modulo.chassi_id));
    select.value = rascunho.modulo.chassi_id; div.append(label, select); campos.append(div);
    for (const [grupo, cat] of Object.entries(catalogo.categorias)) {
        const itens = Object.entries(catalogo.itens).filter(([, i]) => i.grupo === grupo && completos(i, tipo));
        if (!itens.length) continue;
        const d = criar(cat.selecao === 'multipla' ? 'fieldset' : 'div', undefined, 'model-option');
        if (cat.selecao === 'multipla') {
            d.append(criar('legend', cat.nome));
            for (const [id, item] of itens) {
                const check = criar('input'); check.type = 'checkbox'; check.value = id; check.dataset.item = '1'; check.checked = rascunho.modulo.selecionados.includes(id);
                const l = criar('label', undefined, 'check'); l.append(check, document.createTextNode(item.nome)); d.append(l);
            }
        } else {
            const l = criar('label', cat.nome), s = criar('select'); l.htmlFor = `categoria-${grupo}`; s.id = `categoria-${grupo}`; s.dataset.item = '1'; s.append(new Option('Não incluir', ''));
            for (const [id, item] of itens) s.append(new Option(item.nome, id));
            s.value = itens.find(([id]) => rascunho.modulo.selecionados.includes(id))?.[0] ?? ''; d.append(l, s);
        }
        campos.append(d);
    }
    const apresentados = Array.from(campos.querySelectorAll('[data-item]')).filter(c => c.value && (c.type !== 'checkbox' || c.checked)).map(c => c.value);
    if (rascunho.modulo.selecionados.some(id => !apresentados.includes(id))) campos.append(criar('p', 'Algumas escolhas ficaram indisponíveis ou a categoria mudou. Ao confirmar esta edição, elas serão retiradas. Confira suas escolhas.', 'notice'));
    atualizar(); if (foco) el('editor-titulo').focus();
}
function lerEditor() {
    const m = structuredClone(rascunho.modulo); m.quantidade = el('quantidade-modulo').valueAsNumber; m.chassi_id = el('editor-chassi').value;
    m.selecionados = Array.from(el('componentes-editor').querySelectorAll('[data-item]')).filter(c => c.value && (c.type !== 'checkbox' || c.checked)).map(c => c.value);
    return m;
}
function fecharEditor() { rascunho = null; el('editor-modulo').hidden = true; el('quantidade-modulo').disabled = true; el('componentes-editor').replaceChildren(); el('erro-editor').textContent = ''; }
function confirmar() {
    if (!rascunho || !el('quantidade-modulo').reportValidity() || !el('editor-chassi').reportValidity()) return;
    const m = lerEditor();
    try {
        componentes(m, 0);
        if (!rascunho.editarId && modulos.length >= 100) throw new Error('O orçamento permite até 100 configurações.');
        if (rascunho.editarId) modulos = modulos.map(l => l.linha_id === rascunho.editarId ? m : l); else modulos.push(m);
        fecharEditor(); atualizar(); status('Módulo confirmado no orçamento.'); el('novo-modulo').focus();
    } catch (erro) { el('erro-editor').textContent = erro.message; }
}
function alterar(acao) {
    if (rascunho) { status('Conclua ou cancele a configuração aberta para alterar o orçamento.', true); return; }
    acao(); atualizar();
}
function renderizarLinhas(faixa) {
    el('modulos-orcamento').replaceChildren();
    modulos.forEach((m, indice) => {
        const card = criar('article', undefined, 'panel configuracao');
        card.append(criar('h3', `${indice + 1}. ${catalogo.tipos[m.tipo_modulo_id]?.nome ?? 'Tipo indisponível'} · ${m.quantidade} ${m.quantidade === 1 ? 'unidade' : 'unidades'}`));
        try {
            const itens = componentes(m, faixa), ul = criar('ul');
            for (const item of itens) {
                const li = criar('li', item.nome + (catalogo.comercial ? ' · ' + formatar(item.valor) : ''));
                if (!item.id.startsWith('chassi-')) {
                    const b = criar('button', 'Retirar item', 'link-button'); b.type = 'button'; b.setAttribute('aria-label', `Retirar ${item.nome} da configuração ${indice + 1}`);
                    b.addEventListener('click', () => alterar(() => { m.selecionados = m.selecionados.filter(id => id !== item.id); })); li.append(b);
                }
                ul.append(li);
            }
            card.append(ul);
            const valor = itens.reduce((s, i) => s + i.valor, 0);
            card.append(criar('p', `${formatar(valor)} por módulo · Subtotal: ${formatar(valor * m.quantidade)}`, 'subtotal'));
            if (catalogo.comercial) {
                const d = criar('details'); d.append(criar('summary', 'Comparar faixas para esta configuração'));
                catalogo.faixas.forEach((rotulo, f) => d.append(criar('p', `${rotulo}: ${formatar(componentes(m, f).reduce((s, i) => s + i.valor, 0))} por módulo`, 'comparativo-linha'))); card.append(d);
            }
        } catch (erro) { card.append(criar('p', erro.message, 'notice')); }
        const acoes = criar('div', undefined, 'acoes-etapa');
        for (const [rotulo, acao] of [['Editar', () => abrirEditor(m, m.linha_id)], ['Duplicar', () => abrirEditor({ ...structuredClone(m), linha_id: novoId() })], ['Retirar módulo', () => alterar(() => { modulos = modulos.filter(l => l.linha_id !== m.linha_id); })]]) {
            const b = criar('button', rotulo, 'link-button'); b.type = 'button'; b.setAttribute('aria-label', `${rotulo}: configuração ${indice + 1}`); b.addEventListener('click', acao); acoes.append(b);
        }
        card.append(acoes); el('modulos-orcamento').append(card);
    });
    el('orcamento-vazio').hidden = modulos.length > 0;
}
function atualizar() {
    el('novo-modulo').disabled = Boolean(rascunho) || !Object.keys(catalogo.tipos).length;
    el('tipos-modulo').disabled = Boolean(rascunho) || !Object.keys(catalogo.tipos).length;
    const { area100, faixa } = faixaProjeto(modulos), uf = el('uf').value, resumo = el('itens'); resumo.replaceChildren();
    let total = 0, pendente = false, valido = modulos.length > 0;
    const resumoItem = (nome, valor) => {
        if (catalogo.comercial) { const d = criar('div'); d.append(criar('dt', nome), criar('dd', valor)); resumo.append(d); }
        else resumo.append(criar('li', nome));
    };
    try {
        modulos.forEach((m, i) => {
            const valor = componentes(m, faixa).reduce((s, item) => s + item.valor, 0) * m.quantidade; total += valor;
            resumoItem(`${i + 1}. ${catalogo.tipos[m.tipo_modulo_id].nome} × ${m.quantidade}`, formatar(valor));
        });
        if (uf && modulos.length) {
            const regra = catalogo.fretes[uf] ?? catalogo.fretes.outros; pendente = regra.tipo === 'cotar';
            const frete = pendente ? null : regra.precos[faixa] * (regra.tipo === 'modulo' ? modulos.reduce((s, m) => s + m.quantidade, 0) : 1); total += frete ?? 0;
            resumoItem(pendente ? 'Frete a cotar' : 'Frete incluído', pendente ? 'A cotar' : formatar(frete));
        }
        if (!Number.isSafeInteger(total)) throw new Error('Total acima do limite. Reduza as quantidades.');
    } catch (erro) { valido = false; resumoItem(erro.message, ''); }
    renderizarLinhas(faixa);
    el('rotulo-total').textContent = pendente ? 'Subtotal sem frete' : 'Total estimado'; el('total').textContent = valido ? formatar(total) : '—';
    el('area').textContent = valido ? `${numero.format(area100 / 100)} m²` : '—'; el('faixa-topo').textContent = valido ? `Faixa ${faixa + 1}` : '—';
    if (catalogo.comercial) el('media').textContent = valido ? `${formatar(total / (area100 / 100))}/m²` : '—';
    el('resumo-area').textContent = valido ? `${numero.format(area100 / 100)} m² · Faixa ${faixa + 1} · ${modulos.reduce((s, m) => s + m.quantidade, 0)} módulos` : ''; el('vazio').hidden = modulos.length > 0;
    if (rascunho) {
        try {
            const m = lerEditor(); if (!el('quantidade-modulo').validity.valid) throw new Error('Informe uma quantidade inteira de 1 a 9.999.');
            const f = faixaProjeto(modulos.filter(l => l.linha_id !== rascunho.editarId).concat([m])).faixa;
            el('preco-rascunho').textContent = `${formatar(componentes(m, f).reduce((s, i) => s + i.valor, 0))} por módulo, sem frete · Faixa ${f + 1} após confirmar`;
        } catch (erro) { el('preco-rascunho').textContent = erro.message; }
    }
    configuracao = valido ? { versao_formato: 2, uf, modulos: structuredClone(modulos) } : null;
    if (configuracao && catalogo.comercial) {
        const contato = Object.fromEntries(camposCliente.map(c => [c.dataset.cliente, c.value.trim()])); configuracao = camposCliente.every(c => c.validity.valid && c.value.trim()) ? { ...configuracao, contato } : null;
    }
    const nova = JSON.stringify({ configuracao, versao: catalogo.versao });
    if (nova !== assinatura) {
        assinatura = nova;
        if (referenciaUsada) { referencia = novoId(); referenciaUsada = false; propostaSalva = null; el('visualizador-pdf').hidden = true; el('arquivo-pdf').removeAttribute('src'); status(''); }
    }
    el('visualizar-proposta').disabled = !configuracao || processando || desatualizado;
    el('enviar-proposta').disabled = !configuracao || processando || desatualizado || Boolean(propostaSalva?.enviado);
}
async function solicitar(acao, ref, selecao = {}) {
    const resposta = await fetch('api.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ ...selecao, acao, csrf: catalogo.csrf, versao: catalogo.versao, referencia: ref }) });
    const dados = await resposta.json();
    if (!resposta.ok) { if (dados.atualizar_catalogo) { desatualizado = true; el('atualizar-catalogo').hidden = false; } throw new Error(dados.message || 'Não foi possível concluir.'); }
    return dados;
}
async function executar(acao) {
    if (rascunho) { status('Confirme ou cancele o módulo em configuração antes de finalizar.', true); el('editor-titulo').focus(); return; }
    if (!configuracao || processando) return;
    const atual = referencia; referenciaUsada = true; processando = true; atualizar(); status('Salvando pré-orçamento…');
    try {
        const salva = propostaSalva ?? await solicitar('salvar', atual, configuracao); if (atual !== referencia) return; propostaSalva = salva;
        if (acao === 'visualizar') {
            const url = 'pdf.php?ref=' + atual; el('abrir-pdf').href = url; if (el('arquivo-pdf').getAttribute('src') !== url) el('arquivo-pdf').src = url;
            el('visualizador-pdf').hidden = false; status(`Pré-orçamento ${salva.numero} salvo · ${formatar(salva.total)}.`); return;
        }
        status('Enviando por e-mail…'); const envio = await solicitar('enviar', atual); if (atual !== referencia) return; propostaSalva.enviado = true;
        status(envio.teste ? 'Envio simulado no ambiente de teste. Nenhum e-mail saiu do servidor.' : `Pré-orçamento ${salva.numero} enviado para o e-mail informado.`);
    } catch (erro) { if (atual === referencia) status(erro.message, true); }
    finally { processando = false; atualizar(); }
}
el('atualizar-catalogo').addEventListener('click', async () => {
    try {
        const dados = await solicitar('catalogo', referencia); catalogo = { ...catalogo, ...dados.catalogo }; desatualizado = false; propostaSalva = null; referencia = novoId(); referenciaUsada = false;
        el('visualizador-pdf').hidden = true; el('arquivo-pdf').removeAttribute('src');
        if (rascunho) { const m = lerEditor(), editar = rascunho.editarId; if (catalogo.tipos[m.tipo_modulo_id]) { fecharEditor(); abrirEditor(m, editar); } }
        preencherTipos(); atualizar(); el('atualizar-catalogo').hidden = true; status('Catálogo atualizado. Revise os valores e edite as configurações com opções indisponíveis.');
    } catch (erro) { status(erro.message, true); }
});
el('novo-modulo').addEventListener('click', () => abrirEditor()); el('confirmar-modulo').addEventListener('click', confirmar);
el('cancelar-modulo').addEventListener('click', () => { fecharEditor(); atualizar(); status('Configuração cancelada.'); el('novo-modulo').focus(); });
for (const [id, passo] of [['menos-modulo', -1], ['mais-modulo', 1]]) el(id).addEventListener('click', () => { const q = el('quantidade-modulo'); q.value = Math.min(9999, Math.max(1, (Number(q.value) || 1) + passo)); atualizar(); });
el('visualizar-proposta').hidden = false; el('enviar-proposta').hidden = false;
el('visualizar-proposta').addEventListener('click', () => executar('visualizar')); el('enviar-proposta').addEventListener('click', () => executar('enviar'));
el('projeto').addEventListener('input', atualizar); el('projeto').addEventListener('change', atualizar);
el('projeto').addEventListener('submit', e => { e.preventDefault(); if (rascunho) confirmar(); });
preencherTipos();
const inicial = (catalogo.tipos[18]?.piso === 1800 ? '18' : tiposOrdenados().find(([, t]) => t.piso === 1800)?.[0]) ?? tiposOrdenados()[0]?.[0];
if (inicial) { selecionarTipo(inicial); abrirEditor(null, null, false); } else atualizar();
