"use client";

import { useCallback, useEffect, useMemo, useRef, useState, type ComponentType } from "react";
import type { SupabaseClient } from "@supabase/supabase-js";
import { Pencil } from "lucide-react";
import { Botao } from "@/componentes/ui/Botao";
import { Cartao } from "@/componentes/ui/Cartao";
import {
  carregarRascunho,
  descartarRascunho,
  MSG_RASCUNHO_SUMIU,
  problemasDe,
  publicarRascunho,
  renomearModelo,
  salvarRascunho,
  type EspecieModelo,
  type FormDe,
  type ModeloResumo,
  type VersaoModelo,
} from "@/lib/dados/modelos-form";

export const ESPERA_SALVAR = 800;
export const TEXTO_PUBLICAR_MODELO =
  "Vale para os próximos atendimentos. Quem já está em atendimento continua com a versão que tinha até você trocar na ficha.";

type Salvamento = { fase: "salvo" | "pendente" | "salvando" | "erro"; mensagem?: string };
type Carga<E extends EspecieModelo> =
  | { fase: "carregando" }
  | { fase: "erro"; mensagem: string }
  | { fase: "pronto"; numero: number; publicadas: VersaoModelo<E>[] };

/** O que o miolo do editor recebe: o rascunho, quem muda, as publicadas (para as travas) e o nome do modelo. */
export type PropsMiolo<E extends EspecieModelo> = {
  form: FormDe<E>;
  onForm: (f: FormDe<E>) => void;
  publicadas: FormDe<E>[];
  ocupado: boolean;
  nome: string;
};

const botaoPeq = { padding: "8px 14px", minHeight: 40, fontSize: 14 } as const;

/**
 * Moldura de edicao de um modelo versionado (anamnese ou formulario da
 * paciente): abre o rascunho, salva sozinho, publica, descarta e volta. O
 * miolo (o editor de verdade) vem de `Miolo`.
 */
export function EditorRascunho<E extends EspecieModelo>({
  sb,
  especie,
  modelo,
  rotuloVoltar,
  onVoltar,
  onErroAoSair,
  Miolo,
}: {
  sb: SupabaseClient;
  especie: E;
  modelo: ModeloResumo;
  rotuloVoltar: string;
  onVoltar: (aviso?: string) => void;
  /** Chamado se o salvamento feito ao sair da tela falhar (a tela ja nao existe para mostrar). */
  onErroAoSair?: (mensagem: string) => void;
  Miolo: ComponentType<PropsMiolo<E>>;
}) {
  const [carga, setCarga] = useState<Carga<E>>({ fase: "carregando" });
  // Nome mostrado no topo: renomear (dois cliques no titulo) troca aqui sem sair do editor.
  const [nome, setNome] = useState(modelo.nome);
  const [form, setForm] = useState<FormDe<E> | null>(null);
  const [salvamento, setSalvamento] = useState<Salvamento>({ fase: "salvo" });
  const [problemas, setProblemas] = useState<string[]>([]);
  const [confirmar, setConfirmar] = useState<"publicar" | "descartar" | "sair" | null>(null);
  const [ocupado, setOcupado] = useState(false);
  const [falha, setFalha] = useState<string | null>(null);

  const formRef = useRef<FormDe<E> | null>(null);
  const versaoId = useRef<string | null>(null);
  const timer = useRef<ReturnType<typeof setTimeout> | null>(null);
  const alteracoes = useRef(0);
  const salvas = useRef(0);
  const emCurso = useRef<Promise<boolean> | null>(null);
  const confirmaRef = useRef<HTMLDivElement>(null);
  /** Saiu sem querer salvar (Sair sem salvar, rascunho sumiu): nao tenta de novo ao desmontar. */
  const abandonar = useRef(false);
  const ultimoErro = useRef<string | null>(null);
  const erroAoSair = useRef(onErroAoSair);
  useEffect(() => {
    erroAoSair.current = onErroAoSair;
  }, [onErroAoSair]);

  // Aviso do navegador ao fechar a aba com algo sem salvar.
  const semSalvar = salvamento.fase !== "salvo";
  useEffect(() => {
    if (!semSalvar) return;
    const aviso = (e: BeforeUnloadEvent) => {
      e.preventDefault();
      e.returnValue = "";
    };
    window.addEventListener("beforeunload", aviso);
    return () => window.removeEventListener("beforeunload", aviso);
  }, [semSalvar]);

  useEffect(() => {
    if (confirmar) confirmaRef.current?.querySelector("button")?.focus();
  }, [confirmar]);

  useEffect(() => {
    let vivo = true;
    carregarRascunho(sb, especie, modelo.id).then((r) => {
      if (!vivo) return;
      if (!r.ok) return setCarga({ fase: "erro", mensagem: r.mensagem });
      versaoId.current = r.valor.rascunho.id;
      formRef.current = r.valor.rascunho.form;
      setForm(r.valor.rascunho.form);
      setCarga({ fase: "pronto", numero: r.valor.rascunho.numero, publicadas: r.valor.publicadas });
    });
    return () => {
      vivo = false;
    };
  }, [sb, especie, modelo.id]);

  // Ao sair da tela com alteracao ainda nao salva, salva na hora.
  useEffect(
    () => () => {
      if (timer.current) clearTimeout(timer.current);
      timer.current = null;
      if (abandonar.current || alteracoes.current === salvas.current || !versaoId.current || !formRef.current) return;
      const nome = modelo.nome;
      salvarRascunho(sb, especie, versaoId.current, formRef.current).then((r) => {
        if (r.ok) return;
        console.error("[EditorRascunho] salvar rascunho ao sair:", r.mensagem);
        erroAoSair.current?.(`Não consegui salvar as últimas mudanças de "${nome}". ${r.mensagem}`);
      });
    },
    [sb, especie, modelo.nome],
  );

  const salvarAgora = useCallback(async (): Promise<boolean> => {
    if (timer.current) {
      clearTimeout(timer.current);
      timer.current = null;
    }
    if (emCurso.current) await emCurso.current;
    if (salvas.current === alteracoes.current || !versaoId.current || !formRef.current) return true;
    const alvo = alteracoes.current;
    setSalvamento({ fase: "salvando" });
    const p = salvarRascunho(sb, especie, versaoId.current, formRef.current).then((r) => {
      if (!r.ok) {
        ultimoErro.current = r.mensagem;
        setSalvamento({ fase: "erro", mensagem: r.mensagem });
        return false;
      }
      ultimoErro.current = null;
      salvas.current = alvo;
      setSalvamento(alvo === alteracoes.current ? { fase: "salvo" } : { fase: "pendente" });
      return true;
    });
    emCurso.current = p;
    const ok = await p;
    emCurso.current = null;
    return ok;
  }, [sb, especie]);

  const alterar = useCallback(
    (f: FormDe<E>) => {
      formRef.current = f;
      setForm(f);
      alteracoes.current += 1;
      setProblemas([]);
      setConfirmar(null);
      setSalvamento({ fase: "pendente" });
      if (timer.current) clearTimeout(timer.current);
      timer.current = setTimeout(() => {
        timer.current = null;
        void salvarAgora();
      }, ESPERA_SALVAR);
    },
    [salvarAgora],
  );

  const publicadas = useMemo(() => (carga.fase === "pronto" ? carga.publicadas.map((v) => v.form) : []), [carga]);

  if (carga.fase === "carregando" || (carga.fase === "pronto" && !form)) return <p style={{ color: "var(--suave)" }}>Abrindo…</p>;
  if (carga.fase === "erro" || !form) {
    return (
      <Cartao style={{ display: "grid", gap: 12 }}>
        <p role="alert" style={{ margin: 0 }}>
          {carga.fase === "erro" ? carga.mensagem : "Não consegui abrir este modelo."}
        </p>
        <div>
          <Botao variante="secundario" onClick={() => onVoltar()}>
            {rotuloVoltar}
          </Botao>
        </div>
      </Cartao>
    );
  }

  const ultima = carga.publicadas.at(-1)?.numero ?? null;

  async function pedirPublicar() {
    setFalha(null);
    if (!(await salvarAgora())) return;
    const p = problemasDe(especie, formRef.current!);
    setProblemas(p);
    setConfirmar(p.length ? null : "publicar");
  }

  async function confirmarPublicar() {
    setOcupado(true);
    setFalha(null);
    const r = await publicarRascunho(sb, especie, versaoId.current!);
    setOcupado(false);
    if (!r.ok) return setFalha(r.mensagem);
    onVoltar(`Versão ${r.valor.numero} de "${nome}" publicada.`);
  }

  async function confirmarDescarte() {
    if (timer.current) clearTimeout(timer.current);
    timer.current = null;
    setOcupado(true);
    setFalha(null);
    if (emCurso.current) await emCurso.current;
    const r = await descartarRascunho(sb, especie, versaoId.current!);
    setOcupado(false);
    if (!r.ok) return setFalha(r.mensagem);
    salvas.current = alteracoes.current;
    onVoltar("Rascunho descartado.");
  }

  function sairSemSalvar() {
    abandonar.current = true;
    onVoltar();
  }

  async function voltar() {
    if (await salvarAgora()) return onVoltar();
    if (ultimoErro.current === MSG_RASCUNHO_SUMIU) return sairSemSalvar();
    setConfirmar("sair");
  }

  const sumiu = salvamento.fase === "erro" && salvamento.mensagem === MSG_RASCUNHO_SUMIU;
  const textoSalvo =
    salvamento.fase === "salvo"
      ? "Salvo"
      : salvamento.fase === "salvando"
        ? "Salvando…"
        : salvamento.fase === "pendente"
          ? "Alterações ainda não salvas"
          : sumiu
            ? "As mudanças não puderam ser salvas: este rascunho não existe mais (foi publicado ou descartado em outra aba)."
            : salvamento.mensagem;

  return (
    <div style={{ display: "grid", gap: 16 }}>
      <div className="ed-cabecalho">
        <div style={{ display: "grid", gap: 4, minWidth: 0 }}>
          <button type="button" className="ed-voltar" onClick={voltar}>
            {`← ${rotuloVoltar}`}
          </button>
          <TituloEditavel
            nome={nome}
            salvar={async (novo) => {
              const r = await renomearModelo(sb, especie, modelo.id, novo);
              if (!r.ok) return r.mensagem;
              setNome(novo.trim());
              return null;
            }}
          />
          <p className="ed-dica" style={{ margin: 0 }}>
            {`Rascunho da versão ${carga.numero}. `}
            {ultima ? `A versão ${ultima} é a que está valendo; ` : "Ainda não há versão publicada; "}
            as mudanças só valem depois de publicar.
          </p>
        </div>
        <div className="ed-acoes" style={{ alignItems: "center" }}>
          <span role="status" className={`ed-salvo ed-salvo-${salvamento.fase}`}>
            {textoSalvo}
          </span>
          {sumiu ? (
            <Botao variante="secundario" style={botaoPeq} onClick={sairSemSalvar}>
              {rotuloVoltar}
            </Botao>
          ) : salvamento.fase === "erro" ? (
            <Botao variante="secundario" style={botaoPeq} onClick={() => void salvarAgora()}>
              Tentar de novo
            </Botao>
          ) : null}
          <Botao variante="secundario" style={botaoPeq} disabled={ocupado || sumiu} onClick={() => setConfirmar("descartar")}>
            Descartar rascunho
          </Botao>
          <Botao style={botaoPeq} disabled={ocupado || sumiu} onClick={() => void pedirPublicar()}>
            Publicar
          </Botao>
        </div>
      </div>

      {confirmar === "publicar" ? (
        <Cartao ref={confirmaRef} style={{ padding: 16, display: "grid", gap: 10 }} role="group" aria-label="Confirmar publicação">
          <p style={{ margin: 0, fontWeight: 600 }}>{`Publicar a versão ${(ultima ?? 0) + 1}?`}</p>
          <p style={{ margin: 0, textWrap: "pretty" }}>{TEXTO_PUBLICAR_MODELO}</p>
          <div className="ed-acoes">
            <Botao style={botaoPeq} disabled={ocupado} onClick={() => void confirmarPublicar()}>
              {ocupado ? "Publicando…" : "Publicar agora"}
            </Botao>
            <Botao variante="secundario" style={botaoPeq} disabled={ocupado} onClick={() => setConfirmar(null)}>
              Cancelar
            </Botao>
          </div>
        </Cartao>
      ) : null}
      {confirmar === "descartar" ? (
        <Cartao ref={confirmaRef} style={{ padding: 16, display: "grid", gap: 10 }} role="group" aria-label="Confirmar descarte">
          <p style={{ margin: 0, textWrap: "pretty" }}>
            {ultima
              ? `Descartar o rascunho? Tudo o que mudou desde a versão ${ultima} se perde.`
              : "Descartar o rascunho? Tudo o que foi feito se perde e o modelo fica vazio."}
          </p>
          <div className="ed-acoes">
            <Botao variante="perigo" style={botaoPeq} disabled={ocupado} onClick={() => void confirmarDescarte()}>
              {ocupado ? "Descartando…" : "Sim, descartar"}
            </Botao>
            <Botao variante="secundario" style={botaoPeq} disabled={ocupado} onClick={() => setConfirmar(null)}>
              Cancelar
            </Botao>
          </div>
        </Cartao>
      ) : null}
      {confirmar === "sair" ? (
        <Cartao ref={confirmaRef} style={{ padding: 16, display: "grid", gap: 10 }} role="group" aria-label="Sair sem salvar">
          <p style={{ margin: 0, textWrap: "pretty" }}>Não consegui salvar as últimas mudanças. Tente de novo ou saia mesmo assim (elas se perdem).</p>
          <div className="ed-acoes">
            <Botao style={botaoPeq} onClick={() => void voltar()}>
              Tentar de novo
            </Botao>
            <Botao variante="secundario" style={botaoPeq} onClick={sairSemSalvar}>
              Sair sem salvar
            </Botao>
          </div>
        </Cartao>
      ) : null}
      {problemas.length ? (
        <div role="alert" className="ed-problemas">
          <p style={{ margin: 0, fontWeight: 600 }}>Antes de publicar, ajuste:</p>
          <ul>
            {problemas.map((p) => (
              <li key={p}>{p}</li>
            ))}
          </ul>
        </div>
      ) : null}
      {falha ? (
        <p role="alert" className="ed-erro">
          {falha}
        </p>
      ) : null}

      <Miolo form={form} onForm={alterar} publicadas={publicadas} ocupado={ocupado} nome={nome} />
    </div>
  );
}

/** Titulo do editor: dois cliques (ou o lapis) abrem o campo de renomear; Enter ou sair do campo salva, Esc cancela. */
function TituloEditavel({ nome, salvar }: { nome: string; salvar: (novo: string) => Promise<string | null> }) {
  const [editando, setEditando] = useState(false);
  const [texto, setTexto] = useState(nome);
  const [erro, setErro] = useState<string | null>(null);
  const salvando = useRef(false);
  const abrir = () => {
    setTexto(nome);
    setErro(null);
    setEditando(true);
  };
  async function confirmar() {
    if (salvando.current) return;
    if (texto.trim() === nome) {
      setEditando(false);
      return;
    }
    salvando.current = true;
    const e = await salvar(texto);
    salvando.current = false;
    if (e) setErro(e);
    else setEditando(false);
  }
  if (editando) {
    return (
      <div style={{ display: "grid", gap: 4 }}>
        <input
          className="ed-titulo-campo"
          aria-label="Nome"
          autoFocus
          value={texto}
          maxLength={80}
          aria-invalid={erro ? true : undefined}
          onChange={(e) => setTexto(e.target.value)}
          onFocus={(e) => e.currentTarget.select()}
          onBlur={() => void confirmar()}
          onKeyDown={(e) => {
            if (e.key === "Enter") {
              e.preventDefault();
              void confirmar();
            } else if (e.key === "Escape") {
              e.preventDefault();
              setEditando(false);
            }
          }}
        />
        {erro ? (
          <p role="alert" className="ed-erro" style={{ margin: 0 }}>
            {erro}
          </p>
        ) : null}
      </div>
    );
  }
  return (
    <div className="ed-titulo">
      <h2 title="Clique duas vezes para renomear" onDoubleClick={abrir} style={{ fontSize: 26, color: "var(--marca)", overflowWrap: "anywhere", textWrap: "balance", cursor: "text" }}>
        {nome}
      </h2>
      <button type="button" className="ed-titulo-lapis" aria-label={`Renomear "${nome}"`} title="Renomear" onClick={abrir}>
        <Pencil size={14} aria-hidden="true" />
      </button>
    </div>
  );
}
