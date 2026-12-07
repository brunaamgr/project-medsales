"use client";

import { useCallback, useEffect, useId, useRef, useState } from "react";
import type { SupabaseClient } from "@supabase/supabase-js";
import { Pencil } from "lucide-react";
import { Botao } from "@/componentes/ui/Botao";
import { BotaoIcone } from "@/componentes/ui/BotaoIcone";
import { Cartao } from "@/componentes/ui/Cartao";
import { estiloEntrada } from "@/componentes/painel/estilos";
import {
  conferirMensagem,
  GRUPOS,
  HORARIO_MAX,
  HORARIO_MIN,
  mensagemFinal,
  MENSAGENS,
  preencher,
  restaurarMensagem,
  salvarMensagem,
  carregarMensagens,
  type ChaveMensagem,
  type DefMensagem,
  type MensagemFinal,
  type MensagemSalva,
} from "@/lib/dados/mensagens";
import { operadoraAtual } from "@/lib/papel";
import { criarClienteNavegador } from "@/lib/supabase-navegador";

type Estado = { fase: "carregando" } | { fase: "erro"; semTabela: boolean } | { fase: "pronto"; salvas: Map<ChaveMensagem, MensagemSalva> };

const botaoPeq = { padding: "8px 12px", minHeight: 40, fontSize: 13 } as const;

/** Exemplo de cada palavra automatica (so na previa). */
const EXEMPLOS: Record<string, string> = {
  rotina: "Creatina",
  faltam: "3",
  total: "5",
  feitos: "2",
  meta: "3",
  passo: "Fazer os exames de sangue",
  nome: "Ana",
  link: "https://seu-endereco.com.br/convite/…",
  dias: "7",
  kg: "3,5",
};

/**
 * Bloco "Mensagens para as pacientes" (Configuracoes > Usuarios): cada
 * mensagem com quando sai, o texto e, conforme o tipo, ligar/desligar e o
 * horario. So o que muda e gravado; "Voltar ao padrao" apaga a mudanca.
 */
export function MensagensPacientes({ sb: sbProp }: { sb?: SupabaseClient }) {
  const [sb] = useState(() => sbProp ?? criarClienteNavegador());
  const [estado, setEstado] = useState<Estado>({ fase: "carregando" });
  const [aberta, setAberta] = useState<ChaveMensagem | null>(null);
  const [aviso, setAviso] = useState("");

  const carregar = useCallback(async () => {
    try {
      setEstado({ fase: "pronto", salvas: await carregarMensagens(sb) });
    } catch (e) {
      // Tabela ainda nao criada no banco (SQL 21-mensagens.sql nao rodou).
      const codigo = (e as { code?: string } | null)?.code;
      setEstado({ fase: "erro", semTabela: codigo === "PGRST205" || codigo === "42P01" });
    }
  }, [sb]);

  useEffect(() => {
    // Carrega ao abrir (assincrono: o setState vem depois da resposta).
    // eslint-disable-next-line react-hooks/set-state-in-effect
    void carregar();
  }, [carregar]);

  return (
    <section aria-labelledby="titulo-mensagens" style={{ display: "grid", gap: 10 }}>
      <div style={{ display: "grid", gap: 4 }}>
        <h2 id="titulo-mensagens" style={{ fontSize: 24, textWrap: "balance" }}>
          Mensagens para as pacientes
        </h2>
        <p style={{ margin: 0, color: "var(--suave)", fontSize: 14, textWrap: "pretty" }}>
          O que a paciente recebe no celular, no WhatsApp e no e-mail. O que você mudar vale para todas as pacientes.
        </p>
        <p role="status" style={{ margin: 0, color: "var(--ok-texto)", fontSize: 14 }}>
          {aviso}
        </p>
      </div>
      {estado.fase === "carregando" ? <p style={{ color: "var(--suave)" }}>Carregando…</p> : null}
      {estado.fase === "erro" ? (
        <p role="alert" className="ed-erro">
          {estado.semTabela
            ? "As mensagens ainda não foram ativadas no banco. Enquanto isso, as pacientes recebem os textos padrão."
            : "Não consegui carregar as mensagens. Atualize a página. Se continuar, avise a equipe de suporte."}
        </p>
      ) : null}
      {estado.fase === "pronto"
        ? GRUPOS.map((g) => (
            <Cartao key={g.id} className="cfg-bloco">
              <div style={{ display: "grid", gap: 2 }}>
                <h3 style={{ fontSize: 19, textWrap: "balance" }}>{g.titulo}</h3>
                <p style={{ margin: 0, color: "var(--suave)", fontSize: 13, textWrap: "pretty" }}>{g.explica}</p>
              </div>
              <ul className="msg-lista">
                {MENSAGENS.filter((d) => d.grupo === g.id).map((d) => {
                  const atual = mensagemFinal(d, estado.salvas.get(d.chave));
                  return (
                    <li key={d.chave} className="msg-item">
                      {aberta === d.chave ? (
                        <EditorMensagem
                          sb={sb}
                          def={d}
                          atual={atual}
                          onFechar={() => setAberta(null)}
                          onSalvo={async (texto) => {
                            setAberta(null);
                            setAviso(texto);
                            await carregar();
                          }}
                        />
                      ) : (
                        <ResumoMensagem def={d} atual={atual} onEditar={() => { setAviso(""); setAberta(d.chave); }} />
                      )}
                    </li>
                  );
                })}
              </ul>
            </Cartao>
          ))
        : null}
    </section>
  );
}

function ResumoMensagem({ def, atual, onEditar }: { def: DefMensagem; atual: MensagemFinal; onEditar: () => void }) {
  const selos = [
    def.desligavel ? (atual.ativo ? "Ligada" : "Desligada") : null,
    atual.horario ? `às ${atual.horario}` : null,
    atual.personalizada ? "Personalizada" : null,
  ].filter(Boolean) as string[];
  return (
    <div className="msg-resumo" data-desligada={atual.ativo ? undefined : ""}>
      <div style={{ display: "grid", gap: 4, minWidth: 0 }}>
        <div style={{ display: "flex", flexWrap: "wrap", alignItems: "center", gap: 6 }}>
          <strong style={{ textWrap: "balance" }}>{def.nome}</strong>
          {selos.map((s) => (
            <span key={s} className="msg-selo" data-tom={s === "Desligada" ? "off" : undefined}>
              {s}
            </span>
          ))}
        </div>
        <small style={{ color: "var(--suave)", textWrap: "pretty" }}>{def.quando}</small>
        <div className="msg-previa-curta">
          {atual.titulo ? <span style={{ fontWeight: 600 }}>{atual.titulo}</span> : null}
          <span>{atual.corpo}</span>
        </div>
      </div>
      <BotaoIcone icone={Pencil} rotulo={`Editar "${def.nome}"`} dica="Editar" onClick={onEditar} />
    </div>
  );
}

function EditorMensagem({
  sb,
  def,
  atual,
  onFechar,
  onSalvo,
}: {
  sb: SupabaseClient;
  def: DefMensagem;
  atual: MensagemFinal;
  onFechar: () => void;
  onSalvo: (aviso: string) => Promise<void>;
}) {
  const [ativo, setAtivo] = useState(atual.ativo);
  const [titulo, setTitulo] = useState(atual.titulo ?? "");
  const [corpo, setCorpo] = useState(atual.corpo);
  const [horario, setHorario] = useState(atual.horario ?? "");
  const [erros, setErros] = useState<ReturnType<typeof conferirMensagem>>({});
  const [falha, setFalha] = useState<string | null>(null);
  const [ocupado, setOcupado] = useState(false);
  const base = useId();
  const caixa = useRef<HTMLFieldSetElement>(null);
  // Ultimo campo de texto com foco: a palavra automatica entra nele, onde estava o cursor.
  const ultimo = useRef<{ campo: "titulo" | "corpo"; el: HTMLInputElement | HTMLTextAreaElement } | null>(null);

  useEffect(() => {
    caixa.current?.querySelector<HTMLElement>("input, textarea")?.focus();
  }, []);

  function inserir(chave: string) {
    const alvo = ultimo.current ?? (caixa.current?.querySelector("textarea") ? { campo: "corpo" as const, el: caixa.current.querySelector("textarea")! } : null);
    if (!alvo) return;
    const { el, campo } = alvo;
    const ini = el.selectionStart ?? el.value.length;
    const fim = el.selectionEnd ?? ini;
    const novo = `${el.value.slice(0, ini)}{${chave}}${el.value.slice(fim)}`;
    if (campo === "titulo") setTitulo(novo);
    else setCorpo(novo);
    requestAnimationFrame(() => {
      el.focus();
      const p = ini + chave.length + 2;
      el.setSelectionRange(p, p);
    });
  }

  async function salvar() {
    const m = { ativo, titulo: def.rotuloTitulo ? titulo : null, corpo, horario: def.horario ? horario : null };
    const e = conferirMensagem(def, m);
    setErros(e);
    if (Object.keys(e).length) return;
    setOcupado(true);
    setFalha(null);
    const r = await salvarMensagem(sb, def, m, operadoraAtual());
    setOcupado(false);
    if (!r.ok) return setFalha(r.mensagem);
    await onSalvo(`"${def.nome}" foi salva.`);
  }

  async function restaurar() {
    setOcupado(true);
    setFalha(null);
    const r = await restaurarMensagem(sb, def.chave);
    setOcupado(false);
    if (!r.ok) return setFalha(r.mensagem);
    await onSalvo(`"${def.nome}" voltou ao texto padrão.`);
  }

  const erroProps = (c: keyof typeof erros) => (erros[c] ? { "aria-invalid": true as const, "aria-describedby": `${base}-${c}` } : {});
  const previaTitulo = def.rotuloTitulo ? preencher(titulo, EXEMPLOS) : null;
  const previaCorpo = preencher(corpo, EXEMPLOS);

  return (
    <fieldset ref={caixa} className="msg-editor" disabled={ocupado} aria-label={`Editar "${def.nome}"`}>
      <legend className="ui-subtitulo">{def.nome}</legend>
      <p style={{ margin: 0, color: "var(--suave)", fontSize: 13, textWrap: "pretty" }}>{def.quando}</p>

      {def.desligavel || def.horario ? (
        <div className="msg-linha">
          {def.desligavel ? (
            <label className="ed-evento-chave">
              <input type="checkbox" role="switch" className="ed-chave" checked={ativo} onChange={(e) => setAtivo(e.target.checked)} />
              <span>{ativo ? "Ligada" : "Desligada"}</span>
            </label>
          ) : null}
          {def.horario ? (
            <label className="ed-campo" style={{ maxWidth: 160 }}>
              <span>Horário</span>
              <input
                type="time"
                min={HORARIO_MIN}
                max={HORARIO_MAX}
                step={900}
                value={horario}
                onChange={(e) => setHorario(e.target.value)}
                style={estiloEntrada}
                {...erroProps("horario")}
              />
            </label>
          ) : null}
        </div>
      ) : null}
      {erros.horario ? (
        <p id={`${base}-horario`} className="ed-erro">
          {erros.horario}
        </p>
      ) : null}

      {def.rotuloTitulo ? (
        <label className="ed-campo">
          <span>{def.rotuloTitulo}</span>
          <input
            value={titulo}
            onChange={(e) => setTitulo(e.target.value)}
            onFocus={(e) => (ultimo.current = { campo: "titulo", el: e.currentTarget })}
            style={estiloEntrada}
            {...erroProps("titulo")}
          />
        </label>
      ) : null}
      {erros.titulo ? (
        <p id={`${base}-titulo`} className="ed-erro">
          {erros.titulo}
        </p>
      ) : null}
      <label className="ed-campo">
        <span>{def.rotuloCorpo}</span>
        <textarea
          value={corpo}
          rows={def.grupo === "whatsapp" ? 4 : 2}
          onChange={(e) => setCorpo(e.target.value)}
          onFocus={(e) => (ultimo.current = { campo: "corpo", el: e.currentTarget })}
          style={{ ...estiloEntrada, resize: "vertical" }}
          {...erroProps("corpo")}
        />
      </label>
      {erros.corpo ? (
        <p id={`${base}-corpo`} className="ed-erro">
          {erros.corpo}
        </p>
      ) : null}

      {def.variaveis.length ? (
        <div className="msg-variaveis" role="group" aria-label="Palavras automáticas">
          <small style={{ color: "var(--suave)" }}>Toque para colocar no texto (troca sozinho para cada paciente):</small>
          <div style={{ display: "flex", flexWrap: "wrap", gap: 6 }}>
            {def.variaveis.map((v) => (
              <button key={v.chave} type="button" className="msg-variavel" onMouseDown={(e) => e.preventDefault()} onClick={() => inserir(v.chave)}>
                {`{${v.chave}}`}
                <span>{v.explica}</span>
              </button>
            ))}
          </div>
        </div>
      ) : null}

      <div className="msg-previa" aria-label="Como ela vê">
        <small>Como ela vê (exemplo)</small>
        {previaTitulo ? <strong>{previaTitulo}</strong> : null}
        <span>{previaCorpo}</span>
      </div>

      {falha ? (
        <p role="alert" className="ed-erro">
          {falha}
        </p>
      ) : null}
      <div className="ed-acoes">
        <Botao style={botaoPeq} onClick={() => void salvar()}>
          {ocupado ? "Salvando…" : "Salvar mensagem"}
        </Botao>
        <Botao variante="secundario" style={botaoPeq} onClick={onFechar}>
          Cancelar
        </Botao>
        {atual.personalizada ? (
          <Botao variante="secundario" style={botaoPeq} onClick={() => void restaurar()}>
            Voltar ao padrão
          </Botao>
        ) : null}
      </div>
    </fieldset>
  );
}
