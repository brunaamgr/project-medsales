// Anotacoes clinicas privadas da ficha (SQL 10): SO A EQUIPE, a paciente nunca
// ve. criada_em vem do banco; autora e o nome da conta logada. SaaS (ADR 0013): o AC02b
// traz as regras puras (iguais a producao); ler, criar e editar pela ficha entram no AC04.

export const LIMITE_ANOTACAO = 5000;

export type Anotacao = { id: string; texto: string; criada_em: string; autora: string | null };

export function validarAnotacao(texto: string): { ok: true; texto: string } | { ok: false; mensagem: string } {
  const t = texto.trim();
  if (!t) return { ok: false, mensagem: "Escreva a anotação." };
  if (t.length > LIMITE_ANOTACAO) return { ok: false, mensagem: `Use até ${LIMITE_ANOTACAO} letras.` };
  return { ok: true, texto: t };
}

/**
 * So quem escreveu muda o texto: a autora da anotacao e o nome da conta
 * logada. Enquanto o nome nao carregou, ninguem edita. O banco deixa a equipe toda
 * mudar; a trava aqui e de tela, para ninguem reescrever a nota de outra.
 */
export function podeEditar(a: Pick<Anotacao, "autora">, operadora: string | null): boolean {
  const quem = operadora?.trim();
  return !!quem && a.autora?.trim() === quem;
}

/** Nome da autora como vai para o banco: sem espacos nas pontas, ate 120 letras, nulo se vazio. */
export function autoraDaAnotacao(nome: string | null | undefined): string | null {
  return nome?.trim().slice(0, 120) || null;
}
