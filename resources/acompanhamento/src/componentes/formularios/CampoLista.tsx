"use client";

import { useState } from "react";
import { Check, Plus, X } from "lucide-react";
import { LIMITE_ITEM_LISTA, MAX_ITENS_LISTA } from "@/lib/formularios/validar";
import { idsDescricao, type PropsCampo } from "./comum";
import { AjudaErro, TextoRotulo } from "./Rotulo";

/**
 * Lista (checklist): quem responde vai acrescentando os itens na hora
 * (ex.: principais sintomas). Cada item fica numa linha com um X para tirar.
 */
export function CampoLista({ pergunta: p, valor, onChange, idBase, erro }: PropsCampo) {
  const { idAjuda, idErro, descritoPor } = idsDescricao(idBase, p, erro);
  const itens = Array.isArray(valor) ? (valor as unknown[]).filter((x): x is string => typeof x === "string") : [];
  const [novo, setNovo] = useState("");
  const cheio = itens.length >= MAX_ITENS_LISTA;

  function acrescentar() {
    const t = novo.trim();
    if (!t || cheio) return;
    if (!itens.some((x) => x.trim().toLowerCase() === t.toLowerCase())) onChange([...itens, t]);
    setNovo("");
  }

  function tirar(i: number) {
    const resto = itens.filter((_, k) => k !== i);
    onChange(resto.length ? resto : undefined);
  }

  return (
    <fieldset className="fm-pergunta fm-grupo" aria-describedby={descritoPor}>
      <legend className="fm-rotulo">
        <TextoRotulo pergunta={p} />
      </legend>
      {itens.length ? (
        <ul className="fm-lista" aria-label={`Itens de "${p.rotulo}"`}>
          {itens.map((t, i) => (
            <li key={`${t}-${i}`} className="fm-lista-item">
              <span className="fm-lista-marca" aria-hidden="true">
                <Check size={14} />
              </span>
              <span className="fm-lista-texto">{t}</span>
              <button type="button" className="fm-lista-tirar" aria-label={`Tirar "${t}"`} onClick={() => tirar(i)}>
                <X size={15} aria-hidden="true" />
              </button>
            </li>
          ))}
        </ul>
      ) : null}
      {cheio ? null : (
        <div className="fm-outra-nova">
          <input
            className="fm-entrada"
            aria-label={`Acrescentar item em "${p.rotulo}"`}
            aria-invalid={erro ? true : undefined}
            placeholder={itens.length ? "Acrescentar outro item" : "Escreva o primeiro item"}
            maxLength={LIMITE_ITEM_LISTA}
            value={novo}
            onChange={(e) => setNovo(e.target.value)}
            onKeyDown={(e) => {
              if (e.key === "Enter") {
                e.preventDefault();
                acrescentar();
              }
            }}
          />
          <button type="button" className="fm-outra-mais" aria-label="Acrescentar item" disabled={!novo.trim()} onClick={acrescentar}>
            <Plus size={16} aria-hidden="true" />
          </button>
        </div>
      )}
      <AjudaErro pergunta={p} erro={erro} idAjuda={idAjuda} idErro={idErro} />
    </fieldset>
  );
}
