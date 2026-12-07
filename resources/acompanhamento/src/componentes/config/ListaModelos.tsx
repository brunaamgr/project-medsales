"use client";

import { useCallback, useEffect, useRef, useState, type ReactNode } from "react";
import type { SupabaseClient } from "@supabase/supabase-js";
import { Archive, ArchiveRestore, ChevronDown, ChevronUp, Copy, Pencil, Plus, Trash2 } from "lucide-react";
import { AcoesIcone, BotaoIcone } from "@/componentes/ui/BotaoIcone";
import { Botao } from "@/componentes/ui/Botao";
import { Cartao } from "@/componentes/ui/Cartao";
import { Janela } from "@/componentes/ui/Janela";
import { Vazio } from "@/componentes/ui/Vazio";
import { estiloEntrada } from "@/componentes/painel/estilos";
import {
  arquivarModelo,
  carregarModelos,
  criarModelo,
  duplicarModelo,
  excluirModelo,
  nomeCopia,
  reordenarModelos,
  type EspecieModelo,
  type ModeloResumo,
} from "@/lib/dados/modelos-form";
import type { Resultado } from "@/lib/dados/paciente";
import { criarClienteNavegador } from "@/lib/supabase-navegador";

type Estado = { fase: "carregando" } | { fase: "erro"; mensagem: string } | { fase: "pronto"; modelos: ModeloResumo[] };
type Aviso = { tom: "ok" | "erro"; texto: string } | null;

export type TextosLista = {
  titulo: string;
  rotuloNovo: string;
  /** Botao claro no canto do bloco que abre o formulario de criar (ex.: "Nova anamnese"). */
  botaoNovo: string;
  botaoCriar: string;
  vazio: string;
  /** Aviso de quando o ultimo modelo publicado sairia; sem ele, a lista pode ficar vazia. */
  ultimoAtivo?: string;
};

export type EditorDeModelo = (p: {
  sb: SupabaseClient;
  modelo: ModeloResumo;
  onVoltar: (aviso?: string) => void;
  onErroAoSair: (mensagem: string) => void;
}) => ReactNode;

const botaoPeq = { padding: "8px 14px", minHeight: 40, fontSize: 14 } as const;

function situacao(m: ModeloResumo): string {
  const v = m.versao ? `Versão ${m.versao} publicada` : "Ainda sem versão publicada";
  return m.temRascunho ? `${v} · rascunho em edição` : v;
}

/** Lista de modelos versionados (anamneses ou formularios da paciente): criar, editar (renomeia no titulo), duplicar com nome, arquivar ou excluir. */
export function ListaModelos({
  especie,
  textos,
  editor,
  sb: sbProp,
  podeExcluir = false,
}: {
  especie: EspecieModelo;
  textos: TextosLista;
  editor: EditorDeModelo;
  sb?: SupabaseClient;
  /** Excluir (com confirmacao) no lugar de Arquivar. */
  podeExcluir?: boolean;
}) {
  const [sb] = useState(() => sbProp ?? criarClienteNavegador());
  const [estado, setEstado] = useState<Estado>({ fase: "carregando" });
  const [aberto, setAberto] = useState<ModeloResumo | null>(null);
  const [aviso, setAviso] = useState<Aviso>(null);
  const [criando, setCriando] = useState(false);
  const [excluindo, setExcluindo] = useState<string | null>(null);
  const [novo, setNovo] = useState("");
  // Duplicar abre uma janela para dar o nome da copia (ja vem "Copia de ...").
  const [duplicando, setDuplicando] = useState<{ id: string; nome: string } | null>(null);
  const [ocupado, setOcupado] = useState(false);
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

  const carregar = useCallback(async () => {
    try {
      const modelos = await carregarModelos(sb, especie);
      setEstado({ fase: "pronto", modelos });
      return modelos;
    } catch (e) {
      setEstado({ fase: "erro", mensagem: e instanceof Error ? e.message : "Não consegui carregar." });
      return null;
    }
  }, [sb, especie]);

  useEffect(() => {
    // Carga inicial: o estado so muda depois que o banco responde.
    // eslint-disable-next-line react-hooks/set-state-in-effect
    void carregar();
  }, [carregar]);

  async function acao<T>(fazer: () => Promise<Resultado<T>>, ok?: string): Promise<Resultado<T>> {
    setOcupado(true);
    setAviso(null);
    const r = await fazer();
    setOcupado(false);
    if (!r.ok) {
      setAviso({ tom: "erro", texto: r.mensagem });
      return r;
    }
    await carregar();
    if (ok) setAviso({ tom: "ok", texto: ok });
    return r;
  }

  if (aberto) {
    return (
      <>
        {editor({
          sb,
          modelo: aberto,
          onErroAoSair: (m) => setAviso({ tom: "erro", texto: m }),
          onVoltar: (msg) => {
            setAberto(null);
            setAviso(msg ? { tom: "ok", texto: msg } : null);
            void carregar();
          },
        })}
      </>
    );
  }

  const modelos = estado.fase === "pronto" ? estado.modelos : [];
  const ativos = modelos.filter((m) => !m.arquivado);
  const arquivados = modelos.filter((m) => m.arquivado);

  async function criar(e: React.FormEvent) {
    e.preventDefault();
    const nome = novo;
    const r = await acao(() => criarModelo(sb, especie, nome));
    if (!r.ok) return;
    setNovo("");
    setCriando(false);
    const lista = await carregarModelos(sb, especie).catch(() => null);
    const criado = lista?.find((m) => m.id === r.valor.id);
    if (criado) setAberto(criado);
  }

  async function arquivar(m: ModeloResumo) {
    // So conta modelo que ja tem versao publicada: e o que pode ser usado num atendimento.
    if (textos.ultimoAtivo && m.versao !== null && !ativos.some((x) => x.id !== m.id && x.versao !== null)) {
      setAviso({ tom: "erro", texto: textos.ultimoAtivo });
      return;
    }
    await acao(() => arquivarModelo(sb, especie, m.id, true), `"${m.nome}" arquivado.`);
  }

  async function excluir(m: ModeloResumo) {
    // Mesma regra do arquivar: sempre fica ao menos um modelo publicado e ativo.
    if (textos.ultimoAtivo && m.versao !== null && !ativos.some((x) => x.id !== m.id && x.versao !== null)) {
      setExcluindo(null);
      setAviso({ tom: "erro", texto: textos.ultimoAtivo });
      return;
    }
    const r = await acao(() => excluirModelo(sb, especie, m.id));
    if (!r.ok) return;
    setExcluindo(null);
    setAviso({
      tom: "ok",
      texto: r.valor.arquivado
        ? `"${m.nome}" saiu da lista. Como já está em atendimentos, o que foi preenchido nas pacientes continua guardado.`
        : `Pronto: "${m.nome}" saiu da lista.`,
    });
  }

  async function duplicar(e: React.FormEvent) {
    e.preventDefault();
    if (!duplicando) return;
    const { id, nome } = duplicando;
    const r = await acao(() => duplicarModelo(sb, especie, id, nome), `"${nome.trim()}" criado como rascunho.`);
    if (r.ok) setDuplicando(null);
  }

  // Sobe ou desce um item na lista. A nova ordem aparece na hora e e salva no
  // banco; o primeiro da lista fica como o padrao (ex.: tipo de consulta pre-selecionado).
  async function mover(i: number, dir: -1 | 1) {
    const j = i + dir;
    if (ocupado || j < 0 || j >= ativos.length) return;
    const m = ativos[i];
    const total = ativos.length;
    // Depois de recarregar, o foco volta pro botao da direcao do movimento (ou o outro, na ponta).
    const botao = dir === -1 ? "subir" : "descer";
    const naPonta = dir === -1 ? j === 0 : j === total - 1;
    focoPendente.current = `${naPonta ? (botao === "subir" ? "descer" : "subir") : botao}:${m.id}`;
    const nova = [...ativos];
    [nova[i], nova[j]] = [nova[j], nova[i]];
    setEstado({ fase: "pronto", modelos: [...nova, ...arquivados] });
    await acao(() => reordenarModelos(sb, especie, nova.map((x) => x.id)), `"${m.nome}" agora é o ${j + 1}º de ${total}.`);
  }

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
      </div>
      {aviso ? (
        <p role={aviso.tom === "erro" ? "alert" : "status"} className={aviso.tom === "erro" ? "ed-erro" : undefined} style={aviso.tom === "ok" ? { margin: 0, color: "var(--ok-texto)", fontSize: 14 } : undefined}>
          {aviso.texto}
        </p>
      ) : null}

      {/* Bloco branco com a lista; o "Novo" (na linha do titulo, a direita) abre o formulario aqui. */}
      <Cartao className="cfg-bloco">
        {criando ? (
            <form className="ed-nova" onSubmit={criar}>
              <input
                style={{ ...estiloEntrada, flex: "2 1 220px", width: "auto" }}
                aria-label={textos.rotuloNovo}
                autoFocus
                placeholder={textos.rotuloNovo}
                value={novo}
                maxLength={80}
                onChange={(e) => setNovo(e.target.value)}
              />
              <Botao type="submit" style={botaoPeq} disabled={ocupado}>
                {textos.botaoCriar}
              </Botao>
              <Botao
                variante="secundario"
                style={botaoPeq}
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
        {estado.fase === "pronto" && !ativos.length && !criando ? (
          <Vazio titulo={textos.vazio} texto={`Use "${textos.botaoNovo}" para criar o primeiro.`} />
        ) : null}

        {ativos.map((m, i) => (
          <Cartao key={m.id} style={{ padding: 16, display: "grid", gap: 12 }}>
            <div className="cfg-item-topo">
              <div>
                <h3 style={{ fontSize: 22, color: "var(--marca)", textWrap: "balance", overflowWrap: "anywhere" }}>{m.nome}</h3>
                <small className="ed-dica">{situacao(m)}</small>
              </div>
              <AcoesIcone>
                {ativos.length > 1 ? (
                  <>
                    <BotaoIcone ref={guardar(`subir:${m.id}`)} icone={ChevronUp} rotulo={`Subir "${m.nome}"`} dica="Subir" disabled={ocupado || i === 0} onClick={() => void mover(i, -1)} />
                    <BotaoIcone ref={guardar(`descer:${m.id}`)} icone={ChevronDown} rotulo={`Descer "${m.nome}"`} dica="Descer" disabled={ocupado || i === ativos.length - 1} onClick={() => void mover(i, 1)} />
                  </>
                ) : null}
                <BotaoIcone
                  icone={Pencil}
                  rotulo={`Editar "${m.nome}"`}
                  dica="Editar"
                  disabled={ocupado}
                  onClick={() => {
                    setAviso(null);
                    setAberto(m);
                  }}
                />
                <BotaoIcone
                  icone={Copy}
                  rotulo={`Duplicar "${m.nome}"`}
                  dica="Duplicar"
                  disabled={ocupado}
                  onClick={() => setDuplicando({ id: m.id, nome: nomeCopia(m.nome, modelos.map((x) => x.nome)) })}
                />
                {podeExcluir ? (
                  <BotaoIcone icone={Trash2} perigo rotulo={`Excluir "${m.nome}"`} dica="Excluir" disabled={ocupado} onClick={() => setExcluindo(m.id)} />
                ) : (
                  <BotaoIcone icone={Archive} rotulo={`Arquivar "${m.nome}"`} dica="Arquivar" disabled={ocupado} onClick={() => void arquivar(m)} />
                )}
              </AcoesIcone>
            </div>
            {excluindo === m.id ? (
              <div className="ed-confirmar" role="group" aria-label="Confirmar exclusão">
                <p style={{ textWrap: "pretty" }}>{`Excluir "${m.nome}"? Não dá para desfazer.`}</p>
                <div className="ed-acoes">
                  <Botao variante="perigo" style={botaoPeq} disabled={ocupado} autoFocus onClick={() => void excluir(m)}>
                    Sim, excluir
                  </Botao>
                  <Botao variante="secundario" style={botaoPeq} onClick={() => setExcluindo(null)}>
                    Cancelar
                  </Botao>
                </div>
              </div>
            ) : null}
          </Cartao>
        ))}
      </Cartao>

      {arquivados.length ? (
        <div style={{ display: "grid", gap: 8 }}>
          <h3 style={{ fontSize: 18, color: "var(--suave)" }}>Arquivados</h3>
          <ul aria-label="Arquivados" style={{ listStyle: "none", margin: 0, padding: 0, display: "grid", gap: 8 }}>
            {arquivados.map((m) => (
              <li key={m.id} className="linha-pac" style={{ margin: 0 }}>
                <span className="corpo">
                  {m.nome}
                  <small>{situacao(m)}</small>
                </span>
                <BotaoIcone
                  icone={ArchiveRestore}
                  rotulo={`Reativar "${m.nome}"`}
                  dica="Reativar"
                  disabled={ocupado}
                  onClick={() => void acao(() => arquivarModelo(sb, especie, m.id, false), `"${m.nome}" reativado.`)}
                />
              </li>
            ))}
          </ul>
        </div>
      ) : null}

      {duplicando ? (
        <Janela titulo="Duplicar" subtitulo="Dê um nome para a cópia." onFechar={() => setDuplicando(null)} largura={480}>
          <form style={{ display: "grid", gap: 12 }} onSubmit={duplicar}>
            <input
              style={estiloEntrada}
              aria-label="Nome da cópia"
              autoFocus
              value={duplicando.nome}
              maxLength={80}
              onFocus={(e) => e.currentTarget.select()}
              onChange={(e) => setDuplicando({ ...duplicando, nome: e.target.value })}
            />
            {aviso?.tom === "erro" ? (
              <p role="alert" className="ed-erro" style={{ margin: 0 }}>
                {aviso.texto}
              </p>
            ) : null}
            <div className="ed-acoes" style={{ justifyContent: "flex-end" }}>
              <Botao variante="secundario" style={botaoPeq} onClick={() => setDuplicando(null)}>
                Cancelar
              </Botao>
              <Botao type="submit" style={botaoPeq} disabled={ocupado}>
                Duplicar
              </Botao>
            </div>
          </form>
        </Janela>
      ) : null}
    </div>
  );
}
