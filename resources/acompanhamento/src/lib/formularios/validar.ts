import type { Formulario, Opcao, Pergunta, Respostas } from "./tipos";

export const LIMITE_TEXTO = 500;
export const LIMITE_TEXTO_LONGO = 5000;

const OPCOES_SIM_NAO: Opcao[] = [
  { id: "sim", rotulo: "Sim" },
  { id: "nao", rotulo: "Não" },
];

/** Opcoes de uma pergunta (sim_nao sem opcoes ganha Sim/Nao). */
export function opcoesDe(p: Pergunta): Opcao[] {
  if (p.tipo === "sim_nao") {
    return OPCOES_SIM_NAO.map((padrao) => ({ ...padrao, ...p.opcoes?.find((o) => o.id === padrao.id) }));
  }
  return p.opcoes ?? [];
}

/** Ids das perguntas que so aparecem como complemento (de uma opcao ou geral da pergunta). */
export function idsComplemento(form: Formulario): Set<string> {
  const ids = new Set<string>();
  for (const s of form.secoes) {
    for (const p of s.perguntas) {
      for (const o of opcoesDe(p)) if (o.complemento) ids.add(o.complemento);
      if (p.complementoGeral) ids.add(p.complementoGeral);
    }
  }
  return ids;
}

/** Ids das opcoes marcadas numa resposta (escolha, sim_nao ou multipla). */
/**
 * "Outra" escrita na hora (escolha unica e multipla): vai junto das opcoes
 * marcadas como "outra:<texto>", para nao limitar a resposta as opcoes do modelo.
 */
/** Lista (checklist): ate 30 itens, cada um com ate 200 letras. */
export const MAX_ITENS_LISTA = 30;
export const LIMITE_ITEM_LISTA = 200;

export const PREFIXO_OUTRA = "outra:";
export const LIMITE_OUTRA = 120;
export const MAX_OUTRAS = 10;
export const ehOutra = (x: unknown): x is string => typeof x === "string" && x.startsWith(PREFIXO_OUTRA);
export const textoOutra = (x: string) => x.slice(PREFIXO_OUTRA.length);
export const comoOutra = (texto: string) => `${PREFIXO_OUTRA}${texto}`;

export function marcadas(valor: unknown): string[] {
  if (typeof valor === "string") return [valor];
  if (Array.isArray(valor)) return valor.filter((v): v is string => typeof v === "string");
  return [];
}

/**
 * Complementos ativos: os das opcoes visiveis marcadas em perguntas visiveis e
 * o seguimento geral da pergunta quando ela tem qualquer resposta (nao vazia).
 */
export function complementosAtivos(form: Formulario, respostas: Respostas): Set<string> {
  const ativos = new Set<string>();
  for (const s of form.secoes) {
    for (const p of s.perguntas) {
      if (p.escondida) continue;
      const m = marcadas(respostas[p.id]);
      for (const o of opcoesDe(p)) if (o.complemento && !o.escondida && m.includes(o.id)) ativos.add(o.complemento);
      // Geral: vale para todas as opcoes, entao basta a pergunta ter resposta.
      if (p.complementoGeral && !vazio(respostas[p.id])) ativos.add(p.complementoGeral);
    }
  }
  return ativos;
}

/**
 * Tira do objeto de respostas os complementos que nao estao ativos. Repete ate
 * estabilizar: ao limpar um nivel, o nivel aninhado abaixo dele tambem deixa de
 * valer (seguimento de seguimento). Devolve um objeto novo.
 */
export function limparComplementosInativos(form: Formulario, respostas: Respostas): Respostas {
  const complementos = idsComplemento(form);
  if (!complementos.size) return respostas;
  const saida: Respostas = { ...respostas };
  for (;;) {
    const ativos = complementosAtivos(form, saida);
    let mudou = false;
    for (const id of complementos) {
      if (!ativos.has(id) && id in saida) {
        delete saida[id];
        mudou = true;
      }
    }
    if (!mudou) return saida;
  }
}

export function vazio(v: unknown): boolean {
  return v === undefined || v === null || (typeof v === "string" && v.trim() === "") || (Array.isArray(v) && v.length === 0);
}

const EXTENSOES_IMAGEM = /\.(jpe?g|png|webp|heic|heif)$/i;
const PEDACO = /^[A-Za-z0-9._-]+$/;

/**
 * Caminho de uma imagem enviada numa resposta: {clinica}/{paciente}/respostas/{arquivo},
 * a pasta que o Storage do 09 deixa a paciente usar. A clinica e a paciente
 * tem de ser as DESTA resposta. Nada de ".." (em lugar nenhum), barra no comeco, subpasta ou
 * extensao que nao seja de imagem.
 */
export function caminhoImagemValido(v: unknown, clinicaId: string, pacienteId: string): boolean {
  // ".." em qualquer lugar e recusado (o banco tambem recusa), nao so como pasta.
  if (typeof v !== "string" || v.length > 300 || v.includes("..") || !clinicaId || !pacienteId) return false;
  const partes = v.split("/");
  if (partes.length !== 4 || partes[0] !== clinicaId || partes[1] !== pacienteId || partes[2] !== "respostas") return false;
  if (!partes.every((p) => PEDACO.test(p) && p !== "." && p !== "..")) return false;
  return EXTENSOES_IMAGEM.test(partes[3]);
}

const EXTENSOES_ARQUIVO = /\.(jpe?g|png|webp|heic|heif|pdf)$/i;
export const MAX_ARQUIVOS = 10;

/** Como caminhoImagemValido, mas aceita tambem PDF (anexo de documentos). */
export function caminhoArquivoValido(v: unknown, clinicaId: string, pacienteId: string): boolean {
  if (typeof v !== "string" || !EXTENSOES_ARQUIVO.test(v)) return false;
  return caminhoImagemValido(v.replace(/\.pdf$/i, ".png"), clinicaId, pacienteId);
}

const comUnidade = (n: number, p: Pergunta) => (p.unidade ? `${n} ${p.unidade}` : String(n));

/** Confere UM valor nao vazio contra a pergunta. Devolve o valor limpo ou a mensagem de erro. */
/** De quem e a resposta: so com isso uma imagem pode ser conferida. */
export type DonoResposta = { clinicaId: string; pacienteId: string };

export function conferirValor(p: Pergunta, v: unknown, dono?: DonoResposta): { ok: true; valor: unknown } | { ok: false; erro: string } {
  switch (p.tipo) {
    case "texto":
    case "texto_longo": {
      if (typeof v !== "string") return { ok: false, erro: "Responda com texto." };
      const limite = p.tipo === "texto" ? LIMITE_TEXTO : LIMITE_TEXTO_LONGO;
      const t = v.trim();
      if (t.length > limite) return { ok: false, erro: `Use no máximo ${limite} caracteres.` };
      return { ok: true, valor: t };
    }
    case "lista": {
      if (!Array.isArray(v) || !v.every((x) => typeof x === "string")) return { ok: false, erro: "Escreva os itens da lista." };
      const itens = [...new Set((v as string[]).map((x) => x.trim()).filter(Boolean))];
      if (itens.length > MAX_ITENS_LISTA) return { ok: false, erro: `Use no máximo ${MAX_ITENS_LISTA} itens.` };
      if (itens.some((x) => x.length > LIMITE_ITEM_LISTA)) return { ok: false, erro: `Use no máximo ${LIMITE_ITEM_LISTA} caracteres em cada item.` };
      return itens.length ? { ok: true, valor: itens } : { ok: false, erro: "Escreva os itens da lista." };
    }
    case "sim_nao": {
      const ok = (v === "sim" || v === "nao") && opcoesDe(p).some((o) => o.id === v && !o.escondida);
      return ok ? { ok: true, valor: v } : { ok: false, erro: "Escolha sim ou não." };
    }
    case "escala_0_10":
    case "escala_1_5": {
      const [min, max] = p.tipo === "escala_0_10" ? [0, 10] : [1, 5];
      if (typeof v !== "number" || !Number.isInteger(v) || v < min || v > max) {
        return { ok: false, erro: `Escolha um valor de ${min} a ${max}.` };
      }
      return { ok: true, valor: v };
    }
    case "escolha": {
      if (ehOutra(v)) {
        const t = textoOutra(v).trim();
        if (!t) return { ok: false, erro: "Escreva qual é a outra opção." };
        if (t.length > LIMITE_OUTRA) return { ok: false, erro: `Use no máximo ${LIMITE_OUTRA} caracteres.` };
        return { ok: true, valor: comoOutra(t) };
      }
      const ok = typeof v === "string" && opcoesDe(p).some((o) => o.id === v && !o.escondida);
      return ok ? { ok: true, valor: v } : { ok: false, erro: "Escolha uma das opções." };
    }
    case "multipla": {
      const validas = new Set(opcoesDe(p).filter((o) => !o.escondida).map((o) => o.id));
      if (!Array.isArray(v)) return { ok: false, erro: "Escolha só entre as opções." };
      const limpas: string[] = [];
      for (const x of v) {
        if (ehOutra(x)) {
          const t = textoOutra(x).trim();
          if (!t) continue;
          if (t.length > LIMITE_OUTRA) return { ok: false, erro: `Use no máximo ${LIMITE_OUTRA} caracteres em cada outra opção.` };
          limpas.push(comoOutra(t));
        } else if (typeof x === "string" && validas.has(x)) limpas.push(x);
        else return { ok: false, erro: "Escolha só entre as opções." };
      }
      if (limpas.filter(ehOutra).length > MAX_OUTRAS) return { ok: false, erro: `Acrescente no máximo ${MAX_OUTRAS} outras opções.` };
      const unicas = [...new Set(limpas)];
      return unicas.length ? { ok: true, valor: unicas } : { ok: false, erro: "Escolha só entre as opções." };
    }
    case "numero": {
      const n = typeof v === "number" ? v : typeof v === "string" && /^\s*-?\d+([.,]\d+)?\s*$/.test(v) ? Number(v.trim().replace(",", ".")) : NaN;
      if (!Number.isFinite(n)) return { ok: false, erro: "Digite um número." };
      if (p.min !== undefined && n < p.min) return { ok: false, erro: `O valor mínimo é ${comUnidade(p.min, p)}.` };
      if (p.max !== undefined && n > p.max) return { ok: false, erro: `O valor máximo é ${comUnidade(p.max, p)}.` };
      return { ok: true, valor: n };
    }
    case "arquivos": {
      if (!Array.isArray(v) || !v.length) return { ok: false, erro: "Envie pelo menos um arquivo." };
      if (v.length > MAX_ARQUIVOS) return { ok: false, erro: `Envie no máximo ${MAX_ARQUIVOS} arquivos de cada vez.` };
      return dono && v.every((x) => caminhoArquivoValido(x, dono.clinicaId, dono.pacienteId))
        ? { ok: true, valor: [...new Set(v as string[])] }
        : { ok: false, erro: "Envie fotos (JPG, PNG, HEIC ou WEBP) ou PDF." };
    }
    case "imagem":
      return dono && caminhoImagemValido(v, dono.clinicaId, dono.pacienteId) ? { ok: true, valor: v } : { ok: false, erro: "Envie uma imagem válida (JPG, PNG, WEBP ou HEIC)." };
    case "data": {
      // Com hora: "AAAA-MM-DDTHH:MM" (a hora e obrigatoria junto com a data).
      const r = typeof v === "string" ? (p.com_hora ? /^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})$/ : /^(\d{4})-(\d{2})-(\d{2})$/).exec(v) : null;
      if (!r) return { ok: false, erro: p.com_hora ? "Digite a data e a hora." : "Digite uma data válida." };
      const [a, m, d] = [Number(r[1]), Number(r[2]), Number(r[3])];
      const dt = new Date(Date.UTC(a, m - 1, d));
      if (dt.getUTCFullYear() !== a || dt.getUTCMonth() !== m - 1 || dt.getUTCDate() !== d) {
        return { ok: false, erro: "Digite uma data válida." };
      }
      if (p.com_hora && (Number(r[4]) > 23 || Number(r[5]) > 59)) return { ok: false, erro: "Digite uma hora válida." };
      return { ok: true, valor: v };
    }
  }
}

/**
 * Valida as respostas de um formulario. Perguntas escondidas sao ignoradas
 * (nem validadas, nem exigidas) e, como chaves desconhecidas, nao entram em
 * `limpas`. Imagem so passa com `dono` e caminho na pasta dele. Complemento so vale quando a opcao que o abre esta marcada; se
 * nao estiver, o valor dele e descartado.
 */
export function validarRespostas(
  form: Formulario,
  respostas: Respostas,
  /** Obrigatorio para aceitar "Enviar imagem" (sem ele, toda imagem e recusada). */
  dono?: DonoResposta,
): { ok: true; limpas: Respostas } | { ok: false; erros: Record<string, string> } {
  const complementos = idsComplemento(form);
  const ativos = complementosAtivos(form, respostas);
  const limpas: Respostas = {};
  const erros: Record<string, string> = {};

  for (const s of form.secoes) {
    for (const p of s.perguntas) {
      if (p.escondida) continue;
      if (complementos.has(p.id) && !ativos.has(p.id)) continue;
      const v = respostas[p.id];
      if (vazio(v)) {
        if (p.obrigatoria) erros[p.id] = "Responda esta pergunta.";
        continue;
      }
      const r = conferirValor(p, v, dono);
      if (r.ok) limpas[p.id] = r.valor;
      else erros[p.id] = r.erro;
    }
  }

  return Object.keys(erros).length ? { ok: false, erros } : { ok: true, limpas };
}
