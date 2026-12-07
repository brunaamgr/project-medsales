"use client";

import { useEffect, useId, useRef, useState } from "react";
import { ChevronDown, ChevronUp, Eye, EyeOff, GripVertical, Trash2 } from "lucide-react";
import { estiloEntrada } from "@/componentes/painel/estilos";
import {
  adicionarOpcao,
  alternarOpcao,
  atualizarPergunta,
  criarComplemento,
  criarComplementoGeral,
  criarPerguntaNova,
  ligarComplemento,
  ligarComplementoGeral,
  MSG_TIPO_TRAVADO,
  mudarTipo,
  opcaoUsada,
  recriarSeguimento,
  removerComplementoOrfao,
  removerOpcao,
  removerPergunta,
  renomearOpcao,
  ROTULOS_TIPO,
  temOpcoes,
  tipoTravado,
  type Travas,
} from "@/lib/formularios/editor";
import { TIPOS_CAMPO_ANAMNESE, type Formulario, type Pergunta, type TipoCampo } from "@/lib/formularios/tipos";
import { opcoesDe } from "@/lib/formularios/validar";
import { Select } from "@/componentes/ui/Select";
import { BotaoIcone } from "@/componentes/ui/BotaoIcone";
import { MenuUnidade } from "./MenuUnidade";

// Props do bloco de opções (reusado na recursão: o seguimento de uma opção pode
// ter opções com seus próprios seguimentos).
type OpcoesProps = {
  form: Formulario;
  pergunta: Pergunta;
  travas: Travas;
  daDoutora: boolean;
  tipos: readonly TipoCampo[];
  nome: string;
  onForm: (f: Formulario) => void;
  onAbrir: (id: string) => void;
};

export type Arrastar = {
  onDragStart: () => void;
  onDragEnd: () => void;
  onDragOver: (e: React.DragEvent) => void;
  onDrop: (e: React.DragEvent) => void;
  arrastando: boolean;
  alvo: boolean;
};

type Props = {
  form: Formulario;
  pergunta: Pergunta;
  indice: number;
  total: number;
  travas: Travas;
  /** Anamnese da doutora: a paciente nunca ve, entao nao ha "so da equipe" nem opcao escondida (so Apagar). */
  daDoutora: boolean;
  /** Tipos de resposta oferecidos (padrao: sem "Enviar imagem"). */
  tipos?: readonly TipoCampo[];
  /** Texto da pergunta de quem esta e complemento (se for). */
  complementoDe?: string;
  aberta: boolean;
  onAlternar: () => void;
  onAbrir: (id: string) => void;
  onMover: (para: number) => void;
  onForm: (f: Formulario) => void;
  arrastar: Arrastar;
};

const botaoPeq = {
  padding: "8px 12px",
  minHeight: 40,
  fontSize: 13,
  fontWeight: 600,
  borderRadius: 10,
  border: "1px solid var(--borda)",
  background: "var(--cartao)",
  color: "var(--marca)",
  fontFamily: "inherit",
  cursor: "pointer",
} as const;

export function EditorPergunta(props: Props) {
  const { form, pergunta: p, indice, total, travas, daDoutora, complementoDe, aberta, onForm } = props;
  const tipos = props.tipos ?? TIPOS_CAMPO_ANAMNESE;
  // Uma pergunta de um tipo fora da lista (ex.: imagem vinda de outro lugar) continua aparecendo no menu.
  const tiposMenu = tipos.includes(p.tipo) ? tipos : [...tipos, p.tipo];
  const base = useId();
  const nome = p.rotulo.trim() || "Pergunta sem texto";
  const travado = tipoTravado(travas, p.id);
  // Foco depois de Subir/Descer: fica no mesmo botao; se ele acabou de
  // ficar desabilitado (chegou na ponta), vai para o outro.
  const subirRef = useRef<HTMLButtonElement>(null);
  const descerRef = useRef<HTMLButtonElement>(null);
  const focoPendente = useRef<"subir" | "descer" | null>(null);
  useEffect(() => {
    const qual = focoPendente.current;
    if (!qual) return;
    focoPendente.current = null;
    const [preferido, outro] = qual === "subir" ? [subirRef.current, descerRef.current] : [descerRef.current, subirRef.current];
    (preferido && !preferido.disabled ? preferido : outro)?.focus();
  }, [indice]);
  const mover = (qual: "subir" | "descer") => {
    focoPendente.current = qual;
    props.onMover(qual === "subir" ? indice - 1 : indice + 1);
  };
  // Texto da pergunta: muda no proprio titulo, com dois cliques (ou F2), sem campo repetido embaixo.
  const [editandoTexto, setEditandoTexto] = useState<string | null>(null);
  const tituloRef = useRef<HTMLButtonElement>(null);
  const salvarTexto = () => {
    if (editandoTexto === null) return;
    const t = editandoTexto.trim();
    if (t && t !== p.rotulo) mudar({ rotulo: t });
    setEditandoTexto(null);
    requestAnimationFrame(() => tituloRef.current?.focus());
  };
  const publicada = travas.perguntas.has(p.id);
  const mudar = (patch: Partial<Omit<Pergunta, "id">>) => onForm(atualizarPergunta(form, p.id, patch));

  // publicada: so esconde; nunca publicada: sai do modelo (e desliga complementos)
  const remover = () => onForm(removerPergunta(form, p.id, travas));

  const selos = [
    ROTULOS_TIPO[p.tipo],
    p.obrigatoria ? "Obrigatória" : null,
    p.so_equipe && !daDoutora ? "Só da equipe" : null,
    complementoDe ? `Complemento de "${complementoDe}"` : null,
    p.escondida ? "Escondida" : null,
  ].filter(Boolean) as string[];

  return (
    <li
      data-pergunta-editor={p.id}
      className={`ed-pergunta${p.escondida ? " ed-escondida" : ""}${props.arrastar.arrastando ? " ed-arrastando" : ""}${props.arrastar.alvo ? " ed-alvo" : ""}`}
      onDragOver={props.arrastar.onDragOver}
      onDrop={props.arrastar.onDrop}
    >
      <div className="ed-pergunta-topo">
        <span
          className="ed-alca"
          draggable
          aria-hidden="true"
          title="Arraste para mudar a ordem"
          onDragStart={(e) => {
            e.dataTransfer?.setData("text/plain", p.id);
            if (e.dataTransfer) e.dataTransfer.effectAllowed = "move";
            props.arrastar.onDragStart();
          }}
          onDragEnd={props.arrastar.onDragEnd}
        >
          <GripVertical size={18} />
        </span>
        {editandoTexto !== null ? (
          <div className="ed-pergunta-titulo" style={{ cursor: "default" }}>
            <input
              autoFocus
              style={{ ...estiloEntrada, fontWeight: 600 }}
              aria-label={`Texto da pergunta "${nome}"`}
              value={editandoTexto}
              maxLength={300}
              onFocus={(e) => e.currentTarget.select()}
              onChange={(e) => setEditandoTexto(e.target.value)}
              onBlur={salvarTexto}
              onKeyDown={(e) => {
                if (e.key === "Enter") {
                  e.preventDefault();
                  salvarTexto();
                } else if (e.key === "Escape") {
                  e.preventDefault();
                  setEditandoTexto(null);
                  requestAnimationFrame(() => tituloRef.current?.focus());
                }
              }}
            />
          </div>
        ) : (
          <button
            ref={tituloRef}
            type="button"
            className="ed-pergunta-titulo"
            aria-expanded={aberta}
            aria-label={`Editar "${nome}"`}
            title="Clique para abrir; dois cliques para trocar o texto"
            onClick={props.onAlternar}
            onDoubleClick={() => setEditandoTexto(p.rotulo)}
            onKeyDown={(e) => {
              if (e.key === "F2") {
                e.preventDefault();
                setEditandoTexto(p.rotulo);
              }
            }}
          >
            <span className="ed-pergunta-rotulo">{nome}</span>
            <span className="ed-selos">
              {selos.map((s) => (
                <span key={s} className="ed-selo">
                  {s}
                </span>
              ))}
            </span>
          </button>
        )}
        <div className="ed-acoes">
          {p.so_equipe && !daDoutora ? (
            <button type="button" style={botaoPeq} onClick={() => mudar({ so_equipe: false })}>
              Tirar &quot;só da equipe&quot;
            </button>
          ) : null}
          <BotaoIcone ref={subirRef} icone={ChevronUp} rotulo={`Subir "${nome}"`} dica="Subir" disabled={indice === 0} onClick={() => mover("subir")} />
          <BotaoIcone ref={descerRef} icone={ChevronDown} rotulo={`Descer "${nome}"`} dica="Descer" disabled={indice === total - 1} onClick={() => mover("descer")} />
          {/* Na anamnese so ha Remover: a pergunta ja usada sai do editor e as respostas antigas ficam guardadas. */}
          {p.escondida && !daDoutora ? (
            <BotaoIcone icone={Eye} rotulo={`Mostrar "${nome}"`} dica="Mostrar" onClick={() => mudar({ escondida: false })} />
          ) : publicada && !daDoutora ? (
            <BotaoIcone icone={EyeOff} rotulo={`Esconder "${nome}"`} dica="Esconder" onClick={remover} />
          ) : (
            <BotaoIcone icone={Trash2} perigo rotulo={`Remover "${nome}"`} dica="Remover" onClick={remover} />
          )}
        </div>
      </div>

      {aberta ? (
        <div className="ed-pergunta-corpo">
          {/* Na anamnese (e no tipo de consulta) nao ha texto de ajuda: so no formulario da paciente. */}
          {daDoutora ? null : (
            <label className="ed-campo">
              <span>Texto de ajuda</span>
              <input
                style={estiloEntrada}
                value={p.ajuda ?? ""}
                placeholder="Aparece embaixo da pergunta, em letra menor"
                onChange={(e) => mudar({ ajuda: e.target.value })}
                maxLength={300}
              />
            </label>
          )}
          <div className="ed-campo">
            <label htmlFor={`${base}-tipo`}>
              <span>Tipo de resposta</span>
            </label>
            <Select
              id={`${base}-tipo`}
              style={travado ? { backgroundColor: "var(--pilula-fundo)", color: "var(--suave)", cursor: "not-allowed" } : undefined}
              value={p.tipo}
              disabled={travado}
              aria-describedby={travado ? `${base}-trava` : undefined}
              onChange={(e) => onForm(mudarTipo(form, p.id, e.target.value as TipoCampo, travas))}
            >
              {tiposMenu.map((t) => (
                <option key={t} value={t}>
                  {ROTULOS_TIPO[t]}
                </option>
              ))}
            </Select>
            {travado ? (
              <div className="ed-trava">
                <p id={`${base}-trava`}>{MSG_TIPO_TRAVADO}</p>
                <button
                  type="button"
                  style={botaoPeq}
                  onClick={() => {
                    const r = criarPerguntaNova(form, p.id, travas.perguntas);
                    onForm(r.form);
                    props.onAbrir(r.id);
                  }}
                >
                  Criar pergunta nova
                </button>
              </div>
            ) : null}
          </div>
          <div className="ed-marcas">
            <label className="ed-marca">
              <input type="checkbox" checked={Boolean(p.obrigatoria)} onChange={(e) => mudar({ obrigatoria: e.target.checked })} />
              <span>Obrigatória</span>
            </label>
            {p.tipo === "escolha" || p.tipo === "multipla" ? (
              <label className="ed-marca">
                <input type="checkbox" checked={Boolean(p.menu)} onChange={(e) => mudar({ menu: e.target.checked })} />
                <span>Mostrar como menu suspenso</span>
              </label>
            ) : null}
            {p.tipo === "escolha" || p.tipo === "multipla" ? (
              <label className="ed-marca">
                <input type="checkbox" checked={!p.semOutra} onChange={(e) => mudar({ semOutra: !e.target.checked })} />
                <span>{daDoutora ? "Deixar escrever outra opção" : "Deixar a paciente escrever outra"}</span>
              </label>
            ) : null}
            {p.tipo === "numero" || p.tipo === "escala_0_10" || p.tipo === "escala_1_5" ? (
              <label className="ed-marca">
                <input type="checkbox" checked={Boolean(p.grafico)} onChange={(e) => mudar({ grafico: e.target.checked })} />
                <span>Mostrar gráfico de evolução</span>
              </label>
            ) : null}
          </div>

          {temOpcoes(p.tipo) ? (
            <EditorOpcoes form={form} pergunta={p} travas={travas} daDoutora={daDoutora} tipos={tipos} nome={nome} onForm={onForm} onAbrir={props.onAbrir} />
          ) : null}

          {p.tipo === "numero" ? (
            <div className="ed-campo" style={{ maxWidth: 280 }}>
              <span>Unidade</span>
              {/* So a unidade: sem minimo nem maximo (os que existiam saem na primeira mudanca). */}
              <MenuUnidade valor={p.unidade ?? ""} onChange={(unidade) => mudar({ unidade: unidade || undefined, min: undefined, max: undefined })} />
            </div>
          ) : null}

          {p.tipo === "escala_0_10" || p.tipo === "escala_1_5" ? (
            <div className="ed-grade2">
              {(["início", "fim"] as const).map((ponta, k) => (
                <label key={ponta} className="ed-campo">
                  <span>{`Rótulo do ${ponta}`}</span>
                  <input
                    style={estiloEntrada}
                    value={p.rotulos_escala?.[k] ?? ""}
                    placeholder={k === 0 ? "Ex.: Pouca" : "Ex.: Muita"}
                    maxLength={40}
                    onChange={(e) => {
                      const r: [string, string] = [p.rotulos_escala?.[0] ?? "", p.rotulos_escala?.[1] ?? ""];
                      r[k] = e.target.value;
                      mudar({ rotulos_escala: r[0] || r[1] ? r : undefined });
                    }}
                  />
                </label>
              ))}
            </div>
          ) : null}

          {/* "Depois de responder, perguntar também": vale para qualquer tipo, para
              agrupar perguntas relacionadas num bloco so. */}
          <SeguimentoGeral form={form} pergunta={p} travas={travas} daDoutora={daDoutora} tipos={tipos} nome={nome} onForm={onForm} onAbrir={props.onAbrir} />
        </div>
      ) : null}
    </li>
  );
}


function EditorOpcoes({ form, pergunta: p, travas, daDoutora, tipos, onForm, onAbrir, nome }: OpcoesProps) {
  const simNao = p.tipo === "sim_nao";
  // Na anamnese a opcao apagada que ja foi usada some do editor (fica escondida so para as respostas antigas).
  const ops = opcoesDe(p).filter((o) => !(daDoutora && o.escondida));
  const todas = new Map(form.secoes.flatMap((s) => s.perguntas).map((x) => [x.id, x]));

  return (
    <fieldset className="ed-opcoes">
      <legend>Opções</legend>
      {!daDoutora && !simNao && ops.some((o) => opcaoUsada(travas, p.id, o.id)) ? (
        <p className="ed-dica" style={{ margin: 0 }}>
          Opções que já foram usadas podem ser escondidas, mas não apagadas.
        </p>
      ) : null}
      <ul>
        {ops.map((o, k) => {
          const usada = opcaoUsada(travas, p.id, o.id);
          const rotuloO = o.rotulo.trim() || `Opção ${k + 1}`;
          return (
            <li key={o.id} className={o.escondida ? "ed-opcao ed-escondida" : "ed-opcao"}>
              <div className="ed-opcao-linha">
                <input
                  style={estiloEntrada}
                  aria-label={`Opção ${k + 1}`}
                  value={o.rotulo}
                  maxLength={120}
                  onChange={(e) => onForm(renomearOpcao(form, p.id, o.id, e.target.value))}
                />
                {daDoutora ? null : (
                  <BotaoIcone
                    icone={o.escondida ? Eye : EyeOff}
                    rotulo={`${o.escondida ? "Mostrar" : "Esconder"} opção "${rotuloO}"`}
                    dica={o.escondida ? "Mostrar" : "Esconder"}
                    onClick={() => onForm(alternarOpcao(form, p.id, o.id))}
                  />
                )}
                {!simNao && (daDoutora || !usada) ? (
                  <BotaoIcone icone={Trash2} perigo rotulo={`Apagar opção "${rotuloO}"`} dica="Apagar" onClick={() => onForm(removerOpcao(form, p.id, o.id, travas))} />
                ) : null}
              </div>
              <label className="ed-complemento">
                <span>Ao marcar, perguntar também</span>
                <Select
                  aria-label={`Seguimento da opção "${rotuloO}"`}
                  value={o.complemento ? (todas.get(o.complemento)?.tipo ?? "") : ""}
                  onChange={(e) => {
                    const v = e.target.value;
                    if (v === "") {
                      // Nada: desliga o seguimento e, se ninguém mais usar, ele (e os de dentro dele) saem.
                      const comp = o.complemento;
                      let f = ligarComplemento(form, p.id, o.id, undefined);
                      if (comp) f = removerComplementoOrfao(f, comp, travas);
                      onForm(f);
                      return;
                    }
                    const tipo = v as TipoCampo;
                    if (!o.complemento) {
                      onForm(criarComplemento(form, p.id, o.id, travas.perguntas, tipo).form);
                      return;
                    }
                    // Troca o tipo do seguimento; se ele perder as opções, os seguimentos de dentro saem.
                    const antes = todas.get(o.complemento);
                    const filhos = antes && temOpcoes(antes.tipo) && !temOpcoes(tipo) ? opcoesDe(antes).map((x) => x.complemento).filter((x): x is string => !!x) : [];
                    let f = mudarTipo(form, o.complemento, tipo, travas);
                    for (const filho of filhos) f = removerComplementoOrfao(f, filho, travas);
                    onForm(f);
                  }}
                >
                  <option value="">Nada</option>
                  {tipos.map((t) => (
                    <option key={t} value={t}>
                      {ROTULOS_TIPO[t]}
                    </option>
                  ))}
                </Select>
              </label>
              {o.complemento && tipoTravado(travas, o.complemento) ? (
                <div className="ed-trava">
                  <p>Este seguimento já foi usado. Para trocar o tipo, crie um novo: o texto e as opções são mantidos.</p>
                  <button
                    type="button"
                    style={botaoPeq}
                    onClick={() => {
                      const r = recriarSeguimento(form, o.complemento!, travas.perguntas);
                      onForm(ligarComplemento(r.form, p.id, o.id, r.id));
                    }}
                  >
                    Criar seguimento novo
                  </button>
                </div>
              ) : null}
              {o.complemento && todas.get(o.complemento) ? (
                <ComplementoCorpo
                  pergunta={todas.get(o.complemento)!}
                  legenda={`seguimento da opção "${rotuloO}"`}
                  form={form}
                  travas={travas}
                  daDoutora={daDoutora}
                  tipos={tipos}
                  onForm={onForm}
                  onAbrir={onAbrir}
                />
              ) : null}
            </li>
          );
        })}
      </ul>
      {!simNao ? (
        <form
          className="ed-opcao-linha"
          onSubmit={(e) => {
            e.preventDefault();
            const campo = e.currentTarget.elements.namedItem("nova") as HTMLInputElement;
            onForm(adicionarOpcao(form, p.id, campo.value));
            campo.value = "";
          }}
        >
          <input name="nova" style={estiloEntrada} aria-label={`Nova opção em "${nome}"`} placeholder="Texto da nova opção" maxLength={120} />
          <button type="submit" style={botaoPeq}>
            Acrescentar opção
          </button>
        </form>
      ) : null}
    </fieldset>
  );
}

/**
 * O corpo de um seguimento (de opção ou geral): o texto da pergunta e, se o
 * tipo tiver opções (checklist, menu...), as opções dele, cada uma podendo ter
 * o seu próprio seguimento, e ainda o seguimento geral dele mesmo (recursivo,
 * até "Nada"). `legenda` entra nos rótulos de acessibilidade.
 */
function ComplementoCorpo({
  pergunta: c,
  legenda,
  form,
  travas,
  daDoutora,
  tipos,
  onForm,
  onAbrir,
}: {
  pergunta: Pergunta;
  legenda: string;
  form: Formulario;
  travas: Travas;
  daDoutora: boolean;
  tipos: readonly TipoCampo[];
  onForm: (f: Formulario) => void;
  onAbrir: (id: string) => void;
}) {
  const nome = c.rotulo.trim() || legenda;
  return (
    <div className="ed-complemento-corpo">
      <input
        style={estiloEntrada}
        aria-label={`Texto do ${legenda}`}
        placeholder="Ex.: Qual?"
        value={c.rotulo}
        maxLength={300}
        onChange={(e) => onForm(atualizarPergunta(form, c.id, { rotulo: e.target.value }))}
      />
      {c.tipo === "escolha" || c.tipo === "multipla" ? (
        <label className="ed-marca">
          <input type="checkbox" checked={Boolean(c.menu)} onChange={(e) => onForm(atualizarPergunta(form, c.id, { menu: e.target.checked }))} />
          <span>Mostrar como menu suspenso</span>
        </label>
      ) : null}
      {c.tipo === "escolha" || c.tipo === "multipla" ? (
        <label className="ed-marca">
          <input type="checkbox" checked={!c.semOutra} onChange={(e) => onForm(atualizarPergunta(form, c.id, { semOutra: !e.target.checked }))} />
          <span>{daDoutora ? "Deixar escrever outra opção" : "Deixar a paciente escrever outra"}</span>
        </label>
      ) : null}
      {c.tipo === "numero" || c.tipo === "escala_0_10" || c.tipo === "escala_1_5" ? (
        <label className="ed-marca">
          <input type="checkbox" checked={Boolean(c.grafico)} onChange={(e) => onForm(atualizarPergunta(form, c.id, { grafico: e.target.checked }))} />
          <span>Mostrar gráfico de evolução</span>
        </label>
      ) : null}
      {temOpcoes(c.tipo) ? (
        <EditorOpcoes form={form} pergunta={c} travas={travas} daDoutora={daDoutora} tipos={tipos} nome={nome} onForm={onForm} onAbrir={onAbrir} />
      ) : null}
      <SeguimentoGeral form={form} pergunta={c} travas={travas} daDoutora={daDoutora} tipos={tipos} nome={nome} onForm={onForm} onAbrir={onAbrir} />
    </div>
  );
}

/**
 * O seguimento GERAL de uma pergunta: aparece depois de responder qualquer
 * opção (vale para todas), ao lado dos seguimentos individuais de cada opção.
 * Mesmo menu de tipos ("Nada" + os tipos) e mesma recursão do seguimento de opção.
 */
function SeguimentoGeral({ form, pergunta: p, travas, daDoutora, tipos, nome, onForm, onAbrir }: OpcoesProps) {
  const todas = new Map(form.secoes.flatMap((s) => s.perguntas).map((x) => [x.id, x]));
  const geral = p.complementoGeral ? todas.get(p.complementoGeral) : undefined;
  return (
    <div className="ed-geral">
      <label className="ed-complemento">
        <span>Depois de responder, perguntar também</span>
        <Select
          aria-label={`Seguimento geral de "${nome}"`}
          value={geral ? geral.tipo : ""}
          onChange={(e) => {
            const v = e.target.value;
            if (v === "") {
              // Nada: desliga o seguimento geral e, se ninguém mais usar, ele (e os de dentro) saem.
              const comp = p.complementoGeral;
              let f = ligarComplementoGeral(form, p.id, undefined);
              if (comp) f = removerComplementoOrfao(f, comp, travas);
              onForm(f);
              return;
            }
            const tipo = v as TipoCampo;
            if (!p.complementoGeral) {
              onForm(criarComplementoGeral(form, p.id, travas.perguntas, tipo).form);
              return;
            }
            // Troca o tipo do geral; se ele perder as opções, os seguimentos de dentro saem.
            const antes = todas.get(p.complementoGeral);
            const filhos = antes && temOpcoes(antes.tipo) && !temOpcoes(tipo) ? opcoesDe(antes).map((x) => x.complemento).filter((x): x is string => !!x) : [];
            let f = mudarTipo(form, p.complementoGeral, tipo, travas);
            for (const filho of filhos) f = removerComplementoOrfao(f, filho, travas);
            onForm(f);
          }}
        >
          <option value="">Nada</option>
          {tipos.map((t) => (
            <option key={t} value={t}>
              {ROTULOS_TIPO[t]}
            </option>
          ))}
        </Select>
      </label>
      {geral && tipoTravado(travas, geral.id) ? (
        <div className="ed-trava">
          <p>Este seguimento já foi usado. Para trocar o tipo, crie um novo: o texto e as opções são mantidos.</p>
          <button
            type="button"
            style={botaoPeq}
            onClick={() => {
              const r = recriarSeguimento(form, geral.id, travas.perguntas);
              onForm(ligarComplementoGeral(r.form, p.id, r.id));
            }}
          >
            Criar seguimento novo
          </button>
        </div>
      ) : null}
      {geral ? (
        <ComplementoCorpo
          pergunta={geral}
          legenda={`seguimento geral de "${nome}"`}
          form={form}
          travas={travas}
          daDoutora={daDoutora}
          tipos={tipos}
          onForm={onForm}
          onAbrir={onAbrir}
        />
      ) : null}
    </div>
  );
}
