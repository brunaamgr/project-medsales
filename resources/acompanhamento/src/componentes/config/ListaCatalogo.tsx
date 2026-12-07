"use client";

import { useCallback, useEffect, useRef, useState } from "react";
import type { SupabaseClient } from "@supabase/supabase-js";
import { Archive, ArchiveRestore, ChevronDown, ChevronUp, Pencil, Plus } from "lucide-react";
import { AcoesIcone, BotaoIcone } from "@/componentes/ui/BotaoIcone";
import { Botao } from "@/componentes/ui/Botao";
import { Cartao } from "@/componentes/ui/Cartao";
import { Select } from "@/componentes/ui/Select";
import { Vazio } from "@/componentes/ui/Vazio";
import { estiloEntrada } from "@/componentes/painel/estilos";
import {
  arquivarTipoAcompanhamento,
  arquivarTipoAtendimento,
  carregarTiposAcompanhamento,
  carregarTiposAtendimento,
  criarTipoAcompanhamento,
  criarTipoAtendimento,
  DURACOES,
  moverTipoAtendimento,
  mudarDuracao,
  renomearTipoAcompanhamento,
  renomearTipoAtendimento,
  ROTULOS_DURACAO,
  type Duracao,
  type TipoAtendimento,
} from "@/lib/dados/catalogos";
import type { Resultado } from "@/lib/dados/paciente";
import { criarClienteNavegador } from "@/lib/supabase-navegador";

type Item = { id: string; nome: string; arquivado: boolean; ordem: number | null; duracao?: Duracao };
type Estado = { fase: "carregando" } | { fase: "erro"; mensagem: string } | { fase: "pronto"; itens: Item[] };
type Aviso = { tom: "ok" | "erro"; texto: string } | null;

const TEXTOS = {
  atendimento: {
    titulo: "Tipos de atendimento",
    botaoNovo: "Novo tipo de atendimento",
  },
  acompanhamento: {
    titulo: "Tipos de acompanhamento",
    botaoNovo: "Novo tipo de acompanhamento",
  },
} as const;

const botaoPeq = { padding: "8px 12px", minHeight: 40, fontSize: 13 } as const;

/** Configuracoes > Tipos de atendimento (com duracao e ordem) ou Tipos de acompanhamento. */
export function ListaCatalogo({ catalogo, sb: sbProp }: { catalogo: "atendimento" | "acompanhamento"; sb?: SupabaseClient }) {
  const [sb] = useState(() => sbProp ?? criarClienteNavegador());
  const [estado, setEstado] = useState<Estado>({ fase: "carregando" });
  const [aviso, setAviso] = useState<Aviso>(null);
  const [criando, setCriando] = useState(false);
  const [novo, setNovo] = useState("");
  const [novaDuracao, setNovaDuracao] = useState<Duracao>("um_dia");
  const [renomeando, setRenomeando] = useState<{ id: string; nome: string } | null>(null);
  const [ocupado, setOcupado] = useState(false);
  const atend = catalogo === "atendimento";
  // Botoes Subir/Descer por item (chave "subir:id"); o foco volta para um deles
  // depois de gravar e recarregar (enquanto isso eles ficam desabilitados).
  const botoes = useRef(new Map<string, HTMLButtonElement>());
  const focoPendente = useRef<string | null>(null);
  useEffect(() => {
    if (!focoPendente.current || ocupado) return;
    const chave = focoPendente.current;
    focoPendente.current = null;
    const [botao, id] = chave.split(":");
    const outro = botoes.current.get(`${botao === "subir" ? "descer" : "subir"}:${id}`);
    const b = botoes.current.get(chave);
    (b && !b.disabled ? b : outro)?.focus();
  });
  const guardar = (chave: string) => (el: HTMLButtonElement | null) => {
    if (el) botoes.current.set(chave, el);
    else botoes.current.delete(chave);
  };
  const textos = TEXTOS[catalogo];

  const carregar = useCallback(async () => {
    try {
      const itens: Item[] = atend ? await carregarTiposAtendimento(sb) : await carregarTiposAcompanhamento(sb);
      setEstado({ fase: "pronto", itens });
    } catch (e) {
      setEstado({ fase: "erro", mensagem: e instanceof Error ? e.message : "Não consegui carregar." });
    }
  }, [sb, atend]);

  useEffect(() => {
    // Carga inicial: o estado so muda depois que o banco responde.
    // eslint-disable-next-line react-hooks/set-state-in-effect
    void carregar();
  }, [carregar]);

  async function acao(fazer: () => Promise<Resultado<unknown>>, ok?: string): Promise<boolean> {
    setOcupado(true);
    setAviso(null);
    const r = await fazer();
    if (!r.ok) {
      setOcupado(false);
      setAviso({ tom: "erro", texto: r.mensagem });
      await carregar();
      return false;
    }
    await carregar();
    setOcupado(false);
    if (ok) setAviso({ tom: "ok", texto: ok });
    return true;
  }

  const itens = estado.fase === "pronto" ? estado.itens : [];
  const ativos = itens.filter((i) => !i.arquivado);
  const arquivados = itens.filter((i) => i.arquivado);

  async function criar(e: React.FormEvent) {
    e.preventDefault();
    const nome = novo;
    const ok = await acao(() => (atend ? criarTipoAtendimento(sb, nome, novaDuracao) : criarTipoAcompanhamento(sb, nome)));
    if (ok) {
      setNovo("");
      setCriando(false);
    }
  }

  async function salvarNome(e: React.FormEvent) {
    e.preventDefault();
    if (!renomeando) return;
    const { id, nome } = renomeando;
    const ok = await acao(() => (atend ? renomearTipoAtendimento(sb, id, nome) : renomearTipoAcompanhamento(sb, id, nome)));
    if (ok) setRenomeando(null);
  }

  /** Move e deixa o foco no botao usado; se ele ficou desabilitado (ponta), no outro. Anuncia a nova posicao. */
  async function moverItem(i: Item, de: number, para: number) {
    const total = ativos.length;
    const botao = para < de ? "subir" : "descer";
    const naPonta = botao === "subir" ? para === 0 : para === total - 1;
    const alvo = naPonta ? (botao === "subir" ? "descer" : "subir") : botao;
    // Marcado antes de gravar: o efeito so foca quando nada estiver ocupado.
    // Se falhar, o item fica onde estava e o alvo continua habilitado la.
    focoPendente.current = `${alvo}:${i.id}`;
    await acao(() => moverTipoAtendimento(sb, ativos as TipoAtendimento[], de, para), `"${i.nome}" agora é o ${para + 1}º de ${total}.`);
  }

  const arquivar = (i: Item, arquivado: boolean) =>
    acao(
      () => (atend ? arquivarTipoAtendimento(sb, i.id, arquivado) : arquivarTipoAcompanhamento(sb, i.id, arquivado)),
      arquivado ? `"${i.nome}" arquivado.` : `"${i.nome}" reativado.`,
    );

  return (
    <div style={{ display: "grid", gap: 16 }}>
      <div style={{ display: "grid", gap: 6 }}>
        <div className="cfg-cabeca">
          <h2 style={{ fontSize: 24, textWrap: "balance" }}>{textos.titulo}</h2>
          {criando ? null : (
            <button type="button" className="cfg-novo" onClick={() => setCriando(true)}>
              <Plus size={15} aria-hidden="true" />
              {textos.botaoNovo}
            </button>
          )}
        </div>
        {/* Sempre montada: leitores de tela so anunciam a mudanca de texto de uma regiao que ja existia. */}
        <p role="status" data-testid="aviso-catalogo" style={{ margin: 0, color: "var(--ok-texto)", fontSize: 14, textWrap: "pretty" }}>
          {aviso?.tom === "ok" ? aviso.texto : ""}
        </p>
      </div>
      {aviso?.tom === "erro" ? (
        <p role="alert" className="ed-erro">
          {aviso.texto}
        </p>
      ) : null}

      {/* Bloco branco com os tipos; o "Novo tipo" (na linha do titulo, a direita) abre o formulario aqui. */}
      <Cartao className="cfg-bloco">
        {criando ? (
          <form className="ed-nova" onSubmit={criar}>
            <input
              style={{ ...estiloEntrada, flex: "2 1 220px", width: "auto" }}
              aria-label="Nome do novo tipo"
              autoFocus
              placeholder={atend ? "Nome do novo tipo (ex.: Retorno)" : "Nome do novo tipo (ex.: Menopausa)"}
              value={novo}
              maxLength={80}
              onChange={(e) => setNovo(e.target.value)}
            />
            {atend ? (
              <Select
                aria-label="Duração do novo tipo"
                style={{ flex: "1 1 140px", width: "auto" }}
                value={novaDuracao}
                onChange={(e) => setNovaDuracao(e.target.value as Duracao)}
              >
                {DURACOES.map((d) => (
                  <option key={d} value={d}>
                    {ROTULOS_DURACAO[d]}
                  </option>
                ))}
              </Select>
            ) : null}
            <Botao type="submit" style={{ ...botaoPeq, fontSize: 14 }} disabled={ocupado}>
              Criar tipo
            </Botao>
            <Botao
              variante="secundario"
              style={{ ...botaoPeq, fontSize: 14 }}
              onClick={() => {
                setCriando(false);
                setNovo("");
              }}
            >
              Cancelar
            </Botao>
          </form>
        ) : null}

        {estado.fase === "carregando" ? <p style={{ color: "var(--suave)" }}>Carregando…</p> : null}
        {estado.fase === "erro" ? <Vazio titulo={estado.mensagem} texto="Atualize a página para tentar de novo." /> : null}
        {estado.fase === "pronto" && !ativos.length && !criando ? <Vazio titulo="Nenhum tipo ativo" texto={`Use "${textos.botaoNovo}" para criar o primeiro.`} /> : null}

        {ativos.length ? (
          <ul aria-label="Ativos" style={{ listStyle: "none", margin: 0, padding: 0, display: "grid", gap: 8 }}>
            {ativos.map((i, k) => (
              <li key={i.id} className="linha-pac" style={{ margin: 0, flexWrap: "wrap", gap: 8 }}>
                {renomeando?.id === i.id ? (
                  <form className="ed-nova" style={{ flex: "1 1 100%" }} onSubmit={salvarNome}>
                    <input
                      style={{ ...estiloEntrada, flex: "2 1 200px", width: "auto" }}
                      aria-label={`Novo nome de "${i.nome}"`}
                      value={renomeando.nome}
                      maxLength={80}
                      autoFocus
                      onChange={(e) => setRenomeando({ id: i.id, nome: e.target.value })}
                    />
                    <Botao type="submit" style={botaoPeq} disabled={ocupado}>
                      Salvar nome
                    </Botao>
                    <Botao variante="secundario" style={botaoPeq} onClick={() => setRenomeando(null)}>
                      Cancelar
                    </Botao>
                  </form>
                ) : (
                  <span className="corpo">
                    <strong style={{ textWrap: "balance" }}>{i.nome}</strong>
                  </span>
                )}
                {atend && i.duracao ? (
                  <Select
                    aria-label={`Duração de "${i.nome}"`}
                    pequeno
                    style={{ width: "auto" }}
                    value={i.duracao}
                    disabled={ocupado}
                    onChange={(e) => void acao(() => mudarDuracao(sb, i.id, e.target.value as Duracao), `Duração de "${i.nome}" salva.`)}
                  >
                    {DURACOES.map((d) => (
                      <option key={d} value={d}>
                        {ROTULOS_DURACAO[d]}
                      </option>
                    ))}
                  </Select>
                ) : null}
                <AcoesIcone>
                  {atend ? (
                    <>
                      <BotaoIcone
                        ref={guardar(`subir:${i.id}`)}
                        icone={ChevronUp}
                        rotulo={`Subir "${i.nome}"`}
                        dica="Subir"
                        disabled={ocupado || k === 0}
                        onClick={() => void moverItem(i, k, k - 1)}
                      />
                      <BotaoIcone
                        ref={guardar(`descer:${i.id}`)}
                        icone={ChevronDown}
                        rotulo={`Descer "${i.nome}"`}
                        dica="Descer"
                        disabled={ocupado || k === ativos.length - 1}
                        onClick={() => void moverItem(i, k, k + 1)}
                      />
                    </>
                  ) : null}
                  <BotaoIcone icone={Pencil} rotulo={`Renomear "${i.nome}"`} dica="Renomear" disabled={ocupado} onClick={() => setRenomeando({ id: i.id, nome: i.nome })} />
                  <BotaoIcone icone={Archive} rotulo={`Arquivar "${i.nome}"`} dica="Arquivar" disabled={ocupado} onClick={() => void arquivar(i, true)} />
                </AcoesIcone>
              </li>
            ))}
          </ul>
        ) : null}
      </Cartao>

      {arquivados.length ? (
        <div style={{ display: "grid", gap: 8 }}>
          <h3 style={{ fontSize: 18, color: "var(--suave)" }}>Arquivados</h3>
          <ul aria-label="Arquivados" style={{ listStyle: "none", margin: 0, padding: 0, display: "grid", gap: 8 }}>
            {arquivados.map((i) => (
              <li key={i.id} className="linha-pac" style={{ margin: 0 }}>
                <span className="corpo">
                  {i.nome}
                  {i.duracao ? <small>{ROTULOS_DURACAO[i.duracao]}</small> : null}
                </span>
                <BotaoIcone icone={ArchiveRestore} rotulo={`Reativar "${i.nome}"`} dica="Reativar" disabled={ocupado} onClick={() => void arquivar(i, false)} />
              </li>
            ))}
          </ul>
        </div>
      ) : null}
    </div>
  );
}
