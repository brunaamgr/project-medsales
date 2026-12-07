"use client";

import { useEffect, useId, useRef, useState } from "react";
import { Check, ChevronDown, Plus, Search } from "lucide-react";
import { classes } from "@/componentes/ui/classes";

/** Unidades mais usadas nas perguntas de numero (a busca acha; o que faltar, ela cria). */
export const UNIDADES: { grupo: string; itens: string[] }[] = [
  { grupo: "Peso e medidas", itens: ["kg", "g", "cm", "m", "mm", "kg/m²", "%"] },
  { grupo: "Líquidos e porções", itens: ["L", "mL", "copos", "xícaras", "colheres", "porções", "unidades"] },
  { grupo: "Remédios e suplementos", itens: ["mg", "mcg", "UI", "comprimidos", "cápsulas", "gotas", "doses"] },
  { grupo: "Tempo e frequência", itens: ["horas", "minutos", "segundos", "dias", "semanas", "meses", "anos", "vezes", "vezes por dia", "vezes por semana"] },
  { grupo: "Atividade", itens: ["passos", "km", "kcal", "séries", "repetições"] },
  { grupo: "Sinais e exames", itens: ["bpm", "mmHg", "°C", "mg/dL", "g/dL", "ng/mL", "pg/mL", "µUI/mL", "UI/L", "mEq/L", "mmol/L"] },
  { grupo: "Outros", itens: ["pontos", "nota"] },
];

const semAcento = (t: string) =>
  t
    .normalize("NFD")
    .replace(/[̀-ͯ]/g, "")
    .toLowerCase();

/**
 * Menu da unidade da pergunta de numero: abre para baixo, com busca; se a
 * unidade nao estiver na lista, "Usar ..." cria com o texto digitado.
 * "Sem unidade" limpa.
 */
export function MenuUnidade({ valor, onChange, rotulo = "Unidade" }: { valor: string; onChange: (u: string) => void; rotulo?: string }) {
  const id = useId();
  const caixa = useRef<HTMLDivElement>(null);
  const botao = useRef<HTMLButtonElement>(null);
  const busca = useRef<HTMLInputElement>(null);
  const [aberto, setAberto] = useState(false);
  const [filtro, setFiltro] = useState("");

  useEffect(() => {
    if (!aberto) return;
    busca.current?.focus();
    const fora = (e: MouseEvent) => {
      if (!caixa.current?.contains(e.target as Node)) setAberto(false);
    };
    document.addEventListener("mousedown", fora);
    return () => document.removeEventListener("mousedown", fora);
  }, [aberto]);

  function escolher(u: string) {
    onChange(u);
    setAberto(false);
    setFiltro("");
    botao.current?.focus();
  }

  const f = semAcento(filtro.trim());
  const grupos = UNIDADES.map((g) => ({ ...g, itens: g.itens.filter((u) => !f || semAcento(u).includes(f) || semAcento(g.grupo).includes(f)) })).filter((g) => g.itens.length);
  const todas = new Set(UNIDADES.flatMap((g) => g.itens.map(semAcento)));
  const nova = filtro.trim().slice(0, 20);
  const podeCriar = !!nova && !todas.has(semAcento(nova));
  // A unidade ja escolhida que nao esta na lista (criada antes) aparece no topo.
  const propria = valor && !todas.has(semAcento(valor)) ? valor : null;
  const criar = (
    <li role="option" aria-selected={false} className="ui-escolha-opcao menu-unidade-criar" onMouseDown={(e) => e.preventDefault()} onClick={() => escolher(nova)}>
      <Plus size={15} aria-hidden="true" />
      <span>{`Usar "${nova}"`}</span>
    </li>
  );

  return (
    <div ref={caixa} className="ui-escolha menu-unidade">
      <button
        ref={botao}
        type="button"
        className="ui-select menu-unidade-botao"
        aria-haspopup="listbox"
        aria-expanded={aberto}
        aria-controls={aberto ? `${id}-lista` : undefined}
        aria-label={`${rotulo}: ${valor || "sem unidade"}`}
        onClick={() => setAberto((a) => !a)}
        onKeyDown={(e) => {
          if (e.key === "ArrowDown" || e.key === "Enter" || e.key === " ") {
            e.preventDefault();
            setAberto(true);
          }
        }}
      >
        <span className={valor ? undefined : "menu-unidade-vazia"}>{valor || "Sem unidade"}</span>
        <ChevronDown size={16} aria-hidden="true" />
      </button>
      {aberto ? (
        <div className="ui-escolha-pop menu-unidade-pop">
          <label className="ui-escolha-busca">
            <Search size={15} aria-hidden="true" />
            <input
              ref={busca}
              type="text"
              aria-label="Pesquisar ou criar unidade"
              placeholder="Pesquisar ou criar"
              autoComplete="off"
              maxLength={20}
              value={filtro}
              onChange={(e) => setFiltro(e.target.value)}
              onKeyDown={(e) => {
                if (e.key === "Escape") {
                  e.preventDefault();
                  setAberto(false);
                  botao.current?.focus();
                } else if (e.key === "Enter") {
                  e.preventDefault();
                  const primeira = grupos[0]?.itens[0];
                  if (primeira && f) escolher(primeira);
                  else if (podeCriar) escolher(nova);
                }
              }}
            />
          </label>
          <ul id={`${id}-lista`} role="listbox" aria-label={rotulo} className="ui-escolha-lista menu-unidade-lista">
            {podeCriar && !grupos.length ? criar : null}
            {!f ? (
              <li role="option" aria-selected={!valor} className={classes("ui-escolha-opcao", !valor && "marcada")} onMouseDown={(e) => e.preventDefault()} onClick={() => escolher("")}>
                <span>Sem unidade</span>
                {!valor ? <Check size={15} aria-hidden="true" /> : null}
              </li>
            ) : null}
            {propria && !f ? (
              <li role="option" aria-selected className="ui-escolha-opcao marcada" onMouseDown={(e) => e.preventDefault()} onClick={() => escolher(propria)}>
                <span>{propria}</span>
                <Check size={15} aria-hidden="true" />
              </li>
            ) : null}
            {grupos.map((g) => (
              <li key={g.grupo} role="presentation" className="menu-unidade-grupo">
                <span className="menu-unidade-titulo">{g.grupo}</span>
                <ul role="presentation">
                  {g.itens.map((u) => (
                    <li
                      key={`${g.grupo}-${u}`}
                      role="option"
                      aria-selected={u === valor}
                      className={classes("ui-escolha-opcao", u === valor && "marcada")}
                      onMouseDown={(e) => e.preventDefault()}
                      onClick={() => escolher(u)}
                    >
                      <span>{u}</span>
                      {u === valor ? <Check size={15} aria-hidden="true" /> : null}
                    </li>
                  ))}
                </ul>
              </li>
            ))}
            {/* Achou parecidas: o "Usar ..." fica no fim; nao achou nada: no topo. */}
            {podeCriar && grupos.length ? criar : null}
            {!grupos.length && !podeCriar ? <li className="ui-escolha-vazia">Nada encontrado</li> : null}
          </ul>
        </div>
      ) : null}
    </div>
  );
}
