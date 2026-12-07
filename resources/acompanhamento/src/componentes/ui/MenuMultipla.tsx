"use client";

import { useEffect, useId, useRef, useState } from "react";
import { Check, Search } from "lucide-react";
import { classes } from "./classes";

type Opc = { id: string; rotulo: string };

/** Com mais opcoes que isto, a lista abre com o campo de busca. */
const BUSCA_A_PARTIR = 6;

const semAcento = (t: string) =>
  t
    .normalize("NFD")
    .replace(/[̀-ͯ]/g, "")
    .toLowerCase();

/**
 * Menu suspenso de MULTIPLA escolha: um gatilho compacto (mostra "Escolha" ou
 * as opcoes marcadas) que abre uma lista de caixinhas. Ao contrario do Select
 * (que escolhe uma so), aqui marca varias e a lista fica aberta. Funciona no
 * computador e no celular (nao usa o seletor nativo, que nao serve para marcar
 * varias). Busca quando ha muitas opcoes; teclado e leitor de tela incluidos.
 */
export function MenuMultipla({
  opcoes,
  selecionados,
  aoAlternar,
  ariaLabel,
  descritoPor,
  invalido,
  obrigatoria,
  placeholder = "Escolha",
}: {
  opcoes: Opc[];
  selecionados: Set<string>;
  aoAlternar: (id: string) => void;
  ariaLabel: string;
  descritoPor?: string;
  invalido?: boolean;
  obrigatoria?: boolean;
  placeholder?: string;
}) {
  const caixa = useRef<HTMLDivElement>(null);
  const gatilho = useRef<HTMLButtonElement>(null);
  const busca = useRef<HTMLInputElement>(null);
  const lista = useRef<HTMLUListElement>(null);
  const id = useId();
  const [aberto, setAberto] = useState(false);
  const [filtro, setFiltro] = useState("");
  const [ativa, setAtiva] = useState(0);

  const visiveis = filtro ? opcoes.filter((o) => semAcento(o.rotulo).includes(semAcento(filtro))) : opcoes;
  const comBusca = opcoes.length >= BUSCA_A_PARTIR;
  const escolhidas = opcoes.filter((o) => selecionados.has(o.id));
  const resumo = escolhidas.length ? escolhidas.map((o) => o.rotulo).join(", ") : placeholder;

  function abrir() {
    setFiltro("");
    setAtiva(0);
    setAberto(true);
  }
  function fechar(focar = true) {
    setAberto(false);
    if (focar) gatilho.current?.focus();
  }

  // Ao abrir: foco na busca (ou na lista).
  useEffect(() => {
    if (!aberto) return;
    (comBusca ? busca.current : lista.current)?.focus();
  }, [aberto, comBusca]);

  // Clique fora fecha.
  useEffect(() => {
    if (!aberto) return;
    const fora = (e: MouseEvent) => {
      if (!caixa.current?.contains(e.target as Node)) setAberto(false);
    };
    document.addEventListener("mousedown", fora);
    return () => document.removeEventListener("mousedown", fora);
  }, [aberto]);

  useEffect(() => {
    lista.current?.querySelector(`[data-indice="${ativa}"]`)?.scrollIntoView?.({ block: "nearest" });
  }, [ativa]);

  function teclaNaLista(e: React.KeyboardEvent) {
    if (e.key === "ArrowDown" || e.key === "ArrowUp") {
      e.preventDefault();
      const passo = e.key === "ArrowDown" ? 1 : -1;
      setAtiva((a) => Math.min(Math.max(0, a + passo), Math.max(0, visiveis.length - 1)));
    } else if (e.key === "Home" || e.key === "End") {
      e.preventDefault();
      setAtiva(e.key === "Home" ? 0 : Math.max(0, visiveis.length - 1));
    } else if (e.key === "Enter" || e.key === " ") {
      // Marca/desmarca sem fechar (pode escolher varias).
      e.preventDefault();
      const o = visiveis[ativa];
      if (o) aoAlternar(o.id);
    } else if (e.key === "Escape") {
      e.preventDefault();
      fechar();
    } else if (e.key === "Tab") {
      fechar(false);
    }
  }

  return (
    <div ref={caixa} className="ui-escolha">
      <button
        ref={gatilho}
        type="button"
        className={classes("ui-select", "ui-multi-gatilho", !escolhidas.length && "ui-multi-vazio", invalido && "ui-multi-invalido")}
        aria-haspopup="listbox"
        aria-expanded={aberto}
        aria-label={obrigatoria ? `${ariaLabel} (obrigatória)` : ariaLabel}
        aria-describedby={descritoPor}
        onClick={() => (aberto ? fechar() : abrir())}
        onKeyDown={(e) => {
          if (e.key === "ArrowDown" || e.key === "Enter" || e.key === " ") {
            e.preventDefault();
            abrir();
          }
        }}
      >
        <span className="ui-multi-resumo">{resumo}</span>
      </button>
      {aberto ? (
        <div className="ui-escolha-pop">
          {comBusca ? (
            <label className="ui-escolha-busca">
              <Search size={15} aria-hidden="true" />
              <input
                ref={busca}
                type="text"
                aria-label="Pesquisar"
                placeholder="Pesquisar"
                autoComplete="off"
                value={filtro}
                onChange={(e) => {
                  setFiltro(e.target.value);
                  setAtiva(0);
                }}
                onKeyDown={teclaNaLista}
              />
            </label>
          ) : null}
          <ul
            ref={lista}
            id={`${id}-lista`}
            role="listbox"
            aria-multiselectable="true"
            tabIndex={-1}
            aria-label={ariaLabel}
            className="ui-escolha-lista"
            onKeyDown={teclaNaLista}
          >
            {visiveis.map((o, i) => {
              const marcada = selecionados.has(o.id);
              return (
                <li
                  key={o.id}
                  id={`${id}-${i}`}
                  data-indice={i}
                  role="option"
                  aria-selected={marcada}
                  className={classes("ui-escolha-opcao", i === ativa && "ativa", marcada && "marcada")}
                  onMouseEnter={() => setAtiva(i)}
                  onMouseDown={(e) => e.preventDefault()}
                  onClick={() => aoAlternar(o.id)}
                >
                  <span>{o.rotulo}</span>
                  {marcada ? <Check size={15} aria-hidden="true" /> : null}
                </li>
              );
            })}
            {visiveis.length === 0 ? <li className="ui-escolha-vazia">Nada encontrado</li> : null}
          </ul>
        </div>
      ) : null}
    </div>
  );
}
