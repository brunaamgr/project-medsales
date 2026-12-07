"use client";

import { useEffect, useRef, useState } from "react";
import { ChevronDown, ChevronUp, Trash2 } from "lucide-react";
import { Botao } from "@/componentes/ui/Botao";
import { Select } from "@/componentes/ui/Select";
import { estiloEntrada } from "@/componentes/painel/estilos";
import { moverPergunta, moverSecao, novaPergunta, removerSecao, renomearSecao, ROTULOS_TIPO, type Travas } from "@/lib/formularios/editor";
import { TIPOS_CAMPO_ANAMNESE, type Formulario, type TipoCampo } from "@/lib/formularios/tipos";
import { opcoesDe } from "@/lib/formularios/validar";
import { EditorPergunta } from "./EditorPergunta";
import { AcoesIcone, BotaoIcone } from "@/componentes/ui/BotaoIcone";

const botaoPeq = { padding: "8px 12px", minHeight: 40, fontSize: 13 } as const;

/** Uma secao do formulario: titulo, ordem, perguntas (com arrastar) e "acrescentar pergunta". */
export function EditorSecao({
  form,
  indice,
  travas,
  daDoutora,
  tipos: tiposTodos = TIPOS_CAMPO_ANAMNESE,
  tipoInicial = "texto_longo",
  abertas,
  onAlternar,
  onAbrir,
  onForm,
  soPerguntas = false,
}: {
  form: Formulario;
  indice: number;
  travas: Travas;
  daDoutora: boolean;
  /** Tipos de resposta oferecidos (padrao: sem "Enviar imagem", que so vale no formulario da paciente). */
  tipos?: readonly TipoCampo[];
  /** Tipo ja escolhido para a pergunta nova (ex.: "Sim ou não" na parte Seleção). */
  tipoInicial?: TipoCampo;
  abertas: Set<string>;
  onAlternar: (id: string) => void;
  onAbrir: (id: string) => void;
  onForm: (f: Formulario) => void;
  /** So a lista de perguntas (sem titulo, ordem nem remover a secao): o editor nao divide em secoes. */
  soPerguntas?: boolean;
}) {
  // So "Texto" (o longo): ele tambem serve para respostas curtas.
  const tipos = tiposTodos.filter((t) => t !== "texto");
  const secao = form.secoes[indice];
  const titulo = secao.titulo.trim() || `Seção ${indice + 1}`;
  const [confirmando, setConfirmando] = useState(false);
  const [aviso, setAviso] = useState<string | null>(null);
  const [novoTexto, setNovoTexto] = useState("");
  const [novoTipo, setNovoTipo] = useState<TipoCampo>(tipoInicial);
  const [arrastando, setArrastando] = useState<number | null>(null);
  const [alvo, setAlvo] = useState<number | null>(null);
  const deRef = useRef<number | null>(null);
  const confirmaRef = useRef<HTMLDivElement>(null);
  useEffect(() => {
    if (confirmando) confirmaRef.current?.querySelector("button")?.focus();
  }, [confirmando]);

  // Quem e complemento de quem (para o selo "Complemento de ..." e para esconder
  // o seguimento da lista principal: ele aparece dentro da pergunta-mae, nao solto).
  // Vale para o seguimento de uma opcao E para o seguimento geral da pergunta.
  const paiDe = new Map<string, string>();
  for (const p of form.secoes.flatMap((s) => s.perguntas)) {
    for (const o of opcoesDe(p)) if (o.complemento) paiDe.set(o.complemento, p.rotulo.trim() || p.id);
    if (p.complementoGeral) paiDe.set(p.complementoGeral, p.rotulo.trim() || p.id);
  }

  function remover() {
    const r = removerSecao(form, secao.id, travas);
    if (!r) {
      setAviso("Esta seção tem perguntas já usadas e é a única do formulário. Crie outra seção antes de remover esta.");
      return;
    }
    setConfirmando(false);
    onForm(r);
  }

  function acrescentar(e: React.FormEvent) {
    e.preventDefault();
    if (!novoTexto.trim()) {
      setAviso("Escreva o texto da pergunta.");
      return;
    }
    const r = novaPergunta(form, secao.id, novoTexto, novoTipo, travas.perguntas);
    setNovoTexto("");
    setAviso(null);
    onForm(r.form);
    onAbrir(r.id);
  }

  function soltar(para: number) {
    const de = deRef.current;
    deRef.current = null;
    setArrastando(null);
    setAlvo(null);
    if (de !== null && de !== para) onForm(moverPergunta(form, secao.id, de, para));
  }

  return (
    <section className={soPerguntas ? "ed-secao ed-so-perguntas" : "ed-secao"} aria-label={soPerguntas ? "Perguntas" : `Seção ${titulo}`}>
      {soPerguntas ? null : (
      <div className="ed-secao-topo">
        <label className="ed-campo" style={{ flex: "1 1 240px" }}>
          <span>{`Título da seção ${indice + 1}`}</span>
          <input
            style={{ ...estiloEntrada, fontWeight: 600 }}
            value={secao.titulo}
            maxLength={120}
            onChange={(e) => onForm(renomearSecao(form, secao.id, e.target.value))}
          />
        </label>
        <AcoesIcone>
          <BotaoIcone icone={ChevronUp} rotulo={`Subir seção "${titulo}"`} dica="Subir" disabled={indice === 0} onClick={() => onForm(moverSecao(form, indice, indice - 1))} />
          <BotaoIcone
            icone={ChevronDown}
            rotulo={`Descer seção "${titulo}"`}
            dica="Descer"
            disabled={indice === form.secoes.length - 1}
            onClick={() => onForm(moverSecao(form, indice, indice + 1))}
          />
          <BotaoIcone
            icone={Trash2}
            perigo
            rotulo={`Remover seção "${titulo}"`}
            dica="Remover"
            onClick={() => (secao.perguntas.length ? setConfirmando(true) : remover())}
          />
        </AcoesIcone>
      </div>
      )}

      {confirmando ? (
        <div ref={confirmaRef} className="ed-confirmar" role="group" aria-label="Confirmar remoção da seção">
          <p>{`Remover a seção "${titulo}" e as perguntas dela? Perguntas já usadas não se perdem: ficam escondidas na seção vizinha.`}</p>
          <div className="ed-acoes">
            <Botao variante="perigo" style={botaoPeq} onClick={remover}>
              Sim, remover seção
            </Botao>
            <Botao variante="secundario" style={botaoPeq} onClick={() => setConfirmando(false)}>
              Cancelar
            </Botao>
          </div>
        </div>
      ) : null}

      {secao.perguntas.length ? (
        <ol className="ed-perguntas" onDragLeave={() => setAlvo(null)}>
          {secao.perguntas.map((p, i) =>
            // A pergunta extra de uma opcao aparece dentro da opcao, nao na lista.
            (daDoutora && p.escondida) || paiDe.has(p.id) ? null : (
              <EditorPergunta
                key={p.id}
                form={form}
                pergunta={p}
                indice={i}
                total={secao.perguntas.length}
                travas={travas}
                daDoutora={daDoutora}
                tipos={tipos}
                complementoDe={paiDe.get(p.id)}
                aberta={abertas.has(p.id)}
                onAlternar={() => onAlternar(p.id)}
                onAbrir={onAbrir}
                onMover={(para) => onForm(moverPergunta(form, secao.id, i, para))}
                onForm={onForm}
                arrastar={{
                  arrastando: arrastando === i,
                  alvo: alvo === i && arrastando !== i,
                  onDragStart: () => {
                    deRef.current = i;
                    setArrastando(i);
                  },
                  onDragEnd: () => {
                    deRef.current = null;
                    setArrastando(null);
                    setAlvo(null);
                  },
                  onDragOver: (e) => {
                    if (deRef.current === null) return;
                    e.preventDefault();
                    if (alvo !== i) setAlvo(i);
                  },
                  onDrop: (e) => {
                    if (deRef.current === null) return;
                    e.preventDefault();
                    soltar(i);
                  },
                }}
              />
            ),
          )}
        </ol>
      ) : (
        <p className="ed-dica">Nenhuma pergunta nesta seção.</p>
      )}

      <form className="ed-nova" onSubmit={acrescentar}>
        <input
          style={{ ...estiloEntrada, flex: "2 1 220px", width: "auto" }}
          aria-label={soPerguntas ? "Nova pergunta" : `Nova pergunta em "${titulo}"`}
          placeholder="Texto da nova pergunta"
          value={novoTexto}
          maxLength={300}
          onChange={(e) => setNovoTexto(e.target.value)}
        />
        <Select
          style={{ flex: "1 1 160px", width: "auto" }}
          aria-label={soPerguntas ? "Tipo da nova pergunta" : `Tipo da nova pergunta em "${titulo}"`}
          value={novoTipo}
          onChange={(e) => setNovoTipo(e.target.value as TipoCampo)}
        >
          {tipos.map((t) => (
            <option key={t} value={t}>
              {ROTULOS_TIPO[t]}
            </option>
          ))}
        </Select>
        <Botao type="submit" variante="secundario" style={botaoPeq} aria-label={soPerguntas ? "Acrescentar pergunta" : `Acrescentar pergunta em "${titulo}"`}>
          Acrescentar pergunta
        </Botao>
      </form>
      {aviso ? (
        <p role="alert" className="ed-erro">
          {aviso}
        </p>
      ) : null}
    </section>
  );
}
