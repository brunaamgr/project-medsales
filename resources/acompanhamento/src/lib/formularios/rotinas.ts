// Parte Rotinas do formulario da paciente: perguntas (titulo e tipo de
// resposta) que ela responde todo dia. Ficam numa aba propria, marcada com
// `parte: "rotinas"`, que entra no plano como as outras (frequencia diaria).

import { adicionarAba, removerAba } from "./editor";
import type { Aba, Formulario, FormularioAbas } from "./tipos";

export const TITULO_ROTINAS = "Rotinas do dia";

export const ehAbaDeRotinas = (a: Aba) => a.parte === "rotinas";

export function abaDeRotinas(form: FormularioAbas): Aba | null {
  return form.abas.find(ehAbaDeRotinas) ?? null;
}

/** Grava as perguntas da parte Rotinas: cria a aba na primeira pergunta e tira quando fica sem nenhuma. */
export function comPerguntasDeRotinas(form: FormularioAbas, f: Formulario, reservados: Iterable<string> = []): FormularioAbas {
  const atual = abaDeRotinas(form);
  const vazio = !f.secoes.some((s) => s.perguntas.length);
  if (vazio) return atual ? removerAba(form, atual.id) : form;
  if (atual) return { ...form, abas: form.abas.map((a) => (a.id === atual.id ? { ...a, secoes: f.secoes } : a)) };
  const r = adicionarAba(form, TITULO_ROTINAS, reservados);
  const nova: Aba = { ...r.form.abas.find((a) => a.id === r.id)!, parte: "rotinas", frequencia: "diaria", secoes: f.secoes };
  // A aba das rotinas fica antes de todas.
  return { ...form, abas: [nova, ...form.abas] };
}
