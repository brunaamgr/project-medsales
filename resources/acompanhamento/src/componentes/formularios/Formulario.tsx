"use client";

import { Fragment, useId, useLayoutEffect, useRef } from "react";
import type { Formulario as TFormulario, Pergunta, Respostas } from "@/lib/formularios/tipos";
import { complementosAtivos, idsComplemento, limparComplementosInativos, opcoesDe, vazio } from "@/lib/formularios/validar";
import { CampoEscala } from "./CampoEscala";
import { CampoArquivos } from "./CampoArquivos";
import { CampoImagem } from "./CampoImagem";
import { CampoOpcoes } from "./CampoOpcoes";
import { CampoTexto } from "./CampoTexto";
import type { ImagensResposta } from "./comum";
import { CampoLista } from "./CampoLista";

export type ModoFormulario = "paciente" | "equipe" | "previa";

type Props = {
  form: TFormulario;
  valor: Respostas;
  onChange: (novo: Respostas) => void;
  erros?: Record<string, string>;
  /**
   * paciente: esconde perguntas "so da equipe" e escondidas.
   * equipe: mostra tudo, menos as escondidas.
   * previa: igual a paciente, com visual de previa (continua clicavel).
   */
  modo: ModoFormulario;
  /** "Enviar imagem" de verdade (app da paciente). Sem isto, a imagem fica so na tela. */
  imagens?: ImagensResposta;
  /** Cada secao abre e fecha (<details>, comeca aberta). */
  recolhivel?: boolean;
  /** Esconde da tela o titulo da primeira secao (o leitor de tela ainda le). */
  semPrimeiroTitulo?: boolean;
  /** Bloco a mais (ex.: Principais queixas) logo depois da pergunta `depois`; sem ela (ou se sumiu), no fim. */
  extra?: { depois?: string; conteudo: React.ReactNode };
  /** Previa do editor: cada pergunta vem num bloco com data-pergunta (para rolar ate ela) e a `emFoco` destacada. */
  emFoco?: string | null;
  marcarPerguntas?: boolean;
};

/**
 * Renderiza um formulario configuravel inteiro (secoes e perguntas).
 * Complemento de uma opcao aparece logo abaixo da pergunta quando a opcao
 * esta marcada; ao desmarcar, o valor dele sai da resposta.
 */
export function Formulario({ form: original, valor, onChange, erros, modo, imagens, recolhivel, semPrimeiroTitulo, emFoco, marcarPerguntas, extra }: Props) {
  // Anamnese da doutora (modo equipe): sem texto de ajuda embaixo das perguntas.
  const form: TFormulario =
    modo === "equipe" ? { ...original, secoes: original.secoes.map((s) => ({ ...s, perguntas: s.perguntas.map(({ ajuda: _a, ...p }) => p) })) } : original;
  const base = useId();
  const visivel = (p: Pergunta) => !p.escondida && !(p.so_equipe && modo !== "equipe");
  const complementos = idsComplemento(form);
  const ativos = complementosAtivos(form, valor);
  const porId = new Map(form.secoes.flatMap((s) => s.perguntas).map((p) => [p.id, p]));
  // Ultimo valor conhecido: duas mudancas seguidas antes de o pai
  // re-renderizar (ex.: autopreenchimento) nao se apagam uma a outra.
  const ultimo = useRef(valor);
  useLayoutEffect(() => {
    ultimo.current = valor;
  }, [valor]);

  function mudar(id: string, v: unknown) {
    const novo: Respostas = { ...ultimo.current };
    if (vazio(v)) delete novo[id];
    else novo[id] = v;
    // Tira os seguimentos que deixaram de valer, em cascata (seguimento de seguimento).
    const limpo = limparComplementosInativos(form, novo);
    ultimo.current = limpo;
    onChange(limpo);
  }

  function campo(p: Pergunta) {
    const props = {
      pergunta: p,
      valor: valor[p.id],
      onChange: (v: unknown) => mudar(p.id, v),
      idBase: `${base}-${p.id}`,
      erro: erros?.[p.id],
    };
    switch (p.tipo) {
      case "lista":
        return <CampoLista {...props} />;
      case "escala_0_10":
      case "escala_1_5":
        return <CampoEscala {...props} />;
      case "sim_nao":
      case "escolha":
      case "multipla":
        return <CampoOpcoes {...props} />;
      case "imagem":
        return <CampoImagem {...props} imagens={imagens} />;
      case "arquivos":
        return <CampoArquivos {...props} imagens={imagens} />;
      default:
        return <CampoTexto {...props} />;
    }
  }

  // A pergunta e, logo abaixo, os seguimentos das opcoes marcadas e o seguimento
  // geral (quando ela tem resposta). Cada seguimento tambem mostra os seus
  // (seguimento de seguimento), ate onde a doutora montou.
  function seguimento(id: string | undefined): React.ReactNode {
    const c = id && ativos.has(id) ? porId.get(id) : undefined;
    return c && visivel(c) ? (
      <div key={c.id} className="fm-complemento">
        {comComplementos(c)}
      </div>
    ) : null;
  }
  function comComplementos(p: Pergunta): React.ReactNode {
    return (
      <>
        {campo(p)}
        {[...new Set(opcoesDe(p).filter((o) => !o.escondida).map((o) => o.complemento))].map((id) => seguimento(id))}
        {seguimento(p.complementoGeral)}
      </>
    );
  }

  const perguntasDe = (s: TFormulario["secoes"][number]) => s.perguntas.filter((p) => visivel(p) && !complementos.has(p.id));
  const primeiraSecao = form.secoes.find((s) => perguntasDe(s).length)?.id;
  const extraNoMeio = !!extra?.depois && form.secoes.some((s) => perguntasDe(s).some((p) => p.id === extra.depois));
  const blocoExtra = extra ? <div className="fm-extra">{extra.conteudo}</div> : null;
  return (
    <div className={modo === "previa" ? "fm fm-previa" : "fm"} data-modo={modo}>
      {form.secoes.map((s) => {
        const perguntas = perguntasDe(s);
        if (!perguntas.length) return null;
        const escondeTitulo = semPrimeiroTitulo && s.id === primeiraSecao;
        const idTitulo = `${base}-secao-${s.id}`;
        const corpo = perguntas.map((p) => {
          const conteudo = comComplementos(p);
          const depoisDela = extraNoMeio && extra?.depois === p.id ? blocoExtra : null;
          return marcarPerguntas ? (
            <Fragment key={p.id}>
              <div className={emFoco === p.id ? "fm-item em-foco" : "fm-item"} data-pergunta={p.id}>
                {conteudo}
              </div>
              {depoisDela}
            </Fragment>
          ) : (
            <Fragment key={p.id}>
              {conteudo}
              {depoisDela}
            </Fragment>
          );
        });
        if (recolhivel) {
          return (
            <details key={s.id} className="fm-secao fm-recolhivel" open>
              <summary>
                <h2 id={idTitulo} className="fm-titulo-secao">
                  {s.titulo}
                </h2>
              </summary>
              <div className="fm-recolhivel-corpo">{corpo}</div>
            </details>
          );
        }
        return (
          <section key={s.id} className="fm-secao" aria-labelledby={idTitulo}>
            <h2 id={idTitulo} className={escondeTitulo ? "so-leitor" : "fm-titulo-secao"}>
              {s.titulo}
            </h2>
            {corpo}
          </section>
        );
      })}
      {extraNoMeio ? null : blocoExtra}
    </div>
  );
}
