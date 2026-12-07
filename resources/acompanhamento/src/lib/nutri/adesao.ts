import { diferencaDias, hojeSP, somarDias } from "./datas";
import type { Categoria } from "./tipos";

// ---------- plano da paciente (09) ----------

/** "quando": quando acontecer (sem cobranca, fora da adesao; ela registra quando quiser). */
export type Frequencia = "diaria" | "semanal" | "mensal" | "unica" | "quando";

/** O que a adesao precisa de um item do plano. */
export type ItemAdesao = {
  id: string;
  tipo: "rotina" | "aba";
  abaId: string | null;
  categoria: Categoria | null;
  frequencia: Frequencia;
  vezesSemana: number | null;
  ativo: boolean;
  /** Tempo de uso ("30 dias", "Tempo indeterminado"...). Com N dias, a rotina acaba N dias depois da primeira marcacao. */
  duracao?: string | null;
};

/**
 * Algo feito do plano: rotina marcada (registro feito) ou aba respondida.
 * `periodo` e a chave do periodo (dia, segunda-feira, dia 1 do mes ou o
 * inicio do atendimento); `quando` e o dia (Sao Paulo) em que ela marcou ou
 * respondeu, quando se sabe.
 */
export type MarcaPlano = { itemId: string; periodo: string; quando?: string };

/** Registros feitos e respostas das abas (do mesmo atendimento) viram marcas dos itens do plano. */
export function marcasDoPlano(
  itens: ItemAdesao[],
  registros: { item_id: string; periodo: string; feito: boolean; registrado_em?: string | null }[],
  respostas: { aba_id: string; periodo: string; enviada_em?: string | null }[],
): MarcaPlano[] {
  const porAba = new Map(itens.filter((i) => i.tipo === "aba" && i.abaId).map((i) => [i.abaId!, i.id]));
  const dia = (ts: string | null | undefined) => (ts ? hojeSP(new Date(ts)) : undefined);
  const marcas: MarcaPlano[] = [];
  for (const r of registros) {
    if (!r.feito) continue;
    const quando = dia(r.registrado_em);
    marcas.push(quando ? { itemId: r.item_id, periodo: r.periodo, quando } : { itemId: r.item_id, periodo: r.periodo });
  }
  for (const r of respostas) {
    const itemId = porAba.get(r.aba_id);
    if (!itemId) continue;
    const quando = dia(r.enviada_em);
    marcas.push(quando ? { itemId, periodo: r.periodo, quando } : { itemId, periodo: r.periodo });
  }
  return marcas;
}

// ---------- prazo da rotina (tempo de uso com N dias) ----------

/** Dias do tempo de uso ("30 dias" -> 30); null quando nao tem prazo em dias. */
export function diasDoPrazo(d: string | null | undefined): number | null {
  const m = /^(\d{1,4}) dias?$/.exec((d ?? "").trim());
  return m && Number(m[1]) > 0 ? Number(m[1]) : null;
}

/**
 * Prazo de uma rotina com N dias. A contagem comeca no primeiro dia em que
 * ela marcou (ela pode demorar para comecar, ex.: comprar o suplemento):
 * diaria e semanal, o dia marcado; mensal e unica, o dia em que marcou.
 * inicio/fim null: ainda nao marcou (nao comecou a contar). fim e o ultimo
 * dia que vale. null: sem prazo (ou e aba).
 */
export type Prazo = { dias: number; inicio: string | null; fim: string | null };
export function prazoDoItem(i: Pick<ItemAdesao, "id" | "tipo" | "frequencia" | "duracao">, marcas: MarcaPlano[]): Prazo | null {
  const dias = i.tipo === "rotina" ? diasDoPrazo(i.duracao) : null;
  if (dias === null) return null;
  let inicio: string | null = null;
  for (const m of marcas) {
    if (m.itemId !== i.id) continue;
    const d = i.frequencia === "diaria" || i.frequencia === "semanal" ? m.periodo : (m.quando ?? m.periodo);
    if (inicio === null || d < inicio) inicio = d;
  }
  return { dias, inicio, fim: inicio === null ? null : somarDias(inicio, dias - 1) };
}

/** A rotina ja acabou no dia `dia` (passou do ultimo dia do prazo). */
export function prazoAcabou(i: Pick<ItemAdesao, "id" | "tipo" | "frequencia" | "duracao">, marcas: MarcaPlano[], dia: string): boolean {
  const p = prazoDoItem(i, marcas);
  return !!p?.fim && dia > p.fim;
}

/** Previstos e feitos de um item na janela [desde, hoje] (desde ja limitado ao inicio). */
function contaItem(i: ItemAdesao, marcas: MarcaPlano[], hoje: string, desde: string): [number, number] {
  const dias = desde > hoje ? 0 : diferencaDias(desde, hoje) + 1;
  const minhas = marcas.filter((m) => m.itemId === i.id);
  const naJanela = new Set(minhas.filter((m) => m.periodo >= desde && m.periodo <= hoje).map((m) => m.periodo));
  switch (i.frequencia) {
    case "diaria":
      return [dias, Math.min(dias, naJanela.size)];
    case "semanal": {
      const vezes = i.tipo === "rotina" ? (i.vezesSemana ?? 1) : 1;
      const previstos = Math.round((vezes * dias) / 7);
      // Aba semanal: o periodo e a segunda-feira; vale se a semana dela toca a janela.
      const feitos =
        i.tipo === "rotina"
          ? naJanela.size
          : new Set(minhas.filter((m) => somarDias(m.periodo, 6) >= desde && m.periodo <= hoje).map((m) => m.periodo)).size;
      return [previstos, Math.min(previstos, feitos)];
    }
    case "mensal":
    case "unica":
      // Prazo maior que a janela de 7 dias: ficam fora da porcentagem (contam so como atividade).
      return [0, 0];
    case "quando":
      // Quando acontecer: nada e previsto, entao nunca entra na porcentagem.
      return [0, 0];
  }
}

/**
 * Adesao em % nos ultimos `dias` dias (hoje incluso, nunca antes do inicio
 * do atendimento), contando os itens ATIVOS do plano no ritmo de cada um:
 * diaria um por dia; semanal X vezes na semana (aba: uma por semana).
 * Rotina com prazo (N dias) so conta da primeira marcacao ate o ultimo dia
 * do prazo (antes de ela comecar, nada e cobrado).
 * Mensal e unica ficam fora (o prazo delas e maior que a janela); feitas,
 * contam so como atividade no "Sem check-in".
 * Limitado a 100. null quando nao ha nada previsto.
 */
export function calcularAdesao(itens: ItemAdesao[], marcas: MarcaPlano[], hoje: string, inicio: string, dias = 7): number | null {
  const janela = somarDias(hoje, -(dias - 1));
  const desde = inicio > janela ? inicio : janela;
  let previstos = 0;
  let feitos = 0;
  for (const i of itens) {
    // "Quando acontecer" nunca e previsto: fora da porcentagem (contaItem tambem devolve [0, 0]).
    if (!i.ativo || i.frequencia === "quando") continue;
    // Com prazo: so conta da primeira marcacao (antes dela nada e cobrado) ate o ultimo dia.
    const prazo = prazoDoItem(i, marcas);
    if (prazo && (!prazo.inicio || !prazo.fim || prazo.fim < desde)) continue;
    const de = prazo?.inicio && prazo.inicio > desde ? prazo.inicio : desde;
    const [p, f] = contaItem(i, marcas, prazo?.fim && prazo.fim < hoje ? prazo.fim : hoje, de);
    previstos += p;
    feitos += f;
  }
  if (previstos === 0) return null;
  return Math.min(100, Math.round((100 * feitos) / previstos));
}

/**
 * Dias inteiros desde o ultimo dia em que ela marcou ou respondeu algo do
 * plano (hoje = 0). Usa o dia da acao (`quando`); sem ele, o periodo. Sem
 * nenhuma marca, dias desde o inicio do atendimento.
 */
export function diasSemRegistro(marcas: MarcaPlano[], hoje: string, inicio: string): number {
  let ultimo: string | null = null;
  for (const m of marcas) {
    const d = m.quando ?? m.periodo;
    if (d <= hoje && (ultimo === null || d > ultimo)) ultimo = d;
  }
  return Math.max(0, diferencaDias(ultimo ?? inicio, hoje));
}

/**
 * Dias diferentes, de `inicio` a `hoje`, em que ela marcou ou respondeu algo
 * do plano (usa o dia da acao; sem ele, o periodo).
 */
export function diasComCheckin(marcas: MarcaPlano[], inicio: string, hoje: string): number {
  const dias = new Set<string>();
  for (const m of marcas) {
    const d = m.quando ?? m.periodo;
    if (d >= inicio && d <= hoje) dias.add(d);
  }
  return dias.size;
}

/**
 * Marcas que contam como atividade no "Sem check-in" (Inicio e ficha): as
 * dos itens ATIVOS cobrados do plano. Mensal e unica feitas contam (sao
 * cobradas, so tem prazo maior); "quando acontecer" NAO conta: nao e cobrado,
 * entao registrar uma crise nao mostra que ela segue o plano (o "o que mudou"
 * da ficha conta esses registros a parte).
 */
export function marcasDeCheckin(itens: Pick<ItemAdesao, "id" | "frequencia" | "ativo">[], marcas: MarcaPlano[]): MarcaPlano[] {
  const cobrados = new Set(itens.filter((i) => i.ativo && i.frequencia !== "quando").map((i) => i.id));
  return marcas.filter((m) => cobrados.has(m.itemId));
}

/**
 * Dias sem nada para entrar no "Sem check-in", pelo ritmo do plano: com
 * algum item diario ativo, 7; senao, com algum semanal, 14; so mensal/unica
 * ou "quando acontecer" (ou plano vazio): null, nunca entra. Com `marcas` e
 * `hoje`, rotina com prazo ja acabado nao conta.
 */
export function limiteSemCheckin(itens: ItemAdesao[], marcas: MarcaPlano[] = [], hoje?: string): number | null {
  // "Quando acontecer" nao e esperado: nunca define o limite. Rotina com prazo acabado tambem nao.
  const ativos = itens.filter((i) => i.ativo && i.frequencia !== "quando" && !(hoje && prazoAcabou(i, marcas, hoje)));
  if (ativos.some((i) => i.frequencia === "diaria")) return 7;
  if (ativos.some((i) => i.frequencia === "semanal")) return 14;
  return null;
}

/**
 * Quadro "Sem check-in": atendimento com periodo vigente e `limiteDias` (de
 * limiteSemCheckin) ou mais sem marcar nem responder nada do plano.
 */
export function estaSemCheckin(diasSemRegistro: number, limiteDias: number | null): boolean {
  return limiteDias !== null && diasSemRegistro >= limiteDias;
}

/** Categoria das rotinas com menor adesao nos ultimos 7 dias (so categorias com algo previsto). */
export function piorCategoria(itens: ItemAdesao[], marcas: MarcaPlano[], hoje: string, inicio: string): Categoria | null {
  const rotinas = itens.filter((i) => i.ativo && i.tipo === "rotina" && i.frequencia !== "quando" && i.categoria);
  const categorias = [...new Set(rotinas.map((i) => i.categoria!))];
  let pior: Categoria | null = null;
  let menor = Infinity;
  for (const c of categorias) {
    const a = calcularAdesao(
      rotinas.filter((i) => i.categoria === c),
      marcas,
      hoje,
      inicio,
    );
    if (a !== null && a < menor) {
      menor = a;
      pior = c;
    }
  }
  return pior;
}
