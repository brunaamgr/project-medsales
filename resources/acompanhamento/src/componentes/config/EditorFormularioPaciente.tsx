"use client";

import { useEffect, useMemo, useRef, useState } from "react";
import type { SupabaseClient } from "@supabase/supabase-js";
import { ChevronLeft, ChevronRight, GripVertical, Trash2 } from "lucide-react";
import { classes } from "@/componentes/ui/classes";
import { Botao } from "@/componentes/ui/Botao";
import { Cartao } from "@/componentes/ui/Cartao";
import { Select } from "@/componentes/ui/Select";
import { estiloEntrada } from "@/componentes/painel/estilos";
import type { ModeloResumo } from "@/lib/dados/modelos-form";
import { adicionarAba, adicionarBloco, EXPLICA_BLOCO, formDaAba, idsAbasPublicadas, removerAba, renomearAba, ROTULOS_BLOCO, travasDaAba, umaSecao } from "@/lib/formularios/editor";
import { abaDeRotinas, comPerguntasDeRotinas, ehAbaDeRotinas, TITULO_ROTINAS } from "@/lib/formularios/rotinas";
import { abaDeEvento, configDoEvento, configurarEvento, ehEventoSimples, ROTULO_TEXTO_EVENTO, type ConfigEvento, type RespostaEvento } from "@/lib/formularios/evento";
import { BLOCOS, TIPOS_ANEXO, TIPOS_CAMPO, type Aba, type Bloco, type FormularioAbas } from "@/lib/formularios/tipos";
import { adicionarAnexo, configDoAnexo, configurarAnexo, novoCampo, ROTULOS_TIPO_ANEXO, type CampoNumero, type ConfigAnexo } from "@/lib/formularios/anexo";
import { BotaoIcone } from "@/componentes/ui/BotaoIcone";
import { EditorRascunho, type PropsMiolo } from "./EditorRascunho";
import { EditorSecao } from "./EditorSecao";
import { MenuUnidade } from "./MenuUnidade";
import { PreviaCelular } from "./PreviaCelular";
import { useFocoPergunta } from "./focoPergunta";

const botaoPeq = { padding: "8px 14px", minHeight: 40, fontSize: 14 } as const;
const novaOpcaoId = () => "op-" + Math.random().toString(36).slice(2, 9);

type Parte = "rotinas" | "eventos" | "anexos";
const PARTES: { id: Parte; rotulo: string }[] = [
  { id: "rotinas", rotulo: "Condutas" },
  { id: "eventos", rotulo: "Eventos" },
  { id: "anexos", rotulo: "Anexos" },
];

/**
 * Editor de um formulario da paciente, sempre nas mesmas tres partes:
 * Rotinas (fixas do formulario; as de cada paciente vem do plano dela), Eventos
 * (nome, data ou data e hora e, se quiser, um texto) e Anexos (o que ela envia quando precisar: antes e
 * depois, exames, peso e medidas). Cada parte so muda no que tem dentro.
 */
export function EditorFormularioPaciente({
  sb,
  modelo,
  onVoltar,
  onErroAoSair,
}: {
  sb: SupabaseClient;
  modelo: ModeloResumo;
  onVoltar: (aviso?: string) => void;
  onErroAoSair?: (mensagem: string) => void;
}) {
  return (
    <EditorRascunho sb={sb} especie="formulario" modelo={modelo} rotuloVoltar="Voltar aos formulários" onVoltar={onVoltar} onErroAoSair={onErroAoSair} Miolo={MioloFormulario} />
  );
}

function MioloFormulario({ form, publicadas, ocupado, onForm: gravar }: PropsMiolo<"formulario">) {
  // Sem boas-vindas e sem as rotinas antigas (categoria, detalhe...): a primeira mudanca ja grava sem elas.
  const onForm = (f: FormularioAbas) => {
    const { boas_vindas: _bv, rotinas: _r, ...sem } = f;
    void _bv;
    void _r;
    gravar(sem);
  };
  const eventos = form.abas.filter((a) => !a.bloco && !a.anexo && !ehAbaDeRotinas(a));
  // O que nao e evento (rotinas e anexos) fica depois dos eventos, na mesma ordem, quando eles mudam.
  const outras = form.abas.filter((a) => !eventos.includes(a));
  const anexos = form.abas.filter((a) => a.bloco);
  const meusAnexos = form.abas.filter((a) => a.anexo);
  const [parte, setParte] = useState<Parte>("eventos");
  const [abertas, setAbertas] = useState<Set<string>>(new Set());

  const reservadas = useMemo(() => idsAbasPublicadas(publicadas), [publicadas]);
  // Parte Rotinas: perguntas (titulo e tipo de resposta) que ela responde todo dia.
  const abaRotinas = abaDeRotinas(form);
  const travasRotinas = useMemo(() => travasDaAba(publicadas, abaRotinas?.id ?? ""), [publicadas, abaRotinas?.id]);
  const formRotinas = abaRotinas ? umaSecao(formDaAba(form, abaRotinas.id), TITULO_ROTINAS) : { secoes: [{ id: "perguntas", titulo: TITULO_ROTINAS, perguntas: [] }] };
  const qtdRotinas = formRotinas.secoes.reduce((n, x) => n + x.perguntas.filter((q) => !q.escondida).length, 0);
  const { foco, setFoco, eventos: eventosFoco } = useFocoPergunta();
  function alternarAnexo(b: Bloco, ligar: boolean) {
    if (ligar) {
      const r = adicionarBloco(form, b, reservadas);
      if (r) onForm(r.form);
    } else {
      const atual = anexos.find((a) => a.bloco === b);
      if (atual) onForm(removerAba(form, atual.id));
    }
  }

  return (
    <div style={{ display: "grid", gap: 16 }}>
      <div role="tablist" aria-label="Partes do formulário" className="ed-partes">
        {PARTES.map((x) => (
          <button
            key={x.id}
            type="button"
            role="tab"
            aria-selected={parte === x.id}
            className={parte === x.id ? "ativo" : undefined}
            onClick={() => setParte(x.id)}
          >
            {x.rotulo}
            {x.id === "rotinas" && qtdRotinas ? <span className="ed-partes-conta">{qtdRotinas}</span> : null}
            {x.id === "eventos" && eventos.length ? <span className="ed-partes-conta">{eventos.length}</span> : null}
            {x.id === "anexos" && anexos.length + meusAnexos.length ? <span className="ed-partes-conta">{anexos.length + meusAnexos.length}</span> : null}
          </button>
        ))}
      </div>

      {parte === "rotinas" ? (
        <div className="ed-grade">
          <fieldset className="ed-coluna" disabled={ocupado} {...eventosFoco}>
            <legend className="sr-only">Rotinas do formulário</legend>
            <div style={{ display: "grid", gap: 4 }}>
              <h3 style={{ fontSize: 20, color: "var(--marca)", textWrap: "balance" }}>Condutas</h3>
              <p className="ed-dica" style={{ margin: 0, textWrap: "pretty" }}>
                O que a paciente responde todo dia (puxa das Condutas dela). Escreva o título e escolha o tipo de resposta.
              </p>
            </div>
            <EditorSecao
              form={formRotinas}
              indice={0}
              travas={travasRotinas}
              daDoutora={false}
              tipos={TIPOS_CAMPO}
              soPerguntas
              abertas={abertas}
              onAlternar={(id) =>
                setAbertas((x) => {
                  const n = new Set(x);
                  if (!n.delete(id)) n.add(id);
                  return n;
                })
              }
              onAbrir={(id) => {
                setAbertas((x) => new Set(x).add(id));
                setFoco(id);
              }}
              onForm={(f) => onForm(comPerguntasDeRotinas(form, f, reservadas))}
            />
            <p className="ui-faixa ed-dica" style={{ margin: 0, textWrap: "pretty" }}>
              As rotinas de cada paciente vêm das Condutas dela, na ficha (Acompanhamentos), e aparecem para ela junto destas.
            </p>
          </fieldset>
          <div className="ed-previa">
            <PreviaCelular titulo={TITULO_ROTINAS} form={formRotinas} modo="previa" foco={foco} />
          </div>
        </div>
      ) : null}

      {parte === "anexos" ? (
        <div style={{ display: "grid", gap: 16 }}>
        <MeusAnexos form={form} anexos={meusAnexos} publicadas={publicadas} reservadas={reservadas} ocupado={ocupado} onForm={onForm} />
        <Cartao style={{ padding: 20, display: "grid", gap: 12 }}>
          <div style={{ display: "grid", gap: 4 }}>
            <h3 style={{ fontSize: 20, color: "var(--marca)", textWrap: "balance" }}>Anexos prontos</h3>
            <p className="ed-dica" style={{ margin: 0 }}>
              Já vêm com telas próprias (comparação de fotos, leitura dos exames e gráficos). Ligue só o que este formulário deve ter.
            </p>
          </div>
          <ul className="ed-anexos">
            {BLOCOS.map((b) => {
              const ligado = anexos.some((a) => a.bloco === b);
              return (
                <li key={b}>
                  <label className="ed-anexo">
                    <span className="ed-anexo-texto">
                      <strong>{ROTULOS_BLOCO[b]}</strong>
                      <small>{EXPLICA_BLOCO[b]}</small>
                    </span>
                    <input type="checkbox" role="switch" className="ed-chave" checked={ligado} disabled={ocupado} onChange={(e) => alternarAnexo(b, e.target.checked)} aria-label={ROTULOS_BLOCO[b]} />
                  </label>
                </li>
              );
            })}
          </ul>
        </Cartao>
        </div>
      ) : null}

      {parte === "eventos" ? <ListaEventos form={form} eventos={eventos} outras={outras} reservadas={reservadas} ocupado={ocupado} onForm={onForm} /> : null}
    </div>
  );
}

/**
 * Anexos criados pela doutora: nome e tipo (documentos: fotos ou PDF;
 * numeros: os campos com unidade). Ela envia quando precisar.
 */
function MeusAnexos({
  form,
  anexos,
  publicadas,
  reservadas,
  ocupado,
  onForm,
}: {
  form: FormularioAbas;
  anexos: Aba[];
  publicadas: FormularioAbas[];
  reservadas: Set<string>;
  ocupado: boolean;
  onForm: (f: FormularioAbas) => void;
}) {
  const configurar = (a: Aba, cfg: ConfigAnexo) => onForm(configurarAnexo(form, a.id, cfg, travasDaAba(publicadas, a.id).perguntas));
  return (
    <Cartao style={{ padding: 20, display: "grid", gap: 14 }}>
      <div style={{ display: "grid", gap: 4 }}>
        <h3 style={{ fontSize: 20, color: "var(--marca)", textWrap: "balance" }}>Seus anexos</h3>
        <p className="ed-dica" style={{ margin: 0, textWrap: "pretty" }}>
          O que a paciente envia quando precisar. Dê um nome e escolha o tipo.
        </p>
      </div>
      {anexos.length ? (
        <ul className="ed-meus-anexos">
          {anexos.map((a) => {
            const cfg = configDoAnexo(a);
            const nome = a.titulo.trim() || "Anexo";
            return (
              <li key={a.id} className="ed-meu-anexo">
                <fieldset disabled={ocupado} style={{ border: 0, margin: 0, padding: 0, minWidth: 0, display: "grid", gap: 12 }}>
                  <legend className="sr-only">{`Anexo ${nome}`}</legend>
                  <div className="ed-meu-anexo-topo">
                    <label className="ed-campo" style={{ flex: 1 }}>
                      <span>Nome</span>
                      <input style={{ ...estiloEntrada, fontWeight: 600 }} value={a.titulo} maxLength={60} placeholder="Ex.: Receitas" onChange={(e) => onForm(renomearAba(form, a.id, e.target.value))} />
                    </label>
                    <BotaoIcone icone={Trash2} perigo rotulo={`Apagar o anexo "${nome}"`} dica="Apagar anexo" onClick={() => onForm(removerAba(form, a.id))} />
                  </div>
                  <div className="ed-campo" role="radiogroup" aria-label={`Tipo do anexo "${nome}"`}>
                    <span>Tipo de anexo</span>
                    <div className="ed-segmento">
                      {TIPOS_ANEXO.map((t) => (
                        <button
                          key={t}
                          type="button"
                          role="radio"
                          aria-checked={cfg.tipo === t}
                          className={cfg.tipo === t ? "ativo" : undefined}
                          onClick={() => configurar(a, { tipo: t, campos: t === "numeros" && !cfg.campos.length ? [novoCampo(a, "Peso")] : cfg.campos })}
                        >
                          {ROTULOS_TIPO_ANEXO[t]}
                        </button>
                      ))}
                    </div>
                  </div>
                  {cfg.tipo === "documentos" ? (
                    <p className="ed-dica" style={{ margin: 0, textWrap: "pretty" }}>
                      Ela envia uma ou mais fotos ou PDFs e pode escrever uma observação.
                    </p>
                  ) : (
                    <div style={{ display: "grid", gap: 8 }}>
                      <span className="ed-dica" style={{ margin: 0 }}>
                        Campos que ela preenche
                      </span>
                      {cfg.campos.map((c, i) => {
                        const trocar = (m: Partial<CampoNumero>) => configurar(a, { ...cfg, campos: cfg.campos.map((x, k) => (k === i ? { ...x, ...m } : x)) });
                        return (
                          <div key={c.id} className="ed-campo-numero">
                            <input style={estiloEntrada} aria-label={`Nome do campo ${i + 1}`} value={c.rotulo} maxLength={60} placeholder="Ex.: Cintura" onChange={(e) => trocar({ rotulo: e.target.value })} />
                            <MenuUnidade valor={c.unidade} onChange={(u) => trocar({ unidade: u })} rotulo={`Unidade do campo ${i + 1}`} />
                            <BotaoIcone
                              icone={Trash2}
                              perigo
                              rotulo={`Tirar o campo "${c.rotulo || i + 1}"`}
                              dica="Tirar campo"
                              onClick={() => configurar(a, { ...cfg, campos: cfg.campos.filter((_, k) => k !== i) })}
                            />
                          </div>
                        );
                      })}
                      <div>
                        <Botao variante="secundario" style={botaoPeq} onClick={() => configurar(a, { ...cfg, campos: [...cfg.campos, novoCampo(a)] })}>
                          + Acrescentar campo
                        </Botao>
                      </div>
                    </div>
                  )}
                </fieldset>
              </li>
            );
          })}
        </ul>
      ) : (
        <p className="ed-dica" style={{ margin: 0 }}>
          Nenhum anexo criado ainda.
        </p>
      )}
      <div>
        <Botao variante="secundario" style={botaoPeq} disabled={ocupado} onClick={() => onForm(adicionarAnexo(form, reservadas).form)}>
          + Acrescentar anexo
        </Botao>
      </div>
    </Cartao>
  );
}

/**
 * Eventos um embaixo do outro: cada cartao tem o texto, Data ou Data e hora e
 * o espaco para ela escrever (com o titulo). Arrasta pela alca (ou setas) para
 * mudar a ordem. A previa mostra a lista como no app e abre o evento tocado.
 */
function ListaEventos({
  form,
  eventos,
  outras,
  reservadas,
  ocupado,
  onForm,
}: {
  form: FormularioAbas;
  eventos: Aba[];
  outras: Aba[];
  reservadas: Set<string>;
  ocupado: boolean;
  onForm: (f: FormularioAbas) => void;
}) {
  const [apagando, setApagando] = useState<string | null>(null);
  const [pegando, setPegando] = useState<string | null>(null);
  const [arrastando, setArrastando] = useState<string | null>(null);
  const [alvo, setAlvo] = useState<string | null>(null);
  const [aviso, setAviso] = useState("");
  const [novo, setNovo] = useState<string | null>(null);
  const [abertoNaPrevia, setAbertoNaPrevia] = useState<string | null>(null);
  const nome = (a: Aba, i: number) => a.titulo.trim() || `Evento ${i + 1}`;

  // Eventos antigos (com outras perguntas) passam para o formato simples no rascunho, todos de uma vez.
  const antigos = eventos.filter((a) => !ehEventoSimples(a)).map((a) => a.id).join(",");
  useEffect(() => {
    if (!antigos || ocupado) return;
    onForm({ ...form, abas: form.abas.map((a) => (eventos.includes(a) && !ehEventoSimples(a) ? abaDeEvento(a, configDoEvento(a)) : a)) });
    // so quando aparece evento antigo
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [antigos, ocupado]);

  // O evento recem-criado ja vem com o texto selecionado para trocar.
  useEffect(() => {
    if (!novo) return;
    const el = document.getElementById(`evento-texto-${novo}`) as HTMLInputElement | null;
    el?.focus();
    el?.select();
  }, [novo]);

  function mover(de: number, para: number) {
    if (para < 0 || para >= eventos.length || de === para) return;
    const nova = [...eventos];
    nova.splice(para, 0, ...nova.splice(de, 1));
    onForm({ ...form, abas: [...nova, ...outras] });
    setAviso(`Evento ${nome(eventos[de], de)} agora é o ${para + 1}º de ${eventos.length}.`);
  }

  function criar() {
    const r = adicionarAba(form, "Novo evento", reservadas);
    const nova = abaDeEvento(r.form.abas.find((a) => a.id === r.id)!, { hora: false, resposta: "texto" });
    onForm({ ...r.form, abas: [...eventos, nova, ...outras] });
    setNovo(r.id);
  }

  const configurar = (a: Aba, m: Partial<ConfigEvento>) => onForm(configurarEvento(form, a.id, { ...configDoEvento(a), ...m }));
  const naPrevia = eventos.find((a) => a.id === abertoNaPrevia) ?? null;

  return (
    <div className="ed-grade">
      <div className="ed-coluna">
        <p role="status" className="sr-only">
          {aviso}
        </p>
        {eventos.length ? (
          <ul className="ed-eventos" aria-label="Eventos do formulário">
            {eventos.map((a, i) => {
              const cfg = configDoEvento(a);
              const n = nome(a, i);
              return (
                <li
                  key={a.id}
                  className={classes("ed-evento", arrastando === a.id && "arrastando", alvo === a.id && arrastando !== a.id && "alvo")}
                  draggable={pegando === a.id && !ocupado}
                  onDragStart={(e) => {
                    e.dataTransfer?.setData("text/plain", a.id);
                    if (e.dataTransfer) e.dataTransfer.effectAllowed = "move";
                    setArrastando(a.id);
                  }}
                  onDragEnd={() => {
                    setArrastando(null);
                    setAlvo(null);
                    setPegando(null);
                  }}
                  onDragOver={(e) => {
                    if (!arrastando) return;
                    e.preventDefault();
                    if (alvo !== a.id) setAlvo(a.id);
                  }}
                  onDrop={(e) => {
                    if (!arrastando) return;
                    e.preventDefault();
                    const de = eventos.findIndex((x) => x.id === arrastando);
                    setArrastando(null);
                    setAlvo(null);
                    setPegando(null);
                    if (de >= 0) mover(de, i);
                  }}
                >
                  <fieldset disabled={ocupado} className="ed-evento-corpo">
                    <legend className="sr-only">{`Evento ${n}`}</legend>
                    <div className="ed-evento-topo">
                      <button
                        type="button"
                        className="plano-alca"
                        aria-label={`Mover: ${n}`}
                        title="Arraste para mudar a ordem (ou use as setas)"
                        disabled={eventos.length < 2}
                        onPointerDown={() => setPegando(a.id)}
                        onPointerUp={() => setPegando(null)}
                        onKeyDown={(e) => {
                          if (e.key !== "ArrowUp" && e.key !== "ArrowDown") return;
                          e.preventDefault();
                          mover(i, i + (e.key === "ArrowUp" ? -1 : 1));
                        }}
                      >
                        <GripVertical size={16} aria-hidden="true" />
                      </button>
                      <label className="ed-campo" style={{ flex: 1 }}>
                        <span>Texto do evento</span>
                        <input
                          id={`evento-texto-${a.id}`}
                          style={{ ...estiloEntrada, fontWeight: 600 }}
                          value={a.titulo}
                          maxLength={60}
                          placeholder="Ex.: Comecei a menstruar"
                          onChange={(e) => onForm(renomearAba(form, a.id, e.target.value))}
                        />
                      </label>
                      <BotaoIcone icone={Trash2} perigo rotulo={`Apagar o evento "${n}"`} dica="Apagar evento" onClick={() => setApagando(a.id)} />
                    </div>
                    {apagando === a.id ? (
                      <div className="ed-confirmar" role="group" aria-label="Confirmar remoção do evento">
                        <p style={{ textWrap: "pretty" }}>{`Apagar o evento "${n}"? Ele sai deste formulário quando você publicar. Os registros já feitos continuam no histórico.`}</p>
                        <div className="ed-acoes">
                          <Botao
                            variante="perigo"
                            style={botaoPeq}
                            autoFocus
                            onClick={() => {
                              setApagando(null);
                              onForm(removerAba(form, a.id));
                            }}
                          >
                            Sim, apagar evento
                          </Botao>
                          <Botao variante="secundario" style={botaoPeq} onClick={() => setApagando(null)}>
                            Cancelar
                          </Botao>
                        </div>
                      </div>
                    ) : null}
                    <div className="ed-evento-opcoes">
                      <div className="ed-campo" role="radiogroup" aria-label={`O que a paciente informa em "${n}"`}>
                        <span>O que a paciente informa</span>
                        <div className="ed-segmento">
                          {[
                            { hora: false, rotulo: "Data" },
                            { hora: true, rotulo: "Data e hora" },
                          ].map((o) => (
                            <button key={o.rotulo} type="button" role="radio" aria-checked={cfg.hora === o.hora} className={cfg.hora === o.hora ? "ativo" : undefined} onClick={() => configurar(a, { hora: o.hora })}>
                              {o.rotulo}
                            </button>
                          ))}
                        </div>
                      </div>
                      <label className="ed-campo">
                        <span>Tipo de resposta</span>
                        <Select value={cfg.resposta} aria-label={`Tipo de resposta em "${n}"`} onChange={(e) => configurar(a, { resposta: e.target.value as RespostaEvento })}>
                          <option value="nenhum">Não precisa (só a data)</option>
                          <option value="texto">Texto</option>
                          <option value="sim_nao">Sim ou não</option>
                          <option value="escolha">Escolher de uma lista</option>
                          <option value="lista">Lista (ela digita vários)</option>
                        </Select>
                      </label>
                    </div>
                    {cfg.resposta !== "nenhum" ? (
                      <label className="ed-campo">
                        <span>{cfg.resposta === "sim_nao" || cfg.resposta === "escolha" ? "Pergunta" : "Título do campo"}</span>
                        <input
                          style={estiloEntrada}
                          value={cfg.rotulo ?? ""}
                          maxLength={80}
                          placeholder={ROTULO_TEXTO_EVENTO}
                          onChange={(e) => configurar(a, { rotulo: e.target.value })}
                          onBlur={(e) => {
                            if (!e.target.value.trim()) configurar(a, { rotulo: ROTULO_TEXTO_EVENTO });
                          }}
                        />
                      </label>
                    ) : null}
                    {cfg.resposta === "escolha" ? (
                      <div className="ed-campo">
                        <span>Opções (ela escolhe uma)</span>
                        <ul style={{ listStyle: "none", margin: 0, padding: 0, display: "grid", gap: 6 }}>
                          {(cfg.opcoes ?? []).map((o) => (
                            <li key={o.id} style={{ display: "flex", gap: 8, alignItems: "center" }}>
                              <input
                                style={{ ...estiloEntrada, flex: 1 }}
                                value={o.rotulo}
                                maxLength={60}
                                placeholder="Ex.: Leve"
                                aria-label={`Opção de "${n}"`}
                                onChange={(e) => configurar(a, { opcoes: (cfg.opcoes ?? []).map((x) => (x.id === o.id ? { ...x, rotulo: e.target.value } : x)) })}
                              />
                              <BotaoIcone icone={Trash2} perigo rotulo="Remover opção" dica="Remover" onClick={() => configurar(a, { opcoes: (cfg.opcoes ?? []).filter((x) => x.id !== o.id) })} />
                            </li>
                          ))}
                        </ul>
                        <Botao variante="secundario" style={botaoPeq} onClick={() => configurar(a, { opcoes: [...(cfg.opcoes ?? []), { id: novaOpcaoId(), rotulo: "" }] })}>
                          + Acrescentar opção
                        </Botao>
                      </div>
                    ) : null}
                  </fieldset>
                </li>
              );
            })}
          </ul>
        ) : (
          <p className="ed-dica" style={{ margin: 0 }}>
            Nenhum evento ainda.
          </p>
        )}
        <div>
          <Botao variante="secundario" style={botaoPeq} disabled={ocupado} onClick={criar}>
            + Acrescentar evento
          </Botao>
        </div>
        <p className="ed-dica" style={{ margin: 0, textWrap: "pretty" }}>
          A paciente registra sempre que acontecer, na parte Eventos do app.
        </p>
      </div>

      <div className="ed-previa">
        {naPrevia ? (
          <div className="previa-evento">
            <PreviaCelular key={naPrevia.id} titulo={nome(naPrevia, eventos.indexOf(naPrevia))} form={{ secoes: abaDeEvento(naPrevia, configDoEvento(naPrevia)).secoes }} modo="previa" />
            <button type="button" className="previa-evento-voltar" onClick={() => setAbertoNaPrevia(null)}>
              <ChevronLeft size={16} aria-hidden="true" />
              Voltar à lista
            </button>
          </div>
        ) : (
          <aside className="previa-viva" aria-label="Prévia">
            <div className="previa-topo">
              <span className="previa-ao-vivo">
                <span className="previa-ponto" aria-hidden="true" />
                Prévia
              </span>
            </div>
            <div className="previa-tela">
              <h2 className="previa-titulo">Eventos</h2>
              {eventos.length ? (
                <ul className="previa-eventos">
                  {eventos.map((a, i) => (
                    <li key={a.id}>
                      <button type="button" onClick={() => setAbertoNaPrevia(a.id)}>
                        <span>{nome(a, i)}</span>
                        <ChevronRight size={16} aria-hidden="true" />
                      </button>
                    </li>
                  ))}
                </ul>
              ) : (
                <p className="previa-vazia">Os eventos aparecem aqui conforme você cria.</p>
              )}
            </div>
            <p className="previa-rodape">Toque num evento para ver como ela registra.</p>
          </aside>
        )}
      </div>
    </div>
  );
}
