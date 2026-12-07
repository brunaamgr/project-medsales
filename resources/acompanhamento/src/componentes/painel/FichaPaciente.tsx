"use client";

import { TiposEtiquetas } from "./NovoAtendimentoListas";
import { Fragment, useCallback, useEffect, useId, useMemo, useRef, useState } from "react";
import { Check, Ellipsis, Pencil, Plus } from "lucide-react";
import { MSG_FORMULARIO_MUDOU, type FormularioAtual, type OpcoesAtendimento, type PreviaTroca } from "@/lib/dados/anamnese";
import type { TipoAtendimento } from "@/lib/dados/catalogos";
import { Botao } from "@/componentes/ui/Botao";
import { Campo } from "@/componentes/ui/Campo";
import { Cartao } from "@/componentes/ui/Cartao";
import { Janela, type EstadoJanela } from "@/componentes/ui/Janela";
import { Pilula } from "@/componentes/ui/Pilula";
import { Select } from "@/componentes/ui/Select";
import {
  validarNovaConsulta,
  validarPeriodo,
  validarTransformacao,
  type AcompFicha,
  type DadosTransformar,
  type EntradaPeriodo,
  type Ficha,
  type ProgressoTransformar,
  type Resultado,
  type ResultadoTransformar,
} from "@/lib/dados/paciente";
import { contarNovosEventos, respostasRecentes, type HistoricoAba } from "@/lib/dados/respostas-abas";
import { CamposPeriodo } from "./CamposPeriodo";
import { CartaoConvite } from "./CartaoConvite";
import { CANAL_CONSULTAS } from "@/lib/canal-consultas";
import {
  Anotacoes,
  CalendarioAdesao,
  Painel,
  Queixas,
  RespostasRecentes,
  ResumoPrograma,
  useCarga,
  type AcoesAnotacoes,
  type AcoesQueixas,
  type Carga,
} from "./FichaPrograma";
import { JanelaAgendar } from "./AgendaInicio";
import { ListaHorarios, type AcoesHorarios } from "./ProximosHorarios";
import { estiloEntrada } from "./estilos";
import { useOpcoesAtendimento } from "./SeletorTipo";
import { CampoData } from "@/componentes/ui/CampoData";
import { BotaoIcone } from "@/componentes/ui/BotaoIcone";

/**
 * Secoes da ficha, na ordem do menu lateral (como o prontuario do iClinic):
 * uma de cada vez. `?aba=<chave>` abre a secao; sem ela, o Resumo.
 */
export const SECOES = [
  { chave: "resumo", rotulo: "Resumo" },
  { chave: "consultas", rotulo: "Consultas" },
  { chave: "plano", rotulo: "Acompanhamentos" },
  { chave: "respostas", rotulo: "Respostas" },
  { chave: "evolucao", rotulo: "Evolução" },
  { chave: "agenda", rotulo: "Agenda" },
] as const;
export type ChaveAba = (typeof SECOES)[number]["chave"];
/** Secoes com conteudo vindo da pagina (renderAba): todas menos o Resumo. */
export type ChaveBloco = Exclude<ChaveAba, "resumo">;

export function abaValida(valor: string | null): ChaveAba {
  // A aba Protocolo saiu: o plano tem secao propria (links antigos abrem Acompanhamentos).
  if (valor === "protocolo") return "plano";
  // A secao Anamnese saiu (a anamnese virou tipo de consulta): links antigos abrem Consultas.
  if (valor === "anamnese") return "consultas";
  // O Semanario do 06 virou Respostas (todas as abas do formulario da paciente).
  if (valor === "semanario") return "respostas";
  // Queixas viraram parte do Resumo; "Proximas consultas e tecnologias" fica em Consultas.
  if (valor === "queixas") return "resumo";
  if (valor === "agendamentos") return "agenda";
  // Fotos viraram parte da Evolucao (antes e depois, clinicas e cruzar fotos).
  if (valor === "fotos") return "evolucao";
  // Exames tambem: os graficos e os arquivos ficam na Evolucao.
  if (valor === "exames") return "evolucao";
  return SECOES.find((b) => b.chave === valor)?.chave ?? "resumo";
}

function dataBr(dia: string | null): string {
  if (!dia) return "não informado";
  const [a, m, d] = dia.split("-");
  return `${d}/${m}/${a}`;
}

type Props = {
  ficha: Ficha;
  hoje: string;
  /** Secao aberta pela URL (?aba=). */
  aba: ChaveAba;
  /** Trocou de secao pelo menu: a pagina atualiza o ?aba= (sem rolar). */
  onMudarAba?: (aba: ChaveAba) => void;
  /** Menus do atendimento: tipos de atendimento, anamneses e formularios publicados, tipos de acompanhamento. */
  carregarOpcoes: () => Promise<OpcoesAtendimento>;
  /** Formulario da paciente em uso num atendimento (null = nenhum). */
  carregarFormularioAtual: (acompId: string) => Promise<FormularioAtual | null>;
  /** Abas do plano que saem se o atendimento passar para este formulario. */
  previaTroca: (acompId: string, formularioId: string) => Promise<Resultado<PreviaTroca>>;
  /** `versaoId` e a versao mostrada na previa: se a publicada mudou, a troca e recusada. */
  onTrocarFormulario: (acompId: string, formularioId: string, removerAbas: string[], versaoId: string) => Promise<Resultado<null>>;
  /** Tipos de acompanhamento marcados num atendimento (ids). */
  carregarTiposDoAtendimento: (acompId: string) => Promise<string[]>;
  onDefinirTipos: (acompId: string, tipos: string[]) => Promise<Resultado<null>>;
  onEncerrar: () => Promise<Resultado<null>>;
  /** Consulta vira acompanhamento (mesma linha), em etapas: chamar de novo com o progresso retoma. */
  onTransformar: (dados: DadosTransformar, anterior: ProgressoTransformar) => Promise<ResultadoTransformar>;
  /** Corrige a data da consulta atual (inicio e fim juntos). */
  onCorrigirData: (data: string) => Promise<Resultado<null>>;
  onArquivar: () => Promise<Resultado<null>>;
  /** Paciente arquivada: volta para as listas e recupera o acesso ao app. */
  onReativar?: () => Promise<Resultado<null>>;
  /** Chave "Acesso ao app" (Resumo): liberar ou bloquear o app da paciente. */
  onAcessoApp?: (liberado: boolean) => Promise<Resultado<null>>;
  /** Exclui a paciente e tudo dela de vez (sem desfazer). */
  onExcluir?: () => Promise<Resultado<null>>;
  onGerarConvite: () => Promise<Resultado<string>>;
  /** Conteudo das secoes (anamnese, historico de consultas, exames, respostas, evolucao, fotos); null = "Em breve". */
  renderAba?: (aba: ChaveBloco, ficha: Ficha, acoes: AcoesSecao) => React.ReactNode | null;
  /** Plano da paciente do atendimento, so para ver (no Resumo); quem edita e a secao Acompanhamentos. */
  renderPlano?: (acompId: string) => React.ReactNode;
  /** Frases do "o que mudou" sobre o plano (plano novo desde a ultima consulta). */
  carregarMudancasPlano?: (acompId: string, desde: string | null) => Promise<string[]>;
  /** Respostas do formulario da paciente (para "Respostas recentes"). */
  carregarRespostas?: () => Promise<HistoricoAba[]>;
  anotacoes?: AcoesAnotacoes;
  queixas?: AcoesQueixas;
  /** Agenda do Painel Operacional: todos os horarios da paciente (secao Agenda). */
  horarios?: AcoesHorarios;
  /** Conteudo da janela "Nova consulta" (o mesmo fluxo da pagina de consulta). */
  renderConsulta?: (p: {
    onSalvo: () => void;
    onCancelar: () => void;
    onEstado: (e: EstadoJanela, detalhe?: DetalheParcial) => void;
  }) => React.ReactNode;
  /** Depois de registrar a consulta (a pagina recarrega a ficha). */
  onConsultaRegistrada?: () => void;
  /** Pagina da nova consulta: com ele, "Iniciar nova consulta" abre numa aba nova (no lugar da janela). */
  linkConsulta?: string;
};

/** O que a ficha oferece ao conteudo de uma secao. */
type AcoesSecao = {
  registrarConsulta: () => void;
  /** Complemento do titulo da secao (ex.: "Anamnese | Consulta clínica"); null tira. */
  definirComplemento: (texto: string | null) => void;
  /** Acao da secao na linha do titulo, a direita (ex.: "Nova anamnese"); null tira. */
  definirAcao?: (acao: { rotulo: string; onClick: () => void } | null) => void;
};

type PropsResumo = Omit<Props, "aba" | "renderAba" | "onMudarAba">;
/** Consulta salva em parte: rotulos das etapas salvas e das que faltaram. */
type DetalheParcial = { salvo: string[]; pendente: string[] };

/** Botoes pequenos (cancelar, tentar de novo); confirmar fica no tamanho normal. */
const PEQUENO: React.CSSProperties = { padding: "8px 14px", fontSize: 14 };

type Fluxo = "formulario" | "tipos" | "transformar" | "corrigir" | "encerrar" | "arquivar" | "reativar" | "excluir";
/** Item do menu: abre um fluxo aqui ou, com `href`, vai para outra pagina (o novo atendimento). */
type ItemMenu = { chave: Fluxo; rotulo: string; perigo?: boolean; separado?: boolean };

/** Pagina unica do novo atendimento, para esta paciente. */

/** Atendimento do plano e da anamnese: o atual, o vigente, o proximo ou o mais recente. */
export function atendimentoDoPlano(ficha: Ficha): string | null {
  return ficha.atual?.id ?? ficha.vigente?.id ?? ficha.proximo?.id ?? ficha.linhaDoTempo[0]?.id ?? null;
}

const SEM_QUEIXAS = () => Promise.resolve([]);

/**
 * Pagina da paciente no estilo prontuario (iClinic): o cartao da paciente no
 * topo (nome, tipo, periodo e o menu Acoes) vale para todas as secoes; ao lado,
 * o menu das secoes (no celular, uma fileira de abas que rola) e uma secao de
 * cada vez. O Resumo e o antigo topo da ficha com as queixas. "Iniciar nova
 * consulta" fica na secao Consultas e abre numa janela.
 */
export function FichaPaciente({ ficha, aba, renderAba, onMudarAba, ...resto }: Props) {
  const p = ficha.paciente;
  const consulta = ficha.modalidade === "consulta" ? ficha.atual : null;
  const [fluxo, setFluxo] = useState<Fluxo | null>(null);
  const [janela, setJanela] = useState(false);
  // Sair da consulta com algo preenchido: o que fazer se ela confirmar (pergunta na nossa janela).
  const [saida, setSaida] = useState<(() => void) | null>(null);
  // Livre, sujo, salvando ou salva em parte: a janela so fecha sem perder nada.
  const [estadoConsulta, setEstadoConsulta] = useState<EstadoJanela>("livre");
  const [detalheParcial, setDetalheParcial] = useState<DetalheParcial | null>(null);
  // Aviso na ficha depois de "Fechar e terminar depois" (a janela nao retoma aquela consulta).
  const [avisoParcial, setAvisoParcial] = useState<DetalheParcial | null>(null);
  const refAvisoParcial = useRef<HTMLDivElement>(null);
  // Aberta por dentro do historico de consultas: depois de salvar, quem abriu some (o historico rele); o foco vai ao titulo da secao.
  // Muda depois de registrar uma consulta: as secoes leem de novo.
  const [rodada, setRodada] = useState(0);
  // Secao Agenda: a janela do Novo agendamento do Operacional (ja com o nome da paciente) e a releitura depois de salvar.
  const [agendando, setAgendando] = useState(false);
  const [rodadaAgenda, setRodadaAgenda] = useState(0);
  const [secao, setSecao] = useState<ChaveAba>(aba);
  // O ?aba= mudou por fora (link, voltar do navegador): a secao acompanha.
  const [abaVista, setAbaVista] = useState(aba);
  if (abaVista !== aba) {
    setAbaVista(aba);
    setSecao(aba);
  }
  // Complemento do titulo da secao aberta (vale so para ela).
  const [complemento, setComplemento] = useState<{ secao: ChaveAba; texto: string } | null>(null);
  const botaoAcoes = useRef<HTMLButtonElement>(null);
  const area = useRef<HTMLDivElement>(null);
  const tituloSecao = useRef<HTMLHeadingElement>(null);
  const formulario = useFormularioAtual(ficha.atual?.id ?? null, resto.carregarFormularioAtual);
  const queixas = useCarga(resto.queixas?.carregar ?? SEM_QUEIXAS);
  // Nomes dos tipos de acompanhamento do atendimento atual (no topo: "Acompanhamento | Emagrecimento").
  const acompTipos = ficha.atual && ficha.modalidade !== "consulta" ? ficha.atual.id : null;
  const { carregarTiposDoAtendimento, carregarOpcoes } = resto;
  const lerTipos = useCallback(async () => {
    if (!acompTipos) return [];
    const [marcados, opcoes] = await Promise.all([carregarTiposDoAtendimento(acompTipos), carregarOpcoes()]);
    return marcados.flatMap((id) => opcoes.tiposAcomp.filter((t) => t.id === id).map((t) => t.nome));
  }, [acompTipos, carregarTiposDoAtendimento, carregarOpcoes]);
  const tipos = useCarga(lerTipos);
  const recarregarTipos = tipos.recarregar;
  const recarregarQueixas = queixas.recarregar;

  useEffect(() => {
    // Fluxo aberto pelo menu: o foco vai para ele (o leitor de tela anuncia o titulo).
    if (fluxo) area.current?.focus();
  }, [fluxo]);

  const fechar = useCallback(() => {
    setFluxo(null);
    botaoAcoes.current?.focus();
  }, []);

  const irPara = useCallback(
    (chave: ChaveAba, focar = false) => {
      const ir = () => {
        if (chave !== "consultas") setJanela(false);
        setSecao(chave);
        onMudarAba?.(chave);
        // Vindo de um atalho (ex.: "Ver todas as respostas"): o foco vai ao titulo da secao nova.
        if (focar) requestAnimationFrame(() => tituloSecao.current?.focus());
      };
      // Consulta aberta: salvando, espera; com algo preenchido, pergunta (na nossa janela) antes de sair.
      if (janela && chave !== "consultas" && estadoConsulta === "salvando") return;
      if (janela && chave !== "consultas" && estadoConsulta === "sujo") {
        setSaida(() => ir);
        return;
      }
      ir();
    },
    [onMudarAba, janela, estadoConsulta],
  );

  const formAtual = formulario.estado.fase === "pronto" ? formulario.estado.atual : null;
  const itens: ItemMenu[] = [];
  const semAtendimento = !ficha.atual && !ficha.vigente && !ficha.proximo && !ficha.linhaDoTempo.length;
  if (ficha.atual && formulario.estado.fase === "pronto") itens.push({ chave: "formulario", rotulo: formAtual ? "Trocar formulário" : "Escolher formulário" });
  if (acompTipos) itens.push({ chave: "tipos", rotulo: "Tipos de acompanhamento" });
  if (consulta) itens.push({ chave: "transformar", rotulo: "Transformar em acompanhamento" }, { chave: "corrigir", rotulo: "Corrigir data" });
  if (ficha.vigente) itens.push({ chave: "encerrar", rotulo: "Encerrar acompanhamento" });
  if (p.arquivada) itens.push({ chave: "reativar", rotulo: "Reativar paciente", separado: itens.length > 0 });
  else itens.push({ chave: "arquivar", rotulo: "Arquivar paciente", perigo: true, separado: itens.length > 0 });
  if (resto.onExcluir) itens.push({ chave: "excluir", rotulo: "Excluir paciente", perigo: true });
  const tituloFluxo = itens.find((i) => i.chave === fluxo)?.rotulo;
  const planoId = atendimentoDoPlano(ficha);
  const mudancasPlano = useMudancasPlano(planoId, ficha.ultimaConsulta, resto.carregarMudancasPlano);
  const linkConsulta = resto.linkConsulta;
  const abrirJanela = useCallback((origem: ChaveBloco | null) => {
    // Pagina inteira numa aba nova: todas as perguntas com espaco, e a ficha continua aberta aqui.
    if (linkConsulta) {
      window.open(linkConsulta, "_blank");
      return;
    }
    // A consulta abre dentro da propria secao Consultas (no lugar do historico).
    setEstadoConsulta("livre");
    setJanela(true);
    setSecao("consultas");
    onMudarAba?.("consultas");
  }, [linkConsulta, onMudarAba]);
  const mudarEstadoConsulta = useCallback((e: EstadoJanela, detalhe?: DetalheParcial) => {
    setEstadoConsulta(e);
    setDetalheParcial(e === "parcial" ? (detalhe ?? { salvo: [], pendente: [] }) : null);
  }, []);
  /** Volta para o historico de consultas sem perder nada sem querer. */
  function sairDaConsulta() {
    if (estadoConsulta === "salvando") return;
    if (estadoConsulta === "sujo") {
      setSaida(() => fecharConsulta);
      return;
    }
    fecharConsulta();
  }
  function fecharConsulta() {
    if (estadoConsulta === "parcial") {
      // Salva em parte: avisa o que ficou e mostra o que ja foi salvo.
      setAvisoParcial(detalheParcial ?? { salvo: [], pendente: [] });
      setRodada((n) => n + 1);
      void recarregarQueixas();
      resto.onConsultaRegistrada?.();
    }
    setJanela(false);
  }

  useEffect(() => {
    if (avisoParcial) refAvisoParcial.current?.focus();
  }, [avisoParcial]);

  // A consulta salva na outra aba: a ficha se atualiza sozinha.
  const aoRegistrar = resto.onConsultaRegistrada;
  useEffect(() => {
    if (typeof BroadcastChannel === "undefined") return;
    const canal = new BroadcastChannel(CANAL_CONSULTAS);
    canal.onmessage = (e: MessageEvent) => {
      if ((e.data as { pacienteId?: string } | null)?.pacienteId !== p.id) return;
      setRodada((n) => n + 1);
      aoRegistrar?.();
    };
    return () => canal.close();
  }, [p.id, aoRegistrar]);
  const registrarPeloBloco = useCallback(() => abrirJanela("consultas"), [abrirJanela]);
  const rotuloSecao = SECOES.find((x) => x.chave === secao)!.rotulo;
  // Mesmo texto: mantem o estado (nao rerenderiza a ficha a toa).
  const definirComplemento = useCallback(
    (texto: string | null) => setComplemento((atual) => (atual?.secao === secao && atual.texto === texto ? atual : texto ? { secao, texto } : null)),
    [secao],
  );
  const textoComplemento = complemento?.secao === secao ? complemento.texto : null;
  // Novos eventos (Resumo): os registros de evento depois da ultima consulta.
  const desdeEventos = ficha.ultimaConsulta ?? ficha.vigente?.inicio ?? ficha.atual?.inicio ?? null;
  const lerNovosEventos = useMemo(
    () => (resto.carregarRespostas ? async () => contarNovosEventos(await resto.carregarRespostas!(), desdeEventos, !ficha.ultimaConsulta) : undefined),
    [resto.carregarRespostas, desdeEventos, ficha.ultimaConsulta],
  );
  const { carga: cargaNovos } = useCarga(lerNovosEventos);
  const novosEventos = cargaNovos.fase === "pronto" ? cargaNovos.valor : null;
  // Acao que a propria secao poe na linha do titulo (ex.: "+ Nova anamnese").
  const [acaoSecao, setAcaoSecao] = useState<{ secao: ChaveAba; rotulo: string; onClick: () => void } | null>(null);
  const definirAcao = useCallback((a: { rotulo: string; onClick: () => void } | null) => setAcaoSecao(a ? { secao, ...a } : null), [secao]);
  const acaoDaSecao = acaoSecao?.secao === secao ? acaoSecao : null;

  function conteudoDaSecao(chave: ChaveBloco): React.ReactNode {
    return (
      renderAba?.(chave, ficha, {
        registrarConsulta: registrarPeloBloco,
        definirComplemento,
        definirAcao,
      }) ?? <p className="prog-lead">Esta seção ainda está sendo construída.</p>
    );
  }

  return (
    <div className="prog prog-com-menu">
      {/* Menu de secoes na lateral, ao lado do topo (no celular vira a fileira de abas abaixo dele). */}
      <nav aria-label="Seções da ficha" className="pront-menu">
        <ul>
          {SECOES.map((x) => (
            <li key={x.chave}>
              <button type="button" aria-current={x.chave === secao ? "page" : undefined} onClick={() => irPara(x.chave)}>
                {x.rotulo}
              </button>
            </li>
          ))}
        </ul>
      </nav>

      <div className="prog-coluna">
      {p.arquivada ? (
        <div className="ui-cartao prog-painel prog-arquivada" role="note">
          <p style={{ margin: 0, textWrap: "pretty" }}>
            <strong>Paciente arquivada.</strong> Ela não aparece nas listas, não entra no app e não recebe lembretes. O histórico continua aqui.
          </p>
          {resto.onReativar && fluxo !== "reativar" ? (
            <Botao style={PEQUENO} onClick={() => setFluxo("reativar")}>
              Reativar paciente
            </Botao>
          ) : null}
        </div>
      ) : null}
      {/* Nome, tipo, datas e contato da paciente: no topo de TODAS as secoes. */}
      <Cabecalho
        ficha={ficha}
        tipos={tipos.carga.fase === "pronto" ? tipos.carga.valor : []}
        acoes={
          <>
            {/* Acesso ao app: chave discreta na linha do nome, ao lado do menu. */}
            {!p.arquivada && resto.onAcessoApp ? <AcessoApp liberado={p.app_liberado !== false} onMudar={resto.onAcessoApp} /> : null}
            <MenuAcoes itens={itens} refBotao={botaoAcoes} onEscolher={setFluxo} />
          </>
        }
      />

      {fluxo ? (
        <div ref={area} tabIndex={-1} role="region" aria-label={tituloFluxo} className="ui-cartao prog-painel atend-fluxo-solto">
          <h2 className="prog-titulo">{tituloFluxo}</h2>
          {fluxo === "formulario" && ficha.atual ? (
            <FormTrocar
              acompId={ficha.atual.id}
              atual={formAtual}
              carregarOpcoes={resto.carregarOpcoes}
              previa={resto.previaTroca}
              trocar={resto.onTrocarFormulario}
              onFechar={async (trocou) => {
                if (trocou) await formulario.recarregar();
                fechar();
              }}
            />
          ) : null}
          {fluxo === "transformar" && consulta ? <FormTransformar ficha={ficha} {...resto} consulta={consulta} onFechar={fechar} /> : null}
          {fluxo === "corrigir" && consulta ? <CorrigirData ficha={ficha} consulta={consulta} onCorrigirData={resto.onCorrigirData} onFechar={fechar} /> : null}
          {fluxo === "encerrar" ? <Encerrar onEncerrar={resto.onEncerrar} onFechar={fechar} /> : null}
          {fluxo === "tipos" && acompTipos ? (
            <dl className="atend-meta">
              <TiposDoAtendimento
                acompId={acompTipos}
                carregarTipos={carregarTiposDoAtendimento}
                carregarOpcoes={carregarOpcoes}
                salvar={async (id, novos) => {
                  const r = await resto.onDefinirTipos(id, novos);
                  if (r.ok) void recarregarTipos();
                  return r;
                }}
              />
            </dl>
          ) : null}
          {fluxo === "arquivar" ? <Arquivar nome={p.nome} onArquivar={resto.onArquivar} onFechar={fechar} /> : null}
          {fluxo === "reativar" && resto.onReativar ? <Reativar nome={p.nome} onReativar={resto.onReativar} onFechar={fechar} /> : null}
          {fluxo === "excluir" && resto.onExcluir ? <Excluir nome={p.nome} onExcluir={resto.onExcluir} onFechar={fechar} /> : null}
        </div>
      ) : null}

      {avisoParcial ? (
        <div ref={refAvisoParcial} role="alert" tabIndex={-1} className="ui-cartao prog-painel prog-aviso-parcial">
          <p style={{ margin: 0, fontWeight: 600 }}>Uma consulta foi salva em parte.</p>
          {avisoParcial.salvo.length ? <p className="prog-texto">{`Salvo: ${avisoParcial.salvo.join(", ")}.`}</p> : null}
          {avisoParcial.pendente.length ? <p className="prog-texto">{`Não foi salvo: ${avisoParcial.pendente.join(", ")}.`}</p> : null}
          <p className="prog-lead">
            Iniciar nova consulta de novo começa outra consulta: confira a seção Consultas e o plano e acrescente à mão o que faltou.
          </p>
          <div>
            <Botao variante="secundario" style={PEQUENO} onClick={() => setAvisoParcial(null)}>
              Entendi
            </Botao>
          </div>
        </div>
      ) : null}

      <div className="pront">
        <div className="pront-conteudo">
          {/* O Resumo so mostra: monta de novo a cada visita, com o que mudou nas outras secoes. */}
          {secao === "resumo" ? (
          <div className="pront-secao">
              {/* Convite so antes do primeiro acesso (o link e so dela); depois ela entra pelo endereco geral, igual a todos. */}
              {!p.arquivada && p.app_liberado !== false && !ficha.contaAtiva ? (
                <CartaoConvite nome={p.nome} whatsapp={p.whatsapp} token={null} onGerar={resto.onGerarConvite} />
              ) : null}

              <ResumoPrograma ficha={ficha} queixas={queixas.carga} mudancasPlano={mudancasPlano} novosEventos={novosEventos} />


              {/* Chave pelo atendimento atual: trocar de atendimento zera o que estava aberto. */}

              {/* Duas colunas que empilham sozinhas: cada bloco sobe logo abaixo do de cima (sem vao quando um e mais curto). */}
              <div className="prog-grade">
                <div className="prog-coluna">
                  <Painel titulo="Calendário de adesão" lead="Cinco semanas do plano do acompanhamento.">
                    <CalendarioAdesao dias={ficha.calendario} />
                  </Painel>
                  <Painel titulo="Condutas" lead="As condutas do plano dela.">
                    {planoId && resto.renderPlano ? resto.renderPlano(planoId) : <p className="prog-lead">Sem atendimento, sem rotinas.</p>}
                  </Painel>
                </div>
                <div className="prog-coluna">
                  <Painel titulo="Eventos recentes" lead="Os últimos eventos que ela registrou no app.">
                    <Recentes key={rodada} carregar={resto.carregarRespostas} onVerTodas={() => irPara("respostas", true)} />
                  </Painel>
                  {resto.queixas ? (
                    <Painel titulo="Principais queixas">
                      <Queixas carga={queixas.carga} recarregar={recarregarQueixas} acoes={resto.queixas} leitura />
                    </Painel>
                  ) : null}
                </div>
              </div>

              {/* As anotacoes clinicas moram no Resumo (a secao Anamnese saiu: a anamnese virou tipo de consulta). */}
              {resto.anotacoes ? (
                <Painel titulo="Anotações clínicas (privadas)" lead="Só a equipe vê. A paciente não.">
                  <Anotacoes acoes={resto.anotacoes} />
                </Painel>
              ) : null}

          </div>
          ) : (
            <section aria-labelledby="secao-ficha-titulo" className="pront-secao">
              {/* Titulo da secao; a acao principal dela (nova consulta, novo horario) fica na mesma linha, a direita. */}
              <div className="cfg-cabeca">
                <h2 id="secao-ficha-titulo" ref={tituloSecao} tabIndex={-1} className="pront-titulo">
                  {rotuloSecao}
                  {secao === "consultas" && janela ? (
                    <span className="pront-titulo-comp"> | Nova consulta</span>
                  ) : textoComplemento ? (
                    <span className="pront-titulo-comp">{` | ${textoComplemento}`}</span>
                  ) : null}
                </h2>
                {secao === "consultas" && !janela && (resto.renderConsulta || linkConsulta) ? (
                  <button type="button" className="cfg-novo" onClick={registrarPeloBloco}>
                    <Plus size={15} aria-hidden="true" />
                    Iniciar nova consulta
                  </button>
                ) : null}
                {acaoDaSecao ? (
                  <button type="button" className="cfg-novo" onClick={acaoDaSecao.onClick}>
                    <Plus size={15} aria-hidden="true" />
                    {acaoDaSecao.rotulo}
                  </button>
                ) : null}
                {secao === "agenda" ? (
                  <button type="button" className="cfg-novo" onClick={() => setAgendando(true)}>
                    <Plus size={15} aria-hidden="true" />
                    Agendar horário
                  </button>
                ) : null}
              </div>
              {secao === "consultas" && janela && resto.renderConsulta ? (
                <div className="consulta-na-ficha">
                  <div>
                    <button type="button" className="atend-link" onClick={sairDaConsulta}>
                      ← Consultas anteriores
                    </button>
                  </div>
                  <ConsultaAberta
                    render={resto.renderConsulta}
                    onSalvo={() => {
                      setJanela(false);
                      setRodada((n) => n + 1);
                      void recarregarQueixas();
                      resto.onConsultaRegistrada?.();
                      requestAnimationFrame(() => tituloSecao.current?.focus());
                    }}
                    onCancelar={sairDaConsulta}
                    onEstado={mudarEstadoConsulta}
                  />
                </div>
              ) : secao === "consultas" ? (
                <Fragment key={rodada}>{conteudoDaSecao("consultas")}</Fragment>
              ) : secao === "agenda" ? (
                <Cartao className="cfg-bloco">
                  {resto.horarios ? (
                    <ListaHorarios key={rodadaAgenda} carregar={resto.horarios.carregar} hoje={resto.hoje} />
                  ) : (
                    <p className="prog-lead">A agenda do Painel Operacional não está disponível aqui.</p>
                  )}
                </Cartao>
              ) : (
                <Fragment key={`${secao}-${rodada}`}>{conteudoDaSecao(secao)}</Fragment>
              )}
            </section>
          )}
        </div>
      </div>
      </div>

      {agendando ? (
        <JanelaAgendar
          bloco={{ data: resto.hoje, horario: null }}
          paciente={p.nome}
          onFechar={() => setAgendando(false)}
          onSalvo={() => {
            setAgendando(false);
            setRodadaAgenda((n) => n + 1);
          }}
        />
      ) : null}

      {saida ? (
        <Janela titulo="Sair sem salvar?" onFechar={() => setSaida(null)} largura={440}>
          <div style={{ display: "grid", gap: 14 }}>
            <p style={{ margin: 0, textWrap: "pretty" }}>O que foi preenchido nesta consulta se perde.</p>
            <div style={{ display: "flex", gap: 8, flexWrap: "wrap" }}>
              <Botao onClick={() => setSaida(null)}>Continuar preenchendo</Botao>
              <Botao
                variante="secundario"
                onClick={() => {
                  const fazer = saida;
                  setSaida(null);
                  fazer();
                }}
              >
                Sair sem salvar
              </Botao>
            </div>
          </div>
        </Janela>
      ) : null}
    </div>
  );
}

type PropsConsulta = Parameters<NonNullable<Props["renderConsulta"]>>[0];

/** A nova consulta dentro da secao Consultas (o conteudo vem da pagina). */
function ConsultaAberta({ render, ...p }: PropsConsulta & { render: NonNullable<Props["renderConsulta"]> }) {
  return <>{render(p)}</>;
}

/** Topo: nome, tipo, periodo (com barra no acompanhamento), contato e acoes. */
function Cabecalho({ ficha, tipos, acoes }: { ficha: Ficha; tipos: string[]; acoes: React.ReactNode }) {
  const p = ficha.paciente;
  const consulta = ficha.modalidade === "consulta" ? ficha.atual : null;
  const idBarra = useId();
  const periodo = ficha.periodo;
  const meta: string[] = [];
  if (consulta) meta.push(`Data da última consulta: ${dataBr(consulta.inicio)}`);
  else if (ficha.vigente) meta.push(`Data de início: ${dataBr(ficha.vigente.inicio)}`);
  else meta.push("sem acompanhamento ativo");
  const contato = [p.email, p.whatsapp ? `WhatsApp ${p.whatsapp}` : null, p.nascimento ? `Nascimento ${dataBr(p.nascimento)}` : null].filter(Boolean);
  return (
    <header className="ui-cartao prog-topo">
      <div className="prog-topo-linha">
        <div style={{ minWidth: 0, flex: 1, display: "grid", gap: 6 }}>
          <h1 className="prog-nome">{p.nome}</h1>
          {ficha.modalidade ? <p className="prog-modalidade">{[consulta ? "Consulta" : "Acompanhamento", ...tipos].join(" | ")}</p> : null}
          <div className="prog-meta">
            <span>{meta.join(" · ")}</span>
            {/* So o convite pendente aparece aqui: conta ativa e o normal. */}
            {ficha.contaAtiva ? null : <Pilula tom="atencao">convite pendente</Pilula>}
          </div>
          <p className="prog-contato">{contato.join(" · ")}</p>
          {consulta && ficha.vencido ? <p className="atend-nota atencao">Acompanhamento anterior: prazo terminou, encerre.</p> : null}
          {!consulta && ficha.vencido ? <p className="atend-nota atencao">O prazo do acompanhamento terminou: encerre pelo menu ⋯.</p> : null}
          {ficha.proximo ? <p className="prog-contato">{`Próximo período: ${dataBr(ficha.proximo.inicio)} a ${dataBr(ficha.proximo.fim)}`}</p> : null}
        </div>
        <div className="prog-topo-acoes">{acoes}</div>
      </div>
      {periodo ? (
        <div className="prog-periodo">
          <div
            role="progressbar"
            aria-labelledby={idBarra}
            aria-valuemin={0}
            aria-valuemax={100}
            aria-valuenow={periodo.pct}
            aria-valuetext={`${periodo.decorridos} de ${periodo.decorridos + periodo.restantes} dias`}
            className="prog-barra"
          >
            <span style={{ width: `${periodo.pct}%` }} />
          </div>
          <div className="prog-periodo-info">
            <span id={idBarra}>{periodo.decorridos === 1 ? "1 dia decorrido" : `${periodo.decorridos} dias decorridos`}</span>
            <span>{ficha.vencido ? "prazo terminou" : periodo.restantes === 1 ? "1 dia restante" : `${periodo.restantes} dias restantes`}</span>
          </div>
        </div>
      ) : null}
    </header>
  );
}

/** Respostas recentes: le as respostas do formulario quando montado. */
function Recentes({ carregar, onVerTodas }: { carregar?: () => Promise<HistoricoAba[]>; onVerTodas: () => void }) {
  // So os eventos (nao os anexos nem as rotinas do formulario).
  const ler = useMemo(() => (carregar ? async () => respostasRecentes((await carregar()).filter((h) => h.evento !== false), 5) : undefined), [carregar]);
  const { carga, recarregar } = useCarga(ler);
  if (!carregar) return <p className="prog-lead">Sem respostas para mostrar.</p>;
  return <RespostasRecentes carga={carga as Carga<ReturnType<typeof respostasRecentes>>} onTentar={() => void recarregar()} onVerTodas={onVerTodas} />;
}

/**
 * Botao "Ações" (icone de tres pontos ao lado do nome) com menu (padrao de menu button): setas movem, Home/End vao
 * para as pontas, Esc fecha e devolve o foco ao botao, Tab ou clique fora fecham.
 */
function MenuAcoes({
  itens,
  onEscolher,
  refBotao,
}: {
  itens: ItemMenu[];
  onEscolher: (chave: Fluxo) => void;
  refBotao: React.RefObject<HTMLButtonElement | null>;
}) {
  const [aberto, setAberto] = useState(false);
  const [ativo, setAtivo] = useState(0);
  const caixa = useRef<HTMLDivElement>(null);
  const opcoes = useRef<(HTMLElement | null)[]>([]);
  const id = useId();

  useEffect(() => {
    if (aberto) opcoes.current[ativo]?.focus();
  }, [aberto, ativo]);

  useEffect(() => {
    if (!aberto) return;
    function fora(e: MouseEvent) {
      if (!caixa.current?.contains(e.target as Node)) setAberto(false);
    }
    document.addEventListener("mousedown", fora);
    return () => document.removeEventListener("mousedown", fora);
  }, [aberto]);

  function abrir(indice: number) {
    setAtivo(indice);
    setAberto(true);
  }

  function fechar() {
    setAberto(false);
    refBotao.current?.focus();
  }

  function teclaBotao(e: React.KeyboardEvent) {
    if (e.key === "ArrowDown") {
      e.preventDefault();
      abrir(0);
    } else if (e.key === "ArrowUp") {
      e.preventDefault();
      abrir(itens.length - 1);
    }
  }

  function teclaMenu(e: React.KeyboardEvent) {
    const n = itens.length;
    const mover: Record<string, number | undefined> = { ArrowDown: (ativo + 1) % n, ArrowUp: (ativo - 1 + n) % n, Home: 0, End: n - 1 };
    if (mover[e.key] !== undefined) {
      e.preventDefault();
      setAtivo(mover[e.key]!);
    } else if (e.key === "Escape") {
      e.preventDefault();
      fechar();
    } else if (e.key === "Tab") {
      setAberto(false);
    }
  }

  return (
    <div ref={caixa} className="atend-menu">
      <button
        ref={refBotao}
        type="button"
        className="atend-acoes"
        aria-label="Ações"
        title="Ações"
        aria-haspopup="menu"
        aria-expanded={aberto}
        aria-controls={aberto ? id : undefined}
        onClick={() => (aberto ? fechar() : abrir(0))}
        onKeyDown={teclaBotao}
      >
        <Ellipsis size={20} aria-hidden="true" />
      </button>
      {aberto ? (
        <div id={id} role="menu" aria-label="Ações do atendimento" className="atend-menu-lista" onKeyDown={teclaMenu}>
          {itens.map((item, i) => (
            <Fragment key={item.chave}>
              {item.separado ? <div role="separator" className="atend-menu-sep" /> : null}
                <button
                  ref={(el) => {
                    opcoes.current[i] = el;
                  }}
                  type="button"
                  role="menuitem"
                  tabIndex={i === ativo ? 0 : -1}
                  className={item.perigo ? "perigo" : undefined}
                  onClick={() => {
                    setAberto(false);
                    onEscolher(item.chave);
                  }}
                >
                  {item.rotulo}
                </button>
            </Fragment>
          ))}
        </div>
      ) : null}
    </div>
  );
}

const soPeriodo = (t: TipoAtendimento) => t.duracao === "periodo";

/** Outros atendimentos da paciente (sem a propria consulta), para checar sobreposicao. */
function outrosAtendimentos(ficha: Ficha, consulta: AcompFicha) {
  return ficha.linhaDoTempo.filter((a) => a.id !== consulta.id);
}

type EstadoPrevia = { fase: "nada" } | { fase: "carregando" } | { fase: "erro"; mensagem: string } | { fase: "pronto"; previa: PreviaTroca };

/**
 * Abas do plano que saem se o atendimento passar para `formularioId` (vazio =
 * nao troca). `reconferir` pede a previa de novo (ex.: a troca foi recusada
 * porque o formulario mudou desde a previa).
 */
function usePreviaTroca(acompId: string, formularioId: string, previa: Props["previaTroca"]): [EstadoPrevia, () => void] {
  const [estado, setEstado] = useState<{ chave: string; e: EstadoPrevia }>({ chave: "", e: { fase: "nada" } });
  const [rodada, setRodada] = useState(0);
  const chave = `${formularioId}#${rodada}`;
  useEffect(() => {
    if (!formularioId) return;
    let vivo = true;
    previa(acompId, formularioId)
      .catch(() => ({ ok: false as const, mensagem: "Não consegui conferir as abas do plano. Tente de novo." }))
      .then((r) => {
        if (!vivo) return;
        setEstado({ chave: `${formularioId}#${rodada}`, e: r.ok ? { fase: "pronto", previa: r.valor } : { fase: "erro", mensagem: r.mensagem } });
      });
    return () => {
      vivo = false;
    };
  }, [acompId, formularioId, previa, rodada]);
  const reconferir = useCallback(() => setRodada((n) => n + 1), []);
  if (!formularioId) return [{ fase: "nada" }, reconferir];
  return [estado.chave === chave ? estado.e : { fase: "carregando" }, reconferir];
}

function AvisoPrevia({ previa }: { previa: EstadoPrevia }) {
  if (previa.fase === "nada") return null;
  if (previa.fase === "carregando") return <p style={{ margin: 0, color: "var(--suave)", fontSize: 14 }}>Conferindo as abas do plano…</p>;
  if (previa.fase === "erro") {
    return (
      <p role="alert" style={{ margin: 0, color: "var(--alerta)", fontSize: 13, textWrap: "pretty" }}>
        {previa.mensagem}
      </p>
    );
  }
  const { abas, mesmaVersao } = previa.previa;
  return (
    <p role="status" style={{ margin: 0, fontSize: 14, textWrap: "pretty" }}>
      {mesmaVersao
        ? "Já está na versão mais nova deste formulário."
        : abas.length
        ? `Estas abas saem do plano: ${abas.map((a) => a.titulo).join(", ")}. As respostas já dadas continuam no histórico.`
        : "Nenhuma aba do plano sai. As respostas já dadas continuam no histórico."}
    </p>
  );
}

function FormTransformar({
  ficha,
  consulta,
  hoje,
  onTransformar,
  carregarOpcoes,
  carregarFormularioAtual,
  previaTroca,
  onFechar,
}: PropsResumo & { consulta: AcompFicha; onFechar: () => void }) {
  // Sugere hoje; consulta marcada para depois de hoje comeca no dia dela (nunca antes da consulta).
  const [valor, setValor] = useState<EntradaPeriodo>({ inicio: consulta.inicio > hoje ? consulta.inicio : hoje, duracao: "3", fim: "" });
  const [erros, setErros] = useState<{ inicio?: string; fim?: string; tipos?: string }>({});
  const [salvando, setSalvando] = useState(false);
  const [falha, setFalha] = useState<string | null>(null);
  const [progresso, setProgresso] = useState<ProgressoTransformar>({});
  const [tiposAcomp, setTiposAcomp] = useState<string[]>([]);
  const [escolhido, setFormularioId] = useState("");
  const ocupado = useRef(false);
  const menus = useOpcoesAtendimento(carregarOpcoes, soPeriodo);
  const opcoes = menus.estado.fase === "pronto" ? menus.estado.opcoes : null;
  // Sem formulario em uso (09) na consulta, "Manter o atual" nao existe: escolher e obrigatorio.
  const [temAtual, setTemAtual] = useState<boolean | null>(null);
  useEffect(() => {
    let vivo = true;
    carregarFormularioAtual(consulta.id)
      .then((f) => vivo && setTemAtual(f !== null))
      // Sem saber, nao oferece "Manter o atual" (o pior caso e escolher de novo o mesmo).
      .catch(() => vivo && setTemAtual(false));
    return () => {
      vivo = false;
    };
  }, [carregarFormularioAtual, consulta.id]);
  const formularios = opcoes?.formularios ?? [];
  const formularioId = temAtual === false && !formularios.some((f) => f.id === escolhido) ? (formularios[0]?.id ?? "") : escolhido;
  const [previa, reconferirPrevia] = usePreviaTroca(consulta.id, formularioId, previaTroca);
  const bloqueado =
    !opcoes || !menus.tipos.length || temAtual === null || (temAtual === false && !formularioId) || (!!formularioId && previa.fase !== "pronto");

  async function rodar(d: DadosTransformar, anterior: ProgressoTransformar) {
    ocupado.current = true;
    setSalvando(true);
    setFalha(null);
    let r: ResultadoTransformar;
    try {
      r = await onTransformar(d, anterior);
    } catch {
      r = { progresso: anterior, falha: { etapa: "periodo", mensagem: "Não consegui transformar em acompanhamento. Tente de novo." } };
    } finally {
      ocupado.current = false;
      setSalvando(false);
    }
    setProgresso(r.progresso);
    if (r.falha) {
      setFalha(r.falha.mensagem);
      // O formulario mudou desde a previa: confere as abas que saem de novo antes de repetir.
      if (r.falha.mensagem === MSG_FORMULARIO_MUDOU) reconferirPrevia();
    } else onFechar();
  }

  async function confirmar() {
    if (ocupado.current || bloqueado || !opcoes) return;
    // Retomar usa o que esta na tela (pode ter sido corrigido) e o progresso: o que ja foi feito nao se repete.
    const base = validarPeriodo(valor);
    const novos: typeof erros = {};
    if (!base.ok) Object.assign(novos, base.erros);
    else {
      const r = validarTransformacao(base.inicio, base.fim, consulta.inicio, outrosAtendimentos(ficha, consulta), hoje);
      if (!r.ok) Object.assign(novos, r.erros);
    }
    if (opcoes.tiposAcomp.length && !tiposAcomp.length) novos.tipos = "Marque ao menos um tipo de acompanhamento.";
    if (!base.ok || Object.keys(novos).length) {
      setErros(novos);
      return;
    }
    setErros({});
    const d: DadosTransformar = {
      inicio: base.inicio,
      fim: base.fim,
      tipoAtendimentoId: menus.escolhas.tipoAtendimentoId,
      tiposAcomp: opcoes.tiposAcomp.filter((t) => tiposAcomp.includes(t.id)).map((t) => t.id),
      removerAbas: [],
    };
    // Mesmo formulario na versao em uso: nada a trocar.
    if (formularioId && previa.fase === "pronto" && !previa.previa.mesmaVersao) {
      d.formularioId = formularioId;
      d.versaoId = previa.previa.versaoId;
      d.removerAbas = previa.previa.abas.map((a) => a.id);
    }
    await rodar(d, progresso);
  }

  return (
    <div style={{ display: "grid", gap: 12 }}>
      <fieldset disabled={salvando} style={{ border: 0, margin: 0, padding: 0, display: "grid", gap: 12, minWidth: 0 }}>
        <legend className="so-leitor">Transformar em acompanhamento</legend>
        <p style={{ margin: 0, color: "var(--suave)", fontSize: 14, textWrap: "pretty" }}>
          Tudo o que foi registrado na consulta continua: anamnese da doutora, plano, consultas, exames e observações. A paciente usa o
          mesmo link.
        </p>
        {menus.estado.fase === "erro" ? (
          <div role="alert" style={{ display: "grid", gap: 8 }}>
            <p style={{ margin: 0, color: "var(--alerta)" }}>Não consegui carregar os tipos e os formulários da clínica.</p>
            <div>
              <Botao variante="secundario" style={PEQUENO} onClick={() => void menus.recarregar()}>
                Tentar de novo
              </Botao>
            </div>
          </div>
        ) : null}
        <Campo rotulo="Tipo de atendimento">
          <Select
            value={menus.escolhas.tipoAtendimentoId}
            onChange={(e) => menus.escolher("tipoAtendimentoId", e.target.value)}
            disabled={!opcoes}
          >
            {!opcoes ? <option value="">Carregando…</option> : null}
            {menus.tipos.map((t) => (
              <option key={t.id} value={t.id}>
                {t.nome}
              </option>
            ))}
          </Select>
        </Campo>
        <CamposPeriodo valor={valor} onChange={setValor} erros={erros} prefixo="transformar" />
        {opcoes && opcoes.tiposAcomp.length ? (
          <div style={{ display: "grid", gap: 6 }}>
            {/* Menu suspenso que vira etiquetas (o mesmo do Novo atendimento), no lugar da lista de caixas. */}
            <TiposEtiquetas opcoes={opcoes.tiposAcomp} marcados={tiposAcomp} onChange={setTiposAcomp} />
            {erros.tipos ? (
              <p id="transformar-erro-tipos" role="alert" style={{ margin: 0, color: "var(--alerta)", fontSize: 13 }}>
                {erros.tipos}
              </p>
            ) : null}
          </div>
        ) : null}
        <Campo rotulo="Formulário da paciente">
          <Select value={formularioId} onChange={(e) => setFormularioId(e.target.value)} disabled={!opcoes}>
            {temAtual !== false ? <option value="">Manter o atual</option> : null}
            {formularios.map((f) => (
              <option key={f.id} value={f.id}>
                {f.nome}
              </option>
            ))}
          </Select>
        </Campo>
        <AvisoPrevia previa={previa} />
      </fieldset>
      {falha ? (
        <p role="alert" style={{ margin: 0, color: "var(--alerta)", fontSize: 13, textWrap: "pretty" }}>
          {falha}
        </p>
      ) : null}
      <div style={{ display: "flex", gap: 8, flexWrap: "wrap" }}>
        <Botao onClick={confirmar} disabled={salvando || bloqueado}>
          {salvando ? "Salvando…" : falha ? "Tentar de novo" : "Confirmar transformação"}
        </Botao>
        <Botao variante="secundario" style={PEQUENO} onClick={onFechar} disabled={salvando}>
          Cancelar
        </Botao>
      </div>
    </div>
  );
}

type EstadoFormAtual = { fase: "carregando" } | { fase: "erro" } | { fase: "pronto"; atual: FormularioAtual | null };

/** Formulario da paciente em uso no atendimento atual (null = sem atendimento). */
function useFormularioAtual(acompId: string | null, carregarAtual: Props["carregarFormularioAtual"]) {
  const [estado, setEstado] = useState<EstadoFormAtual>({ fase: "carregando" });

  const ler = useCallback(async () => {
    if (!acompId) return;
    try {
      setEstado({ fase: "pronto", atual: await carregarAtual(acompId) });
    } catch {
      setEstado({ fase: "erro" });
    }
  }, [carregarAtual, acompId]);

  useEffect(() => {
    // Carga inicial: o estado so muda depois que o banco responde.
    // eslint-disable-next-line react-hooks/set-state-in-effect
    void ler();
  }, [ler]);

  const recarregar = useCallback(async () => {
    setEstado({ fase: "carregando" });
    await ler();
  }, [ler]);

  return { estado, recarregar };
}

export function FormTrocar({
  acompId,
  atual,
  carregarOpcoes,
  previa: carregarPrevia,
  trocar,
  onFechar,
}: {
  acompId: string;
  atual: FormularioAtual | null;
  carregarOpcoes: Props["carregarOpcoes"];
  previa: Props["previaTroca"];
  trocar: Props["onTrocarFormulario"];
  onFechar: (trocou: boolean) => Promise<void>;
}) {
  const menus = useOpcoesAtendimento(carregarOpcoes);
  const opcoes = menus.estado.fase === "pronto" ? menus.estado.opcoes : null;
  const [escolhido, setEscolhido] = useState("");
  // Padrao: o primeiro formulario diferente do atual.
  const lista = opcoes?.formularios ?? [];
  const formularioId = lista.some((f) => f.id === escolhido) ? escolhido : (lista.find((f) => f.id !== atual?.formularioId) ?? lista[0])?.id ?? "";
  const [previa, reconferirPrevia] = usePreviaTroca(acompId, formularioId, carregarPrevia);
  const [salvando, setSalvando] = useState(false);
  const [falha, setFalha] = useState<string | null>(null);
  const ocupado = useRef(false);
  const select = useRef<HTMLSelectElement>(null);

  useEffect(() => {
    if (opcoes) select.current?.focus();
  }, [opcoes]);

  async function confirmar() {
    if (ocupado.current || previa.fase !== "pronto" || previa.previa.mesmaVersao) return;
    ocupado.current = true;
    setSalvando(true);
    setFalha(null);
    let r: Resultado<null>;
    try {
      r = await trocar(acompId, formularioId, previa.previa.abas.map((a) => a.id), previa.previa.versaoId);
    } catch {
      r = { ok: false, mensagem: "Não consegui trocar o formulário. Tente de novo." };
    } finally {
      ocupado.current = false;
      setSalvando(false);
    }
    if (r.ok) await onFechar(true);
    else {
      setFalha(r.mensagem);
      // O formulario mudou desde a previa: confere as abas que saem de novo antes de repetir.
      if (r.mensagem === MSG_FORMULARIO_MUDOU) reconferirPrevia();
    }
  }

  return (
    <div role="group" aria-label="Trocar formulário" style={{ display: "grid", gap: 10 }}>
      {menus.estado.fase === "erro" ? (
        <p role="alert" style={{ margin: 0, color: "var(--alerta)", fontSize: 13 }}>
          Não consegui carregar os formulários da clínica.
        </p>
      ) : null}
      {opcoes && !lista.length ? (
        <p role="alert" style={{ margin: 0, color: "var(--alerta)", fontSize: 13 }}>
          Publique um formulário da paciente em Configurações para trocar.
        </p>
      ) : null}
      <Campo rotulo="Novo formulário da paciente">
        <Select
          ref={select}
          value={formularioId}
          onChange={(e) => setEscolhido(e.target.value)}
          disabled={!opcoes || salvando || !lista.length}
        >
          {!opcoes ? <option value="">Carregando…</option> : null}
          {lista.map((f) => (
            <option key={f.id} value={f.id}>
              {f.id === atual?.formularioId ? `${f.nome} (o atual)` : f.nome}
            </option>
          ))}
        </Select>
      </Campo>
      <p style={{ margin: 0, color: "var(--suave)", fontSize: 14, textWrap: "pretty" }}>
        O link e o acesso da paciente continuam. Ela passa a ver as abas do formulário novo que estiverem no plano.
      </p>
      <AvisoPrevia previa={previa} />
      {falha ? (
        <p role="alert" style={{ margin: 0, color: "var(--alerta)", fontSize: 13, textWrap: "pretty" }}>
          {falha}
        </p>
      ) : null}
      <div style={{ display: "flex", gap: 8, flexWrap: "wrap" }}>
        <Botao onClick={() => void confirmar()} disabled={salvando || previa.fase !== "pronto" || previa.previa.mesmaVersao}>
          {salvando ? "Trocando…" : "Sim, trocar formulário"}
        </Botao>
        <Botao variante="secundario" style={PEQUENO} onClick={() => void onFechar(false)} disabled={salvando}>
          Cancelar
        </Botao>
      </div>
    </div>
  );
}

function CorrigirData({
  ficha,
  consulta,
  onCorrigirData,
  onFechar,
}: Pick<Props, "ficha" | "onCorrigirData"> & { consulta: AcompFicha; onFechar: () => void }) {
  const [data, setData] = useState(consulta.inicio);
  const [erro, setErro] = useState<string | null>(null);
  const [falha, setFalha] = useState<string | null>(null);
  const [salvando, setSalvando] = useState(false);
  const ocupado = useRef(false);

  async function salvar() {
    if (ocupado.current) return;
    const v = validarNovaConsulta(data, outrosAtendimentos(ficha, consulta));
    if (!v.ok) {
      setErro(v.erros.inicio);
      return;
    }
    setErro(null);
    ocupado.current = true;
    setSalvando(true);
    setFalha(null);
    let r: Resultado<null>;
    try {
      r = await onCorrigirData(v.inicio);
    } catch {
      r = { ok: false, mensagem: "Não consegui corrigir a data da consulta. Tente de novo." };
    } finally {
      ocupado.current = false;
      setSalvando(false);
    }
    if (r.ok) onFechar();
    else setFalha(r.mensagem);
  }

  return (
    <div style={{ display: "grid", gap: 12 }}>
      <Campo rotulo="Nova data da consulta" erro={erro ?? undefined} idErro="corrigir-data-erro">
        <CampoData
          value={data}
          disabled={salvando}
          onChange={(e) => setData(e.target.value)}
          aria-invalid={erro ? true : undefined}
          aria-describedby={erro ? "corrigir-data-erro" : undefined}
          style={estiloEntrada}
        />
      </Campo>
      {falha ? (
        <p role="alert" style={{ margin: 0, color: "var(--alerta)", fontSize: 13, textWrap: "pretty" }}>
          {falha}
        </p>
      ) : null}
      <div style={{ display: "flex", gap: 8, flexWrap: "wrap", alignItems: "center" }}>
        <Botao onClick={salvar} disabled={salvando}>
          {salvando ? "Salvando…" : "Salvar data"}
        </Botao>
        <Botao variante="secundario" style={PEQUENO} onClick={onFechar} disabled={salvando}>
          Cancelar
        </Botao>
      </div>
    </div>
  );
}

/** Confirmacao de uma acao de perigo (arquivar, encerrar), com protecao contra clique duplo. */
function ConfirmarPerigo({
  texto,
  rotulo,
  rotuloSalvando,
  acao,
  onFechar,
}: {
  texto: string;
  rotulo: string;
  rotuloSalvando: string;
  acao: () => Promise<Resultado<null>>;
  onFechar: () => void;
}) {
  const [salvando, setSalvando] = useState(false);
  const [falha, setFalha] = useState<string | null>(null);
  const ocupado = useRef(false);

  async function confirmar() {
    if (ocupado.current) return;
    ocupado.current = true;
    setSalvando(true);
    setFalha(null);
    let r: Resultado<null>;
    try {
      r = await acao();
    } finally {
      ocupado.current = false;
      setSalvando(false);
    }
    if (r.ok) onFechar();
    else setFalha(r.mensagem);
  }

  return (
    <div style={{ display: "grid", gap: 12 }}>
      <p style={{ margin: 0, textWrap: "pretty" }}>{texto}</p>
      <div style={{ display: "flex", gap: 8, flexWrap: "wrap", alignItems: "center" }}>
        <Botao variante="perigo" onClick={confirmar} disabled={salvando}>
          {salvando ? rotuloSalvando : rotulo}
        </Botao>
        <Botao variante="secundario" style={PEQUENO} onClick={onFechar} disabled={salvando}>
          Cancelar
        </Botao>
      </div>
      {falha ? (
        <p role="alert" style={{ margin: 0, color: "var(--alerta)", fontSize: 13 }}>
          {falha}
        </p>
      ) : null}
    </div>
  );
}

function Arquivar({ nome, onArquivar, onFechar }: { nome: string; onArquivar: Props["onArquivar"]; onFechar: () => void }) {
  return (
    <ConfirmarPerigo
      texto={`Arquivar ${nome}? Ela some das listas, perde o acesso ao app e para de receber lembretes. Os dados ficam guardados e dá para reativar depois (Pacientes, filtro Arquivadas).`}
      rotulo="Sim, arquivar"
      rotuloSalvando="Arquivando…"
      acao={onArquivar}
      onFechar={onFechar}
    />
  );
}

/** Excluir de vez: so libera o botao depois de digitar o nome da paciente. */
function Excluir({ nome, onExcluir, onFechar }: { nome: string; onExcluir: () => Promise<Resultado<null>>; onFechar: () => void }) {
  const [digitado, setDigitado] = useState("");
  const [salvando, setSalvando] = useState(false);
  const [falha, setFalha] = useState<string | null>(null);
  const ocupado = useRef(false);
  const igual = digitado.trim().toLocaleLowerCase("pt-BR") === nome.trim().toLocaleLowerCase("pt-BR");
  async function confirmar() {
    if (ocupado.current || !igual) return;
    ocupado.current = true;
    setSalvando(true);
    setFalha(null);
    let r: Resultado<null>;
    try {
      r = await onExcluir();
    } finally {
      ocupado.current = false;
      setSalvando(false);
    }
    if (!r.ok) setFalha(r.mensagem);
  }
  return (
    <div style={{ display: "grid", gap: 12 }}>
      <p style={{ margin: 0, textWrap: "pretty" }}>
        {`Excluir ${nome} de vez? Sai tudo dela: ficha, atendimentos, consultas, plano, respostas, exames, fotos e queixas. Não dá para desfazer. Se ela voltar, dá para cadastrar de novo com o mesmo e-mail, começando do zero.`}
      </p>
      <p style={{ margin: 0, color: "var(--suave)", fontSize: 14, textWrap: "pretty" }}>
        Se a ideia é só tirar das listas e poder trazer de volta com o histórico, use &quot;Arquivar paciente&quot;.
      </p>
      <label className="ed-campo">
        <span>{`Para confirmar, digite o nome: ${nome}`}</span>
        <input value={digitado} onChange={(e) => setDigitado(e.target.value)} autoComplete="off" style={estiloEntrada} disabled={salvando} />
      </label>
      <div style={{ display: "flex", gap: 8, flexWrap: "wrap", alignItems: "center" }}>
        <Botao variante="perigo" onClick={confirmar} disabled={!igual || salvando}>
          {salvando ? "Excluindo…" : "Excluir de vez"}
        </Botao>
        <Botao variante="secundario" style={PEQUENO} onClick={onFechar} disabled={salvando}>
          Cancelar
        </Botao>
      </div>
      {falha ? (
        <p role="alert" style={{ margin: 0, color: "var(--alerta)", fontSize: 13 }}>
          {falha}
        </p>
      ) : null}
    </div>
  );
}

/** Linha minimalista do Resumo: chave liga e desliga o app da paciente. */
function AcessoApp({ liberado, onMudar }: { liberado: boolean; onMudar: (liberado: boolean) => Promise<Resultado<null>> }) {
  const [salvando, setSalvando] = useState(false);
  const [falha, setFalha] = useState<string | null>(null);
  async function mudar(v: boolean) {
    if (salvando) return;
    setSalvando(true);
    setFalha(null);
    let r: Resultado<null>;
    try {
      r = await onMudar(v);
    } finally {
      setSalvando(false);
    }
    if (!r.ok) setFalha(r.mensagem);
  }
  return (
    <div className="acesso-app">
      <label className="ed-evento-chave">
        <input type="checkbox" role="switch" className="ed-chave" checked={liberado} disabled={salvando} onChange={(e) => void mudar(e.target.checked)} />
        <span>
          Acesso ao app: <strong>{liberado ? "liberado" : "bloqueado"}</strong>
        </span>
      </label>
      {falha ? (
        <p role="alert" className="ui-erro" style={{ margin: 0 }}>
          {falha}
        </p>
      ) : null}
    </div>
  );
}

function Reativar({ nome, onReativar, onFechar }: { nome: string; onReativar: () => Promise<Resultado<null>>; onFechar: () => void }) {
  const [salvando, setSalvando] = useState(false);
  const [falha, setFalha] = useState<string | null>(null);
  const ocupado = useRef(false);
  async function confirmar() {
    if (ocupado.current) return;
    ocupado.current = true;
    setSalvando(true);
    setFalha(null);
    let r: Resultado<null>;
    try {
      r = await onReativar();
    } finally {
      ocupado.current = false;
      setSalvando(false);
    }
    if (r.ok) onFechar();
    else setFalha(r.mensagem);
  }
  return (
    <div style={{ display: "grid", gap: 12 }}>
      <p style={{ margin: 0, textWrap: "pretty" }}>{`Reativar ${nome}? Ela volta para as listas e recupera o acesso ao app, com todo o histórico de antes.`}</p>
      <div style={{ display: "flex", gap: 8, flexWrap: "wrap", alignItems: "center" }}>
        <Botao onClick={confirmar} disabled={salvando}>
          {salvando ? "Reativando…" : "Sim, reativar"}
        </Botao>
        <Botao variante="secundario" style={PEQUENO} onClick={onFechar} disabled={salvando}>
          Cancelar
        </Botao>
      </div>
      {falha ? (
        <p role="alert" style={{ margin: 0, color: "var(--alerta)", fontSize: 13 }}>
          {falha}
        </p>
      ) : null}
    </div>
  );
}

function Encerrar({ onEncerrar, onFechar }: { onEncerrar: Props["onEncerrar"]; onFechar: () => void }) {
  return (
    <ConfirmarPerigo
      texto="Encerrar o acompanhamento atual? Ele termina hoje, se o fim previsto ainda não chegou."
      rotulo="Sim, encerrar"
      rotuloSalvando="Encerrando…"
      acao={onEncerrar}
      onFechar={onFechar}
    />
  );
}

type EstadoTipos = { fase: "carregando" } | { fase: "erro" } | { fase: "pronto"; marcados: string[]; opcoes: { id: string; nome: string }[] };

/**
 * Tipos de acompanhamento do atendimento atual (com periodo): so para
 * registrar e filtrar. Fora da edicao, so os marcados aparecem; "Editar" vira
 * chips de liga/desliga. Tambem conserta um Transformar que parou na etapa
 * dos tipos.
 */
function TiposDoAtendimento({
  acompId,
  carregarTipos,
  carregarOpcoes,
  salvar,
}: {
  acompId: string;
  carregarTipos: Props["carregarTiposDoAtendimento"];
  carregarOpcoes: Props["carregarOpcoes"];
  salvar: Props["onDefinirTipos"];
}) {
  const [estado, setEstado] = useState<EstadoTipos>({ fase: "carregando" });
  const [editando, setEditando] = useState(false);
  const [marcados, setMarcados] = useState<string[]>([]);
  const [salvando, setSalvando] = useState(false);
  const [aviso, setAviso] = useState<{ ok: boolean; texto: string } | null>(null);
  const ocupado = useRef(false);
  const botaoEditar = useRef<HTMLButtonElement>(null);
  const primeiroChip = useRef<HTMLButtonElement>(null);
  const focarEditar = useRef(false);

  const ler = useCallback(async () => {
    try {
      const [m, o] = await Promise.all([carregarTipos(acompId), carregarOpcoes()]);
      // Tipo arquivado que ainda esta marcado continua na lista (para poder desmarcar).
      const opcoes = o.tiposAcomp.map((t) => ({ id: t.id, nome: t.nome }));
      for (const id of m) if (!opcoes.some((t) => t.id === id)) opcoes.push({ id, nome: "Tipo arquivado" });
      setEstado({ fase: "pronto", marcados: m, opcoes });
    } catch {
      setEstado({ fase: "erro" });
    }
  }, [carregarTipos, carregarOpcoes, acompId]);

  useEffect(() => {
    // Carga inicial: o estado so muda depois que o banco responde.
    // eslint-disable-next-line react-hooks/set-state-in-effect
    void ler();
  }, [ler]);

  useEffect(() => {
    // Entrar na edicao leva o foco ao primeiro chip; sair devolve ao "Editar".
    if (editando) primeiroChip.current?.focus();
    else if (focarEditar.current) {
      focarEditar.current = false;
      botaoEditar.current?.focus();
    }
  }, [editando]);

  if (estado.fase === "pronto" && !estado.opcoes.length) return null;

  function editar() {
    if (estado.fase !== "pronto") return;
    setMarcados(estado.marcados);
    setAviso(null);
    setEditando(true);
  }

  function sair() {
    focarEditar.current = true;
    setEditando(false);
  }

  async function gravar() {
    if (ocupado.current || estado.fase !== "pronto") return;
    ocupado.current = true;
    setSalvando(true);
    setAviso(null);
    const ordem = estado.opcoes.map((t) => t.id).filter((id) => marcados.includes(id));
    let r: Resultado<null>;
    try {
      r = await salvar(acompId, ordem);
    } catch {
      r = { ok: false, mensagem: "Não consegui guardar os tipos de acompanhamento. Tente de novo." };
    } finally {
      ocupado.current = false;
      setSalvando(false);
    }
    if (r.ok) {
      setEstado({ ...estado, marcados: ordem });
      setAviso({ ok: true, texto: "Tipos salvos." });
      sair();
    } else setAviso({ ok: false, texto: r.mensagem });
  }

  const nomes = estado.fase === "pronto" ? estado.opcoes.filter((t) => estado.marcados.includes(t.id)) : [];
  return (
    <div>
      <dt>Tipos de acompanhamento</dt>
      <dd>
        {estado.fase === "carregando" ? <span className="atend-suave">carregando…</span> : null}
        {estado.fase === "erro" ? (
          <>
            <span role="alert" style={{ color: "var(--alerta)" }}>
              Não consegui carregar os tipos de acompanhamento.
            </span>
            <button type="button" className="atend-link" onClick={() => void ler()}>
              Tentar de novo
            </button>
          </>
        ) : null}
        {estado.fase === "pronto" && !editando ? (
          <>
            {nomes.length ? (
              <span className="atend-chips">
                {nomes.map((t) => (
                  <span key={t.id} className="atend-pilula">
                    {t.nome}
                  </span>
                ))}
              </span>
            ) : (
              <span className="atend-suave">nenhum</span>
            )}
            <BotaoIcone ref={botaoEditar} icone={Pencil} rotulo="Editar tipos de acompanhamento" dica="Editar" onClick={editar} />
            <span role="status" className="atend-suave" style={{ fontSize: 13 }}>
              {aviso?.ok ? aviso.texto : ""}
            </span>
          </>
        ) : null}
        {estado.fase === "pronto" && editando ? (
          <div style={{ display: "grid", gap: 10, width: "100%" }}>
            <div role="group" aria-label="Tipos de acompanhamento" className="atend-chips">
              {estado.opcoes.map((t, i) => {
                const ligado = marcados.includes(t.id);
                return (
                  <button
                    key={t.id}
                    ref={i === 0 ? primeiroChip : undefined}
                    type="button"
                    className="atend-chip"
                    aria-pressed={ligado}
                    disabled={salvando}
                    onClick={() => {
                      setAviso(null);
                      setMarcados((xs) => (ligado ? xs.filter((x) => x !== t.id) : [...xs, t.id]));
                    }}
                  >
                    {ligado ? <Check size={14} aria-hidden="true" /> : null}
                    {t.nome}
                  </button>
                );
              })}
            </div>
            {aviso && !aviso.ok ? (
              <p role="alert" style={{ margin: 0, color: "var(--alerta)", fontSize: 13 }}>
                {aviso.texto}
              </p>
            ) : null}
            <div style={{ display: "flex", gap: 8, flexWrap: "wrap", alignItems: "center" }}>
              <Botao style={PEQUENO} onClick={() => void gravar()} disabled={salvando}>
                {salvando ? "Salvando…" : "Salvar"}
              </Botao>
              <Botao variante="secundario" style={PEQUENO} onClick={sair} disabled={salvando}>
                Cancelar
              </Botao>
            </div>
          </div>
        ) : null}
      </dd>
    </div>
  );
}

/** Frases da mudanca de plano para o Resumo (vazio enquanto carrega ou se falhar). */
function useMudancasPlano(acompId: string | null, desde: string | null, carregar: Props["carregarMudancasPlano"]): string[] {
  const [frases, setFrases] = useState<{ chave: string; frases: string[] } | null>(null);
  const chave = `${acompId ?? ""}|${desde ?? ""}`;
  useEffect(() => {
    if (!acompId || !carregar) return;
    let vivo = true;
    carregar(acompId, desde).then(
      (f) => vivo && setFrases({ chave, frases: f }),
      () => vivo && setFrases({ chave, frases: [] }),
    );
    return () => {
      vivo = false;
    };
  }, [acompId, desde, carregar, chave]);
  return frases?.chave === chave ? frases.frases : [];
}
