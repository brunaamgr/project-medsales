"use client";

// Pedacos da ficha no estilo "programa": numeros do resumo, calendario de
// adesao, respostas recentes, anotacoes privadas, queixas e proximas
// consultas/tecnologias. Cada um carrega o que precisa pelas funcoes que
// recebe (a pagina liga ao Supabase; os testes, a funcoes falsas).
import { MenuUnidade } from "@/componentes/config/MenuUnidade";
import { useCallback, useEffect, useId, useRef, useState, type ReactNode } from "react";
import { Pencil } from "lucide-react";
import { Botao } from "@/componentes/ui/Botao";
import { Campo } from "@/componentes/ui/Campo";
import { BotaoAdicionar } from "@/componentes/ui/LinhaRepetida";
import { Pilula } from "@/componentes/ui/Pilula";
import { Select } from "@/componentes/ui/Select";
import {
  entradaAgendamento,
  entradaDoAgendamento,
  validarAgendamento,
  type Agendamento,
  type CamposAgendamento,
  type EntradaAgendamento,
  type ErrosAgendamento,
} from "@/lib/dados/agendamentos";
import { podeEditar, validarAnotacao, type Anotacao } from "@/lib/dados/anotacoes";
import { novaChave } from "@/lib/dados/consulta";
import type { DiaCalendario, Ficha, NivelDia, Resultado } from "@/lib/dados/paciente";
import {
  ehNumero,
  LIMITE_UNIDADE,
  MEDIDAS_QUEIXA,
  textoMudancaQueixa,
  textoValorQueixa,
  ultimaMudanca,
  validarTextoQueixa,
  validarInicial,
  validarUnidade,
  type MedidaQueixa,
  type QueixaComEvolucao,
} from "@/lib/dados/queixas";
import type { RespostaRecente } from "@/lib/dados/respostas-abas";
import { GraficoMarcador } from "./GraficoMarcador";
import { estiloEntrada } from "./estilos";
import { CampoData } from "@/componentes/ui/CampoData";
import { BotaoIcone } from "@/componentes/ui/BotaoIcone";

const PEQUENO: React.CSSProperties = { padding: "8px 14px", fontSize: 13 };

const primeiraMaiuscula = (t: string) => t.charAt(0).toUpperCase() + t.slice(1);

function dataBr(dia: string): string {
  const [a, m, d] = dia.split("-");
  return `${d}/${m}/${a}`;
}

/** Dia (Sao Paulo) de um carimbo do banco, como dd/mm/aaaa. */
function diaDoCarimbo(iso: string): string {
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return "";
  return new Intl.DateTimeFormat("pt-BR", { timeZone: "America/Sao_Paulo", day: "2-digit", month: "2-digit", year: "numeric" }).format(d);
}

// ---------- carga ----------

export type Carga<T> = { fase: "carregando" } | { fase: "erro" } | { fase: "pronto"; valor: T };

/** Carrega na montagem e quando `carregar` muda; `recarregar` le de novo sem apagar o que esta na tela. */
export function useCarga<T>(carregar: (() => Promise<T>) | undefined): { carga: Carga<T>; recarregar: () => Promise<void> } {
  const [carga, setCarga] = useState<Carga<T>>({ fase: "carregando" });
  const ler = useCallback(async () => {
    if (!carregar) return;
    try {
      const valor = await carregar();
      setCarga({ fase: "pronto", valor });
    } catch {
      setCarga((atual) => (atual.fase === "pronto" ? atual : { fase: "erro" }));
    }
  }, [carregar]);
  useEffect(() => {
    // Carga inicial: o estado so muda depois que o banco responde.
    // eslint-disable-next-line react-hooks/set-state-in-effect
    void ler();
  }, [ler]);
  return { carga, recarregar: ler };
}

export function ErroCarga({ texto, onTentar }: { texto: string; onTentar: () => void }) {
  return (
    <div role="alert" style={{ display: "grid", gap: 8 }}>
      <p style={{ margin: 0, color: "var(--alerta)", textWrap: "pretty" }}>{texto}</p>
      <div>
        <Botao variante="secundario" style={PEQUENO} onClick={onTentar}>
          Tentar de novo
        </Botao>
      </div>
    </div>
  );
}

/** Roda uma gravacao por vez; devolve o resultado (falha de rede vira mensagem). */
function useGravar() {
  const [salvando, setSalvando] = useState(false);
  const ocupado = useRef(false);
  const gravar = useCallback(async (acao: () => Promise<Resultado<null>>): Promise<Resultado<null> | null> => {
    if (ocupado.current) return null;
    ocupado.current = true;
    setSalvando(true);
    try {
      return await acao();
    } catch {
      return { ok: false, mensagem: "Sem conexão. Confira a internet e tente de novo." };
    } finally {
      ocupado.current = false;
      setSalvando(false);
    }
  }, []);
  return { salvando, gravar };
}

// ---------- painel ----------

/** Painel com titulo (h2) e um lead opcional. */
export function Painel({
  titulo,
  lead,
  acao,
  children,
  className,
  nivel = 2,
}: {
  titulo: string;
  lead?: string;
  acao?: ReactNode;
  children: ReactNode;
  className?: string;
  /** Nivel do titulo: 3 quando o painel fica dentro de uma secao da ficha com titulo proprio. */
  nivel?: 2 | 3;
}) {
  const id = useId();
  const Titulo = nivel === 3 ? "h3" : "h2";
  return (
    <section aria-labelledby={id} className={`ui-cartao prog-painel${className ? ` ${className}` : ""}`}>
      <div className="prog-painel-topo">
        <div style={{ minWidth: 0 }}>
          <Titulo id={id} className="prog-titulo">
            {titulo}
          </Titulo>
          {lead ? <p className="prog-lead">{lead}</p> : null}
        </div>
        {acao}
      </div>
      {children}
    </section>
  );
}

// ---------- resumo: adesao, exames e o que mudou ----------

export function ResumoPrograma({
  ficha,
  queixas,
  mudancasPlano = [],
  novosEventos = null,
}: {
  ficha: Ficha;
  queixas: Carga<QueixaComEvolucao[]>;
  mudancasPlano?: string[];
  /** Eventos que ela registrou depois da ultima consulta; null enquanto carrega (ou sem formulario). */
  novosEventos?: number | null;
}) {
  const idTitulo = useId();
  // So os exames a analisar: a adesao aparece no Calendario de adesao, logo abaixo.
  const numeros: { rotulo: string; valor: string; nota?: string }[] = [
    { rotulo: "Exames a analisar", valor: String(ficha.examesParaAnalisar) },
    ...(novosEventos === null
      ? []
      : [{ rotulo: "Novos eventos", valor: String(novosEventos), nota: ficha.ultimaConsulta ? "desde a última consulta" : "desde o início do atendimento" }]),
  ];
  const ativas = queixas.fase === "pronto" ? queixas.valor.filter((q) => q.ativa) : [];
  const frasesQueixas = ativas.flatMap((q) => {
    const m = ultimaMudanca(q);
    if (!m) return [];
    return [
      m.anterior === null
        ? `${q.texto}: ${textoValorQueixa(q, m.atual)} na última avaliação.`
        : `${q.texto}: ${textoMudancaQueixa(q, m.anterior, m.atual)}.`,
    ];
  });
  const frases = [...ficha.mudancas, ...mudancasPlano, ...frasesQueixas];
  return (
    <section aria-labelledby={idTitulo} className="prog-resumo">
      <div>
        <h2 id={idTitulo} className="prog-resumo-titulo">
          Resumo
        </h2>
      </div>
      <dl className="prog-kpis">
        {numeros.map((n) => (
          <div key={n.rotulo} className="prog-kpi">
            <dt>{n.rotulo}</dt>
            <dd>
              <span className="prog-kpi-valor">{n.valor}</span>
              {n.nota ? <span className="prog-kpi-nota">{n.nota}</span> : null}
            </dd>
          </div>
        ))}
      </dl>
      <div className="prog-mudou">
        <h3>O que mudou desde a última consulta</h3>
        {frases.length ? (
          <ul>
            {frases.map((f) => (
              <li key={f}>{f}</li>
            ))}
          </ul>
        ) : (
          <p className="prog-lead">Nada novo desde a última consulta.</p>
        )}
        {!ficha.ultimaConsulta && frases.length ? <p className="prog-lead">Sem consulta registrada: contando desde o início do atendimento.</p> : null}
      </div>
    </section>
  );
}

// ---------- calendario de adesao ----------

const ROTULO_NIVEL: Record<NivelDia, string> = {
  completo: "fez tudo do dia",
  parcial: "fez parte",
  nada: "nada marcado",
  livre: "nada previsto",
  fora: "fora do período",
  futuro: "ainda não chegou",
};
const DIAS_SEMANA = [
  ["seg", "segunda"],
  ["ter", "terça"],
  ["qua", "quarta"],
  ["qui", "quinta"],
  ["sex", "sexta"],
  ["sáb", "sábado"],
  ["dom", "domingo"],
];

export function CalendarioAdesao({ dias }: { dias: DiaCalendario[] }) {
  if (!dias.length) {
    return <p className="prog-lead">Sem acompanhamento em andamento: não há plano para acompanhar dia a dia.</p>;
  }
  const semanas: DiaCalendario[][] = [];
  for (let i = 0; i < dias.length; i += 7) semanas.push(dias.slice(i, i + 7));
  return (
    <div style={{ display: "grid", gap: 10 }}>
      <table className="cal">
        <caption className="so-leitor">Adesão ao plano nas últimas cinco semanas</caption>
        <thead>
          <tr>
            {DIAS_SEMANA.map(([curto, longo]) => (
              <th key={curto} scope="col" abbr={longo}>
                {curto}
              </th>
            ))}
          </tr>
        </thead>
        <tbody>
          {semanas.map((s) => (
            <tr key={s[0].dia}>
              {s.map((d) => (
                <td key={d.dia} className={`cal-dia ${d.nivel}`} title={`${dataBr(d.dia)}: ${ROTULO_NIVEL[d.nivel]}`}>
                  <span aria-hidden="true">{Number(d.dia.slice(8))}</span>
                  <span className="so-leitor">{`${dataBr(d.dia)}: ${ROTULO_NIVEL[d.nivel]}`}</span>
                </td>
              ))}
            </tr>
          ))}
        </tbody>
      </table>
      <ul className="cal-legenda" aria-label="Legenda">
        {(["completo", "parcial", "nada", "livre"] as const).filter((n) => n !== "livre" || dias.some((d) => d.nivel === "livre")).map((n) => (
          <li key={n}>
            <span className={`cal-amostra ${n}`} aria-hidden="true" />
            {ROTULO_NIVEL[n]}
          </li>
        ))}
      </ul>
      <p className="prog-lead">Itens de &quot;quando acontecer&quot; não entram no calendário.</p>
    </div>
  );
}

// ---------- respostas recentes ----------

export function RespostasRecentes({ carga, onTentar, onVerTodas }: { carga: Carga<RespostaRecente[]>; onTentar: () => void; onVerTodas: () => void }) {
  if (carga.fase === "carregando") return <p className="prog-lead">Carregando os eventos…</p>;
  if (carga.fase === "erro") return <ErroCarga texto="Não consegui carregar as respostas." onTentar={onTentar} />;
  if (!carga.valor.length) return <p className="prog-lead">Nenhum evento registrado ainda.</p>;
  return (
    <div style={{ display: "grid", gap: 10 }}>
      <ul className="prog-lista">
        {carga.valor.map((r) => (
          <li key={r.chave}>
            <p className="prog-data">{`${r.titulo} · ${r.quando}`}</p>
            {r.destaques.length ? (
              <ul className="prog-destaques">
                {r.destaques.map((d, i) => (
                  <li key={i}>{d}</li>
                ))}
              </ul>
            ) : null}
          </li>
        ))}
      </ul>
      <div>
        <button type="button" className="atend-link" onClick={onVerTodas}>
          Ver todas as respostas
        </button>
      </div>
    </div>
  );
}

// ---------- anotacoes privadas ----------

export type AcoesAnotacoes = {
  carregar: () => Promise<Anotacao[]>;
  criar: (id: string, texto: string) => Promise<Resultado<null>>;
  editar: (id: string, texto: string) => Promise<Resultado<null>>;
  /** Nome da operadora deste aparelho (a autora das anotacoes novas). */
  operadora: string | null;
};

/** `leitura`: so a lista (sem anotar nem editar), como no Resumo. */
export function Anotacoes({ acoes, leitura = false }: { acoes: AcoesAnotacoes; leitura?: boolean }) {
  const { carga, recarregar } = useCarga(acoes.carregar);
  const { salvando, gravar } = useGravar();
  const [texto, setTexto] = useState("");
  const [idNova, setIdNova] = useState(() => novaChave());
  const [erro, setErro] = useState<string | null>(null);
  const [aviso, setAviso] = useState("");
  const [editando, setEditando] = useState<{ id: string; texto: string; erro: string | null } | null>(null);
  const campo = useRef<HTMLTextAreaElement>(null);
  const idErro = useId();

  async function anotar() {
    const v = validarAnotacao(texto);
    if (!v.ok) {
      setErro(v.mensagem);
      campo.current?.focus();
      return;
    }
    setErro(null);
    setAviso("");
    // O id fica o mesmo ate dar certo: repetir depois de uma falha nao duplica.
    const r = await gravar(() => acoes.criar(idNova, v.texto));
    if (!r) return;
    if (r.ok) {
      setTexto("");
      setIdNova(novaChave());
      setAviso("Anotação guardada.");
      await recarregar();
      campo.current?.focus();
    } else setErro(r.mensagem);
  }

  async function salvarEdicao() {
    if (!editando) return;
    const v = validarAnotacao(editando.texto);
    if (!v.ok) {
      setEditando({ ...editando, erro: v.mensagem });
      return;
    }
    const r = await gravar(() => acoes.editar(editando.id, v.texto));
    if (!r) return;
    if (r.ok) {
      setEditando(null);
      setAviso("Anotação atualizada.");
      await recarregar();
    } else setEditando({ ...editando, erro: r.mensagem });
  }

  return (
    <div style={{ display: "grid", gap: 12 }}>
      {carga.fase === "carregando" ? <p className="prog-lead">Carregando as anotações…</p> : null}
      {carga.fase === "erro" ? <ErroCarga texto="Não consegui carregar as anotações." onTentar={() => void recarregar()} /> : null}
      {carga.fase === "pronto" ? (
        carga.valor.length ? (
          <ul className="prog-lista">
            {carga.valor.map((a) => {
              const minha = !leitura && podeEditar(a, acoes.operadora);
              const aqui = editando?.id === a.id;
              return (
                <li key={a.id}>
                  <p className="prog-data">{[diaDoCarimbo(a.criada_em), a.autora].filter(Boolean).join(" · ")}</p>
                  {aqui ? (
                    <div style={{ display: "grid", gap: 8 }}>
                      <Campo rotulo="Editar anotação" erro={editando.erro ?? undefined} idErro={`${idErro}-${a.id}`}>
                        <textarea
                          autoFocus
                          rows={4}
                          value={editando.texto}
                          disabled={salvando}
                          onChange={(e) => setEditando({ ...editando, texto: e.target.value, erro: null })}
                          aria-invalid={editando.erro ? true : undefined}
                          aria-describedby={editando.erro ? `${idErro}-${a.id}` : undefined}
                          style={{ ...estiloEntrada, resize: "vertical" }}
                        />
                      </Campo>
                      <div className="prog-botoes">
                        <Botao style={PEQUENO} disabled={salvando} onClick={() => void salvarEdicao()}>
                          {salvando ? "Salvando…" : "Salvar"}
                        </Botao>
                        <Botao variante="secundario" style={PEQUENO} disabled={salvando} onClick={() => setEditando(null)}>
                          Cancelar
                        </Botao>
                      </div>
                    </div>
                  ) : (
                    <>
                      <p className="prog-texto">{a.texto}</p>
                      {minha ? (
                        <BotaoIcone
                          icone={Pencil}
                          rotulo={`Editar anotação de ${diaDoCarimbo(a.criada_em)}`}
                          dica="Editar"
                          disabled={salvando || !!editando}
                          onClick={() => setEditando({ id: a.id, texto: a.texto, erro: null })}
                        />
                      ) : null}
                    </>
                  )}
                </li>
              );
            })}
          </ul>
        ) : (
          <p className="prog-lead">Nenhuma anotação ainda.</p>
        )
      ) : null}
      {leitura ? null : (
        <>
      <Campo rotulo="Nova anotação" erro={erro ?? undefined} idErro={idErro}>
        <textarea
          ref={campo}
          rows={3}
          value={texto}
          disabled={salvando}
          placeholder="Escreva o que quiser lembrar desta paciente"
          onChange={(e) => {
            setTexto(e.target.value);
            setErro(null);
          }}
          aria-invalid={erro ? true : undefined}
          aria-describedby={erro ? idErro : undefined}
          style={{ ...estiloEntrada, resize: "vertical" }}
        />
      </Campo>
      <div className="prog-botoes">
        <button type="button" className="cfg-novo" disabled={salvando} onClick={() => void anotar()}>
          {salvando && !editando ? "Guardando…" : "Anotar"}
        </button>
        <span role="status" className="prog-lead">
          {aviso}
        </span>
      </div>
        </>
      )}
    </div>
  );
}

// ---------- queixas ----------

export type AcoesQueixas = {
  carregar: () => Promise<QueixaComEvolucao[]>;
  /** `inicial`: a nota ou o valor de hoje (ponto de partida); null = classifica depois. */
  criar: (id: string, texto: string, medida?: MedidaQueixa, unidade?: string, inicial?: number | null) => Promise<Resultado<null>>;
  mudarAtiva: (id: string, ativa: boolean) => Promise<Resultado<null>>;
  /** Ponto de partida de uma queixa que ainda nao tem nenhuma nota. */
  definirInicial?: (id: string, medida: MedidaQueixa, valor: number) => Promise<Resultado<null>>;
};

const NOTAS_0_10 = Array.from({ length: 11 }, (_, n) => n);
/** Texto do campo (nota do menu ou valor digitado) para numero; "" = sem. */
const lerInicial = (t: string): number | null => (t.trim() === "" ? null : Number(t.replace(",", ".")));

/** Campo da classificacao de hoje: nota de 0 a 10 (menu) ou o valor medido (com a unidade). */
function CampoInicial({ medida, unidade, valor, onChange, desabilitado, rotulo }: { medida: MedidaQueixa; unidade: string; valor: string; onChange: (v: string) => void; desabilitado?: boolean; rotulo?: string }) {
  if (medida === "numero") {
    return (
      <Campo rotulo={rotulo ?? `Valor de hoje${unidade.trim() ? ` (${unidade.trim()})` : ""}`}>
        <input type="number" inputMode="decimal" step="any" min={0} value={valor} disabled={desabilitado} placeholder="Ex.: 72,5" onChange={(e) => onChange(e.target.value)} style={estiloEntrada} />
      </Campo>
    );
  }
  return (
    <Campo rotulo={rotulo ?? "Nota de hoje (0 a 10)"}>
      <Select value={valor} disabled={desabilitado} onChange={(e) => onChange(e.target.value)}>
        <option value="">Classificar depois</option>
        {NOTAS_0_10.map((n) => (
          <option key={n} value={String(n)}>
            {n === 0 ? "0 (não sente)" : n === 10 ? "10 (muito forte)" : String(n)}
          </option>
        ))}
      </Select>
    </Campo>
  );
}

/** Queixa ainda sem nenhuma nota: da para dar o ponto de partida ali mesmo. */
function DarPontoDePartida({ q, definir, aoSalvar }: { q: QueixaComEvolucao; definir: NonNullable<AcoesQueixas["definirInicial"]>; aoSalvar: () => Promise<void> }) {
  const [aberto, setAberto] = useState(false);
  const [valor, setValor] = useState("");
  const [erro, setErro] = useState<string | null>(null);
  const { salvando, gravar } = useGravar();
  const medida: MedidaQueixa = ehNumero(q) ? "numero" : "intensidade";
  if (!aberto) {
    return (
      <div>
        <button type="button" className="atend-link" onClick={() => setAberto(true)}>
          {`Dar o ponto de partida: ${q.texto}`}
        </button>
      </div>
    );
  }
  async function salvar() {
    const v = lerInicial(valor);
    const i = validarInicial(medida, v);
    if (!i.ok || i.valor === null) return setErro(i.ok ? (medida === "numero" ? "Informe o valor de hoje." : "Escolha a nota de hoje.") : i.mensagem);
    setErro(null);
    const r = await gravar(() => definir(q.id, medida, i.valor!));
    if (!r) return;
    if (r.ok) {
      setAberto(false);
      await aoSalvar();
    } else setErro(r.mensagem);
  }
  return (
    <div className="queixa-partida">
      <CampoInicial medida={medida} unidade={q.unidade ?? ""} valor={valor} onChange={setValor} desabilitado={salvando} rotulo={`Ponto de partida: ${q.texto}`} />
      {erro ? (
        <p role="alert" className="ui-erro">
          {erro}
        </p>
      ) : null}
      <div className="prog-botoes">
        <Botao style={{ padding: "8px 14px", fontSize: 14 }} disabled={salvando} onClick={() => void salvar()}>
          Salvar
        </Botao>
        <button type="button" className="atend-link" disabled={salvando} onClick={() => setAberto(false)}>
          Cancelar
        </button>
      </div>
    </div>
  );
}

/**
 * `leitura`: so as queixas acompanhadas e a nota (sem acrescentar nem mudar), como no Resumo.
 * `semAcoes`: todas (inclusive as que pararam), sem acrescentar nem mudar: isso e feito na consulta.
 */
export function Queixas({
  carga,
  recarregar,
  acoes,
  leitura = false,
  semAcoes = false,
  semGrafico = false,
}: {
  carga: Carga<QueixaComEvolucao[]>;
  recarregar: () => Promise<void>;
  acoes: AcoesQueixas;
  leitura?: boolean;
  semAcoes?: boolean;
  /** So o texto (na Anamnese): os graficos ficam no Resumo e na Evolucao. */
  semGrafico?: boolean;
}) {
  const { salvando, gravar } = useGravar();
  const [texto, setTexto] = useState("");
  const [medida, setMedida] = useState<MedidaQueixa>("intensidade");
  const [unidade, setUnidade] = useState("");
  const [inicial, setInicial] = useState("");
  const [erroUnidade, setErroUnidade] = useState<string | null>(null);
  const idErroUnidade = useId();
  const [idNova, setIdNova] = useState(() => novaChave());
  const [erro, setErro] = useState<string | null>(null);
  const [falha, setFalha] = useState<string | null>(null);
  const [aviso, setAviso] = useState("");
  const idErro = useId();
  const campo = useRef<HTMLInputElement>(null);

  async function adicionar() {
    const v = validarTextoQueixa(texto);
    if (!v.ok) {
      setErro(v.mensagem);
      campo.current?.focus();
      return;
    }
    const u = medida === "numero" ? validarUnidade(unidade) : null;
    if (u && !u.ok) {
      setErroUnidade(u.mensagem);
      return;
    }
    const i = validarInicial(medida, lerInicial(inicial));
    if (!i.ok) {
      setErro(i.mensagem);
      return;
    }
    setErro(null);
    setErroUnidade(null);
    setAviso("");
    const r = await gravar(() => acoes.criar(idNova, v.texto, medida, u?.ok ? u.unidade : "", i.valor));
    if (!r) return;
    if (r.ok) {
      setTexto("");
      setMedida("intensidade");
      setUnidade("");
      setInicial("");
      setIdNova(novaChave());
      setAviso("Queixa acrescentada.");
      await recarregar();
    } else setErro(r.mensagem);
  }

  async function alternar(q: QueixaComEvolucao) {
    setFalha(null);
    setAviso("");
    const r = await gravar(() => acoes.mudarAtiva(q.id, !q.ativa));
    if (!r) return;
    if (r.ok) {
      setAviso(q.ativa ? `"${q.texto}" deixou de ser acompanhada.` : `"${q.texto}" voltou a ser acompanhada.`);
      await recarregar();
    } else setFalha(r.mensagem);
  }

  return (
    <div style={{ display: "grid", gap: 14 }}>
      {leitura ? null : (
        <p className="prog-lead">
          {semAcoes
            ? "Só a equipe vê. As queixas entram na primeira consulta; nos retornos, a doutora dá a nota, acrescenta queixas ou para de acompanhar."
            : "Só a equipe vê. Ao cadastrar, dê a classificação de hoje: é o ponto de partida do gráfico. Em cada consulta, a doutora registra a evolução."}
        </p>
      )}
      {carga.fase === "carregando" ? <p className="prog-lead">Carregando as queixas…</p> : null}
      {carga.fase === "erro" ? <ErroCarga texto="Não consegui carregar as queixas." onTentar={() => void recarregar()} /> : null}
      {falha ? (
        <p role="alert" className="ui-erro">
          {falha}
        </p>
      ) : null}
      {carga.fase === "pronto" ? (
        (leitura ? carga.valor.filter((q) => q.ativa) : carga.valor).length ? (
          <ul className="prog-lista">
            {(leitura ? carga.valor.filter((q) => q.ativa) : carga.valor).map((q) => {
              const m = ultimaMudanca(q);
              return (
                <li key={q.id} style={{ display: "grid", gap: 8 }}>
                  <div className="prog-linha">
                    <strong style={{ overflowWrap: "anywhere", textWrap: "balance" }}>{q.texto}</strong>
                    {q.ativa ? <Pilula tom="info">acompanhada</Pilula> : <Pilula tom="atencao">não acompanha mais</Pilula>}
                    <span className="prog-lead">{ehNumero(q) ? `em ${q.unidade ?? "número"}` : "intensidade de 0 a 10"}</span>
                  </div>
                  <p className="prog-lead">
                    {m
                      ? m.anterior === null
                        ? `${primeiraMaiuscula(textoValorQueixa(q, m.atual))} na última avaliação.`
                        : `${primeiraMaiuscula(textoMudancaQueixa(q, m.anterior, m.atual))} na última avaliação.`
                      : ehNumero(q)
                        ? "Ainda sem valor."
                        : "Ainda sem nota."}
                  </p>
                  {q.evolucao.length && !semGrafico ? (
                    <GraficoMarcador
                      marcador={{ id: q.evolucao.at(-1)!.consulta_id, chave: q.id, nome_original: q.texto, valor: q.evolucao.at(-1)!.nota, unidade: ehNumero(q) ? (q.unidade ?? null) : null, data_coleta: q.evolucao.at(-1)!.data }}
                      historico={q.evolucao.map((p) => ({ id: p.consulta_id, chave: q.id, nome_original: q.texto, valor: p.nota, unidade: ehNumero(q) ? (q.unidade ?? null) : null, data_coleta: p.data }))}
                      dominio={ehNumero(q) ? undefined : [0, 10]}
                      altura={160}
                    />
                  ) : null}
                  {q.evolucao.some((p) => p.observacao) ? (
                    <ul className="prog-destaques">
                      {q.evolucao
                        .filter((p) => p.observacao)
                        .map((p) => (
                          <li key={p.consulta_id}>{`${dataBr(p.data)}: ${p.observacao}`}</li>
                        ))}
                    </ul>
                  ) : null}
                  {!leitura && !semAcoes && q.ativa && !q.evolucao.length && acoes.definirInicial ? (
                    <DarPontoDePartida q={q} definir={acoes.definirInicial} aoSalvar={recarregar} />
                  ) : null}
                  {leitura || semAcoes ? null : <div>
                    <button type="button" className="atend-link" disabled={salvando} onClick={() => void alternar(q)}>
                      {q.ativa ? `Deixar de acompanhar: ${q.texto}` : `Voltar a acompanhar: ${q.texto}`}
                    </button>
                  </div>}
                </li>
              );
            })}
          </ul>
        ) : (
          <p className="prog-lead">Nenhuma queixa acompanhada ainda.</p>
        )
      ) : null}
      {leitura || semAcoes ? null : <div style={{ display: "grid", gap: 8 }}>
        <Campo rotulo="Nova queixa" erro={erro ?? undefined} idErro={idErro}>
          <input
            ref={campo}
            value={texto}
            disabled={salvando}
            placeholder="Ex.: dor de cabeça"
            onChange={(e) => {
              setTexto(e.target.value);
              setErro(null);
            }}
            onKeyDown={(e) => {
              if (e.key === "Enter") {
                e.preventDefault();
                void adicionar();
              }
            }}
            aria-invalid={erro ? true : undefined}
            aria-describedby={erro ? idErro : undefined}
            style={estiloEntrada}
          />
        </Campo>
        <div className="queixa-medida">
          <Campo rotulo="Como acompanhar">
            <Select
              value={medida}
              disabled={salvando}
              onChange={(e) => {
                setMedida(e.target.value as MedidaQueixa);
                setInicial("");
              }}
            >
              {MEDIDAS_QUEIXA.map((m) => (
                <option key={m.valor} value={m.valor}>
                  {m.rotulo}
                </option>
              ))}
            </Select>
          </Campo>
          {medida === "numero" ? (
            // Sem <label> em volta: o clique dentro do menu nao pode acionar o botao de novo.
            <div className="ui-campo">
              <div className="ui-campo-rotulo">
                <span className="ui-rotulo">Unidade</span>
                <MenuUnidade
                  valor={unidade}
                  onChange={(u) => {
                    setUnidade(u);
                    setErroUnidade(null);
                  }}
                />
              </div>
              {erroUnidade ? (
                <p id={idErroUnidade} role="alert" className="ui-erro">
                  {erroUnidade}
                </p>
              ) : null}
            </div>
          ) : null}
          <CampoInicial medida={medida} unidade={unidade} valor={inicial} onChange={setInicial} desabilitado={salvando} />
        </div>
        <div className="prog-botoes">
          <BotaoAdicionar disabled={salvando} onClick={() => void adicionar()}>
            adicionar queixa
          </BotaoAdicionar>
          <span role="status" className="prog-lead">
            {aviso}
          </span>
        </div>
      </div>}
    </div>
  );
}

// ---------- proximas consultas e tecnologias ----------

export type AcoesAgendamentos = {
  carregar: () => Promise<Agendamento[]>;
  criar: (a: { id: string; acompanhamentoId: string; ordem: number; campos: CamposAgendamento }) => Promise<Resultado<null>>;
  editar: (id: string, campos: CamposAgendamento) => Promise<Resultado<null>>;
  marcarFeito: (id: string, feito: boolean) => Promise<Resultado<null>>;
};

const nomeAgendamento = (a: Pick<Agendamento, "tipo" | "profissional" | "descricao">) =>
  (a.tipo === "tecnologia" ? a.descricao : a.profissional) ?? (a.tipo === "tecnologia" ? "Tecnologia" : "Consulta");

export function Agendamentos({ acoes, acompanhamentoId }: { acoes: AcoesAgendamentos; acompanhamentoId: string | null }) {
  const { carga, recarregar } = useCarga(acoes.carregar);
  const { salvando, gravar } = useGravar();
  const [aberto, setAberto] = useState<{ modo: "novo"; id: string } | { modo: "editar"; id: string } | null>(null);
  const [falha, setFalha] = useState<string | null>(null);
  const [aviso, setAviso] = useState("");
  const botaoNovo = useRef<HTMLButtonElement>(null);

  async function salvar(e: EntradaAgendamento): Promise<ErrosAgendamento | string | null> {
    const v = validarAgendamento(e);
    if (!v.ok) return v.erros;
    if (!aberto) return null;
    const lista = carga.fase === "pronto" ? carga.valor : [];
    const r = await gravar(() =>
      aberto.modo === "novo"
        ? acoes.criar({ id: aberto.id, acompanhamentoId: acompanhamentoId!, ordem: lista.reduce((m, a) => Math.max(m, (a.ordem ?? -1) + 1), 0), campos: v.campos })
        : acoes.editar(aberto.id, v.campos),
    );
    if (!r) return null;
    if (!r.ok) return r.mensagem;
    setAviso(aberto.modo === "novo" ? "Agendamento acrescentado." : "Agendamento atualizado.");
    setAberto(null);
    await recarregar();
    botaoNovo.current?.focus();
    return null;
  }

  async function feito(a: Agendamento, valor: boolean) {
    setFalha(null);
    setAviso("");
    const r = await gravar(() => acoes.marcarFeito(a.id, valor));
    if (!r) return;
    if (r.ok) {
      setAviso(valor ? `"${nomeAgendamento(a)}" marcado como feito.` : `"${nomeAgendamento(a)}" voltou para pendente.`);
      await recarregar();
    } else setFalha(r.mensagem);
  }

  return (
    <div style={{ display: "grid", gap: 14 }}>
      <p className="prog-lead prog-aviso">
        A paciente vê no app só o tipo de atendimento, o profissional e a data. Só a equipe marca o que foi feito.
      </p>
      {carga.fase === "carregando" ? <p className="prog-lead">Carregando as próximas consultas…</p> : null}
      {carga.fase === "erro" ? <ErroCarga texto="Não consegui carregar as próximas consultas e tecnologias." onTentar={() => void recarregar()} /> : null}
      {falha ? (
        <p role="alert" className="ui-erro">
          {falha}
        </p>
      ) : null}
      {carga.fase === "pronto" ? (
        carga.valor.length ? (
          <ul className="prog-lista">
            {carga.valor.map((a) =>
              aberto?.modo === "editar" && aberto.id === a.id ? (
                <li key={a.id}>
                  <FormAgendamento
                    rotulo={`Editar ${nomeAgendamento(a)}`}
                    inicial={entradaDoAgendamento(a)}
                    salvando={salvando}
                    onSalvar={salvar}
                    onCancelar={() => setAberto(null)}
                  />
                </li>
              ) : (
                <li key={a.id} className={a.feito ? "prog-feito" : undefined} style={{ display: "grid", gap: 6 }}>
                  <div className="prog-linha">
                    <Pilula tom={a.tipo === "consulta" ? "info" : "ok"}>{a.tipo === "consulta" ? "Consulta" : "Tecnologia"}</Pilula>
                    <strong style={{ overflowWrap: "anywhere" }}>{nomeAgendamento(a)}</strong>
                  </div>
                  <p className="prog-lead">
                    {[a.tipo === "tecnologia" && a.profissional ? a.profissional : null, a.tipo === "consulta" && a.descricao ? a.descricao : null, a.data_prevista ? `Previsto para ${dataBr(a.data_prevista)}` : "Sem data prevista"]
                      .filter(Boolean)
                      .join(" · ")}
                  </p>
                  <div className="prog-botoes">
                    <label className="prog-check">
                      <input type="checkbox" checked={a.feito} disabled={salvando} onChange={(e) => void feito(a, e.target.checked)} />
                      <span>{`Feito: ${nomeAgendamento(a)}`}</span>
                    </label>
                    <BotaoIcone
                      icone={Pencil}
                      rotulo={`Editar ${nomeAgendamento(a)}`}
                      dica="Editar"
                      disabled={salvando || !!aberto}
                      onClick={() => setAberto({ modo: "editar", id: a.id })}
                    />
                  </div>
                </li>
              ),
            )}
          </ul>
        ) : (
          <p className="prog-lead">Nenhuma consulta ou tecnologia prevista.</p>
        )
      ) : null}
      {aberto?.modo === "novo" ? (
        <FormAgendamento rotulo="Nova consulta ou tecnologia" inicial={entradaAgendamento()} salvando={salvando} onSalvar={salvar} onCancelar={() => setAberto(null)} />
      ) : acompanhamentoId ? (
        <div className="prog-botoes">
          <BotaoAdicionar ref={botaoNovo} disabled={salvando || !!aberto} onClick={() => setAberto({ modo: "novo", id: novaChave() })}>
            adicionar consulta ou tecnologia
          </BotaoAdicionar>
          <span role="status" className="prog-lead">
            {aviso}
          </span>
        </div>
      ) : (
        <p className="prog-lead">Sem atendimento: crie um novo atendimento para prever consultas e tecnologias.</p>
      )}
    </div>
  );
}

function FormAgendamento({
  rotulo,
  inicial,
  salvando,
  onSalvar,
  onCancelar,
}: {
  rotulo: string;
  inicial: EntradaAgendamento;
  salvando: boolean;
  /** Devolve os erros por campo, uma mensagem de falha, ou null quando deu certo. */
  onSalvar: (e: EntradaAgendamento) => Promise<ErrosAgendamento | string | null>;
  onCancelar: () => void;
}) {
  const [e, setE] = useState(inicial);
  const [erros, setErros] = useState<ErrosAgendamento>({});
  const [falha, setFalha] = useState<string | null>(null);
  const grupo = useRef<HTMLFieldSetElement>(null);
  const base = useId();
  const mudar = (p: Partial<EntradaAgendamento>) => setE((x) => ({ ...x, ...p }));
  const erroProps = (c: keyof ErrosAgendamento) => (erros[c] ? { "aria-invalid": true as const, "aria-describedby": `${base}-${c}` } : {});

  useEffect(() => {
    grupo.current?.querySelector<HTMLElement>("select, input")?.focus();
  }, []);

  async function salvar() {
    setFalha(null);
    const r = await onSalvar(e);
    if (typeof r === "string") setFalha(r);
    else setErros(r ?? {});
  }

  const consulta = e.tipo === "consulta";
  return (
    <fieldset ref={grupo} disabled={salvando} className="ui-bloco-item" aria-label={rotulo}>
      <legend className="ui-subtitulo">{rotulo}</legend>
      <div className="grade-item">
        <Campo rotulo="Tipo">
          <Select value={e.tipo} onChange={(ev) => mudar({ tipo: ev.target.value as EntradaAgendamento["tipo"] })}>
            <option value="consulta">Consulta</option>
            <option value="tecnologia">Tecnologia</option>
          </Select>
        </Campo>
        <Campo rotulo="Data prevista" erro={erros.data} idErro={`${base}-data`}>
          <CampoData value={e.data} onChange={(ev) => mudar({ data: ev.target.value })} style={estiloEntrada} {...erroProps("data")} />
        </Campo>
      </div>
      <Campo rotulo="Profissional" erro={erros.profissional} idErro={`${base}-profissional`}>
        <input value={e.profissional} onChange={(ev) => mudar({ profissional: ev.target.value })} placeholder="Ex.: Psicóloga" style={estiloEntrada} {...erroProps("profissional")} />
      </Campo>
      <Campo
        rotulo={consulta ? "Descrição" : "Tecnologia"}
        dica={consulta ? "Só a equipe vê." : "A paciente vê como o tipo de atendimento."}
        erro={erros.descricao}
        idErro={`${base}-descricao`}
      >
        <input
          value={e.descricao}
          onChange={(ev) => mudar({ descricao: ev.target.value })}
          placeholder={consulta ? "Ex.: retorno para ver os exames" : "Ex.: laser"}
          style={estiloEntrada}
          {...erroProps("descricao")}
        />
      </Campo>
      {falha ? (
        <p role="alert" className="ui-erro">
          {falha}
        </p>
      ) : null}
      <div className="prog-botoes">
        <Botao style={PEQUENO} onClick={() => void salvar()}>
          {salvando ? "Salvando…" : "Salvar"}
        </Botao>
        <Botao variante="secundario" style={PEQUENO} onClick={onCancelar}>
          Cancelar
        </Botao>
      </div>
    </fieldset>
  );
}
