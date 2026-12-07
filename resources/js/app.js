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

Alpine.start();
