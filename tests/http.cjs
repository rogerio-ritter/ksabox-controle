const { spawn, execFileSync } = require('node:child_process');
const crypto = require('node:crypto');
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
        const d = await get('/orcamento-comercial/', 'comercial');
        const catalogo = JSON.parse(d.getElementById('catalogo').textContent);
        assert.equal(catalogo.tipos[tipo].piso, 3750); checks++;
        const chassi = Object.keys(catalogo.chassis).find(k => catalogo.chassis[k].nome === prefix), item = Object.keys(catalogo.itens).find(k => catalogo.itens[k].nome === prefix);
        assert(chassi && item); checks++;
        const entrada = { versao_formato: 2, versao: catalogo.versao, csrf: catalogo.csrf, referencia: crypto.randomBytes(16).toString('hex'), acao: 'salvar', uf: '', contato: { nome: prefix, email: 'teste@example.invalid', telefone: '47999999999' }, modulos: [{ linha_id: 'a', tipo_modulo_id: Number(tipo), quantidade: 2, chassi_id: chassi, selecionados: [item] }] };
        const enviar = async (obj, perfil = 'comercial', rota = '/orcamento-comercial/api.php') => { const r = await fetch(root + rota, { method: 'POST', headers: { 'Content-Type': 'application/json', Cookie: `PHPSESSID=${sessions[perfil]}` }, body: JSON.stringify(obj) }); return [r, await r.json()]; };
        const [r, salvo] = await enviar(entrada); assert.equal(r.status, 200, JSON.stringify(salvo)); assert.equal(salvo.total, 770000); checks++;
        const pdf = await fetch(root + '/orcamento-comercial/pdf.php?ref=' + entrada.referencia, { headers: { Cookie: `PHPSESSID=${sessions.comercial}` } }); assert.equal(pdf.status, 200); assert((await pdf.text()).startsWith('%PDF-')); checks++;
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
        const cadastros = await get('/orcamento-comercial/cadastros.php', 'comercial');
        for (const texto of ['São José', 'SC', 'Indicação']) { assert(cadastros.body.textContent.includes(texto)); checks++; }
        const meus = await get('/orcamento-comercial/orcamentos.php', 'comercial');
        const linkPdf = meus.querySelector(`a[href="pdf.php?ref=${entrada.referencia}"]`); assert.equal(linkPdf.target, '_blank'); assert(linkPdf.rel.includes('noopener')); checks += 2;
        assert(!meus.querySelector(`a[href="pdf.php?ref=${entradaAdmin.referencia}"]`)); checks++;
        for (const [origem, id] of [['comercial', idComercial], ['comercial', idAdmin], ['publico', idPublico]]) {
            const arquivo = await fetch(root + `/orcamento/pdf-painel.php?origem=${origem}&id=${id}`, { headers: { Cookie: `PHPSESSID=${sessions.admin}` } });
            assert.equal(arquivo.status, 200); assert((await arquivo.text()).startsWith('%PDF-')); checks++;
        }
        const negado = await fetch(root + '/orcamento-comercial/pdf.php?ref=' + entradaAdmin.referencia, { headers: { Cookie: `PHPSESSID=${sessions.comercial}` } }); assert.equal(negado.status, 404); checks++;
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
        assert(!/Fatal error|PHP Warning/.test(logs), logs); console.log(`${checks} verificações HTTP aprovadas: cadastros, preços, novo tipo, proposta Comercial, PDF e inativação.`);
    } finally { server.kill(); console.log(fixture('clean').trim()); }
})().catch(e => { console.error(e); process.exitCode = 1; });
