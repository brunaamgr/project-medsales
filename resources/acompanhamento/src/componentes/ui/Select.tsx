"use client";

import { useEffect, useId, useRef, useState, type ComponentProps } from "react";
import { Check, Search } from "lucide-react";
import { classes } from "./classes";

type Opcao = { valor: string; rotulo: string; desativada: boolean };

/** Com mais opcoes que isto, a lista abre com o campo de busca. */
const BUSCA_A_PARTIR = 6;

const semAcento = (t: string) =>
  t
    .normalize("NFD")
    .replace(/[̀-ͯ]/g, "")
    .toLowerCase();

/** Troca o valor do select como o navegador faz, para o onChange do React disparar. */
function escolherNoSelect(el: HTMLSelectElement, valor: string) {
  const definir = Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype, "value")?.set;
  definir?.call(el, valor);
  el.dispatchEvent(new Event("change", { bubbles: true }));
}

/**
 * Menu suspenso do sistema. Por baixo fica o select nativo (valor, leitor de
 * tela e formulario continuam iguais); no computador, abrir mostra a nossa
 * lista, sempre para baixo, no visual do painel e com busca quando ha muitas
 * opcoes. No celular (toque) segue o seletor do proprio aparelho.
 * `pequeno` e a versao compacta para listas em linha.
 */
export function Select({ pequeno, className, style, onMouseDown, onKeyDown, ref, ...resto }: ComponentProps<"select"> & { pequeno?: boolean }) {
  const select = useRef<HTMLSelectElement | null>(null);
  // Quem usa pode passar o proprio ref (ex.: para focar o menu); os dois apontam para o select.
  const ligarRef = (el: HTMLSelectElement | null) => {
    select.current = el;
    if (typeof ref === "function") ref(el);
    else if (ref) (ref as React.RefObject<HTMLSelectElement | null>).current = el;
  };
  const caixa = useRef<HTMLDivElement>(null);
  const busca = useRef<HTMLInputElement>(null);
  const lista = useRef<HTMLUListElement>(null);
  const id = useId();
  const [aberto, setAberto] = useState(false);
  const [opcoes, setOpcoes] = useState<Opcao[]>([]);
  const [filtro, setFiltro] = useState("");
  const [ativa, setAtiva] = useState(0);
  // Valor marcado quando a lista abriu (o select nao e lido durante o desenho).
  const [atual, setAtual] = useState("");

  const visiveis = filtro ? opcoes.filter((o) => semAcento(o.rotulo).includes(semAcento(filtro))) : opcoes;
  const comBusca = opcoes.length >= BUSCA_A_PARTIR;

  function abrir() {
    const el = select.current;
    if (!el || el.disabled) return;
    const lidas = Array.from(el.options).map((o) => ({ valor: o.value, rotulo: o.text, desativada: o.disabled }));
    setOpcoes(lidas);
    setAtual(el.value);
    setFiltro("");
    setAtiva(Math.max(0, lidas.findIndex((o) => o.valor === el.value)));
    setAberto(true);
  }

  function fechar(focar = true) {
    setAberto(false);
    if (focar) select.current?.focus();
  }

  function escolher(o: Opcao | undefined) {
    if (!o || o.desativada || !select.current) return;
    if (o.valor !== select.current.value) escolherNoSelect(select.current, o.valor);
    fechar();
  }

  // Ao abrir: o foco vai para a busca (ou para a lista) e a opcao marcada fica a vista.
  useEffect(() => {
    if (!aberto) return;
    (comBusca ? busca.current : lista.current)?.focus();
    lista.current?.querySelector('[aria-selected="true"]')?.scrollIntoView?.({ block: "nearest" });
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

  function teclaNaLista(e: React.KeyboardEvent) {
    if (e.key === "ArrowDown" || e.key === "ArrowUp") {
      e.preventDefault();
      const passo = e.key === "ArrowDown" ? 1 : -1;
      setAtiva((a) => Math.min(Math.max(0, a + passo), Math.max(0, visiveis.length - 1)));
    } else if (e.key === "Home" || e.key === "End") {
      e.preventDefault();
      setAtiva(e.key === "Home" ? 0 : Math.max(0, visiveis.length - 1));
    } else if (e.key === "Enter") {
      e.preventDefault();
      escolher(visiveis[ativa]);
    } else if (e.key === "Escape") {
      e.preventDefault();
      fechar();
    } else if (e.key === "Tab") {
      fechar(false);
    }
  }

  useEffect(() => {
    lista.current?.querySelector(`[data-indice="${ativa}"]`)?.scrollIntoView?.({ block: "nearest" });
  }, [ativa]);

  return (
    <div ref={caixa} className={classes("ui-escolha", pequeno && "pequeno")} style={style}>
      <select
        ref={ligarRef}
        className={classes("ui-select", pequeno && "pequeno", className)}
        aria-expanded={aberto}
        aria-controls={aberto ? `${id}-lista` : undefined}
        onMouseDown={(e) => {
          onMouseDown?.(e);
          // So o mouse abre a nossa lista; o toque segue com o seletor do aparelho.
          if (e.defaultPrevented || e.button !== 0 || (e.nativeEvent as PointerEvent).pointerType === "touch") return;
          e.preventDefault();
          select.current?.focus();
          if (aberto) fechar();
          else abrir();
        }}
        onKeyDown={(e) => {
          onKeyDown?.(e);
          if (e.defaultPrevented) return;
          if (e.key === "Enter" || e.key === " " || e.key === "F4" || (e.altKey && e.key === "ArrowDown")) {
            e.preventDefault();
            abrir();
          }
        }}
        {...resto}
      />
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
                aria-controls={`${id}-lista`}
                aria-activedescendant={visiveis[ativa] ? `${id}-${ativa}` : undefined}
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
            tabIndex={-1}
            aria-label={resto["aria-label"] ?? "Opções"}
            aria-activedescendant={!comBusca && visiveis[ativa] ? `${id}-${ativa}` : undefined}
            className="ui-escolha-lista"
            onKeyDown={teclaNaLista}
          >
            {visiveis.map((o, i) => {
              const marcada = o.valor === atual;
              return (
                <li
                  key={`${o.valor}-${i}`}
                  id={`${id}-${i}`}
                  data-indice={i}
                  role="option"
                  aria-selected={marcada}
                  aria-disabled={o.desativada || undefined}
                  className={classes("ui-escolha-opcao", i === ativa && "ativa", marcada && "marcada")}
                  onMouseEnter={() => setAtiva(i)}
                  onMouseDown={(e) => e.preventDefault()}
                  onClick={() => escolher(o)}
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
