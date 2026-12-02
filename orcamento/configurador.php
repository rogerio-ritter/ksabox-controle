<section class="panel adicionar-modulo" aria-labelledby="adicionar-titulo">
    <h2 id="adicionar-titulo">Adicione seu módulo ao orçamento</h2>
    <p>Escolha um tipo e configure os componentes. Você pode adicionar o mesmo tipo mais de uma vez, com características diferentes.</p>
    <div class="seletor-modulo">
        <fieldset id="tipos-modulo"><legend>Tipo de módulo</legend><div id="tipo-modulo" class="tipos-modulo-opcoes"></div></fieldset>
        <button class="primary" type="button" id="novo-modulo"><span aria-hidden="true">+</span> Adicionar módulo</button>
    </div>
    <p id="sem-tipos" class="notice" hidden>Nenhum tipo de módulo disponível no momento.</p>
</section>
<section class="panel editor-modulo" id="editor-modulo" aria-labelledby="editor-titulo" hidden>
    <div class="model-head"><div><p class="passo" id="editor-etapa">Configure seu módulo</p><h2 id="editor-titulo" tabindex="-1"></h2><p class="model-price" id="preco-rascunho"></p></div>
        <div class="model-quantity"><label for="quantidade-modulo">Quantidade</label><div class="quantity">
            <button type="button" id="menos-modulo" aria-label="Diminuir quantidade">−</button>
            <input id="quantidade-modulo" type="number" min="1" max="9999" step="1" inputmode="numeric" value="1" required>
            <button type="button" id="mais-modulo" aria-label="Aumentar quantidade">+</button>
        </div></div>
    </div>
    <div id="componentes-editor"></div>
    <p id="erro-editor" class="notice" role="alert"></p>
    <div class="acoes-etapa"><button class="primary" type="button" id="confirmar-modulo">Adicionar ao orçamento</button><button class="secondary" type="button" id="cancelar-modulo">Cancelar módulo</button></div>
    <p class="resumo-nota">Esta configuração só entra no total ao ser confirmada. Você pode retirar componentes opcionais selecionando “Não incluir” ou desmarcando-os.</p>
</section>
<section aria-labelledby="lista-titulo" class="lista-orcamento">
    <h2 id="lista-titulo">Módulos no orçamento</h2>
    <p id="orcamento-vazio">Nenhum módulo adicionado. Configure e confirme seu primeiro módulo acima.</p>
    <div id="modulos-orcamento" class="configuracoes"></div>
</section>
