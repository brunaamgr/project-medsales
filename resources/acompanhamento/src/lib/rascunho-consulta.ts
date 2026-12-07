// Rascunho da consulta: guarda no navegador (localStorage) o que a doutora vai
// preenchendo, para NADA se perder se ela sair, fechar a aba ou cair a internet.
//
// É de propósito separado do salvar de verdade (que grava no banco e é o botão
// Salvar): o rascunho nunca toca o banco nem a área da paciente. No pior caso
// (localStorage cheio ou indisponível) ele só não guarda, e nunca quebra o
// preenchimento nem a consulta. Some quando a consulta é finalizada.
//
// Privacidade: o rascunho tem conteúdo clínico da paciente. Para não ficar em
// aparelho compartilhado depois que a conta sai, ele é limpo no logout
// (limparTodosRascunhos) e também expira sozinho na leitura (VALIDADE_MS), o
// que cobre o logout forçado que não passa pela tela (ex.: regra dos 10 dias).

const PREFIXO = "rascunho-consulta:";

// Rascunho vale por 3 dias. Uma consulta é feita numa ou poucas sessões; um
// rascunho mais velho que isso é órfão, então some (menos dado clínico parado
// no navegador, e nada de rascunho antigo aparecendo fora de hora).
const VALIDADE_MS = 3 * 24 * 60 * 60 * 1000;

const chave = (pacienteId: string) => `${PREFIXO}${pacienteId}`;

/** Lê o rascunho desta paciente (ou null se não há, se expirou, ou se der erro). */
export function lerRascunho<T>(pacienteId: string): (T & { em: number }) | null {
  try {
    const bruto = localStorage.getItem(chave(pacienteId));
    if (!bruto) return null;
    const r = JSON.parse(bruto);
    if (!r || typeof r !== "object") return null;
    const em = typeof r.em === "number" ? r.em : 0;
    if (Date.now() - em > VALIDADE_MS) {
      limparRascunho(pacienteId);
      return null;
    }
    return r as T & { em: number };
  } catch {
    return null;
  }
}

/** Guarda o rascunho desta paciente, com a hora. Nunca lança: se não der, ignora. */
export function gravarRascunho<T>(pacienteId: string, dados: T): void {
  try {
    localStorage.setItem(chave(pacienteId), JSON.stringify({ ...dados, em: Date.now() }));
  } catch {
    // localStorage cheio ou indisponível (aba anônima, bloqueado): segue sem guardar.
  }
}

/** Apaga o rascunho desta paciente (ao finalizar a consulta ou ao descartar). */
export function limparRascunho(pacienteId: string): void {
  try {
    localStorage.removeItem(chave(pacienteId));
  } catch {
    // ignora
  }
}

/**
 * Apaga TODOS os rascunhos de consulta deste navegador. Chamado no logout, para
 * que o conteúdo clínico não fique no aparelho para a próxima conta que entrar.
 */
export function limparTodosRascunhos(): void {
  try {
    const chaves: string[] = [];
    for (let i = 0; i < localStorage.length; i++) {
      const k = localStorage.key(i);
      if (k && k.startsWith(PREFIXO)) chaves.push(k);
    }
    for (const k of chaves) localStorage.removeItem(k);
  } catch {
    // ignora
  }
}
