// Build CSP do Alpine: não usa eval, então a Content-Security-Policy segue estrita.
import Alpine from '@alpinejs/csp';

Alpine.data('toggle', () => ({
    open: false,
    toggle() {
        this.open = !this.open;
    },
    close() {
        this.open = false;
    },
}));

// Dica de disponibilidade; quem decide é a validação do servidor.
Alpine.data('subdomain', () => ({
    message: '',
    // PL02: só letras minúsculas sem acento, números e hífen.
    limpar(event) {
        const limpo = event.target.value.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/[^a-z0-9-]/g, '');
        if (limpo !== event.target.value) {
            event.target.value = limpo;
        }
    },
    async check(event) {
        const value = event.target.value;
        const url = `${this.$root.dataset.url}?valor=${encodeURIComponent(value)}`;
        const response = await fetch(url, { headers: { Accept: 'application/json' } });

        if (value === event.target.value) {
            this.message = response.ok ? (await response.json()).message : '';
        }
    },
}));

// Grupo de funcionalidades na plataforma (OP11): marcar ou desmarcar todas e contar as marcadas.
Alpine.data('grupo', () => ({
    marcados: 0,
    total: 0,
    init() {
        this.contar();
    },
    caixas() {
        return [...this.$root.querySelectorAll('input[data-grupo-item]')];
    },
    contar() {
        const caixas = this.caixas();
        this.total = caixas.length;
        this.marcados = caixas.filter((c) => c.checked).length;
    },
    get resumo() {
        return `${this.marcados} de ${this.total} liberados`;
    },
    marcar() {
        this.caixas().filter((c) => !c.disabled).forEach((c) => { c.checked = true; });
        // Funcionalidade só vale com o módulo marcado.
        const modulo = this.$root.closest('fieldset')?.querySelector('input[name="modules[]"]');
        if (modulo && !modulo.disabled) {
            modulo.checked = true;
        }
        this.contar();
    },
    desmarcar() {
        this.caixas().filter((c) => !c.disabled).forEach((c) => { c.checked = false; });
        this.contar();
    },
}));

// Menu da plataforma (PL02): abre no celular e recolhe no computador; lembra a escolha neste navegador.
Alpine.data('menuPlataforma', () => ({
    aberto: false,
    recolhido: false,
    init() {
        this.recolhido = window.localStorage.getItem('plataforma.menu') === 'recolhido';
    },
    abrir() {
        this.aberto = !this.aberto;
    },
    alternar() {
        this.recolhido = !this.recolhido;
        window.localStorage.setItem('plataforma.menu', this.recolhido ? 'recolhido' : 'aberto');
    },
}));

// Clientes na plataforma (PL02): lista ou cartões, lembrado neste navegador.
Alpine.data('vistaClientes', () => ({
    lista: true,
    get cartoes() {
        return !this.lista;
    },
    init() {
        this.lista = window.localStorage.getItem('plataforma.clientes') !== 'cartoes';
    },
    verLista() {
        this.lista = true;
        window.localStorage.setItem('plataforma.clientes', 'lista');
    },
    verCartoes() {
        this.lista = false;
        window.localStorage.setItem('plataforma.clientes', 'cartoes');
    },
}));

// Abas da ficha do cliente (PL02). Os painéis já vêm do servidor; aqui só mostra um e esconde os outros.
Alpine.data('abasCliente', () => ({
    init() {
        const pedida = window.location.hash.slice(1);
        this.mostrar(this.existe(pedida) ? pedida : this.$root.dataset.inicial);
    },
    existe(aba) {
        return aba !== '' && this.$root.querySelector(`[data-painel="${CSS.escape(aba)}"]`) !== null;
    },
    ir(event) {
        const aba = event.currentTarget.dataset.aba;
        this.mostrar(aba);
        window.history.replaceState(null, '', `#${aba}`);
    },
    mostrar(aba) {
        this.$root.querySelectorAll('[data-painel]').forEach((p) => { p.hidden = p.dataset.painel !== aba; });
        this.$root.querySelectorAll('[data-aba]').forEach((b) => { b.setAttribute('aria-selected', b.dataset.aba === aba ? 'true' : 'false'); });
    },
}));

// "Como o cliente vê" (PL02): monta o menu da clínica a partir das chaves e caixas marcadas no formulário.
Alpine.data('previaCliente', () => ({
    init() {
        this.atualizar();
    },
    atualizar() {
        const menu = this.$refs.menu;
        menu.replaceChildren();
        this.$root.querySelectorAll('fieldset[data-modulo]').forEach((modulo) => {
            const chave = modulo.querySelector('[data-chave]');
            if (!modulo.hasAttribute('data-nucleo') && !(chave && chave.checked)) {
                return;
            }
            const itens = [...modulo.querySelectorAll('input[name="features[]"]:checked')].map((c) => c.dataset.nome);
            if (modulo.hasAttribute('data-nucleo') && itens.length === 0) {
                return;
            }
            const linha = document.createElement('div');
            linha.className = 'rounded-[10px] px-2 py-1.5 text-[12.5px] font-semibold';
            linha.textContent = modulo.dataset.modulo;
            const sub = document.createElement('div');
            sub.className = 'px-2 pb-1 text-[11px] leading-relaxed text-suave';
            sub.textContent = itens.length > 0 ? itens.join(' · ') : 'Nenhuma funcionalidade marcada';
            menu.append(linha, sub);
        });
        if (menu.childElementCount === 0) {
            const vazio = document.createElement('p');
            vazio.className = 'px-2 py-10 text-center text-xs text-suave';
            vazio.textContent = 'Nenhum módulo ligado. A clínica vê só a tela inicial.';
            menu.append(vazio);
        }
    },
}));

// Identidade visual: o seletor de cor e o campo de texto (que é o enviado) andam juntos.
Alpine.data('corMarca', () => ({
    doSeletor(event) {
        this.$refs.texto.value = event.target.value;
    },
    doTexto(event) {
        const valor = event.target.value.trim();
        if (/^#[0-9a-fA-F]{6}$/.test(valor)) {
            this.$refs.seletor.value = valor.toLowerCase();
        }
    },
}));

Alpine.start();
