import type { Formulario, Respostas } from "./tipos";
import { conferirValor, limparComplementosInativos, vazio } from "./validar";

/**
 * Renovacao: a anamnese nova abre preenchida com as respostas antigas que
 * ainda servem. Fica so o que existe (e nao esta escondido) no form novo e
 * passa na conferencia do tipo atual; pergunta nova fica em branco, pergunta
 * removida ou incompativel e descartada. Obrigatorias nao sao exigidas aqui.
 */
export function prefillRenovacao(formNovo: Formulario, respostasAntigas: Respostas): Respostas {
  const saida: Respostas = {};
  for (const s of formNovo.secoes) {
    for (const p of s.perguntas) {
      if (p.escondida) continue;
      const v = respostasAntigas[p.id];
      if (vazio(v)) continue;
      const r = conferirValor(p, v);
      if (r.ok) saida[p.id] = r.valor;
    }
  }
  return limparComplementosInativos(formNovo, saida);
}

/**
 * O editor so deixa mudar o tipo (ou a escala) de uma pergunta que nao
 * aparece em nenhuma versao publicada que ja tem respostas. Se aparecer,
 * oferece "criar pergunta nova" e "esconder a antiga".
 */
export function podeMudarTipo(perguntaId: string, versoesPublicadasComRespostas: Formulario[]): boolean {
  return !versoesPublicadasComRespostas.some((f) => f.secoes.some((s) => s.perguntas.some((p) => p.id === perguntaId)));
}
