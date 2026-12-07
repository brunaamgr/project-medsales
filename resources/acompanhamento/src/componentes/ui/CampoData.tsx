"use client";

import { useEffect, useRef, useState, type ComponentProps } from "react";
import { CalendarDays, ChevronLeft, ChevronRight } from "lucide-react";
import { classes } from "./classes";

const MESES = ["janeiro", "fevereiro", "março", "abril", "maio", "junho", "julho", "agosto", "setembro", "outubro", "novembro", "dezembro"];
const SEMANA = ["S", "T", "Q", "Q", "S", "S", "D"];
const SEMANA_LONGA = ["segunda", "terça", "quarta", "quinta", "sexta", "sábado", "domingo"];

const doisDig = (n: number) => String(n).padStart(2, "0");
const iso = (a: number, m: number, d: number) => `${a}-${doisDig(m + 1)}-${doisDig(d)}`;
const valido = (v: string) => /^\d{4}-\d{2}-\d{2}$/.test(v);

function hojeLocal(): string {
  const h = new Date();
  return iso(h.getFullYear(), h.getMonth(), h.getDate());
}

/** Troca o valor do input como o navegador faz, para o onChange do React disparar. */
function escolherNoInput(el: HTMLInputElement, valor: string) {
  const definir = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, "value")?.set;
  definir?.call(el, valor);
  el.dispatchEvent(new Event("input", { bubbles: true }));
}

/** Dias do mes em semanas que comecam na segunda (null = casa vazia). */
export function diasDoMes(ano: number, mes: number): (number | null)[] {
  const primeiro = (new Date(ano, mes, 1).getDay() + 6) % 7;
  const total = new Date(ano, mes + 1, 0).getDate();
  const casas: (number | null)[] = Array.from({ length: primeiro }, () => null);
  for (let d = 1; d <= total; d++) casas.push(d);
  while (casas.length % 7) casas.push(null);
  return casas;
}

/**
 * Campo de data do sistema. Por baixo fica o input de data nativo (valor,
 * digitar, leitor de tela e formulario continuam iguais); no computador,
 * clicar abre o nosso calendario, minimalista e nas cores da marca. No
 * celular (toque) segue o seletor do proprio aparelho, como o Select.
 */
export function CampoData({ className, style, onMouseDown, onKeyDown, ref, ...resto }: Omit<ComponentProps<"input">, "type">) {
  const input = useRef<HTMLInputElement | null>(null);
  const ligarRef = (el: HTMLInputElement | null) => {
    input.current = el;
    if (typeof ref === "function") ref(el);
    else if (ref) (ref as React.RefObject<HTMLInputElement | null>).current = el;
  };
  const caixa = useRef<HTMLDivElement>(null);
  const grade = useRef<HTMLDivElement>(null);
  const [aberto, setAberto] = useState(false);
  const [vista, setVista] = useState({ ano: 2026, mes: 0 });
  const [atual, setAtual] = useState("");
  const [foco, setFoco] = useState("");
  const [hoje, setHoje] = useState("");
  const [limites, setLimites] = useState<{ min: string; max: string }>({ min: "", max: "" });

  function abrir() {
    const el = input.current;
    if (!el || el.disabled || el.readOnly) return;
    const h = hojeLocal();
    const base = valido(el.value) ? el.value : h;
    const [a, m] = base.split("-").map(Number);
    setVista({ ano: a, mes: m - 1 });
    setAtual(el.value);
    setFoco(base);
    setHoje(h);
    setLimites({ min: el.min, max: el.max });
    setAberto(true);
  }

  function fechar(focar = true) {
    setAberto(false);
    if (focar) input.current?.focus();
  }

  const fora = (d: string) => (!!limites.min && d < limites.min) || (!!limites.max && d > limites.max);

  function escolher(d: string) {
    if (!input.current || (d && fora(d))) return;
    if (d !== input.current.value) escolherNoInput(input.current, d);
    fechar();
  }

  function mudarMes(passo: number) {
    setVista((v) => {
      const n = new Date(v.ano, v.mes + passo, 1);
      return { ano: n.getFullYear(), mes: n.getMonth() };
    });
  }

  function moverFoco(dias: number) {
    const [a, m, d] = foco.split("-").map(Number);
    const n = new Date(a, m - 1, d + dias);
    setFoco(iso(n.getFullYear(), n.getMonth(), n.getDate()));
    setVista({ ano: n.getFullYear(), mes: n.getMonth() });
  }

  // Clique fora fecha.
  useEffect(() => {
    if (!aberto) return;
    const cliqueFora = (e: MouseEvent) => {
      if (!caixa.current?.contains(e.target as Node)) setAberto(false);
    };
    document.addEventListener("mousedown", cliqueFora);
    return () => document.removeEventListener("mousedown", cliqueFora);
  }, [aberto]);

  // O dia em foco (teclado) recebe o foco de verdade.
  useEffect(() => {
    if (aberto) grade.current?.querySelector<HTMLButtonElement>(`[data-dia="${foco}"]`)?.focus();
  }, [aberto, foco]);

  function teclaNaGrade(e: React.KeyboardEvent) {
    const passos: Record<string, number> = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7 };
    if (e.key in passos) {
      e.preventDefault();
      moverFoco(passos[e.key]);
    } else if (e.key === "PageUp" || e.key === "PageDown") {
      e.preventDefault();
      const [a, m, d] = foco.split("-").map(Number);
      const n = new Date(a, m - 1 + (e.key === "PageUp" ? -1 : 1), 1);
      const ultimo = new Date(n.getFullYear(), n.getMonth() + 1, 0).getDate();
      setFoco(iso(n.getFullYear(), n.getMonth(), Math.min(d, ultimo)));
      setVista({ ano: n.getFullYear(), mes: n.getMonth() });
    } else if (e.key === "Escape") {
      e.preventDefault();
      fechar();
    } else if (e.key === "Tab") {
      fechar(false);
    }
  }

  // Anos para pular direto (nascimento precisa ir longe): 100 para tras e 10 para frente.
  const anoBase = Number(hojeLocal().slice(0, 4));
  const anos: number[] = [];
  for (let a = anoBase + 10; a >= anoBase - 100; a--) anos.push(a);
  if (!anos.includes(vista.ano)) anos.push(vista.ano);

  return (
    // O estilo da caixa vai no proprio input: assim o foco (borda da marca) e um so.
    <div ref={caixa} className="ui-data">
      <input
        ref={ligarRef}
        type="date"
        className={className}
        style={style}
        aria-expanded={aberto}
        onMouseDown={(e) => {
          onMouseDown?.(e);
          // So o mouse abre o nosso calendario; o toque segue com o seletor do aparelho.
          if (e.defaultPrevented || e.button !== 0 || (e.nativeEvent as PointerEvent).pointerType === "touch") return;
          if (!aberto) abrir();
        }}
        onKeyDown={(e) => {
          onKeyDown?.(e);
          if (e.defaultPrevented) return;
          if (e.key === "F4" || (e.altKey && e.key === "ArrowDown")) {
            e.preventDefault();
            abrir();
          } else if (e.key === "Escape" && aberto) {
            fechar();
          }
        }}
        {...resto}
      />
      <button
        type="button"
        className="ui-data-icone"
        tabIndex={-1}
        aria-hidden="true"
        disabled={resto.disabled}
        onMouseDown={(e) => {
          e.preventDefault();
          if (aberto) fechar();
          else abrir();
        }}
      >
        <CalendarDays size={16} />
      </button>
      {aberto ? (
        <div className="ui-data-pop" role="dialog" aria-label="Escolher data">
          <div className="ui-data-topo">
            <button type="button" className="ui-data-seta" aria-label="Mês anterior" onClick={() => mudarMes(-1)}>
              <ChevronLeft size={16} aria-hidden="true" />
            </button>
            <div className="ui-data-titulo">
              <select aria-label="Mês" value={vista.mes} onChange={(e) => setVista((v) => ({ ...v, mes: Number(e.target.value) }))}>
                {MESES.map((m, i) => (
                  <option key={m} value={i}>
                    {m}
                  </option>
                ))}
              </select>
              <select aria-label="Ano" value={vista.ano} onChange={(e) => setVista((v) => ({ ...v, ano: Number(e.target.value) }))}>
                {anos.map((a) => (
                  <option key={a} value={a}>
                    {a}
                  </option>
                ))}
              </select>
            </div>
            <button type="button" className="ui-data-seta" aria-label="Próximo mês" onClick={() => mudarMes(1)}>
              <ChevronRight size={16} aria-hidden="true" />
            </button>
          </div>
          <div className="ui-data-semana" aria-hidden="true">
            {SEMANA.map((s, i) => (
              <span key={i}>{s}</span>
            ))}
          </div>
          <div ref={grade} className="ui-data-grade" role="grid" aria-label={`${MESES[vista.mes]} de ${vista.ano}`} onKeyDown={teclaNaGrade}>
            {diasDoMes(vista.ano, vista.mes).map((d, i) => {
              if (d === null) return <span key={`v${i}`} />;
              const dia = iso(vista.ano, vista.mes, d);
              const bloqueado = fora(dia);
              return (
                <button
                  key={dia}
                  type="button"
                  data-dia={dia}
                  tabIndex={dia === foco ? 0 : -1}
                  disabled={bloqueado}
                  aria-pressed={dia === atual}
                  aria-label={`${d} de ${MESES[vista.mes]} de ${vista.ano}, ${SEMANA_LONGA[i % 7]}`}
                  className={classes("ui-data-dia", dia === atual && "marcado", dia === hoje && "hoje")}
                  onClick={() => escolher(dia)}
                >
                  {d}
                </button>
              );
            })}
          </div>
          <div className="ui-data-rodape">
            <button type="button" className="ui-data-link" disabled={fora(hoje)} onClick={() => escolher(hoje)}>
              Hoje
            </button>
            {!resto.required ? (
              <button type="button" className="ui-data-link" onClick={() => escolher("")}>
                Limpar
              </button>
            ) : null}
          </div>
        </div>
      ) : null}
    </div>
  );
}
