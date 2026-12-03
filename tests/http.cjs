const { spawn, execFileSync } = require('node:child_process');
const crypto = require('node:crypto');
const { Script } = require('node:vm');
const { JSDOM } = require('jsdom');
const assert = require('node:assert/strict');
const php = process.env.TEST_PHP || 'C:/wamp64/bin/php/php8.3.28/php.exe';
const prefix = 'TEST-REF-' + crypto.randomBytes(5).toString('hex');
const fixture = action => execFileSync(php, ['-d', 'xdebug.mode=off', 'tests/http-fixture.php', action, prefix], { encoding: 'utf8' });
const sessions = JSON.parse(fixture('prepare'));
const port = 18000 + Math.floor(Math.random() * 2000), root = `http://127.0.0.1:${port}`;
const server = spawn(php, ['-d', 'xdebug.mode=off', '-d', `session.save_path=${process.cwd()}/tmp`, '-S', `127.0.0.1:${port}`, '-t', process.cwd(), process.env.TEST_HTTP_ROUTER || 'tests/http-router.php'], { windowsHide: true, stdio: ['ignore', 'ignore', 'pipe'] });
let logs = '', checks = 0;
server.stderr.on('data', b => { logs += b.toString(); });
async function get(url, perfil = 'admin') { const r = await fetch(root + url, { headers: { Cookie: `PHPSESSID=${sessions[perfil]}` } }); const text = await r.text(); assert.equal(r.status, 200, text.slice(0, 400)); assert(!/Fatal error|Warning:/.test(text)); return new JSDOM(text).window.document; }
async function postForm(url, changes, perfil = 'admin', esperado = 303) {
    const d = await get(url, perfil), form = d.querySelector('form[method="post"]'), body = new URLSearchParams();
    for (const field of form.querySelectorAll('input,select')) if (field.name && (field.type !== 'checkbox' || field.checked)) body.set(field.name, field.value);
    for (const [k, v] of Object.entries(changes)) { if (v === null) body.delete(k); else body.set(k, v); }
    const r = await fetch(root + url, { method: 'POST', redirect: 'manual', headers: { Cookie: `PHPSESSID=${sessions[perfil]}` }, body });
    const novaSessao = /PHPSESSID=([^;]+)/.exec(r.headers.get('set-cookie') || '');
    if (novaSessao) sessions[perfil] = novaSessao[1];
    assert.equal(r.status, esperado, await r.text()); checks++;
}
function findId(d) { const row = [...d.querySelectorAll('tbody tr')].find(r => r.querySelector('td')?.textContent.trim() === prefix); assert(row, 'Cadastro criado não encontrado'); return new URL(row.querySelector('a').getAttribute('href'), root).searchParams.get('id'); }
(async () => {
    try {
        for (let i = 0; i < 50; i++) { try { await fetch(root + '/login.php'); break; } catch { await new Promise(r => setTimeout(r, 100)); } }
        await postForm('/orcamento/', { nome: prefix, email: prefix.toLowerCase() + '@example.invalid', telefone: '47999999999', cidade: 'São José', uf: 'SC', como_conheceu: 'Indicação', consentimento: '1' }, 'publico');
        const pendente = await get('/orcamento/', 'publico');
        assert(!pendente.getElementById('catalogo')); assert(pendente.getElementById('codigo')); checks += 2;
        await postForm('/orcamento/', { acao: 'confirmar', codigo: '0000' }, 'publico', 422);
        await postForm('/orcamento/', { acao: 'confirmar', codigo: '1234' }, 'publico');
        const cliente = await get('/orcamento/', 'publico');
        assert(cliente.getElementById('catalogo')); assert(!cliente.getElementById('codigo')); checks += 2;
        await postForm('/orcamento/unidades.php?novo=1', { nome: prefix, sigla: 'teste', base: 'piso', ativo: 'on' });
        const unidade = findId(await get('/orcamento/unidades.php'));
        await postForm('/orcamento/categorias.php?novo=1', { nome: prefix, unidade, selecao: 'multipla', ordem: '50', ativo: 'on' });
        const categoria = findId(await get('/orcamento/categorias.php'));
        await postForm('/orcamento/tipos.php?novo=1', { nome: prefix, piso: '37,50', parede: '100,25', ordem: '50', ativo: 'on' });
        const tipo = findId(await get('/orcamento/tipos.php'));
        const taxas = Object.fromEntries([0,1,2,3].map(f => [`taxas[${tipo}][${f}]`, '100,00']));
        await postForm(`/orcamento/precos.php?tipo=${tipo}&chassi=novo`, { nome: prefix, ativo: 'on', ...taxas });
        await postForm(`/orcamento/precos.php?tipo=${tipo}&editar=novo`, { nome: prefix, grupo: categoria, ativo: 'on', ...taxas });
        const d = await get('/orcamento-comercial/', 'admin');
        const catalogo = JSON.parse(d.getElementById('catalogo').textContent);
        assert.equal(catalogo.tipos[tipo].piso, 3750); checks++;
        const chassi = Object.keys(catalogo.chassis).find(k => catalogo.chassis[k].nome === prefix), item = Object.keys(catalogo.itens).find(k => catalogo.itens[k].nome === prefix);
        assert(chassi && item); checks++;
        const entrada = { versao_formato: 2, versao: catalogo.versao, csrf: catalogo.csrf, referencia: crypto.randomBytes(16).toString('hex'), acao: 'salvar', uf: '', contato: { nome: prefix, email: 'teste@example.invalid', telefone: '47999999999' }, modulos: [{ linha_id: 'a', tipo_modulo_id: Number(tipo), quantidade: 2, chassi_id: chassi, selecionados: [item] }] };
        const enviar = async (obj, perfil = 'admin', rota = '/orcamento-comercial/api.php') => { const r = await fetch(root + rota, { method: 'POST', headers: { 'Content-Type': 'application/json', Cookie: `PHPSESSID=${sessions[perfil]}` }, body: JSON.stringify(obj) }); return [r, await r.json()]; };
        const [r, salvo] = await enviar(entrada); assert.equal(r.status, 200, JSON.stringify(salvo)); assert.equal(salvo.total, 770000); checks++;
        const pdf = await fetch(root + '/orcamento-comercial/pdf.php?ref=' + entrada.referencia, { headers: { Cookie: `PHPSESSID=${sessions.admin}` } }); assert.equal(pdf.status, 200); assert((await pdf.text()).startsWith('%PDF-')); checks++;
        const telaAdmin = await get('/orcamento-comercial/', 'admin');
        const catalogoAdmin = JSON.parse(telaAdmin.getElementById('catalogo').textContent);
        const entradaAdmin = { ...entrada, csrf: catalogoAdmin.csrf, referencia: crypto.randomBytes(16).toString('hex') };
        const [respAdmin, salvoAdmin] = await enviar(entradaAdmin, 'admin'); assert.equal(respAdmin.status, 200, JSON.stringify(salvoAdmin)); assert.equal(salvoAdmin.total, salvo.total); checks++;
        const csrfPublico = JSON.parse(cliente.getElementById('catalogo').textContent).csrf;
        const entradaPublica = { ...entrada, csrf: csrfPublico, referencia: crypto.randomBytes(16).toString('hex') };
        const [respPublica, salvoPublico] = await enviar(entradaPublica, 'publico', '/orcamento/api.php'); assert.equal(respPublica.status, 200, JSON.stringify(salvoPublico)); checks++;
        const idComercial = Number(salvo.numero.split('-')[1]), idAdmin = Number(salvoAdmin.numero.split('-')[1]), idPublico = Number(salvoPublico.numero.split('-')[1]);
        const listagem = await get('/orcamento/orcamentos.php?origem=comercial');
        assert(listagem.querySelector(`a[href*="id=${idComercial}&"]`)); assert(listagem.querySelector(`a[href*="id=${idAdmin}&"]`)); checks += 2;
        const detalhe = await get(`/orcamento/orcamentos.php?origem=comercial&id=${idComercial}`);
        assert(detalhe.querySelector('a[href^="pdf-painel.php"][target="_blank"]')); checks++;
        const cadastros = await get('/orcamento-comercial/cadastros.php', 'admin');
        for (const texto of ['São José', 'SC', 'Indicação']) { assert(cadastros.body.textContent.includes(texto)); checks++; }
        const meus = await get('/orcamento-comercial/orcamentos.php', 'admin');
        const linkPdf = meus.querySelector(`a[href="pdf.php?ref=${entrada.referencia}"]`); assert.equal(linkPdf.target, '_blank'); assert(linkPdf.rel.includes('noopener')); checks += 2;
        assert(meus.querySelector(`a[href="pdf.php?ref=${entradaAdmin.referencia}"]`)); checks++;
        for (const [origem, id] of [['comercial', idComercial], ['comercial', idAdmin], ['publico', idPublico]]) {
            const arquivo = await fetch(root + `/orcamento/pdf-painel.php?origem=${origem}&id=${id}`, { headers: { Cookie: `PHPSESSID=${sessions.admin}` } });
            assert.equal(arquivo.status, 200); assert((await arquivo.text()).startsWith('%PDF-')); checks++;
        }
        const negado = await fetch(root + '/orcamento-comercial/pdf.php?ref=' + entradaAdmin.referencia, { headers: { Cookie: `PHPSESSID=${sessions.comercial}` } }); assert.equal(negado.status, 403); checks++;
        for (const rota of ['/orcamento-comercial/', '/orcamento-comercial/cadastros.php']) {
            const proibido = await fetch(root + rota, { redirect: 'manual', headers: { Cookie: `PHPSESSID=${sessions.colaborador}` } }); assert.equal(proibido.status, 403); checks++;
        }
        const pdfPainelNegado = await fetch(root + `/orcamento/pdf-painel.php?origem=comercial&id=${idAdmin}`, { redirect: 'manual', headers: { Cookie: `PHPSESSID=${sessions.comercial}` } }); assert.equal(pdfPainelNegado.status, 302); checks++;
        await postForm(`/orcamento/unidades.php?id=${unidade}`, { base: 'parede', confirmar_base: 'on' });
        const [, baseAlterada] = await enviar({ ...entrada, acao: 'catalogo' }); assert(!baseAlterada.catalogo.itens[item].precos[tipo]); checks++;
        const [semPreco] = await enviar({ ...entrada, referencia: crypto.randomBytes(16).toString('hex'), versao: baseAlterada.catalogo.versao }); assert.equal(semPreco.status, 422); checks++;
        const [repetido, historico] = await enviar(entrada); assert.equal(repetido.status, 200); assert.equal(historico.total, salvo.total); checks++;
        const precos27 = await get('/orcamento/precos.php?tipo=27&editar=pir'); assert(precos27.querySelector('input[name="taxas[27][0]"]')); assert(!precos27.querySelector('input[name="taxas[18][0]"]')); checks++;
        await postForm(`/orcamento/unidades.php?id=${unidade}`, { ativo: null });
        const [rejeitado, erro] = await enviar({ ...entrada, referencia: crypto.randomBytes(16).toString('hex') }); assert.equal(rejeitado.status, 409); assert.equal(erro.atualizar_catalogo, true); checks++;
        const [, novo] = await enviar({ ...entrada, acao: 'catalogo' }); assert(!novo.catalogo.itens[item]); assert(!novo.catalogo.categorias[categoria]); checks += 2;
        await postForm(`/orcamento/tipos.php?id=${tipo}`, { ativo: null });
        const [, inativo] = await enviar({ ...entrada, acao: 'catalogo' }); assert(!inativo.catalogo.tipos[tipo]); checks++;
        const api = async (url, { perfil = 'admin', body, method = body ? 'POST' : 'GET', status = 200 } = {}) => {
            const res = await fetch(root + url, {
                method,
                headers: { Cookie: `PHPSESSID=${sessions[perfil]}`, Accept: 'application/json', 'Content-Type': 'application/json' },
                body: body ? JSON.stringify(body) : undefined
            });
            const json = await res.json();
            assert.equal(res.status, status, JSON.stringify(json));
            assert.equal(json.success, status < 400);
            checks++;
            return json;
        };
        const orcamentos = '/comercial/orcamentos/api.php';
        const clientes = '/cadastros/clientes/api.php';
        const produtos = '/cadastros/produtos/api.php';
        const usuarios = '/cadastros/usuarios/api.php';
        const relatorio = '/relatorios/tabela_precos/export.php';
        const conta = (await api(usuarios + '?q=' + prefix)).data.find(u => u.tipo === 'comercial');
        assert.equal(conta.telefone, null);
        const telefone = '(47) 99999-0000';
        const senha = crypto.randomBytes(12).toString('hex');
        await api(usuarios, { body: { ...conta, telefone, senha } });
        const loginComercial = await fetch(root + '/login.php', {
            method: 'POST',
            body: new URLSearchParams({ email: conta.email, senha }),
            redirect: 'manual'
        });
        assert.equal(loginComercial.status, 302);
        assert(loginComercial.headers.get('location').endsWith('/dashboard.php'));
        sessions.comercial = /PHPSESSID=([^;]+)/.exec(loginComercial.headers.get('set-cookie'))[1];
        checks++;

        const { id: clienteId } = await api(clientes, { perfil: 'comercial', body: { nome: prefix } });
        await api(clientes + '?id=' + clienteId, { perfil: 'comercial', method: 'DELETE', status: 403 });
        const clientesComercial = await get('/cadastros/clientes/', 'comercial');
        assert(!clientesComercial.body.textContent.includes('Excluir Cliente'));
        const paginaClientes = new JSDOM(clientesComercial.documentElement.outerHTML, {
            runScripts: 'outside-only', url: root + '/cadastros/clientes/'
        });
        try {
            const { window } = paginaClientes;
            const tabela = window.document.getElementById('table-body');
            window.fetch = url => fetch(new URL(url, window.location.href), {
                headers: { Cookie: `PHPSESSID=${sessions.comercial}` }
            });
            const script = [...window.document.querySelectorAll('script:not([src])')]
                .find(tag => tag.textContent.includes('function loadData'));
            const carregou = new Promise((resolve, reject) => {
                const timeout = setTimeout(() => reject(new Error('Clientes não carregou ao abrir como Comercial.')), 3000);
                const observer = new window.MutationObserver(() => {
                    clearTimeout(timeout);
                    observer.disconnect();
                    resolve();
                });
                observer.observe(tabela, { childList: true });
            });
            window.eval(script.textContent);
            await carregou;
            assert(tabela.textContent.includes(prefix));
            assert(!tabela.querySelector('[onclick^="deleteItem"]'));
            checks++;
        } finally {
            paginaClientes.window.close();
        }
        const clientesAdmin = await get('/cadastros/clientes/', 'admin');
        assert(clientesAdmin.body.textContent.includes('Excluir Cliente'));
        const { id: clienteParaExcluir } = await api(clientes, { body: { nome: prefix } });
        await api(clientes + '?id=' + clienteParaExcluir, { method: 'DELETE' });
        await api(clientes, { perfil: 'comercial', body: { id: clienteId, nome: prefix, cidade: 'São José' } });
        assert.equal((await api(clientes + '?id=' + clienteId, { perfil: 'comercial' })).data.cidade, 'São José');
        const { id: categoriaId } = await api('/cadastros/categorias/api.php', { body: { nome: prefix, ncm: '0000.00.00', perc_ipi: 10 } });
        const { id: tabelaId } = await api('/cadastros/tabela_precos/api.php', { body: { nome: prefix, multiplicador: 1.25 } });
        const criarProduto = async (sufixo, disponivel, tipo) => {
            const { id } = await api(produtos, { body: { nome: prefix + sufixo, categoria_id: categoriaId, unidade_sigla: 'un', disponivel_comercial: disponivel, tipo_produto: tipo } });
            await api('/comercial/formacao_preco/api.php', { body: { produto_id: id, custo_unitario: 70, valor_venda: 200 } });
            return id;
        };
        const disponivel = await criarProduto(' disponível', 1);
        const servico = await criarProduto(' serviço', 1, 'servico');
        const interno = await criarProduto(' interno', 0);
        const opcoes = await api(orcamentos + '?selects=1', { perfil: 'comercial' });
        assert(!opcoes.produtos.some(p => p.id == interno));
        const produto = opcoes.produtos.find(p => p.id == disponivel);
        assert.equal(produto.precos[tabelaId], 250);
        assert.equal(produto.tipo_produto, 'material');
        assert.equal(opcoes.produtos.find(p => p.id == servico).tipo_produto, 'servico');
        for (const campo of ['valor_venda', 'perc_material', 'custo_unitario']) assert(!(campo in produto));

        const payload = { cliente_id: clienteId, tabela_preco_id: tabelaId, validade: '2030-12-31', status: 'Enviado',
            items: [
                { produto_id: disponivel, quantidade: 1, valor_unitario: 250, perc_material: 12 },
                { produto_id: servico, quantidade: 1, valor_unitario: 125, perc_material: 99 }
            ] };
        await api(orcamentos, { perfil: 'comercial', status: 422, body: { ...payload, items: [{ ...payload.items[0], produto_id: interno }] } });
        const outro = await api(orcamentos, { body: payload });
        const proprio = await api(orcamentos, { perfil: 'comercial', body: { ...payload, usuario_id: conta.id + 100 } });
        const detalheProprio = await api(orcamentos + '?id=' + proprio.id, { perfil: 'comercial' });
        assert.equal(Number(detalheProprio.data.usuario_id), Number(conta.id));
        assert.equal(Number(detalheProprio.data.total_geral), 400);
        assert(!('perc_material' in detalheProprio.itens[0]));
        assert(!('perc_margem_liquida' in detalheProprio.itens[0]));
        const verificarMat = async id => {
            const resposta = await api(orcamentos + '?id=' + id);
            assert.deepEqual(resposta.itens.map(item => Number(item.perc_material)), [100, 0]);
            assert.equal(Number(resposta.data.subtotal_material), 250);
            assert.equal(Number(resposta.data.subtotal_servico), 125);
            assert.equal(Number(resposta.data.total_ipi), 25);
            assert('perc_margem_liquida' in resposta.itens[0]);
            const lista = await api(orcamentos + '?q=' + prefix, { perfil: 'comercial' });
            assert(lista.data.some(o => o.id == id && o.autor_nome === prefix));
            assert(!lista.data.some(o => o.id == outro.id));
        };
        await verificarMat(proprio.id);
        const produtosDoOutro = (await api(orcamentos + '?id=' + outro.id)).itens;
        assert.deepEqual(produtosDoOutro.map(item => Number(item.perc_material)), [12, 99]);
        await api(orcamentos + '?id=' + proprio.id, { perfil: 'comercial', body: payload });
        await verificarMat(proprio.id);
        const copia = await api(orcamentos + '?action=duplicar&id=' + proprio.id, { perfil: 'comercial', method: 'POST' });
        await verificarMat(copia.id);
        await api(orcamentos + '?action=status&id=' + proprio.id, { perfil: 'comercial', body: { status: 'Aprovado' } });
        await api(orcamentos + '?id=' + outro.id, { perfil: 'comercial', status: 404 });
        await api(orcamentos + '?id=' + outro.id, { perfil: 'comercial', method: 'DELETE', status: 404 });
        await api(orcamentos + '?id=' + outro.id, { perfil: 'comercial', body: payload, status: 404 });
        await api(orcamentos + '?action=status&id=' + outro.id, { perfil: 'comercial', body: { status: 'Rejeitado' }, status: 404 });
        await api(orcamentos + '?action=duplicar&id=' + outro.id, { perfil: 'comercial', method: 'POST', status: 404 });
        for (const rota of ['form.php', 'visualizar.php', 'pdf.php']) {
            const res = await fetch(root + '/comercial/orcamentos/' + rota + '?id=' + outro.id, { headers: { Cookie: `PHPSESSID=${sessions.comercial}` } });
            assert.equal(res.status, 404); checks++;
        }

        const impresso = await get('/comercial/orcamentos/pdf.php?id=' + proprio.id, 'comercial');
        for (const dado of ['Elaborado por:', prefix, conta.email, telefone]) assert(impresso.body.textContent.includes(dado));
        const painel = await get('/dashboard.php', 'comercial');
        assert(painel.body.textContent.includes(detalheProprio.data.numero));
        assert(!painel.body.textContent.includes('Valor em Estoque'));
        assert(!painel.querySelector('#sidebar a[href*="/orcamento-comercial/"]'));
        const atual = (await api(relatorio + '?q=' + prefix, { perfil: 'comercial' })).data;
        assert.deepEqual(atual.map(p => Number(p.produto_id)), [Number(disponivel), Number(servico)]);
        assert.equal(atual[0].precos[tabelaId], 250);
        for (const campo of ['custo_unitario', 'valor_venda', 'perc_margem_liquida']) assert(!(campo in atual[0]));
        assert.equal((await api(relatorio + '?q=' + prefix)).data.length, 3);
        for (const format of ['pdf', 'xls']) {
            const res = await fetch(root + relatorio + '?format=' + format + '&q=' + prefix, { headers: { Cookie: `PHPSESSID=${sessions.comercial}` } });
            assert.equal(res.status, 200);
            const html = await res.text();
            assert(html.includes(prefix + ' disponível') && html.includes(prefix + ' serviço') && !html.includes(prefix + ' interno'));
            checks++;
        }
        for (const rota of ['/comercial/orcamentos/form.php', '/relatorios/tabela_precos/']) {
            for (const perfil of ['admin', 'comercial']) {
                const pagina = await get(rota, perfil);
                for (const script of pagina.querySelectorAll('script:not([src])')) new Script(script.textContent);
                if (perfil === 'comercial') assert(!pagina.body.textContent.includes('Margem %') && !pagina.body.textContent.includes('% Margem'));
                checks++;
            }
        }
        await api(produtos, { perfil: 'comercial', status: 403 });
        const produtoEditado = (await api(produtos + '?id=' + disponivel)).data;
        await api(produtos, { body: { ...produtoEditado, disponivel_comercial: 0 } });
        assert(!(await api(orcamentos + '?selects=1', { perfil: 'comercial' })).produtos.some(p => p.id == disponivel));
        await api(orcamentos + '?action=duplicar&id=' + proprio.id, { perfil: 'comercial', method: 'POST', status: 422 });
        await api(orcamentos + '?id=' + proprio.id, { perfil: 'comercial' });
        await api('/orcamento-comercial/api.php', { perfil: 'comercial', status: 403, body: { acao: 'catalogo' } });
        await api(orcamentos + '?id=' + copia.id, { perfil: 'comercial', method: 'DELETE' });
        await assert.rejects(() => get('/comercial/orcamentos/pdf.php?id=' + copia.id, 'comercial'));
        assert(!/Fatal error|PHP Warning/.test(logs), logs); console.log(`${checks} verificações HTTP aprovadas: pré-orçamento, permissões do comercial, autoria, preços e PDF.`);
    } finally { server.kill(); console.log(fixture('clean').trim()); }
})().catch(e => { console.error(e); process.exitCode = 1; });
