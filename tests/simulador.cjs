// npm install --prefix tmp/js-tests --ignore-scripts jsdom
// NODE_PATH deve apontar para tmp/js-tests/node_modules.
const { JSDOM } = require('jsdom');
const { execFileSync } = require('node:child_process');
const fs = require('node:fs');
const assert = require('node:assert/strict');
const php = process.env.TEST_PHP || 'C:/wamp64/bin/php/php8.3.28/php.exe';
let checks = 0;
for (const perfil of ['publico', 'comercial']) {
    const html = execFileSync(php, ['-d', 'xdebug.mode=off', 'tests/render-simulador.php', perfil], { encoding: 'utf8' });
    const dom = new JSDOM(html, { runScripts: 'outside-only', url: 'http://localhost/ksabox-controle/orcamento/', beforeParse(w) { w.structuredClone = structuredClone; } });
    const w = dom.window, d = w.document;
    w.eval(fs.readFileSync('orcamento/simulador.js', 'utf8') + '\nwindow.testState = () => ({modulos,rascunho,configuracao,catalogo,referencia}); window.recalcular = atualizar;');
    const click = id => d.getElementById(id).click();
    const value = (id, v) => {
        const n = id === 'tipo-modulo' ? d.querySelector(`input[name="tipo_modulo"][value="${v}"]`) : d.getElementById(id);
        if (id === 'tipo-modulo') n.click(); else { n.value = v; n.dispatchEvent(new w.Event('input', { bubbles: true })); }
    };
    const state = () => w.testState();
    assert.equal(state().rascunho.modulo.tipo_modulo_id, 18); assert.equal(state().modulos.length, 0); checks += 2;
    assert(d.querySelector('input[name="tipo_modulo"][value="18"]').checked); assert(!d.querySelector('select#tipo-modulo')); checks += 2;
    click('cancelar-modulo'); assert.equal(state().rascunho, null); assert.equal(state().modulos.length, 0); checks += 2;
    value('tipo-modulo', '18'); click('novo-modulo'); value('categoria-parede', 'pir'); value('categoria-piso', 'piso'); click('confirmar-modulo');
    assert.equal(state().modulos.length, 1); assert.equal(state().modulos[0].selecionados.length, 2); checks += 2;
    click('novo-modulo'); value('categoria-parede', 'la'); click('confirmar-modulo');
    assert.equal(state().modulos.length, 2); assert.equal(state().modulos[0].tipo_modulo_id, state().modulos[1].tipo_modulo_id); checks += 2;
    d.querySelector('[aria-label="Editar: configuração 1"]').click(); value('categoria-parede', 'la'); click('cancelar-modulo');
    assert.equal(state().modulos[0].selecionados[0], 'pir'); checks++;
    d.querySelector('[aria-label="Duplicar: configuração 1"]').click(); value('quantidade-modulo', '2'); click('confirmar-modulo');
    assert.equal(state().modulos.length, 3); assert.notEqual(state().modulos[0].linha_id, state().modulos[2].linha_id); checks += 2;
    const rotuloPiso = `Retirar ${state().catalogo.itens.piso.nome} da configuração 1`;
    const retirarPiso = [...d.querySelectorAll('#modulos-orcamento [aria-label]')]
        .find(botao => botao.getAttribute('aria-label') === rotuloPiso);
    assert(retirarPiso);
    retirarPiso.click();
    assert(!state().modulos[0].selecionados.includes('piso')); assert(state().modulos[2].selecionados.includes('piso')); checks += 2;
    d.querySelector('[aria-label="Retirar módulo: configuração 2"]').click(); assert.equal(state().modulos.length, 2); checks++;
    value('tipo-modulo', '27'); click('novo-modulo'); value('quantidade-modulo', '2'); value('categoria-parede', 'pir'); click('confirmar-modulo'); value('uf', 'SC');
    if (perfil === 'comercial') { value('cliente-nome', 'Teste'); value('cliente-email', 'teste@example.invalid'); value('cliente-telefone', '47999999999'); }
    assert(state().configuracao); checks++;
    const phpResult = JSON.parse(execFileSync(php, ['-d', 'xdebug.mode=off', 'tests/calcular-pre-orcamento.php'], { input: JSON.stringify(state().configuracao), encoding: 'utf8' }));
    assert.equal(d.getElementById('total').textContent, new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(phpResult.total / 100)); checks++;
    const antes = state().modulos.length; click('novo-modulo'); click('cancelar-modulo'); assert.equal(state().modulos.length, antes); checks++;
    const copiaParede = state().catalogo.categorias.parede;
    delete state().catalogo.categorias.parede; w.recalcular(); assert.equal(state().configuracao, null); checks++;
    state().catalogo.categorias.parede = copiaParede; w.recalcular(); assert(state().configuracao); checks++;
    while (state().modulos.length) d.querySelector('[aria-label="Retirar módulo: configuração 1"]').click();
    assert.equal(state().configuracao, null); assert.equal(d.getElementById('visualizar-proposta').disabled, true); checks += 2;
    dom.window.close();
}
console.log(`${checks} verificações do configurador aprovadas (cliente e Comercial), incluindo paridade PHP/JavaScript.`);
