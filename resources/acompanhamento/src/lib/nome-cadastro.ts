// Nome de quem esta na agenda e ainda nao e paciente do acompanhamento: a
// agenda guarda e "Cadastrar paciente" le uma vez (e apaga). Fica na aba do
// navegador (sessionStorage), e nao na URL, para o nome nao ir parar em
// historico nem em registro de acesso.
const CHAVE = "mychelle_nome_para_cadastro";

export function guardarNomeParaCadastro(nome: string): void {
  try {
    window.sessionStorage.setItem(CHAVE, nome);
  } catch {
    // Sem armazenamento (aba privada, bloqueio): o cadastro so abre vazio.
  }
}

/** Le e apaga. null quando nao ha nome guardado. */
export function lerNomeParaCadastro(): string | null {
  try {
    const nome = window.sessionStorage.getItem(CHAVE);
    window.sessionStorage.removeItem(CHAVE);
    return nome && nome.trim() ? nome.trim() : null;
  } catch {
    return null;
  }
}
