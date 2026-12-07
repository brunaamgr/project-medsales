"use client";

import Link from "next/link";
import { useCallback, useEffect, useRef, useState } from "react";
import type { SupabaseClient } from "@supabase/supabase-js";
import { AnamneseDaDoutora } from "@/componentes/formularios/AnamneseDaDoutora";
import { Botao } from "@/componentes/ui/Botao";
import { BotaoPrincipal } from "@/componentes/ui/BotaoPrincipal";
import { Campo } from "@/componentes/ui/Campo";
import { Cartao } from "@/componentes/ui/Cartao";
import { Pilula } from "@/componentes/ui/Pilula";
import { Select } from "@/componentes/ui/Select";
import { carregarOpcoesAtendimento, carregarVersaoPublicada, temPerguntas } from "@/lib/dados/anamnese";
import type { TipoAtendimento } from "@/lib/dados/catalogos";
import { novaChave } from "@/lib/dados/consulta";
import { listarModelos, salvarModelo, type Modelo } from "@/lib/dados/modelos";
import { normalizarAnamnese, normalizarFormulario, queixasLigadasNa } from "@/lib/dados/modelos-form";
import {
  carregarBaseNovoAtendimento,
  ETAPAS,
  etapaFeita,
  executarNovoAtendimento,
  linhaDoItem,
  validarNovoAtendimento,
  type BaseNovoAtendimento,
  type DadosCadastrais,
  type ErrosNovoAtendimento,
  type EtapaNovoAtendimento,
  type LinhaAgendamento,
  type LinhaPlano,
  type LinhaQueixa,
  type NovoAtendimentoValido,
  type ProgressoNovoAtendimento,
  type ResultadoNovoAtendimento,
} from "@/lib/dados/novo-atendimento";
import { gerarConvite, inicioDaRenovacao, type Duracao, type EntradaPeriodo } from "@/lib/dados/paciente";
import { prefillRenovacao } from "@/lib/formularios/mesclar";
import type { Formulario as TFormulario, Respostas } from "@/lib/formularios/tipos";
import { hojeSP } from "@/lib/nutri/datas";
import { CartaoConvite } from "./CartaoConvite";
import { estiloEntrada } from "./estilos";
import { CartaoAgendamentos, CartaoQueixas, TiposEtiquetas } from "./NovoAtendimentoListas";
import { PlanoInicial } from "./NovoAtendimentoPlano";
import { textoDoPeriodo } from "./LinhaDoTempo";
import { AJUDA_CONSULTA, AvisoConfig, SEM_FORMULARIO, useOpcoesAtendimento } from "./SeletorTipo";
import { CampoData } from "@/componentes/ui/CampoData";

type Props = {
  sb: SupabaseClient;
  /** Paciente ja cadastrada ("Novo atendimento" da ficha); null = cadastrar paciente nova. */
  pacienteId: string | null;
  hoje?: string;
  /** Quem esta usando o painel (autora da observacao e da anamnese). */
  operadora?: () => string | null;
  /** Paciente nova vinda da agenda: o nome ja chega preenchido. */
  nomeInicial?: string;
};

type Carga = { fase: "carregando" } | { fase: "erro" } | { fase: "nao-achou" } | { fase: "pronto"; base: BaseNovoAtendimento | null };

/**
 * Pagina unica do novo atendimento (no estilo do "Novo programa" da
 * Mychelle). Serve para cadastrar a paciente nova e para o "Novo
 * atendimento" de quem ja e paciente (com o plano, os tipos e a anamnese do
 * atendimento anterior ja preenchidos, para conferir).
 */
export function NovoAtendimento({ sb, pacienteId, hoje: hojeProp, operadora, nomeInicial }: Props) {
  const [hoje] = useState(() => hojeProp ?? hojeSP());
  const [carga, setCarga] = useState<Carga>(pacienteId ? { fase: "carregando" } : { fase: "pronto", base: null });

  const ler = useCallback(async () => {
    if (!pacienteId) return;
    setCarga({ fase: "carregando" });
    try {
      const base = await carregarBaseNovoAtendimento(sb, pacienteId, hoje);
      setCarga(base ? { fase: "pronto", base } : { fase: "nao-achou" });
    } catch {
      setCarga({ fase: "erro" });
    }
  }, [sb, pacienteId, hoje]);

  useEffect(() => {
    // Carga inicial: o estado so muda depois que o banco responde.
    // eslint-disable-next-line react-hooks/set-state-in-effect
    void ler();
  }, [ler]);

  if (carga.fase === "carregando") return <p style={{ color: "var(--suave)" }}>Carregando a paciente…</p>;
  if (carga.fase !== "pronto") {
    return (
      <Cartao className="na-cartao">
        <h1 className="na-h1">{carga.fase === "nao-achou" ? "Paciente não encontrada" : "Não consegui carregar a paciente"}</h1>
        {carga.fase === "erro" ? (
          <div>
            <Botao variante="secundario" onClick={() => void ler()}>
              Tentar de novo
            </Botao>
          </div>
        ) : (
          <p className="na-lead">
            <Link href="/painel/pacientes" style={{ color: "var(--marca)" }}>
              Voltar para a lista
            </Link>
          </p>
        )}
      </Cartao>
    );
  }
  return <Pagina sb={sb} pacienteId={pacienteId} base={carga.base} hoje={hoje} operadora={operadora} nomeInicial={nomeInicial} />;
}

const ROTULO_ETAPA: Record<EtapaNovoAtendimento, string> = {
  paciente: "Cadastro da paciente",
  atendimento: "Atendimento",
  fotos: "Anamnese e formulário da paciente",
  anamnese: "Respostas da anamnese",
  plano: "Plano",
  tipos: "Tipos de acompanhamento",
  agendamentos: "Próximas consultas e tecnologias",
  queixas: "Queixas principais",
  anotacao: "Observação clínica",
  convite: "Link de acesso",
};

const AVISO_REGISTRAR_CONSULTA = 'Ela está em acompanhamento agora. Para uma consulta dentro dele, use "Iniciar nova consulta" na seção Consultas.';
const soPeriodo = (t: TipoAtendimento) => t.duracao === "periodo";
const SEM_ERROS: ErrosNovoAtendimento = { campos: {}, respostas: {} };

type EstadoVersao = { fase: "carregando" } | { fase: "erro" } | { fase: "sem-versao" } | { fase: "pronto"; versaoId: string; form: unknown };

/** Ultima versao publicada de cada modelo escolhido (fica guardada: trocar e voltar nao le de novo). */
function useVersao(sb: SupabaseClient, especie: "anamnese" | "formulario", modeloId: string) {
  const [cache, setCache] = useState<Record<string, EstadoVersao>>({});
  const atual = modeloId ? cache[modeloId] : undefined;
  useEffect(() => {
    if (!modeloId || atual) return;
    let vivo = true;
    carregarVersaoPublicada(sb, especie, modeloId).then(
      (v) => vivo && setCache((c) => ({ ...c, [modeloId]: v ? { fase: "pronto", versaoId: v.versaoId, form: v.form } : { fase: "sem-versao" } })),
      () => vivo && setCache((c) => ({ ...c, [modeloId]: { fase: "erro" } })),
    );
    return () => {
      vivo = false;
    };
  }, [sb, especie, modeloId, atual]);
  const repetir = useCallback(() => {
    setCache((c) => {
      const n = { ...c };
      delete n[modeloId];
      return n;
    });
  }, [modeloId]);
  return { estado: modeloId ? (atual ?? { fase: "carregando" as const }) : null, repetir };
}

function Pagina({
  sb,
  pacienteId,
  base,
  hoje,
  operadora,
  nomeInicial,
}: {
  sb: SupabaseClient;
  pacienteId: string | null;
  base: BaseNovoAtendimento | null;
  hoje: string;
  operadora?: () => string | null;
  nomeInicial?: string;
}) {
  const ficha = base?.ficha ?? null;
  // Em acompanhamento agora (ativo, ja comecou e nao venceu): a consulta e registrada dentro dele.
  const emAcompanhamento = !!ficha?.linhaDoTempo.some((a) => a.situacao === "vigente" && a.modalidade !== "consulta");
  const lerOpcoes = useCallback(() => carregarOpcoesAtendimento(sb), [sb]);
  const menus = useOpcoesAtendimento(lerOpcoes, emAcompanhamento ? soPeriodo : undefined);
  const opcoes = menus.estado.fase === "pronto" ? menus.estado.opcoes : null;
  const consulta = menus.modalidade === "consulta";

  const [cadastro, setCadastro] = useState<DadosCadastrais>(() => ({ nome: pacienteId ? "" : (nomeInicial ?? ""), email: "", whatsapp: "", nascimento: "" }));
  const [periodo, setPeriodo] = useState<EntradaPeriodo>(() => ({ inicio: ficha ? inicioDaRenovacao(ficha.vigente?.fim ?? null, hoje) : hoje, duracao: "3", fim: "" }));
  const [dataConsulta, setDataConsulta] = useState(hoje);
  const [tipos, setTipos] = useState<string[]>(() => base?.tiposAnteriores ?? []);
  const [respostasPorModelo, setRespostasPorModelo] = useState<Record<string, Respostas>>({});
  const [plano, setPlano] = useState<LinhaPlano[]>(() => (base?.planoAnterior ?? []).map(linhaDoItem));
  // Observacao clinica saiu da tela (pedido da clinica): vai vazia e nada e gravado.
  const observacao = "";
  const [agendamentos, setAgendamentos] = useState<LinhaAgendamento[]>([]);
  const [queixas, setQueixas] = useState<LinhaQueixa[]>([]);

  const [idObservacao] = useState(() => novaChave());
  const [modelos, setModelos] = useState<Modelo[]>([]);

  const [erros, setErros] = useState<ErrosNovoAtendimento>(SEM_ERROS);
  const [tentativa, setTentativa] = useState(0);
  const [salvando, setSalvando] = useState(false);
  const [progresso, setProgresso] = useState<ProgressoNovoAtendimento>({});
  const [falha, setFalha] = useState<ResultadoNovoAtendimento["falha"] | null>(null);
  const [validos, setValidos] = useState<NovoAtendimentoValido | null>(null);
  const ocupado = useRef(false);
  const formRef = useRef<HTMLFormElement>(null);

  const anamnese = useVersao(sb, "anamnese", menus.escolhas.anamneseId);
  const semFormulario = menus.escolhas.formularioId === SEM_FORMULARIO;
  const formulario = useVersao(sb, "formulario", semFormulario ? "" : menus.escolhas.formularioId);
  const formAnamnese: TFormulario | null = anamnese.estado?.fase === "pronto" ? normalizarAnamnese(anamnese.estado.form) : null;
  const abas = formulario.estado?.fase === "pronto" ? normalizarFormulario(formulario.estado.form).abas.map((a) => ({ id: a.id, titulo: a.titulo || a.id })) : null;

  useEffect(() => {
    let vivo = true;
    listarModelos(sb).then(
      (m) => vivo && setModelos(m),
      () => undefined,
    );
    return () => {
      vivo = false;
    };
  }, [sb]);

  // Depois de "Criar atendimento" com erros: abre a secao e foca o primeiro campo com problema.
  useEffect(() => {
    if (!tentativa) return;
    const el = formRef.current?.querySelector<HTMLElement>('[aria-invalid="true"]');
    if (!el) return;
    let pai = el.parentElement;
    while (pai) {
      if (pai instanceof HTMLDetailsElement) pai.open = true;
      pai = pai.parentElement;
    }
    el.focus();
  }, [tentativa]);

  const respostas: Respostas =
    respostasPorModelo[menus.escolhas.anamneseId] ?? (formAnamnese ? prefillRenovacao(formAnamnese, base?.respostasAnteriores ?? {}) : {});
  const tiposValidos = tipos.filter((t) => opcoes?.tiposAcomp.some((o) => o.id === t));

  async function rodar(v: NovoAtendimentoValido, anterior: ProgressoNovoAtendimento) {
    if (ocupado.current) return;
    ocupado.current = true;
    setSalvando(true);
    setFalha(null);
    let r: ResultadoNovoAtendimento;
    try {
      r = await executarNovoAtendimento(sb, v, pacienteId, anterior, operadora?.() ?? null);
    } catch {
      const etapa = ETAPAS.find((e) => !etapaFeita(e, anterior, v)) ?? "atendimento";
      r = { progresso: anterior, falha: { etapa, mensagem: "Não consegui salvar. Confira a internet e tente de novo." } };
    } finally {
      ocupado.current = false;
      setSalvando(false);
    }
    setProgresso(r.progresso);
    setFalha(r.falha ?? null);
  }

  async function enviar(e: React.FormEvent) {
    e.preventDefault();
    if (ocupado.current || menus.bloqueado) return;
    const r = validarNovoAtendimento(
      {
        cadastro: pacienteId ? null : cadastro,
        existentes: ficha?.linhaDoTempo ?? [],
        ...periodo,
        dataConsulta,
        ...menus.escolhas,
        modalidade: menus.modalidade,
        anamnese: formAnamnese && anamnese.estado?.fase === "pronto" ? { versaoId: anamnese.estado.versaoId, form: formAnamnese } : null,
        formulario: abas && formulario.estado?.fase === "pronto" ? { versaoId: formulario.estado.versaoId, abas: abas.map((a) => a.id) } : null,
        tiposAcomp: tiposValidos,
        respostas,
        plano,
        observacao,
        agendamentos,
        queixas,
      },
      idObservacao,
      hoje,
    );
    if (!r.ok) {
      setErros(r.erros);
      setTentativa((n) => n + 1);
      return;
    }
    setErros(SEM_ERROS);
    setValidos(r.valores);
    await rodar(r.valores, {});
  }

  const criado = progresso.pacienteId !== undefined || progresso.acompanhamentoId !== undefined;
  if (criado && validos) {
    return (
      <Resultado
        sb={sb}
        valores={validos}
        pacienteId={pacienteId ?? progresso.pacienteId!}
        nome={ficha?.paciente.nome ?? validos.cadastro?.nome ?? ""}
        whatsapp={ficha?.paciente.whatsapp ?? validos.cadastro?.whatsapp ?? null}
        nova={!pacienteId}
        progresso={progresso}
        falha={falha}
        salvando={salvando}
        onRepetir={() => void rodar(validos, progresso)}
      />
    );
  }

  const c = erros.campos;
  const erroCampo = (k: string) =>
    c[k] ? { "aria-invalid": true as const, "aria-describedby": `na-erro-${k}` } : {};
  const mudarCad = (k: keyof DadosCadastrais, v: string) => setCadastro((x) => ({ ...x, [k]: v }));
  const voltar = pacienteId ? `/painel/pacientes/${pacienteId}` : "/painel/pacientes";

  return (
    <form ref={formRef} onSubmit={enviar} noValidate className="na-pagina">
      <div className="na-cabeca">
        <h1 className="na-h1">{pacienteId ? "Primeira consulta" : "Cadastrar paciente"}</h1>
        <p className="na-lead">
          Você preenche o que sabe agora: atendimento, anamnese, plano e próximos passos. A paciente vê só o plano, as abas do formulário e as próximas consultas.
        </p>
      </div>
      <fieldset disabled={salvando} className="na-campos">
        <legend className="so-leitor">{pacienteId ? "Primeira consulta" : "Cadastrar paciente"}</legend>

        {ficha ? (
          <Cartao className="na-cartao">
            <section aria-labelledby="na-titulo-paciente" className="na-cartao-corpo">
              <div className="na-resumo-topo">
                <h2 id="na-titulo-paciente" className="na-titulo">
                  {ficha.paciente.nome}
                </h2>
                {ficha.contaAtiva ? <Pilula tom="ok">conta ativa</Pilula> : <Pilula tom="atencao">convite pendente</Pilula>}
              </div>
              <dl className="na-resumo">
                <div>
                  <dt>E-mail</dt>
                  <dd>{ficha.paciente.email}</dd>
                </div>
                <div>
                  <dt>WhatsApp</dt>
                  <dd>{ficha.paciente.whatsapp ?? "não informado"}</dd>
                </div>
                <div>
                  <dt>Atendimento atual</dt>
                  <dd>{ficha.atual ? textoDoPeriodo(ficha.atual) : "nenhum em andamento"}</dd>
                </div>
              </dl>
            </section>
          </Cartao>
        ) : (
          <Cartao className="na-cartao">
            <section aria-labelledby="na-titulo-dados" className="na-cartao-corpo">
              <h2 id="na-titulo-dados" className="na-titulo">
                Dados cadastrais
              </h2>
              <div className="na-grade na-grade-2">
                <Campo rotulo="Nome completo" erro={c.nome} idErro="na-erro-nome">
                  <input value={cadastro.nome} onChange={(e) => mudarCad("nome", e.target.value)} autoComplete="off" style={estiloEntrada} {...erroCampo("nome")} />
                </Campo>
                <Campo rotulo="E-mail" erro={c.email} idErro="na-erro-email" dica="O convite e o acesso dela usam este e-mail.">
                  <input type="email" value={cadastro.email} onChange={(e) => mudarCad("email", e.target.value)} autoComplete="off" style={estiloEntrada} {...erroCampo("email")} />
                </Campo>
                <Campo rotulo="WhatsApp" erro={c.whatsapp} idErro="na-erro-whatsapp" dica="Com DDD. Pode digitar com parênteses e traço.">
                  <input type="tel" inputMode="tel" value={cadastro.whatsapp} onChange={(e) => mudarCad("whatsapp", e.target.value)} autoComplete="off" style={estiloEntrada} {...erroCampo("whatsapp")} />
                </Campo>
                <Campo rotulo="Data de nascimento" erro={c.nascimento} idErro="na-erro-nascimento">
                  <CampoData value={cadastro.nascimento} onChange={(e) => mudarCad("nascimento", e.target.value)} style={estiloEntrada} {...erroCampo("nascimento")} />
                </Campo>
              </div>
            </section>
          </Cartao>
        )}

        <Cartao className="na-cartao">
          <section aria-labelledby="na-titulo-atendimento" className="na-cartao-corpo">
            <h2 id="na-titulo-atendimento" className="na-titulo">
              Atendimento
            </h2>
            {menus.estado.fase === "erro" ? (
              <div role="alert" className="na-cartao-corpo">
                <p className="ui-erro">Não consegui carregar os tipos, as anamneses e os formulários da clínica.</p>
                <div>
                  <Botao variante="secundario" onClick={() => void menus.recarregar()}>
                    Tentar de novo
                  </Botao>
                </div>
              </div>
            ) : (
              <>
                <div className="na-grade">
                  <Campo rotulo="Tipo de atendimento" erro={c.tipoAtendimentoId} idErro="na-erro-tipoAtendimentoId">
                    <Select
                      value={menus.escolhas.tipoAtendimentoId}
                      onChange={(e) => menus.escolher("tipoAtendimentoId", e.target.value)}
                      disabled={!menus.tipos.length}
                      aria-describedby={["na-ajuda-tipo", c.tipoAtendimentoId ? "na-erro-tipoAtendimentoId" : null].filter(Boolean).join(" ")}
                      aria-invalid={c.tipoAtendimentoId ? true : undefined}
                    >
                      {menus.estado.fase === "carregando" ? <option value="">Carregando…</option> : null}
                      {menus.tipos.map((t) => (
                        <option key={t.id} value={t.id}>
                          {t.nome}
                        </option>
                      ))}
                    </Select>
                  </Campo>
                  {consulta ? (
                    <Campo rotulo="Data da consulta" erro={c.dataConsulta} idErro="na-erro-dataConsulta">
                      <CampoData value={dataConsulta} onChange={(e) => setDataConsulta(e.target.value)} style={estiloEntrada} {...erroCampo("dataConsulta")} />
                    </Campo>
                  ) : (
                    <>
                      <Campo rotulo="Início" erro={c.inicio} idErro="na-erro-inicio">
                        <CampoData value={periodo.inicio} onChange={(e) => setPeriodo((p) => ({ ...p, inicio: e.target.value }))} style={estiloEntrada} {...erroCampo("inicio")} />
                      </Campo>
                      <Campo rotulo="Duração">
                        <Select value={periodo.duracao} onChange={(e) => setPeriodo((p) => ({ ...p, duracao: e.target.value as Duracao }))}>
                          <option value="3">3 meses</option>
                          <option value="6">6 meses</option>
                          <option value="9">9 meses</option>
                          <option value="12">12 meses</option>
                          <option value="manual">Escolher a data de término</option>
                        </Select>
                      </Campo>
                      {periodo.duracao === "manual" ? (
                        <Campo rotulo="Término" erro={c.fim} idErro="na-erro-fim">
                          <CampoData value={periodo.fim} onChange={(e) => setPeriodo((p) => ({ ...p, fim: e.target.value }))} style={estiloEntrada} {...erroCampo("fim")} />
                        </Campo>
                      ) : null}
                    </>
                  )}
                </div>
                <p id="na-ajuda-tipo" className="ui-dica">
                  {[
                    consulta ? AJUDA_CONSULTA : pacienteId ? "O atendimento atual continua até o fim dele. O novo começa na data escolhida." : null,
                    emAcompanhamento ? AVISO_REGISTRAR_CONSULTA : null,
                  ]
                    .filter(Boolean)
                    .join(" ") || "Um dia: só a data. Com período: início e duração."}
                </p>
                {opcoes && !menus.tipos.length ? (
                  <AvisoConfig texto="Crie um tipo de atendimento para continuar." secao="tipos-atendimento" rotulo="Abrir Tipos de atendimento" />
                ) : null}
                {!consulta && opcoes ? <TiposEtiquetas opcoes={opcoes.tiposAcomp} marcados={tiposValidos} onChange={setTipos} /> : null}
                <div className="ui-faixa na-grade">
                  <div className="ui-campo">
                    <Campo rotulo="Anamnese" erro={c.anamneseId} idErro="na-erro-anamneseId" dica="Perguntas que a doutora preenche. A paciente não vê.">
                      <Select
                        value={menus.escolhas.anamneseId}
                        onChange={(e) => menus.escolher("anamneseId", e.target.value)}
                        disabled={!opcoes?.anamneses.length}
                        {...erroCampo("anamneseId")}
                      >
                        {!opcoes ? <option value="">Carregando…</option> : null}
                        {(opcoes?.anamneses ?? []).map((a) => (
                          <option key={a.id} value={a.id}>
                            {a.nome}
                          </option>
                        ))}
                      </Select>
                    </Campo>
                    {opcoes && !opcoes.anamneses.length ? <AvisoConfig texto="Publique uma anamnese para continuar." secao="anamneses" rotulo="Abrir Anamneses" /> : null}
                  </div>
                  <div className="ui-campo">
                    <Campo
                      rotulo="Formulário da paciente"
                      erro={c.formularioId}
                      idErro="na-erro-formularioId"
                      dica={semFormulario ? "Sem formulário: no app ela vê só o plano. Dá para escolher um depois, na ficha (Trocar formulário)." : "Define as abas que a paciente vê no app."}
                    >
                      <Select value={menus.escolhas.formularioId} onChange={(e) => menus.escolher("formularioId", e.target.value)} disabled={!opcoes} {...erroCampo("formularioId")}>
                        {!opcoes ? <option value="">Carregando…</option> : null}
                        {(opcoes?.formularios ?? []).map((f) => (
                          <option key={f.id} value={f.id}>
                            {f.nome}
                          </option>
                        ))}
                        {opcoes ? <option value={SEM_FORMULARIO}>Sem formulário</option> : null}
                      </Select>
                    </Campo>
                    {opcoes && !opcoes.formularios.length && !semFormulario ? (
                      <AvisoConfig texto="Publique um formulário da paciente para continuar." secao="formularios" rotulo="Abrir Formulários da paciente" />
                    ) : null}
                  </div>
                </div>
              </>
            )}
          </section>
        </Cartao>

        <Cartao className="na-cartao">
          <section aria-labelledby="na-titulo-anamnese" className="na-cartao-corpo">
            <div>
              <h2 id="na-titulo-anamnese" className="na-titulo">
                Anamnese da doutora
              </h2>
              <p className="na-lead">
                Só a equipe vê. {base && Object.keys(base.respostasAnteriores).length ? "Já vem com as respostas do atendimento anterior que ainda servem, para conferir." : ""}
              </p>
            </div>
            <EstadoModelo estado={anamnese.estado} repetir={anamnese.repetir} nome="a anamnese" />
            {formAnamnese ? (
              <AnamneseDaDoutora
                key={menus.escolhas.anamneseId}
                form={formAnamnese}
                valor={respostas}
                onChange={(novo) => setRespostasPorModelo((m) => ({ ...m, [menus.escolhas.anamneseId]: novo }))}
                erros={erros.respostas}
                recolhivel
              />
            ) : null}
          </section>
        </Cartao>

        <PlanoInicial
          linhas={plano}
          onChange={setPlano}
          abas={abas}
          modelos={modelos}
          erros={c}
          salvarProtocolo={async (nome, itens) => {
            const r = await salvarModelo(sb, nome, itens);
            if (r.ok) listarModelos(sb).then(setModelos, () => undefined);
            return r;
          }}
        />

        <CartaoAgendamentos tipo="consulta" linhas={agendamentos} onChange={setAgendamentos} erros={c} />
        <CartaoAgendamentos tipo="tecnologia" linhas={agendamentos} onChange={setAgendamentos} erros={c} />
        {/* Principais queixas: so quando a anamnese escolhida as tem ligadas. */}
        {queixasLigadasNa(anamnese.estado?.fase === "pronto" ? anamnese.estado.form : null) ? <CartaoQueixas linhas={queixas} onChange={setQueixas} existentes={base?.queixasAtivas ?? []} erros={c} /> : null}
      </fieldset>

      {Object.keys(c).length || Object.keys(erros.respostas).length ? (
        <p role="alert" className="ui-erro">
          Confira os campos marcados.
        </p>
      ) : null}
      {falha ? (
        <p role="alert" className="ui-erro">
          {falha.mensagem}
        </p>
      ) : null}
      <div className="ui-acoes">
        <Link href={voltar} className="ui-botao secundario na-cancelar">
          Cancelar
        </Link>
        <BotaoPrincipal type="submit" disabled={salvando || menus.bloqueado}>
          {salvando ? "Salvando…" : "Criar atendimento"}
        </BotaoPrincipal>
      </div>
    </form>
  );
}

function EstadoModelo({ estado, repetir, nome }: { estado: EstadoVersao | null; repetir: () => void; nome: string }) {
  if (!estado || estado.fase === "pronto") return null;
  if (estado.fase === "carregando") return <p className="ui-vazio">Carregando {nome}…</p>;
  if (estado.fase === "sem-versao") return <p className="ui-erro">Este modelo não tem versão publicada.</p>;
  return (
    <div role="alert" className="na-cartao-corpo">
      <p className="ui-erro">Não consegui carregar {nome}.</p>
      <div>
        <Botao variante="secundario" onClick={repetir}>
          Tentar de novo
        </Botao>
      </div>
    </div>
  );
}

/** Depois de criar: o que foi feito, o que faltou (com "Tentar de novo") e o link da paciente nova. */
function Resultado({
  sb,
  valores,
  pacienteId,
  nome,
  whatsapp,
  nova,
  progresso,
  falha,
  salvando,
  onRepetir,
}: {
  sb: SupabaseClient;
  valores: NovoAtendimentoValido;
  pacienteId: string;
  nome: string;
  whatsapp: string | null;
  nova: boolean;
  progresso: ProgressoNovoAtendimento;
  falha: ResultadoNovoAtendimento["falha"] | null;
  salvando: boolean;
  onRepetir: () => void;
}) {
  const etapas = ETAPAS.filter((e) => nova || (e !== "paciente" && e !== "convite"));
  const concluido = !falha && etapas.every((e) => etapaFeita(e, progresso, valores));
  const titulo = concluido ? (nova ? `${nome} foi cadastrada` : "Atendimento criado") : `Atendimento de ${nome} incompleto`;
  const rotulo = (e: EtapaNovoAtendimento) => (e === "atendimento" && valores.modalidade === "consulta" ? "Consulta" : ROTULO_ETAPA[e]);
  return (
    <div className="na-pagina">
      <Cartao className="na-cartao">
        <section aria-labelledby="na-titulo-resultado" className="na-cartao-corpo">
          <h1 id="na-titulo-resultado" className="na-h1">
            {titulo}
          </h1>
          <ul className="na-etapas">
            {etapas.map((e) => (
              <li key={e}>
                {rotulo(e)}: {etapaFeita(e, progresso, valores) ? "feito" : "pendente"}
              </li>
            ))}
          </ul>
          {falha ? (
            <>
              <p role="alert" className="ui-erro">
                Faltou: {ROTULO_ETAPA[falha.etapa].toLowerCase()}. {falha.mensagem}
              </p>
              {falha.etapa === "atendimento" ? (
                <p className="na-lead">
                  {nova ? "A paciente já está cadastrada. " : ""}Se tentar de novo não resolver, abra a ficha de {nome} e use &quot;Novo
                  atendimento&quot; para criar o atendimento de lá.
                </p>
              ) : null}
              <div>
                <Botao onClick={onRepetir} disabled={salvando}>
                  {salvando ? "Tentando…" : "Tentar de novo"}
                </Botao>
              </div>
            </>
          ) : null}
          <p className="na-lead">
            <Link href={`/painel/pacientes/${pacienteId}`} style={{ color: "var(--marca)" }}>
              Abrir a ficha de {nome}
            </Link>
          </p>
        </section>
      </Cartao>
      {nova && progresso.token ? (
        <CartaoConvite nome={nome} whatsapp={whatsapp} token={progresso.token} onGerar={() => gerarConvite(sb, pacienteId)} />
      ) : null}
    </div>
  );
}
