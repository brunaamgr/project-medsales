// Regras puras do editor de formularios (Configuracoes > Formularios).
// Tudo devolve um formulario NOVO (nada e alterado no lugar).
//
// Ids de pergunta, secao e opcao nascem do texto (slug) e nunca mudam
// depois, mesmo que o texto mude: as respostas sao guardadas pelo id.
// Pergunta ou opcao que ja apareceu numa versao publicada nao se apaga,
// so se esconde; e a pergunta nao muda de tipo (ver podeMudarTipo).
import { podeMudarTipo } from "./mesclar";
import { BLOCOS, type Aba, type Bloco, type Formulario, type FormularioAbas, type FrequenciaAba, type Opcao, type Pergunta, type Secao, type TipoCampo } from "./tipos";
import { idsComplemento, opcoesDe } from "./validar";


export const ROTULOS_TIPO: Record<TipoCampo, string> = {
  texto: "Texto curto",
  // Unico tipo de texto oferecido (o curto so aparece nas perguntas antigas).
  texto_longo: "Texto",
  lista: "Lista (checklist)",
  sim_nao: "Sim ou não",
  escala_0_10: "Escala de 0 a 10",
  escala_1_5: "Escala de 1 a 5",
  escolha: "Escolha única",
  multipla: "Múltipla escolha",
  numero: "Número",
  data: "Data",
  imagem: "Enviar imagem",
  arquivos: "Fotos ou PDF",
};

export const MSG_TIPO_TRAVADO = "Esta pergunta já foi usada. Para mudar o tipo, crie uma pergunta nova e esconda esta.";
export const LIMITE_BOAS_VINDAS = 2000;

const TEM_OPCOES = new Set<TipoCampo>(["sim_nao", "escolha", "multipla"]);
export const temOpcoes = (t: TipoCampo) => TEM_OPCOES.has(t);
const DE_TEXTO = new Set<TipoCampo>(["texto", "texto_longo"]);
export const ehTexto = (t: TipoCampo) => DE_TEXTO.has(t);

// ---------- ids ----------

/** "Você dorme bem?" vira "voce_dorme_bem". Vazio vira "pergunta". */
export function slug(texto: string, reserva = "pergunta"): string {
  const s = texto
    .normalize("NFD")
    .replace(/[̀-ͯ]/g, "")
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, "_")
    .replace(/^_+|_+$/g, "")
    .slice(0, 40)
    .replace(/_+$/g, "");
  return s || reserva;
}

/** base, base_2, base_3... o primeiro que nao estiver em uso. */
export function idUnico(base: string, usados: Iterable<string>): string {
  const u = new Set(usados);
  if (!u.has(base)) return base;
  for (let n = 2; ; n++) if (!u.has(`${base}_${n}`)) return `${base}_${n}`;
}

export const todasPerguntas = (form: Formulario): Pergunta[] => form.secoes.flatMap((s) => s.perguntas);
export const idsPerguntas = (form: Formulario) => new Set(todasPerguntas(form).map((p) => p.id));

// ---------- travas vindas das versoes publicadas ----------

export type Travas = {
  /** Formularios publicados desta aba (para podeMudarTipo). */
  publicados: Formulario[];
  /** Perguntas que ja apareceram numa versao publicada: nao se apagam, so se escondem. */
  perguntas: Set<string>;
  /** Opcoes (por pergunta) que ja apareceram numa versao publicada. */
  opcoes: Map<string, Set<string>>;
};

/** Travas a partir dos formularios (secoes) das versoes publicadas. */
export function travasDeForms(publicados: Formulario[]): Travas {
  const perguntas = new Set<string>();
  const opcoes = new Map<string, Set<string>>();
  for (const f of publicados) {
    for (const p of todasPerguntas(f)) {
      perguntas.add(p.id);
      const ops = opcoes.get(p.id) ?? new Set<string>();
      for (const o of p.opcoes ?? []) ops.add(o.id);
      opcoes.set(p.id, ops);
    }
  }
  return { publicados, perguntas, opcoes };
}

export const SEM_TRAVAS: Travas = { publicados: [], perguntas: new Set(), opcoes: new Map() };

export const tipoTravado = (t: Travas, perguntaId: string) => !podeMudarTipo(perguntaId, t.publicados);
export const opcaoUsada = (t: Travas, perguntaId: string, opcaoId: string) => t.opcoes.get(perguntaId)?.has(opcaoId) ?? false;

// ---------- secoes ----------

function mapaSecoes(form: Formulario, f: (s: Secao) => Secao): Formulario {
  return { ...form, secoes: form.secoes.map(f) };
}

export function mover<T>(lista: T[], de: number, para: number): T[] {
  if (de < 0 || de >= lista.length) return lista;
  const alvo = Math.max(0, Math.min(lista.length - 1, para));
  if (alvo === de) return lista;
  const nova = [...lista];
  const [x] = nova.splice(de, 1);
  nova.splice(alvo, 0, x);
  return nova;
}

export function adicionarSecao(form: Formulario, titulo: string): { form: Formulario; id: string } {
  const t = titulo.trim() || "Nova seção";
  const id = idUnico(slug(t, "secao"), form.secoes.map((s) => s.id));
  return { form: { ...form, secoes: [...form.secoes, { id, titulo: t, perguntas: [] }] }, id };
}

/**
 * O editor mostra so as perguntas, sem secoes: junta tudo numa secao so (os ids
 * das perguntas ficam, entao respostas e travas continuam valendo). Sem secao,
 * cria a unica com `titulo`. Ja com uma so, devolve o mesmo form.
 */
export function umaSecao(form: Formulario, titulo: string): Formulario {
  if (form.secoes.length === 1) return form;
  const t = titulo.trim() || "Perguntas";
  if (form.secoes.length === 0) return { ...form, secoes: [{ id: "perguntas", titulo: t, perguntas: [] }] };
  const [primeira, ...resto] = form.secoes;
  return { ...form, secoes: [{ ...primeira, perguntas: [primeira, ...resto].flatMap((s) => s.perguntas) }] };
}

export function renomearSecao(form: Formulario, id: string, titulo: string): Formulario {
  return mapaSecoes(form, (s) => (s.id === id ? { ...s, titulo } : s));
}

export function moverSecao(form: Formulario, de: number, para: number): Formulario {
  return { ...form, secoes: mover(form.secoes, de, para) };
}

/**
 * Tira a secao. Perguntas que ja foram publicadas nao podem sumir do modelo:
 * nesse caso elas vao, escondidas, para a secao vizinha. Devolve null se
 * nao houver para onde levar (era a unica secao).
 */
export function removerSecao(form: Formulario, id: string, travas: Travas): Formulario | null {
  const i = form.secoes.findIndex((s) => s.id === id);
  if (i < 0) return form;
  const presas = form.secoes[i].perguntas.filter((p) => travas.perguntas.has(p.id)).map((p) => ({ ...p, escondida: true }));
  const soltas = new Set(form.secoes[i].perguntas.filter((p) => !travas.perguntas.has(p.id)).map((p) => p.id));
  let secoes = form.secoes.filter((s) => s.id !== id);
  if (presas.length) {
    if (!secoes.length) return null;
    const viz = Math.max(0, i - 1);
    secoes = secoes.map((s, k) => (k === viz ? { ...s, perguntas: [...s.perguntas, ...presas] } : s));
  }
  return semComplementos({ ...form, secoes }, soltas);
}

// ---------- perguntas ----------

export function acharPergunta(form: Formulario, id: string): Pergunta | undefined {
  return todasPerguntas(form).find((p) => p.id === id);
}

function mapaPerguntas(form: Formulario, f: (p: Pergunta) => Pergunta): Formulario {
  return mapaSecoes(form, (s) => ({ ...s, perguntas: s.perguntas.map(f) }));
}

const opcoesIniciais = (): Opcao[] => [
  { id: "opcao_1", rotulo: "Opção 1" },
  { id: "opcao_2", rotulo: "Opção 2" },
];

/** Ids ocupados: os do formulario e os que ja apareceram em versao publicada (`reservados`). */
const ocupados = (form: Formulario, reservados: Iterable<string>) => new Set([...idsPerguntas(form), ...reservados]);

/**
 * Acrescenta uma pergunta no fim da secao. `reservados`: ids de versoes
 * publicadas (normalmente travas.perguntas), que nunca sao reaproveitados
 * para nao misturar respostas antigas com uma pergunta nova.
 */
export function novaPergunta(
  form: Formulario,
  secaoId: string,
  rotulo: string,
  tipo: TipoCampo = "texto",
  reservados: Iterable<string> = [],
): { form: Formulario; id: string } {
  const r = rotulo.trim() || "Nova pergunta";
  const id = idUnico(slug(r), ocupados(form, reservados));
  const p: Pergunta = { id, tipo, rotulo: r };
  if (tipo === "escolha" || tipo === "multipla") p.opcoes = opcoesIniciais();
  const novo = mapaSecoes(form, (s) => {
    if (s.id !== secaoId) return s;
    return { ...s, perguntas: [...s.perguntas, p] };
  });
  return { form: novo, id };
}

export function atualizarPergunta(form: Formulario, id: string, patch: Partial<Omit<Pergunta, "id">>): Formulario {
  return mapaPerguntas(form, (p) => {
    if (p.id !== id) return p;
    const n: Pergunta = { ...p, ...patch };
    for (const k of Object.keys(patch) as (keyof Pergunta)[]) {
      const v = n[k];
      if (k !== "rotulo" && k !== "tipo" && (v === undefined || v === "" || v === false)) delete n[k];
    }
    return n;
  });
}

/** Muda o tipo de uma pergunta ainda nao publicada, ajustando opcoes, escala e numero. */
export function mudarTipo(form: Formulario, id: string, tipo: TipoCampo, travas: Travas): Formulario {
  if (tipoTravado(travas, id)) return form;
  return mapaPerguntas(form, (p) => {
    if (p.id !== id || p.tipo === tipo) return p;
    const n: Pergunta = { id: p.id, tipo, rotulo: p.rotulo };
    if (p.ajuda) n.ajuda = p.ajuda;
    if (p.obrigatoria) n.obrigatoria = true;
    if (p.so_equipe) n.so_equipe = true;
    if (p.escondida) n.escondida = true;
    if (tipo === "escolha" || tipo === "multipla") {
      const atuais = p.tipo === "escolha" || p.tipo === "multipla" ? p.opcoes : undefined;
      n.opcoes = atuais?.length ? atuais : opcoesIniciais();
    }
    if (tipo === "sim_nao" && p.tipo === "sim_nao" && p.opcoes) n.opcoes = p.opcoes;
    if ((tipo === "escolha" || tipo === "multipla") && p.semOutra) n.semOutra = true;
    if ((tipo === "numero" || tipo === "escala_0_10" || tipo === "escala_1_5") && p.grafico) n.grafico = true;
    // O seguimento geral vale para qualquer tipo, entao sobrevive a troca de tipo.
    if (p.complementoGeral) n.complementoGeral = p.complementoGeral;
    if ((tipo === "escala_0_10" || tipo === "escala_1_5") && p.rotulos_escala) n.rotulos_escala = p.rotulos_escala;
    if (tipo === "numero") {
      if (p.unidade) n.unidade = p.unidade;
      if (p.min !== undefined) n.min = p.min;
      if (p.max !== undefined) n.max = p.max;
    }
    return n;
  });
}

/** Sobe/desce (ou arrasta) uma pergunta dentro da secao. */
export function moverPergunta(form: Formulario, secaoId: string, de: number, para: number): Formulario {
  return mapaSecoes(form, (s) => (s.id === secaoId ? { ...s, perguntas: mover(s.perguntas, de, para) } : s));
}

/** Desliga complementos (de opcao e geral) que apontam para perguntas que sairam do formulario. */
function semComplementos(form: Formulario, removidas: Set<string>): Formulario {
  if (!removidas.size) return form;
  return mapaPerguntas(form, (p) => {
    let n = p;
    if (p.opcoes?.some((o) => o.complemento && removidas.has(o.complemento))) {
      n = {
        ...n,
        opcoes: p.opcoes.map((o) => {
          if (!o.complemento || !removidas.has(o.complemento)) return o;
          const { complemento: _c, ...resto } = o;
          void _c;
          return resto;
        }),
      };
    }
    if (p.complementoGeral && removidas.has(p.complementoGeral)) {
      const { complementoGeral: _g, ...resto } = n;
      void _g;
      n = resto;
    }
    return n;
  });
}

/** Pergunta publicada fica escondida; pergunta nunca publicada sai do modelo. */
export function removerPergunta(form: Formulario, id: string, travas: Travas): Formulario {
  if (travas.perguntas.has(id)) return atualizarPergunta(form, id, { escondida: true });
  const sem = mapaSecoes(form, (s) => ({ ...s, perguntas: s.perguntas.filter((p) => p.id !== id) }));
  return semComplementos(sem, new Set([id]));
}

/**
 * "Criar pergunta nova": copia o texto da pergunta travada com um id novo,
 * logo abaixo dela, e esconde a antiga. Devolve o id da nova.
 */
export function criarPerguntaNova(form: Formulario, id: string, reservados: Iterable<string> = []): { form: Formulario; id: string } {
  const antiga = acharPergunta(form, id);
  const secao = form.secoes.find((s) => s.perguntas.some((p) => p.id === id));
  if (!antiga || !secao) return { form, id };
  const novoId = idUnico(slug(antiga.rotulo), ocupados(form, reservados));
  const copia: Pergunta = { ...antiga, id: novoId };
  delete copia.escondida;
  const novo = mapaSecoes(form, (s) => {
    if (s.id !== secao.id) return s;
    const k = s.perguntas.findIndex((p) => p.id === id);
    const perguntas = s.perguntas.map((p) => (p.id === id ? { ...p, escondida: true } : p));
    perguntas.splice(k + 1, 0, copia);
    return { ...s, perguntas };
  });
  return { form: novo, id: novoId };
}

// ---------- opcoes ----------

function comOpcoes(form: Formulario, perguntaId: string, f: (ops: Opcao[], p: Pergunta) => Opcao[]): Formulario {
  return mapaPerguntas(form, (p) => (p.id === perguntaId ? { ...p, opcoes: f(opcoesDe(p), p) } : p));
}

export function adicionarOpcao(form: Formulario, perguntaId: string, rotulo: string): Formulario {
  return comOpcoes(form, perguntaId, (ops, p) => {
    if (p.tipo === "sim_nao") return ops;
    const r = rotulo.trim() || `Opção ${ops.length + 1}`;
    return [...ops, { id: idUnico(slug(r, "opcao"), ops.map((o) => o.id)), rotulo: r }];
  });
}

export function renomearOpcao(form: Formulario, perguntaId: string, opcaoId: string, rotulo: string): Formulario {
  return comOpcoes(form, perguntaId, (ops) => ops.map((o) => (o.id === opcaoId ? { ...o, rotulo } : o)));
}

export function alternarOpcao(form: Formulario, perguntaId: string, opcaoId: string): Formulario {
  return comOpcoes(form, perguntaId, (ops) =>
    ops.map((o) => {
      if (o.id !== opcaoId) return o;
      if (!o.escondida) return { ...o, escondida: true };
      const { escondida: _e, ...resto } = o;
      void _e;
      return resto;
    }),
  );
}

/**
 * Apaga a opcao se ela nunca foi publicada; se ja foi, so esconde.
 * Ao apagar, a pergunta de complemento dela, se nenhuma outra opcao usar,
 * sai junto (ou fica escondida, se ja foi publicada).
 */
export function removerOpcao(form: Formulario, perguntaId: string, opcaoId: string, travas: Travas): Formulario {
  const p = acharPergunta(form, perguntaId);
  if (!p || p.tipo === "sim_nao") return form;
  if (opcaoUsada(travas, perguntaId, opcaoId)) {
    return comOpcoes(form, perguntaId, (ops) => ops.map((o) => (o.id === opcaoId ? { ...o, escondida: true } : o)));
  }
  const comp = opcoesDe(p).find((o) => o.id === opcaoId)?.complemento;
  const semOpcao = comOpcoes(form, perguntaId, (ops) => ops.filter((o) => o.id !== opcaoId));
  if (!comp || idsComplemento(semOpcao).has(comp)) return semOpcao;
  return removerPergunta(semOpcao, comp, travas);
}

/** Liga (ou desliga, com undefined) a pergunta de complemento de uma opcao. */
export function ligarComplemento(form: Formulario, perguntaId: string, opcaoId: string, complementoId: string | undefined): Formulario {
  return comOpcoes(form, perguntaId, (ops) =>
    ops.map((o) => {
      if (o.id !== opcaoId) return o;
      if (complementoId) return { ...o, complemento: complementoId };
      const { complemento: _c, ...resto } = o;
      void _c;
      return resto;
    }),
  );
}

/**
 * Cria a pergunta de complemento (seguimento) logo abaixo e liga na opcao.
 * `tipo` escolhe o que a pessoa responde no seguimento (texto, checklist,
 * menu suspenso, etc.); se for de opcoes, ja nasce com duas opcoes. O proprio
 * complemento pode, por sua vez, ter opcoes com seguimentos (recursivo).
 */
export function criarComplemento(
  form: Formulario,
  perguntaId: string,
  opcaoId: string,
  reservados: Iterable<string> = [],
  tipo: TipoCampo = "texto_longo",
  rotulo?: string,
): { form: Formulario; id: string } {
  const secao = form.secoes.find((s) => s.perguntas.some((p) => p.id === perguntaId));
  if (!secao) return { form, id: "" };
  const base = idUnico(`${perguntaId}_${opcaoId}`, ocupados(form, reservados));
  const r = (rotulo ?? "Qual?").trim() || "Qual?";
  const p: Pergunta = { id: base, tipo, rotulo: r };
  if (tipo === "escolha" || tipo === "multipla") p.opcoes = opcoesIniciais();
  const novo = mapaSecoes(form, (s) => {
    if (s.id !== secao.id) return s;
    const perguntas = [...s.perguntas];
    perguntas.splice(perguntas.findIndex((x) => x.id === perguntaId) + 1, 0, p);
    return { ...s, perguntas };
  });
  return { form: ligarComplemento(novo, perguntaId, opcaoId, base), id: base };
}

/** Liga (ou desliga, com undefined) o seguimento GERAL da pergunta. */
export function ligarComplementoGeral(form: Formulario, perguntaId: string, complementoId: string | undefined): Formulario {
  return atualizarPergunta(form, perguntaId, { complementoGeral: complementoId });
}

/**
 * Cria a pergunta de seguimento GERAL logo abaixo e liga em `complementoGeral`.
 * Igual ao `criarComplemento`, mas vale para a pergunta inteira (todas as opcoes),
 * nao para uma opcao so. O geral tambem pode ter opcoes com seus seguimentos (recursivo).
 */
export function criarComplementoGeral(
  form: Formulario,
  perguntaId: string,
  reservados: Iterable<string> = [],
  tipo: TipoCampo = "texto_longo",
  rotulo?: string,
): { form: Formulario; id: string } {
  const secao = form.secoes.find((s) => s.perguntas.some((p) => p.id === perguntaId));
  if (!secao) return { form, id: "" };
  const base = idUnico(`${perguntaId}_geral`, ocupados(form, reservados));
  const r = (rotulo ?? "Qual?").trim() || "Qual?";
  const p: Pergunta = { id: base, tipo, rotulo: r };
  if (tipo === "escolha" || tipo === "multipla") p.opcoes = opcoesIniciais();
  const novo = mapaSecoes(form, (s) => {
    if (s.id !== secao.id) return s;
    const perguntas = [...s.perguntas];
    perguntas.splice(perguntas.findIndex((x) => x.id === perguntaId) + 1, 0, p);
    return { ...s, perguntas };
  });
  return { form: ligarComplementoGeral(novo, perguntaId, base), id: base };
}

/**
 * Recria um seguimento que ja foi publicado (e por isso tem o tipo travado)
 * como uma pergunta NOVA e destravada: copia o texto, as opcoes e o "menu
 * suspenso", poe logo abaixo e esconde a antiga (as respostas dela ficam
 * guardadas). Devolve o id da nova, para religar no lugar da antiga. Assim a
 * doutora troca o tipo do seguimento sem perder as opcoes que ja digitou.
 */
export function recriarSeguimento(form: Formulario, antigoId: string, reservados: Iterable<string> = []): { form: Formulario; id: string } {
  const antiga = acharPergunta(form, antigoId);
  const secao = form.secoes.find((s) => s.perguntas.some((p) => p.id === antigoId));
  if (!antiga || !secao) return { form, id: antigoId };
  const novoId = idUnico(slug(antiga.rotulo), ocupados(form, reservados));
  const copia: Pergunta = { id: novoId, tipo: antiga.tipo, rotulo: antiga.rotulo };
  if (antiga.ajuda) copia.ajuda = antiga.ajuda;
  if (antiga.obrigatoria) copia.obrigatoria = true;
  if (antiga.menu) copia.menu = antiga.menu;
  if (antiga.semOutra) copia.semOutra = true;
  if (antiga.grafico) copia.grafico = true;
  if (temOpcoes(antiga.tipo)) copia.opcoes = opcoesDe(antiga).filter((o) => !o.escondida).map((o) => ({ id: o.id, rotulo: o.rotulo }));
  const novo = mapaSecoes(form, (s) => {
    if (s.id !== secao.id) return s;
    const perguntas = s.perguntas.map((p) => (p.id === antigoId ? { ...p, escondida: true } : p));
    perguntas.splice(perguntas.findIndex((p) => p.id === antigoId) + 1, 0, copia);
    return { ...s, perguntas };
  });
  return { form: novo, id: novoId };
}

/**
 * Remove uma pergunta de complemento quando ela nao e mais seguimento de
 * nenhuma opcao (nem geral de nenhuma pergunta), e, em cascata, os seguimentos
 * que ela tinha (de opcao e geral) que viram orfaos junto. Publicada, cada uma
 * so se esconde (respostas antigas ficam).
 */
export function removerComplementoOrfao(form: Formulario, complementoId: string, travas: Travas): Formulario {
  if (idsComplemento(form).has(complementoId)) return form; // ainda e seguimento de alguma opcao ou geral
  const c = acharPergunta(form, complementoId);
  const filhos = c
    ? [...opcoesDe(c).map((o) => o.complemento), c.complementoGeral].filter((x): x is string => !!x)
    : [];
  let f = removerPergunta(form, complementoId, travas);
  for (const filho of filhos) f = removerComplementoOrfao(f, filho, travas);
  return f;
}

/** Perguntas de texto que podem servir de complemento para `perguntaId`. */
export function candidatasComplemento(form: Formulario, perguntaId: string): Pergunta[] {
  return todasPerguntas(form).filter((p) => p.id !== perguntaId && ehTexto(p.tipo) && !p.escondida);
}

// ---------- contagens e conferencia antes de publicar ----------

/**
 * Problemas de um formulario (secoes e perguntas), com `nome` na frente de
 * cada mensagem. `soEquipe`: se "so da equipe" vale aqui.
 */
export function problemasForm(nome: string, form: Formulario, soEquipe: boolean, msgSoEquipe = `${nome}: "só da equipe" vale apenas na anamnese da doutora.`): string[] {
  const problemas: string[] = [];
  const porId = new Map<string, Pergunta>();
  for (const s of form.secoes) {
    if (!s.titulo.trim()) problemas.push(`${nome}: dê um título a todas as seções.`);
    for (const p of s.perguntas) {
      if (porId.has(p.id)) problemas.push(`${nome}: há duas perguntas com o mesmo código (${p.id}).`);
      porId.set(p.id, p);
    }
  }
  for (const p of porId.values()) {
    const nomeP = p.rotulo.trim() ? `"${p.rotulo.trim()}"` : "sem texto";
    if (!p.rotulo.trim()) problemas.push(`${nome}: há uma pergunta sem texto.`);
    if (p.so_equipe && !soEquipe) problemas.push(msgSoEquipe);
    if (p.escondida) continue;
    if (temOpcoes(p.tipo)) {
      const ops = opcoesDe(p);
      const visiveis = ops.filter((o) => !o.escondida);
      const minimo = p.tipo === "escolha" ? 2 : 1;
      if (visiveis.length < minimo) {
        problemas.push(`${nome}: a pergunta ${nomeP} precisa de pelo menos ${minimo === 2 ? "duas opções visíveis" : "uma opção visível"}.`);
      }
      if (ops.some((o) => !o.rotulo.trim())) problemas.push(`${nome}: a pergunta ${nomeP} tem uma opção sem texto.`);
      for (const o of ops) {
        if (!o.complemento) continue;
        const c = porId.get(o.complemento);
        // O seguimento pode ser de qualquer tipo (texto, checklist, menu...); ele é
        // conferido como pergunta à parte. Só não pode faltar nem apontar para si mesmo.
        if (!c || c.id === p.id) {
          problemas.push(`${nome}: o seguimento da opção "${o.rotulo}" em ${nomeP} aponta para uma pergunta que não existe.`);
        }
      }
    }
    if (p.complementoGeral) {
      const g = porId.get(p.complementoGeral);
      if (!g || g.id === p.id) problemas.push(`${nome}: o seguimento geral de ${nomeP} aponta para uma pergunta que não existe.`);
    }
    if (p.tipo === "numero" && p.min !== undefined && p.max !== undefined && p.min > p.max) {
      problemas.push(`${nome}: em ${nomeP}, o mínimo é maior que o máximo.`);
    }
  }
  return problemas;
}

// ---------- anamneses (09) ----------

/** Conferencia da anamnese da doutora (modelo do 09) antes de publicar. */
export function problemasAnamnese(form: Formulario): string[] {
  const p = problemasForm("Anamnese", form, true);
  if (!todasPerguntas(form).some((x) => !x.escondida)) p.push("Anamnese: crie pelo menos uma pergunta.");
  return [...new Set(p)];
}

// ---------- abas do formulario da paciente (09) ----------

export const ROTULOS_BLOCO: Record<Bloco, string> = {
  exames: "Exames",
  medidas: "Peso e medidas",
  fotos: "Fotos para acompanhamento",
};

/** O que cada bloco pronto faz, na tela do editor e na previa. */
export const EXPLICA_BLOCO: Record<Bloco, string> = {
  exames: "A paciente envia os exames dela (foto ou PDF) e o Claude lê para a doutora conferir.",
  medidas: "A paciente anota peso e medidas, e vê a evolução num gráfico.",
  fotos: "A paciente envia fotos de evolução, guardadas só para ela e para a equipe.",
};

/** Ids das abas que ja apareceram em alguma versao publicada (nunca sao reaproveitados). */
export function idsAbasPublicadas(publicadas: FormularioAbas[]): Set<string> {
  return new Set(publicadas.flatMap((f) => f.abas.map((a) => a.id)));
}

/** As secoes de uma aba como um formulario comum (para o editor de secoes e a previa). */
export function formDaAba(form: FormularioAbas, abaId: string): Formulario {
  return { secoes: form.abas.find((a) => a.id === abaId)?.secoes ?? [] };
}

export function comSecoesDaAba(form: FormularioAbas, abaId: string, f: Formulario): FormularioAbas {
  return { ...form, abas: form.abas.map((a) => (a.id === abaId ? { ...a, secoes: f.secoes } : a)) };
}

/** Travas de uma aba: as perguntas e opcoes dela nas versoes publicadas. */
export function travasDaAba(publicadas: FormularioAbas[], abaId: string): Travas {
  return travasDeForms(publicadas.flatMap((f) => f.abas.filter((a) => a.id === abaId).map((a) => ({ secoes: a.secoes }))));
}

const idsAbas = (form: FormularioAbas, reservados: Iterable<string>) => new Set([...form.abas.map((a) => a.id), ...reservados]);

/** Aba nova no fim, ja com uma secao (com o mesmo titulo) para receber perguntas. */
export function adicionarAba(form: FormularioAbas, titulo: string, reservados: Iterable<string> = []): { form: FormularioAbas; id: string } {
  const t = titulo.trim() || "Nova aba";
  const id = idUnico(slug(t, "aba"), idsAbas(form, reservados));
  const aba: Aba = { id, titulo: t, secoes: [{ id: "perguntas", titulo: t, perguntas: [] }] };
  return { form: { ...form, abas: [...form.abas, aba] }, id };
}

/** Bloco pronto como aba nova no fim. Null se o formulario ja tem esse bloco. */
export function adicionarBloco(form: FormularioAbas, bloco: Bloco, reservados: Iterable<string> = []): { form: FormularioAbas; id: string } | null {
  if (form.abas.some((a) => a.bloco === bloco)) return null;
  const id = idUnico(bloco, idsAbas(form, reservados));
  // Anexo: ela envia quando precisar ("quando acontecer"), sem cobranca no plano.
  return { form: { ...form, abas: [...form.abas, { id, titulo: ROTULOS_BLOCO[bloco], bloco, frequencia: "quando", secoes: [] }] }, id };
}

/** Troca o nome da aba; a secao que ainda tem o nome antigo da aba (a criada com ela) acompanha. */
/** Com que frequencia a paciente responde a aba (vai para o plano ao escolher o formulario). */
export function frequenciaDaAba(form: FormularioAbas, id: string, frequencia: FrequenciaAba): FormularioAbas {
  return { ...form, abas: form.abas.map((a) => (a.id === id ? { ...a, frequencia } : a)) };
}

export function renomearAba(form: FormularioAbas, id: string, titulo: string): FormularioAbas {
  return {
    ...form,
    abas: form.abas.map((a) =>
      a.id === id ? { ...a, titulo, secoes: a.secoes.map((s) => (s.titulo === a.titulo ? { ...s, titulo } : s)) } : a,
    ),
  };
}

export function moverAba(form: FormularioAbas, de: number, para: number): FormularioAbas {
  if (para < 0 || para >= form.abas.length) return form;
  return { ...form, abas: mover(form.abas, de, para) };
}

/**
 * Tira a aba do rascunho. As versoes publicadas nao mudam: respostas ja
 * dadas continuam ligadas a versao em que foram dadas.
 */
export function removerAba(form: FormularioAbas, id: string): FormularioAbas {
  return { ...form, abas: form.abas.filter((a) => a.id !== id) };
}

/** Conferencia do formulario da paciente antes de publicar. Lista vazia = pode publicar. */
export function problemasFormularioAbas(form: FormularioAbas): string[] {
  const problemas: string[] = [];
  if (!form.abas.length) problemas.push("Crie pelo menos uma aba.");
  const ids = new Set<string>();
  const blocos = new Set<string>();
  form.abas.forEach((a, i) => {
    const nome = a.titulo.trim() ? `Aba "${a.titulo.trim()}"` : `Aba ${i + 1}`;
    if (!a.titulo.trim()) problemas.push("Dê um nome a todas as abas.");
    if (ids.has(a.id)) problemas.push(`Há duas abas com o mesmo código (${a.id}).`);
    ids.add(a.id);
    if (a.bloco !== undefined) {
      if (!(BLOCOS as readonly string[]).includes(a.bloco)) problemas.push(`A aba "${a.titulo.trim() || i + 1}" usa um bloco que não existe.`);
      else if (blocos.has(a.bloco)) problemas.push(`O bloco "${ROTULOS_BLOCO[a.bloco]}" aparece em mais de uma aba.`);
      blocos.add(a.bloco);
      return;
    }
    const f = { secoes: a.secoes };
    problemas.push(...problemasForm(nome, f, false, `${nome}: "só da equipe" não vale no formulário da paciente.`));
    if (!todasPerguntas(f).some((p) => !p.escondida)) {
      problemas.push(`A aba "${a.titulo.trim() || i + 1}" não tem nenhuma pergunta visível.`);
    }
  });
  if ((form.boas_vindas ?? "").length > LIMITE_BOAS_VINDAS) problemas.push(`Boas-vindas: use no máximo ${LIMITE_BOAS_VINDAS} caracteres.`);
  return [...new Set(problemas)];
}
