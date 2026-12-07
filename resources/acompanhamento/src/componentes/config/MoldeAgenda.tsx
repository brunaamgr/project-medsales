"use client";

import { useCallback, useEffect, useState } from "react";
import type { SupabaseClient } from "@supabase/supabase-js";
import { ChevronDown, Pencil, Plus, Trash2 } from "lucide-react";
import { AcoesIcone, BotaoIcone } from "@/componentes/ui/BotaoIcone";
import { Botao } from "@/componentes/ui/Botao";
import { Cartao } from "@/componentes/ui/Cartao";
import { Select } from "@/componentes/ui/Select";
import { Vazio } from "@/componentes/ui/Vazio";
import { estiloEntrada } from "@/componentes/painel/estilos";
import {
  apagarFaixa,
  apagarTipo,
  carregarMolde,
  COR_PADRAO,
  criarFaixas,
  criarTipo,
  DIAS_CURTOS,
  DIAS_SEMANA,
  editarTipo,
  salvarFaixaEmDias,
  fundoDoTipo,
  type Molde,
  type TipoMolde,
} from "@/lib/dados/molde-agenda";
import type { Resultado } from "@/lib/dados/paciente";
import { criarClienteNavegador } from "@/lib/supabase-navegador";

type Estado = { fase: "carregando" } | { fase: "erro"; mensagem: string } | { fase: "pronto"; molde: Molde };
type Aviso = { tom: "ok" | "erro"; texto: string } | null;

const botaoPeq = { padding: "8px 12px", minHeight: 40, fontSize: 13 } as const;

/** Configurações > Molde da agenda: tipos (nome + cor) e faixas (dia + horário → tipo). */
export function MoldeAgenda({ sb: sbProp }: { sb?: SupabaseClient }) {
  const [sb] = useState(() => sbProp ?? criarClienteNavegador());
  const [estado, setEstado] = useState<Estado>({ fase: "carregando" });
  const [aviso, setAviso] = useState<Aviso>(null);
  const [ocupado, setOcupado] = useState(false);

  // Criar tipo.
  const [criandoTipo, setCriandoTipo] = useState(false);
  const [novoNome, setNovoNome] = useState("");
  const [novaCor, setNovaCor] = useState(COR_PADRAO);
  // Editar tipo.
  const [editando, setEditando] = useState<{ id: string; nome: string; cor: string } | null>(null);
  const [apagandoTipo, setApagandoTipo] = useState<string | null>(null);
  // Tipos ficam numa sanfona fechada (ocupa menos espaço); abre no toque, ou sozinha ao criar/editar/apagar.
  const [tiposAberto, setTiposAberto] = useState(false);
  // Nova faixa.
  const [faixaDias, setFaixaDias] = useState<number[]>([]);
  const [faixaInicio, setFaixaInicio] = useState("09:00");
  const [faixaFim, setFaixaFim] = useState("12:00");
  const [faixaTipo, setFaixaTipo] = useState("");
  const alternarDia = (i: number) => setFaixaDias((ds) => (ds.includes(i) ? ds.filter((x) => x !== i) : [...ds, i].sort((a, b) => a - b)));
  // Faixa em edição (inline): edita o horário/tipo e em quais dias ele vale. `ancora`
  // é a linha onde o editor aparece; `grupo` são as faixas desse mesmo horário hoje
  // (uma por dia); `dias` é a seleção atual.
  const [editandoFaixa, setEditandoFaixa] = useState<{ ancora: string; grupo: { id: string; diaSemana: number }[]; dias: number[]; horaInicio: string; horaFim: string; tipoId: string } | null>(null);
  const alternarDiaEdicao = (i: number) =>
    setEditandoFaixa((e) => (e ? { ...e, dias: e.dias.includes(i) ? e.dias.filter((x) => x !== i) : [...e.dias, i].sort((a, b) => a - b) } : e));

  const carregar = useCallback(async () => {
    try {
      const molde = await carregarMolde(sb);
      setEstado({ fase: "pronto", molde });
    } catch (e) {
      setEstado({ fase: "erro", mensagem: e instanceof Error ? e.message : "Não consegui carregar o molde." });
    }
  }, [sb]);

  useEffect(() => {
    // eslint-disable-next-line react-hooks/set-state-in-effect
    void carregar();
  }, [carregar]);

  async function acao(fazer: () => Promise<Resultado<unknown>>, ok?: string): Promise<boolean> {
    setOcupado(true);
    setAviso(null);
    const r = await fazer();
    await carregar();
    setOcupado(false);
    if (!r.ok) {
      setAviso({ tom: "erro", texto: r.mensagem });
      return false;
    }
    if (ok) setAviso({ tom: "ok", texto: ok });
    return true;
  }

  const molde = estado.fase === "pronto" ? estado.molde : { tipos: [], faixas: [] };
  const tipos = molde.tipos;
  const tipoPorId = new Map(tipos.map((t) => [t.id, t]));
  // Tipo escolhido na nova faixa: o que a pessoa marcou, ou o primeiro da lista (derivado, sem efeito).
  const faixaTipoSel = faixaTipo && tipoPorId.has(faixaTipo) ? faixaTipo : (tipos[0]?.id ?? "");
  // A sanfona mostra o conteúdo quando aberta, ou quando há algo em andamento (criar/editar/apagar).
  const mostrarTipos = tiposAberto || criandoTipo || !!editando || !!apagandoTipo;
  const alternarTipos = () => {
    const abrir = !mostrarTipos;
    setTiposAberto(abrir);
    if (!abrir) {
      setCriandoTipo(false);
      setEditando(null);
      setApagandoTipo(null);
    }
  };

  async function salvarNovoTipo(e: React.FormEvent) {
    e.preventDefault();
    const ok = await acao(() => criarTipo(sb, novoNome, novaCor, tipos.length), "Tipo criado.");
    if (ok) {
      setNovoNome("");
      setNovaCor(COR_PADRAO);
      setCriandoTipo(false);
    }
  }

  async function salvarEdicao(e: React.FormEvent) {
    e.preventDefault();
    if (!editando) return;
    const ok = await acao(() => editarTipo(sb, editando.id, editando.nome, editando.cor), "Tipo salvo.");
    if (ok) setEditando(null);
  }

  async function confirmarApagarTipo(t: TipoMolde) {
    const ok = await acao(() => apagarTipo(sb, t.id), `"${t.nome}" apagado.`);
    if (ok) setApagandoTipo(null);
  }

  async function salvarNovaFaixa(e: React.FormEvent) {
    e.preventDefault();
    const n = faixaDias.length;
    const ok = await acao(
      () => criarFaixas(sb, { diasSemana: faixaDias, horaInicio: faixaInicio, horaFim: faixaFim, tipoId: faixaTipoSel }),
      n <= 1 ? "Faixa adicionada." : `${n} faixas adicionadas.`,
    );
    if (ok) setFaixaDias([]);
  }

  function fecharEdicao() {
    setEditandoFaixa(null);
  }

  // Ao salvar: aplica o horário/tipo nos dias marcados. O que fica é atualizado,
  // o dia novo é criado e o dia desmarcado some. Sem perguntar escopo: os dias dizem tudo.
  async function salvarEdicaoFaixa(e: React.FormEvent) {
    e.preventDefault();
    if (!editandoFaixa) return;
    const { grupo, dias, horaInicio, horaFim, tipoId } = editandoFaixa;
    const ok = await acao(() => salvarFaixaEmDias(sb, grupo, { dias, horaInicio, horaFim, tipoId }), "Faixa salva.");
    if (ok) fecharEdicao();
  }

  // Faixas agrupadas por dia, na ordem da semana e do horário.
  const faixasPorDia = DIAS_SEMANA.map((_, dia) =>
    molde.faixas.filter((f) => f.diaSemana === dia).sort((a, b) => a.horaInicio.localeCompare(b.horaInicio)),
  );
  // Quantos horários (faixas) ficaram para cada tipo, na ordem dos tipos.
  const contagemPorTipo = tipos.map((t) => ({ tipo: t, n: molde.faixas.filter((f) => f.tipoId === t.id).length })).filter((c) => c.n > 0);
  // Chips de dia: só dias úteis (Seg a Sex); nunca há atendimento no fim de semana.
  const diasUteis = DIAS_SEMANA.slice(0, 5);

  return (
    <div style={{ display: "grid", gap: 24 }}>
      <div style={{ display: "grid", gap: 6 }}>
        <h2 style={{ fontSize: 24, textWrap: "balance" }}>Molde da agenda</h2>
        <p style={{ margin: 0, color: "var(--suave)", fontSize: 14, textWrap: "pretty" }}>
          Uma sugestão que aparece em marca d&apos;água atrás dos horários vazios da agenda. É só um guia visual: não bloqueia nada.
        </p>
        <p role="status" style={{ margin: 0, color: "var(--ok-texto)", fontSize: 14, textWrap: "pretty" }}>
          {aviso?.tom === "ok" ? aviso.texto : ""}
        </p>
      </div>
      {aviso?.tom === "erro" ? (
        <p role="alert" className="ed-erro">
          {aviso.texto}
        </p>
      ) : null}

      {estado.fase === "carregando" ? <p style={{ color: "var(--suave)" }}>Carregando…</p> : null}
      {estado.fase === "erro" ? <Vazio titulo={estado.mensagem} texto="Atualize a página para tentar de novo." /> : null}

      {estado.fase === "pronto" ? (
        <>
          {/* ─── Tipos (nome + cor) ─── sanfona, fechada por padrão ─── */}
          <div style={{ display: "grid", gap: 10 }}>
            <h3 className="cfg-sanfona-h">
              <button type="button" className="cfg-sanfona-btn" aria-expanded={mostrarTipos} onClick={alternarTipos}>
                <span className="cfg-sanfona-nome">Tipos de atendimento</span>
                {!mostrarTipos && tipos.length ? (
                  <span className="cfg-sanfona-resumo">
                    <span className="cfg-sanfona-cores" aria-hidden="true">
                      {tipos.slice(0, 6).map((t) => (
                        <span key={t.id} className="molde-amostra" style={{ background: t.cor }} />
                      ))}
                    </span>
                    {tipos.length} {tipos.length === 1 ? "tipo" : "tipos"}
                  </span>
                ) : null}
                <ChevronDown size={18} aria-hidden="true" className="cfg-sanfona-seta" />
              </button>
            </h3>
            {mostrarTipos ? (
            <Cartao className="cfg-bloco">
              {criandoTipo ? null : (
                <button type="button" className="cfg-novo" style={{ marginBottom: tipos.length ? 12 : 0 }} onClick={() => setCriandoTipo(true)}>
                  <Plus size={15} aria-hidden="true" />
                  Novo tipo
                </button>
              )}
              {criandoTipo ? (
                <form className="ed-nova" onSubmit={salvarNovoTipo} style={{ marginBottom: tipos.length ? 12 : 0 }}>
                  <input
                    style={{ ...estiloEntrada, flex: "2 1 200px", width: "auto" }}
                    aria-label="Nome do novo tipo"
                    autoFocus
                    placeholder="Nome (ex.: Primeira consulta)"
                    value={novoNome}
                    maxLength={60}
                    onChange={(e) => setNovoNome(e.target.value)}
                  />
                  <input type="color" aria-label="Cor do novo tipo" value={novaCor} onChange={(e) => setNovaCor(e.target.value)} className="molde-cor" />
                  <Botao type="submit" style={{ ...botaoPeq, fontSize: 14 }} disabled={ocupado}>
                    Criar
                  </Botao>
                  <Botao
                    variante="secundario"
                    style={{ ...botaoPeq, fontSize: 14 }}
                    onClick={() => {
                      setCriandoTipo(false);
                      setNovoNome("");
                    }}
                  >
                    Cancelar
                  </Botao>
                </form>
              ) : null}

              {!tipos.length && !criandoTipo ? <Vazio titulo="Nenhum tipo ainda" texto='Crie o primeiro com "Novo tipo" (ex.: Primeira consulta).' /> : null}

              {tipos.length ? (
                <ul style={{ listStyle: "none", margin: 0, padding: 0, display: "grid", gap: 8 }}>
                  {tipos.map((t) =>
                    editando?.id === t.id ? (
                      <li key={t.id} className="linha-pac" style={{ margin: 0, flexWrap: "wrap", gap: 8 }}>
                        <form className="ed-nova" style={{ flex: "1 1 100%" }} onSubmit={salvarEdicao}>
                          <input
                            style={{ ...estiloEntrada, flex: "2 1 200px", width: "auto" }}
                            aria-label={`Novo nome de "${t.nome}"`}
                            value={editando.nome}
                            maxLength={60}
                            autoFocus
                            onChange={(e) => setEditando({ ...editando, nome: e.target.value })}
                          />
                          <input
                            type="color"
                            aria-label={`Cor de "${t.nome}"`}
                            value={editando.cor}
                            onChange={(e) => setEditando({ ...editando, cor: e.target.value })}
                            className="molde-cor"
                          />
                          <Botao type="submit" style={botaoPeq} disabled={ocupado}>
                            Salvar
                          </Botao>
                          <Botao variante="secundario" style={botaoPeq} onClick={() => setEditando(null)}>
                            Cancelar
                          </Botao>
                        </form>
                      </li>
                    ) : (
                      <li key={t.id} className="linha-pac" style={{ margin: 0, flexWrap: "wrap", gap: 8 }}>
                        <span className="corpo" style={{ display: "flex", alignItems: "center", gap: 10 }}>
                          <span aria-hidden="true" className="molde-amostra" style={{ background: t.cor }} />
                          <strong style={{ textWrap: "balance" }}>{t.nome}</strong>
                        </span>
                        {apagandoTipo === t.id ? (
                          <span style={{ display: "flex", alignItems: "center", gap: 8, flexWrap: "wrap" }}>
                            <span style={{ fontSize: 13, color: "var(--suave)" }}>Apagar? Some das faixas também.</span>
                            <Botao variante="perigo" style={botaoPeq} disabled={ocupado} onClick={() => void confirmarApagarTipo(t)}>
                              Apagar
                            </Botao>
                            <Botao variante="secundario" style={botaoPeq} onClick={() => setApagandoTipo(null)}>
                              Não
                            </Botao>
                          </span>
                        ) : (
                          <AcoesIcone>
                            <BotaoIcone icone={Pencil} rotulo={`Editar "${t.nome}"`} dica="Editar" disabled={ocupado} onClick={() => setEditando({ id: t.id, nome: t.nome, cor: t.cor })} />
                            <BotaoIcone icone={Trash2} rotulo={`Apagar "${t.nome}"`} dica="Apagar" disabled={ocupado} onClick={() => setApagandoTipo(t.id)} />
                          </AcoesIcone>
                        )}
                      </li>
                    ),
                  )}
                </ul>
              ) : null}
            </Cartao>
            ) : null}
          </div>

          {/* ─── Faixas (dia + horário → tipo) ─── */}
          <div style={{ display: "grid", gap: 10 }}>
            <h3 style={{ fontSize: 18, textWrap: "balance" }}>Faixas da semana</h3>
            {contagemPorTipo.length ? (
              <div className="molde-resumo" role="list" aria-label="Horários por tipo">
                {contagemPorTipo.map(({ tipo, n }) => (
                  <span key={tipo.id} role="listitem" className="molde-conta" style={{ background: fundoDoTipo(tipo.cor) }}>
                    <span aria-hidden="true" className="molde-amostra" style={{ background: tipo.cor }} />
                    <span>
                      {tipo.nome} <strong>{n}</strong> <span className="suave">{n === 1 ? "horário" : "horários"}</span>
                    </span>
                  </span>
                ))}
              </div>
            ) : null}
            <Cartao className="cfg-bloco">
              {tipos.length ? (
                <form className="ed-nova" onSubmit={salvarNovaFaixa} style={{ alignItems: "end", marginBottom: molde.faixas.length ? 14 : 0 }}>
                  <div className="molde-campo" style={{ flex: "1 1 100%" }}>
                    <span>Dias (escolha um ou vários)</span>
                    <div className="molde-dias" role="group" aria-label="Dias da semana">
                      {diasUteis.map((d, i) => (
                        <button type="button" key={d} className="molde-dia" aria-pressed={faixaDias.includes(i)} title={d} onClick={() => alternarDia(i)}>
                          {DIAS_CURTOS[i]}
                        </button>
                      ))}
                    </div>
                  </div>
                  <label className="molde-campo">
                    <span>Das</span>
                    <input type="time" aria-label="Horário de início" style={{ ...estiloEntrada, width: "auto" }} value={faixaInicio} onChange={(e) => setFaixaInicio(e.target.value)} />
                  </label>
                  <label className="molde-campo">
                    <span>às</span>
                    <input type="time" aria-label="Horário de fim" style={{ ...estiloEntrada, width: "auto" }} value={faixaFim} onChange={(e) => setFaixaFim(e.target.value)} />
                  </label>
                  <label className="molde-campo" style={{ flex: "1 1 160px" }}>
                    <span>Tipo</span>
                    <Select aria-label="Tipo" style={{ width: "100%" }} value={faixaTipoSel} onChange={(e) => setFaixaTipo(e.target.value)}>
                      {tipos.map((t) => (
                        <option key={t.id} value={t.id}>
                          {t.nome}
                        </option>
                      ))}
                    </Select>
                  </label>
                  <Botao type="submit" style={{ ...botaoPeq, fontSize: 14 }} disabled={ocupado || !faixaDias.length || !faixaTipoSel}>
                    Adicionar
                  </Botao>
                </form>
              ) : (
                <Vazio titulo="Crie um tipo primeiro" texto="As faixas apontam para um tipo; crie ao menos um ali em cima." />
              )}

              {molde.faixas.length ? (
                <div style={{ display: "grid", gap: 12 }}>
                  {faixasPorDia.map((faixas, dia) =>
                    faixas.length ? (
                      <div key={dia} style={{ display: "grid", gap: 6 }}>
                        <strong style={{ fontSize: 13, color: "var(--suave)", textTransform: "uppercase", letterSpacing: "0.05em" }}>{DIAS_SEMANA[dia]}</strong>
                        <ul style={{ listStyle: "none", margin: 0, padding: 0, display: "grid", gap: 6 }}>
                          {faixas.map((f) => {
                            const t = tipoPorId.get(f.tipoId);
                            return (
                              <li key={f.id} className="linha-pac" style={{ margin: 0, gap: 8, flexWrap: "wrap", background: t ? fundoDoTipo(t.cor) : undefined }}>
                                {editandoFaixa?.ancora === f.id ? (
                                  <form className="ed-nova" style={{ flex: "1 1 100%", alignItems: "end" }} onSubmit={salvarEdicaoFaixa}>
                                    <div className="molde-campo" style={{ flex: "1 1 100%" }}>
                                      <span>Dias (escolha um ou vários)</span>
                                      <div className="molde-dias" role="group" aria-label="Dias da semana">
                                        {diasUteis.map((d, i) => (
                                          <button type="button" key={d} className="molde-dia" aria-pressed={editandoFaixa.dias.includes(i)} title={d} onClick={() => alternarDiaEdicao(i)}>
                                            {DIAS_CURTOS[i]}
                                          </button>
                                        ))}
                                      </div>
                                    </div>
                                    <label className="molde-campo">
                                      <span>Das</span>
                                      <input type="time" aria-label="Horário de início" style={{ ...estiloEntrada, width: "auto" }} value={editandoFaixa.horaInicio} onChange={(e) => setEditandoFaixa({ ...editandoFaixa, horaInicio: e.target.value })} />
                                    </label>
                                    <label className="molde-campo">
                                      <span>às</span>
                                      <input type="time" aria-label="Horário de fim" style={{ ...estiloEntrada, width: "auto" }} value={editandoFaixa.horaFim} onChange={(e) => setEditandoFaixa({ ...editandoFaixa, horaFim: e.target.value })} />
                                    </label>
                                    <label className="molde-campo" style={{ flex: "1 1 160px" }}>
                                      <span>Tipo</span>
                                      <Select aria-label="Tipo" style={{ width: "100%" }} value={editandoFaixa.tipoId} onChange={(e) => setEditandoFaixa({ ...editandoFaixa, tipoId: e.target.value })}>
                                        {tipos.map((tt) => (
                                          <option key={tt.id} value={tt.id}>
                                            {tt.nome}
                                          </option>
                                        ))}
                                      </Select>
                                    </label>
                                    <Botao type="submit" style={botaoPeq} disabled={ocupado || !editandoFaixa.dias.length || !editandoFaixa.tipoId}>
                                      Salvar
                                    </Botao>
                                    <Botao type="button" variante="secundario" style={botaoPeq} onClick={fecharEdicao}>
                                      Cancelar
                                    </Botao>
                                  </form>
                                ) : (
                                  <>
                                    <span className="corpo" style={{ display: "flex", alignItems: "center", gap: 10 }}>
                                      <span aria-hidden="true" className="molde-amostra" style={{ background: t?.cor ?? COR_PADRAO }} />
                                      <span>
                                        <strong style={{ fontVariantNumeric: "tabular-nums" }}>
                                          {f.horaInicio} às {f.horaFim}
                                        </strong>{" "}
                                        <span style={{ color: "var(--suave)" }}>· {t?.nome ?? "tipo apagado"}</span>
                                      </span>
                                    </span>
                                    <AcoesIcone>
                                      <BotaoIcone
                                        icone={Pencil}
                                        rotulo={`Editar faixa ${DIAS_SEMANA[dia]} ${f.horaInicio} às ${f.horaFim}`}
                                        dica="Editar"
                                        disabled={ocupado}
                                        onClick={() => {
                                          // O grupo são as faixas desse mesmo horário e tipo, uma por dia: é o que o editor passa a controlar.
                                          const grupo = molde.faixas
                                            .filter((g) => g.horaInicio === f.horaInicio && g.horaFim === f.horaFim && g.tipoId === f.tipoId)
                                            .map((g) => ({ id: g.id, diaSemana: g.diaSemana }));
                                          setEditandoFaixa({ ancora: f.id, grupo, dias: grupo.map((g) => g.diaSemana).sort((a, b) => a - b), horaInicio: f.horaInicio, horaFim: f.horaFim, tipoId: f.tipoId });
                                        }}
                                      />
                                      <BotaoIcone
                                        icone={Trash2}
                                        rotulo={`Apagar faixa ${DIAS_SEMANA[dia]} ${f.horaInicio} às ${f.horaFim}`}
                                        dica="Apagar"
                                        disabled={ocupado}
                                        onClick={() => void acao(() => apagarFaixa(sb, f.id), "Faixa apagada.")}
                                      />
                                    </AcoesIcone>
                                  </>
                                )}
                              </li>
                            );
                          })}
                        </ul>
                      </div>
                    ) : null,
                  )}
                </div>
              ) : null}
            </Cartao>
          </div>
        </>
      ) : null}
    </div>
  );
}
