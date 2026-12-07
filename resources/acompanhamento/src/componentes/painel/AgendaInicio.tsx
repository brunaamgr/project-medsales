"use client";

import Link from "next/link";
import { useCallback, useEffect, useRef, useState } from "react";
import { ChevronLeft, ChevronRight, Plus } from "lucide-react";
import { Botao } from "@/componentes/ui/Botao";
import { Cartao } from "@/componentes/ui/Cartao";
import { Vazio } from "@/componentes/ui/Vazio";
import { deMinutos, diasDaSemana, faixaDaAgenda, gradeDaAgenda, resumoDaAgenda, type ItemAgenda } from "@/lib/dados/agenda";
import { diaDaSemanaDaData, fundoDoTipo, tipoIntercalado, tiposNoBloco, type Molde } from "@/lib/dados/molde-agenda";
import { somarDias } from "@/lib/nutri/datas";
import { guardarNomeParaCadastro } from "@/lib/nome-cadastro";
import { contexto, temTela } from "../../../adaptadores/contexto";
import { dataPorExtenso } from "./formatos";

export type VisaoAgenda = "dia" | "semana";

type Estado = { semana: string; fase: "carregando" } | { semana: string; fase: "erro" } | { semana: string; fase: "pronto"; itens: ItemAgenda[] };

const MESES = ["janeiro", "fevereiro", "março", "abril", "maio", "junho", "julho", "agosto", "setembro", "outubro", "novembro", "dezembro"];
const DIAS_CURTOS = ["Seg", "Ter", "Qua", "Qui", "Sex", "Sáb", "Dom"];

function partes(dia: string) {
  const [a, m, d] = dia.split("-").map(Number);
  return { a, m, d };
}

/** "26 a 31 de outubro" ou "26 de outubro a 1 de novembro" (com o ano quando vira o ano). */
export function rotuloSemana(de: string, ate: string): string {
  const x = partes(de);
  const y = partes(ate);
  if (x.a !== y.a) return `${x.d} de ${MESES[x.m - 1]} de ${x.a} a ${y.d} de ${MESES[y.m - 1]} de ${y.a}`;
  if (x.m !== y.m) return `${x.d} de ${MESES[x.m - 1]} a ${y.d} de ${MESES[y.m - 1]}`;
  return `${x.d} a ${y.d} de ${MESES[y.m - 1]}`;
}

function minusculaInicial(t: string): string {
  return t.charAt(0).toLowerCase() + t.slice(1);
}


/**
 * Os agendamentos sao do Painel Operacional: o "Novo agendamento" de la abre
 * numa janela daqui (mesmas perguntas e mesma regra de valor, reserva, nota e
 * pagamento), ja com a data e o horario do bloco clicado.
 * SaaS (ADR 0013): a Operacao copiada fica na mesma origem, em /operacao.
 */
export const OPERACAO = window.location.origin;

/** Vai so o inicio: o termino o Operacional calcula pelo Tempo (1h ja vem marcado). Da ficha, vai tambem o nome da paciente. */
export function urlNovoAgendamento(data: string, horario: string | null, paciente?: string): string {
  const q = new URLSearchParams({ embed: "1", data });
  if (horario) q.set("horario", horario);
  if (paciente) q.set("paciente", paciente);
  return `${contexto().operacaoUrl}/form-nova-consulta?${q.toString()}`;
}

export type Bloco = { data: string; horario: string | null };

/** Janela com o Novo agendamento do Operacional; ele avisa por postMessage quando salva ou cancela. */
export function JanelaAgendar({
  bloco,
  paciente,
  onFechar,
  onSalvo,
}: {
  bloco: Bloco;
  /** Da ficha: o nome ja vai no campo Paciente do Operacional. */
  paciente?: string;
  onFechar: () => void;
  onSalvo: (resumo: string) => void;
}) {
  // So o cartao do formulario aparece; a altura vem de la (sem rolagem dupla).
  const [altura, setAltura] = useState(640);
  // Algo ja foi preenchido la dentro: clicar fora (ou Esc) pergunta antes de fechar.
  const [sujo, setSujo] = useState(false);
  const [perguntar, setPerguntar] = useState(false);
  const caixa = useRef<HTMLDivElement>(null);
  const tentarFechar = useCallback(() => {
    if (sujo) setPerguntar(true);
    else onFechar();
  }, [sujo, onFechar]);

  useEffect(() => {
    function ouvir(e: MessageEvent) {
      if (e.origin !== OPERACAO) return;
      const d = e.data as { origem?: string; tipo?: string; acao?: string; resumo?: string; altura?: number; menuAte?: number } | null;
      if (!d || d.origem !== "operacao" || d.tipo !== "agendamento") return;
      if (d.acao === "salvo") onSalvo(typeof d.resumo === "string" ? d.resumo : "");
      else if (d.acao === "cancelar") onFechar();
      else if (d.acao === "fechar") tentarFechar();
      else if (d.acao === "sujo") setSujo(true);
      else if (d.acao === "altura" && typeof d.altura === "number" && d.altura > 0) {
        setAltura(Math.min(d.altura, 4000));
        // Menu aberto la dentro (ex.: Nota fiscal no fim do cartao): a janela cresce e rola ate ele aparecer inteiro.
        const ate = typeof d.menuAte === "number" ? d.menuAte : 0;
        if (ate > 0) {
          requestAnimationFrame(() => {
            const c = caixa.current;
            if (c && ate > c.scrollTop + c.clientHeight) c.scrollTo({ top: ate - c.clientHeight, behavior: "smooth" });
          });
        }
      }
    }
    window.addEventListener("message", ouvir);
    return () => window.removeEventListener("message", ouvir);
  }, [onFechar, onSalvo, tentarFechar]);

  // Esc aqui fora; a pagina nao rola por tras enquanto a janela esta aberta.
  useEffect(() => {
    const tecla = (e: KeyboardEvent) => {
      if (e.key === "Escape") {
        e.preventDefault();
        if (perguntar) setPerguntar(false);
        else tentarFechar();
      }
    };
    document.addEventListener("keydown", tecla);
    const rolagem = document.body.style.overflow;
    document.body.style.overflow = "hidden";
    return () => {
      document.removeEventListener("keydown", tecla);
      document.body.style.overflow = rolagem;
    };
  }, [perguntar, tentarFechar]);
  useEffect(() => {
    caixa.current?.focus();
  }, []);

  const quando = dataPorExtenso(bloco.data) + (bloco.horario ? `, ${bloco.horario}` : "");
  return (
    <div
      className="ag-sobre"
      onMouseDown={(e) => {
        if (e.target === e.currentTarget) tentarFechar();
      }}
    >
      <div ref={caixa} tabIndex={-1} role="dialog" aria-modal="true" aria-label="Novo agendamento" aria-describedby="ag-sobre-quando" className="ag-sobre-caixa">
        <p id="ag-sobre-quando" className="so-leitor">
          {paciente ? `${paciente}, ${quando}` : quando}
        </p>
        <button type="button" className="ag-sobre-fechar" aria-label="Fechar" onClick={tentarFechar}>
          ×
        </button>
        <iframe
          className="ag-janela-frame"
          title="Novo agendamento no Painel Operacional"
          style={{ height: altura }}
          src={urlNovoAgendamento(bloco.data, bloco.horario, paciente)}
        />
      </div>
      {perguntar ? (
        <div role="alertdialog" aria-modal="true" aria-labelledby="ag-sair-titulo" className="ag-sobre-confirma">
          <p id="ag-sair-titulo" style={{ margin: 0, fontWeight: 600, textWrap: "balance" }}>
            Sair sem agendar?
          </p>
          <p style={{ margin: 0, color: "var(--suave)", fontSize: 14, textWrap: "pretty" }}>O que você já preencheu vai se perder.</p>
          <div className="ed-acoes" style={{ justifyContent: "flex-end" }}>
            <Botao variante="secundario" autoFocus onClick={() => setPerguntar(false)}>
              Continuar preenchendo
            </Botao>
            <Botao variante="perigo" onClick={onFechar}>
              Sair
            </Botao>
          </div>
        </div>
      ) : null}
    </div>
  );
}

/** Link do agendamento: ficha da paciente, ou "Cadastrar paciente" com o nome ja preenchido. */
function LinkAgendamento({ item, children, className }: { item: ItemAgenda; children: React.ReactNode; className?: string }) {
  const quando = item.horario ?? "sem horário";
  if (item.vinculo.tipo === "ficha") {
    // SaaS (ADR 0019): sem o submódulo, o agendamento aparece sem link.
    if (!temTela("ficha")) return <span className={className}>{children}</span>;
    return (
      <Link href={`/painel/pacientes/${item.vinculo.paciente_id}`} className={className} aria-label={`Abrir ficha de ${item.nome}, ${quando}`}>
        {children}
      </Link>
    );
  }
  const nome = item.vinculo.nome;
  if (!temTela("atendimento")) return <span className={className}>{children}</span>;
  return (
    <Link
      href="/painel/pacientes/nova"
      className={className}
      aria-label={`Cadastrar ${item.nome} como paciente, ${quando}`}
      onClick={() => {
        if (nome) guardarNomeParaCadastro(nome);
      }}
    >
      {children}
    </Link>
  );
}

function Selo({ item }: { item: ItemAgenda }) {
  return item.encerrado && item.status ? <span className="ag-selo">{item.status}</span> : null;
}

function Grade({
  dias,
  itens,
  foco,
  hoje,
  visao,
  molde,
  escolherDia,
  agendar,
}: {
  dias: string[];
  itens: ItemAgenda[];
  foco: string;
  hoje: string;
  visao: VisaoAgenda;
  /** Molde da agenda (marca d'água por dia da semana). null = sem molde, grade normal. */
  molde: Molde | null;
  escolherDia: (d: string) => void;
  agendar: (b: Bloco) => void;
}) {
  const g = gradeDaAgenda(itens, dias);
  const chip = (i: ItemAgenda) => (
    <li key={i.id} className={i.encerrado ? "ag-chip encerrado" : "ag-chip"}>
      <LinkAgendamento item={i}>
        {i.horario ? <span className="ag-chip-hora">{i.fim ? `${i.horario} às ${i.fim}` : i.horario}</span> : null}
        <span className="ag-chip-nome">{i.nome}</span>
      </LinkAgendamento>
      <Selo item={i} />
    </li>
  );
  const lista = (l: ItemAgenda[]) => (l.length ? <ul className="ag-chips">{l.map(chip)}</ul> : null);
  // O bloco inteiro e clicavel (mouse e toque) e abre o Novo agendamento naquele horario; os agendamentos
  // ficam por cima. No teclado, o "Novo agendamento" da barra faz o mesmo (sem 80 paradas de Tab na grade).
  const celula = (d: string, horario: string | null, bloco: number | null, l: ItemAgenda[]) => {
    // Marca d'água: os tipos sugeridos para este dia da semana + horário (só nos blocos com hora).
    const dsem = diaDaSemanaDaData(d);
    const tipos = molde && bloco != null ? tiposNoBloco(molde, dsem, bloco) : [];
    // Quando o bloco tem mais de um tipo, alterna qual aparece (coloridinho); com um só, mostra ele.
    const tipo = bloco != null ? tipoIntercalado(tipos, dsem, bloco) : null;
    // O rótulo (centralizado, transparente) se repete em cada bloco vazio da faixa, como marca d'água.
    // Só em slot vazio, pra não brigar com o agendamento que fica por cima.
    const rotulo = tipo && l.length === 0;
    // No hover e no leitor de tela, mostra todas as opções daquele horário ("A ou B").
    const sugestao = tipos.length > 1 ? tipos.map((t) => t.nome).join(" ou ") : (tipo?.nome ?? "");
    return (
      <td key={d} className="ag-celula" style={tipo ? { background: fundoDoTipo(tipo.cor) } : undefined}>
        {tipo && rotulo ? (
          <span className="ag-molde-rotulo" style={{ color: tipo.cor }} title={sugestao}>
            {tipo.nome}
          </span>
        ) : null}
        <button
          type="button"
          tabIndex={-1}
          className="ag-celula-nova"
          aria-label={`Agendar ${minusculaInicial(dataPorExtenso(d))}${horario ? ` às ${horario}` : ", sem horário"}${sugestao ? ` (sugestão: ${sugestao})` : ""}`}
          onClick={() => agendar({ data: d, horario })}
        />
        {lista(l)}
      </td>
    );
  };
  return (
    <div className="ag-rolagem">
      <table className={`ag-tabela ${visao}`}>
        <caption className="so-leitor">
          {visao === "dia" ? `Agenda de ${minusculaInicial(dataPorExtenso(foco))}` : `Agenda da semana de ${rotuloSemana(dias[0], dias[dias.length - 1])}`}
        </caption>
        <thead>
          <tr>
            <th scope="col" className="ag-col-hora">
              <span className="so-leitor">Horário</span>
            </th>
            {dias.map((d) => {
              const ext = minusculaInicial(dataPorExtenso(d));
              const curto = DIAS_CURTOS[(new Date(`${d}T12:00:00Z`).getUTCDay() + 6) % 7];
              return (
                <th key={d} scope="col" className={d === hoje ? "hoje" : undefined}>
                  {visao === "semana" ? (
                    <button
                      type="button"
                      className="ag-dia-botao"
                      aria-pressed={d === foco}
                      aria-label={`${curto} ${partes(d).d}, ver o dia ${ext}`}
                      onClick={() => escolherDia(d)}
                    >
                      <span className="ag-dia-semana">{curto}</span>
                      <span className="ag-dia-num">{partes(d).d}</span>
                    </button>
                  ) : (
                    <span className="ag-dia-botao fixo">
                      <span className="ag-dia-semana">{curto}</span>
                      <span className="ag-dia-num">{partes(d).d}</span>
                    </span>
                  )}
                </th>
              );
            })}
          </tr>
        </thead>
        <tbody>
          {/* Agendamentos sem horário são ignorados de propósito (não entopem a agenda). */}
          {g.blocos.map((b) => (
            <tr key={b} className={b % 60 ? "ag-meia" : undefined}>
              <th scope="row" className="ag-col-hora">
                {deMinutos(b)}
              </th>
              {dias.map((d) => celula(d, deMinutos(b), b, g.celula(d, b)))}
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}

/** Card de contagem no topo da agenda, no padrão dos cards do operacional. */
function CardResumo({ rotulo, numero }: { rotulo: string; numero: number }) {
  return (
    <div
      style={{
        flex: "1 1 130px",
        minWidth: 112,
        background: "var(--marca-suave)",
        borderLeft: "4px solid var(--marca)",
        borderRadius: 12,
        padding: "12px 16px",
        display: "grid",
        gap: 6,
      }}
    >
      <span
        style={{
          fontSize: 11,
          fontWeight: 700,
          letterSpacing: "0.07em",
          textTransform: "uppercase",
          color: "var(--suave)",
          textWrap: "balance",
        }}
      >
        {rotulo}
      </span>
      <strong style={{ fontSize: 24, fontWeight: 700, color: "var(--marca)", lineHeight: 1 }}>{numero}</strong>
    </div>
  );
}

/**
 * Agenda da tela Inicio: os agendamentos do Painel Operacional em Dia ou
 * Semana, com Hoje e setas.
 * Le sempre a semana inteira do dia em foco; andar dentro da semana nao le de novo.
 */
export function AgendaInicio({
  hoje,
  carregar,
  carregarMolde,
  visaoInicial,
}: {
  hoje: string;
  carregar: (de: string, ate: string) => Promise<ItemAgenda[]>;
  /** Molde da agenda (marca d'água). Sem isto, a grade aparece sem sugestões. */
  carregarMolde?: () => Promise<Molde>;
  visaoInicial?: VisaoAgenda;
}) {
  // Abre sempre no dia de hoje; Semana fica a um toque.
  const [visao, setVisao] = useState<VisaoAgenda>(visaoInicial ?? "dia");
  // Molde (tipos + faixas): lido uma vez; se falhar, a agenda segue sem marca d'água.
  const [molde, setMolde] = useState<Molde | null>(null);
  const [foco, setFoco] = useState(hoje);
  const { de, ate } = faixaDaAgenda(foco);
  const [estado, setEstado] = useState<Estado>({ semana: de, fase: "carregando" });
  const [tentativa, setTentativa] = useState(0);
  // Bloco clicado (abre a janela do Novo agendamento) e o aviso depois de salvar.
  const [bloco, setBloco] = useState<Bloco | null>(null);
  const [salvo, setSalvo] = useState("");
  // Quem chama pode mandar uma funcao nova a cada render: le so quando muda a semana (ou no "Tentar de novo").
  const carregarRef = useRef(carregar);
  useEffect(() => {
    carregarRef.current = carregar;
  }, [carregar]);

  useEffect(() => {
    let vivo = true;
    // Semana nova: mostra "carregando" ate o banco responder.
    // eslint-disable-next-line react-hooks/set-state-in-effect
    setEstado({ semana: de, fase: "carregando" });
    carregarRef.current(de, ate).then(
      (itens) => vivo && setEstado({ semana: de, fase: "pronto", itens }),
      () => vivo && setEstado({ semana: de, fase: "erro" }),
    );
    return () => {
      vivo = false;
    };
  }, [de, ate, tentativa]);

  // Molde: uma leitura só. Falha aqui não atrapalha a agenda (fica sem marca d'água).
  useEffect(() => {
    if (!carregarMolde) return;
    let vivo = true;
    carregarMolde().then(
      (m) => vivo && setMolde(m),
      () => {},
    );
    return () => {
      vivo = false;
    };
  }, [carregarMolde]);

  const repetir = useCallback(() => setTentativa((t) => t + 1), []);
  const atual: Estado = estado.semana === de ? estado : { semana: de, fase: "carregando" };
  const itens = atual.fase === "pronto" ? atual.itens : [];
  // Semana mostra só os dias úteis (seg a sex): não há atendimento no fim de semana.
  const dias = visao === "dia" ? [foco] : diasDaSemana(foco).filter((d) => diaDaSemanaDaData(d) < 5);
  const passo = visao === "dia" ? 1 : 7;
  const nomePasso = visao === "dia" ? ["Dia anterior", "Próximo dia"] : ["Semana anterior", "Próxima semana"];
  const vazio = !itens.some((i) => dias.includes(i.data));
  const itensVisiveis = itens.filter((i) => dias.includes(i.data));
  const resumo = resumoDaAgenda(itensVisiveis);
  // Na Semana, clicar num dia abre esse dia na visao Dia.
  const verDia = useCallback((d: string) => {
    setFoco(d);
    setVisao("dia");
  }, []);
  const fecharJanela = useCallback(() => setBloco(null), []);
  const depoisDeSalvar = useCallback(
    (resumo: string) => {
      setBloco(null);
      setSalvo(resumo ? `Agendamento salvo: ${resumo}.` : "Agendamento salvo.");
      repetir();
    },
    [repetir],
  );

  return (
    <div className="ag-inicio">
      {atual.fase === "pronto" && itensVisiveis.length > 0 ? (
        <div style={{ display: "flex", gap: 12, flexWrap: "wrap", marginBottom: 16 }}>
          <CardResumo rotulo="Consultas" numero={resumo.consultas} />
          {resumo.procedimentos.map((p) => (
            <CardResumo key={p.nome} rotulo={p.nome} numero={p.qtd} />
          ))}
        </div>
      ) : null}
      <Cartao role="region" className="ag-calendario" aria-labelledby="titulo-agenda">
        <h2 id="titulo-agenda" className="so-leitor">
          Agenda
        </h2>
        <div className="ag-barra">
          <div className="ag-nav">
            <button type="button" className="ag-hoje" onClick={() => setFoco(hoje)}>
              Hoje
            </button>
            <button type="button" className="ag-seta" aria-label={nomePasso[0]} onClick={() => setFoco((f) => somarDias(f, -passo))}>
              <ChevronLeft size={18} aria-hidden="true" />
            </button>
            <button type="button" className="ag-seta" aria-label={nomePasso[1]} onClick={() => setFoco((f) => somarDias(f, passo))}>
              <ChevronRight size={18} aria-hidden="true" />
            </button>
            <p className="ag-periodo" aria-live="polite">
              {visao === "dia" ? dataPorExtenso(foco) : rotuloSemana(dias[0], dias[dias.length - 1])}
            </p>
          </div>
          <div className="ag-acoes">
          <button type="button" className="ag-novo" onClick={() => setBloco({ data: foco, horario: null })}>
            <Plus size={16} aria-hidden="true" />
            Novo agendamento
          </button>
          <div className="ag-visoes" role="group" aria-label="Visão da agenda">
            {(["dia", "semana"] as const).map((v) => (
              <button key={v} type="button" aria-pressed={visao === v} onClick={() => setVisao(v)}>
                {v === "dia" ? "Dia" : "Semana"}
              </button>
            ))}
          </div>
          </div>
        </div>
        <p role="status" className={salvo ? "ag-salvo" : "so-leitor"}>
          {salvo}
        </p>
        {atual.fase === "erro" ? (
          <div style={{ display: "grid", gap: 8, justifyItems: "start" }}>
            <p className="ui-erro">Não consegui carregar a agenda.</p>
            <Botao variante="secundario" onClick={repetir}>
              Tentar de novo
            </Botao>
          </div>
        ) : (
          <>
            {atual.fase === "carregando" ? (
              <p className="ui-vazio">Carregando a agenda…</p>
            ) : vazio ? (
              <Vazio titulo={visao === "dia" ? "Nenhum agendamento neste dia." : "Nenhum agendamento nesta semana."} />
            ) : null}
            <Grade dias={dias} itens={itens} foco={foco} hoje={hoje} visao={visao} molde={molde} escolherDia={verDia} agendar={setBloco} />
          </>
        )}
      </Cartao>
      {bloco ? <JanelaAgendar bloco={bloco} onFechar={fecharJanela} onSalvo={depoisDeSalvar} /> : null}
    </div>
  );
}
