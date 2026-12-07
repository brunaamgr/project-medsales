"use client";

import { useLayoutEffect, useRef, type ComponentProps, type ReactNode } from "react";
import { classes } from "./classes";

/** "+ adicionar ..." so em texto, na cor da marca. O "+" e decorativo: o nome acessivel e o texto. */
export function BotaoAdicionar({ className, children, type = "button", ...resto }: ComponentProps<"button">) {
  return (
    <button type={type} className={classes("ui-adicionar", className)} {...resto}>
      <span aria-hidden="true">+</span>
      {children}
    </button>
  );
}

/** × cinza para tirar uma linha. `rotulo` e o nome lido pelo leitor de tela (ex.: "Remover item 2"). */
export function BotaoRemover({ rotulo, className, type = "button", ...resto }: Omit<ComponentProps<"button">, "children"> & { rotulo: string }) {
  return (
    <button type={type} aria-label={rotulo} title={rotulo} className={classes("ui-remover", className)} {...resto}>
      <span aria-hidden="true">×</span>
    </button>
  );
}

const FOCAVEL = "input:not([type=hidden]), select, textarea, button, [tabindex]:not([tabindex='-1'])";

type Pendente = { tipo: "adicionou"; total: number } | { tipo: "removeu"; indice: number; total: number } | null;

/**
 * Foco de uma lista editavel (LinhaRepetida, EditorItens, EditorPassos). Cada
 * linha e um filho direto de `lista` com `data-linha`; o × dela tem a classe
 * `ui-remover`. Adicionar leva ao primeiro campo da linha nova (nunca ao ×);
 * tirar leva ao × da linha que ficou no lugar (ou a anterior) e, sem linhas,
 * ao "+ adicionar". Se a contagem nao mudou (quem chamou recusou), o alvo
 * pendente e descartado: nao rouba o foco numa mudanca futura.
 */
export function useFocoDasLinhas(total: number) {
  const lista = useRef<HTMLElement | null>(null);
  const adicionar = useRef<HTMLButtonElement | null>(null);
  const pendente = useRef<Pendente>(null);

  useLayoutEffect(() => {
    const p = pendente.current;
    if (!p) return;
    pendente.current = null;
    if (p.total === total) return;
    const linhas = lista.current ? Array.from(lista.current.querySelectorAll<HTMLElement>(":scope > [data-linha]")) : [];
    if (p.tipo === "adicionou") {
      const ultima = linhas[linhas.length - 1];
      const campos = ultima ? Array.from(ultima.querySelectorAll<HTMLElement>(FOCAVEL)) : [];
      campos.find((c) => !c.classList.contains("ui-remover"))?.focus();
      return;
    }
    if (linhas.length === 0) {
      adicionar.current?.focus();
      return;
    }
    linhas[Math.min(p.indice, linhas.length - 1)]?.querySelector<HTMLElement>(".ui-remover")?.focus();
  });

  return {
    listaRef: lista,
    adicionarRef: adicionar,
    adicionou: () => {
      pendente.current = { tipo: "adicionou", total };
    },
    removeu: (indice: number) => {
      pendente.current = { tipo: "removeu", indice, total };
    },
  };
}

type Props<T> = {
  itens: T[];
  chave: (item: T, i: number) => string;
  /** Campos de uma linha. */
  children: (item: T, i: number) => ReactNode;
  rotuloRemover: (item: T, i: number) => string;
  aoRemover: (i: number) => void;
  rotuloAdicionar: string;
  aoAdicionar: () => void;
  /** Texto quando nao ha linhas. */
  vazio?: ReactNode;
  desabilitado?: boolean;
  className?: string;
};

/**
 * Lista editavel no padrao Mychelle: cada linha com seus campos e um × no fim,
 * e "+ adicionar ..." embaixo. Foco: ao adicionar vai para o primeiro campo da
 * linha nova; ao tirar vai para o × da linha que ficou no lugar (ou a anterior),
 * e sem linhas vai para o "+ adicionar".
 */
export function LinhaRepetida<T>({
  itens,
  chave,
  children,
  rotuloRemover,
  aoRemover,
  rotuloAdicionar,
  aoAdicionar,
  vazio,
  desabilitado,
  className,
}: Props<T>) {
  const total = itens.length;
  const { listaRef, adicionarRef, adicionou, removeu } = useFocoDasLinhas(total);

  return (
    <div className={classes("ui-linhas", className)}>
      {total === 0 ? (
        vazio ? <p className="ui-vazio">{vazio}</p> : null
      ) : (
        <ul ref={listaRef as React.RefObject<HTMLUListElement | null>} className="ui-linhas-lista">
          {itens.map((item, i) => (
            <li key={chave(item, i)} className="ui-linha" data-linha>
              <div className="ui-linha-campos">{children(item, i)}</div>
              <BotaoRemover
                rotulo={rotuloRemover(item, i)}
                disabled={desabilitado}
                onClick={() => {
                  removeu(i);
                  aoRemover(i);
                }}
              />
            </li>
          ))}
        </ul>
      )}
      <BotaoAdicionar
        ref={adicionarRef}
        disabled={desabilitado}
        onClick={() => {
          adicionou();
          aoAdicionar();
        }}
      >
        {rotuloAdicionar}
      </BotaoAdicionar>
    </div>
  );
}
