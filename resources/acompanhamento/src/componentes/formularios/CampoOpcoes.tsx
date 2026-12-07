import { Select } from "@/componentes/ui/Select";
import { MenuMultipla } from "@/componentes/ui/MenuMultipla";
import { useState } from "react";
import { Plus, X } from "lucide-react";
import { comoOutra, ehOutra, LIMITE_OUTRA, marcadas, MAX_OUTRAS, opcoesDe, textoOutra } from "@/lib/formularios/validar";
import { idsDescricao, type PropsCampo } from "./comum";
import { AjudaErro, TextoRotulo } from "./Rotulo";

/** Sim/nao (segmentado), escolha unica (radios ou menu suspenso) e multipla escolha (checkboxes). Opcoes escondidas nao aparecem. */
export function CampoOpcoes({ pergunta: p, valor, onChange, idBase, erro }: PropsCampo) {
  const { idAjuda, idErro, descritoPor } = idsDescricao(idBase, p, erro);
  const opcoes = opcoesDe(p).filter((o) => !o.escondida);
  const multipla = p.tipo === "multipla";
  const atuais = marcadas(valor);
  // "Outra": a resposta pode ir alem das opcoes do modelo (algo pontual da paciente). Sim/nao nao
  // tem, e a doutora pode desligar ("semOutra") quando so valem as opcoes do modelo.
  const comOutra = (p.tipo === "escolha" || multipla) && !p.semOutra;
  const outraUnica = !multipla && ehOutra(atuais[0]) ? textoOutra(atuais[0]) : null;
  const outras = multipla ? atuais.filter(ehOutra) : [];
  const [nova, setNova] = useState("");
  const idOutra = `${idBase}-outra`;

  function acrescentarOutra() {
    const t = nova.trim();
    if (!t || outras.length >= MAX_OUTRAS) return;
    if (!atuais.includes(comoOutra(t))) onChange([...atuais, comoOutra(t)]);
    setNova("");
  }

  const campoOutraUnica =
    outraUnica !== null ? (
      <input
        className="fm-entrada fm-outra"
        aria-label={`Outra opção em "${p.rotulo}"`}
        placeholder="Escreva a outra opção"
        autoFocus={outraUnica === ""}
        maxLength={LIMITE_OUTRA}
        value={outraUnica}
        onChange={(e) => onChange(comoOutra(e.target.value))}
      />
    ) : null;

  // Escolha marcada como "menu suspenso": um select nativo (teclado e leitor de tela de graca).
  if (p.tipo === "escolha" && p.menu) {
    const idCampo = `${idBase}-campo`;
    return (
      <div className="fm-pergunta">
        <label htmlFor={idCampo} className="fm-rotulo">
          <TextoRotulo pergunta={p} />
        </label>
        <Select
          id={idCampo}
          value={outraUnica !== null ? "__outra__" : (atuais[0] ?? "")}
          aria-describedby={descritoPor}
          aria-invalid={erro ? true : undefined}
          aria-required={p.obrigatoria ? true : undefined}
          onChange={(e) => onChange(e.target.value === "__outra__" ? comoOutra(outraUnica ?? "") : e.target.value || undefined)}
        >
          <option value="">Escolha</option>
          {opcoes.map((o) => (
            <option key={o.id} value={o.id}>
              {o.rotulo}
            </option>
          ))}
          {comOutra ? <option value="__outra__">Outra…</option> : null}
        </Select>
        {comOutra ? campoOutraUnica : null}
        <AjudaErro pergunta={p} erro={erro} idAjuda={idAjuda} idErro={idErro} />
      </div>
    );
  }

  function alternar(id: string) {
    if (!multipla) return onChange(id);
    const nova = atuais.includes(id) ? atuais.filter((x) => x !== id) : [...atuais, id];
    onChange(nova.length ? nova : undefined);
  }

  // Multipla marcada como "menu suspenso": um gatilho compacto que abre a lista
  // de caixinhas (poupa espaco em listas longas). "Outra" continua embaixo.
  if (multipla && p.menu) {
    return (
      <fieldset className="fm-pergunta fm-grupo" aria-describedby={descritoPor}>
        <legend id={`${idBase}-rotulo`} className="fm-rotulo">
          <TextoRotulo pergunta={p} />
        </legend>
        <MenuMultipla
          opcoes={opcoes}
          selecionados={new Set(atuais)}
          aoAlternar={alternar}
          ariaLabel={p.rotulo}
          descritoPor={descritoPor}
          invalido={!!erro}
          obrigatoria={p.obrigatoria}
        />
        {outras.length ? (
          <div className="fm-outras-chips">
            {outras.map((x) => (
              <span key={x} className="fm-outra-marcada">
                <span>{textoOutra(x)}</span>
                <button
                  type="button"
                  className="fm-outra-tirar"
                  aria-label={`Tirar "${textoOutra(x)}"`}
                  onClick={() => onChange(atuais.filter((y) => y !== x).length ? atuais.filter((y) => y !== x) : undefined)}
                >
                  <X size={14} aria-hidden="true" />
                </button>
              </span>
            ))}
          </div>
        ) : null}
        {comOutra && outras.length < MAX_OUTRAS ? (
          <div className="fm-outra-nova">
            <input
              id={idOutra}
              className="fm-entrada"
              aria-label={`Acrescentar outra opção em "${p.rotulo}"`}
              placeholder="Acrescentar outra opção"
              maxLength={LIMITE_OUTRA}
              value={nova}
              onChange={(e) => setNova(e.target.value)}
              onKeyDown={(e) => {
                if (e.key === "Enter") {
                  e.preventDefault();
                  acrescentarOutra();
                }
              }}
            />
            <button type="button" className="fm-outra-mais" aria-label="Acrescentar" disabled={!nova.trim()} onClick={acrescentarOutra}>
              <Plus size={16} aria-hidden="true" />
            </button>
          </div>
        ) : null}
        <AjudaErro pergunta={p} erro={erro} idAjuda={idAjuda} idErro={idErro} />
      </fieldset>
    );
  }

  return (
    <fieldset className="fm-pergunta fm-grupo" aria-describedby={descritoPor}>
      <legend id={`${idBase}-rotulo`} className="fm-rotulo">
        <TextoRotulo pergunta={p} />
      </legend>
      {/* aria-invalid: no radiogroup (escolha unica e sim/nao) ou em cada checkbox (multipla) */}
      <div
        className={p.tipo === "sim_nao" ? "fm-sim-nao" : "fm-opcoes"}
        role={multipla ? undefined : "radiogroup"}
        aria-labelledby={multipla ? undefined : `${idBase}-rotulo`}
        aria-invalid={!multipla && erro ? true : undefined}
      >
        {opcoes.map((o) => (
          <label key={o.id} className="fm-opcao">
            <input
              type={multipla ? "checkbox" : "radio"}
              name={idBase}
              value={o.id}
              aria-invalid={multipla && erro ? true : undefined}
              checked={atuais.includes(o.id)}
              onChange={() => alternar(o.id)}
            />
            <span>{o.rotulo}</span>
          </label>
        ))}
        {/* Unica: "Outra" abre o campo; multipla: as que ela acrescentou aparecem marcadas, com X para tirar. */}
        {comOutra && !multipla ? (
          <label className="fm-opcao">
            <input type="radio" name={idBase} value="__outra__" checked={outraUnica !== null} onChange={() => onChange(comoOutra(outraUnica ?? ""))} />
            <span>Outra</span>
          </label>
        ) : null}
        {outras.map((x) => (
          <span key={x} className="fm-outra-marcada">
            <span>{textoOutra(x)}</span>
            <button type="button" className="fm-outra-tirar" aria-label={`Tirar "${textoOutra(x)}"`} onClick={() => onChange(atuais.filter((y) => y !== x).length ? atuais.filter((y) => y !== x) : undefined)}>
              <X size={14} aria-hidden="true" />
            </button>
          </span>
        ))}
      </div>
      {!multipla ? campoOutraUnica : null}
      {comOutra && multipla && outras.length < MAX_OUTRAS ? (
        <div className="fm-outra-nova">
          <input
            id={idOutra}
            className="fm-entrada"
            aria-label={`Acrescentar outra opção em "${p.rotulo}"`}
            placeholder="Acrescentar outra opção"
            maxLength={LIMITE_OUTRA}
            value={nova}
            onChange={(e) => setNova(e.target.value)}
            onKeyDown={(e) => {
              if (e.key === "Enter") {
                e.preventDefault();
                acrescentarOutra();
              }
            }}
          />
          <button type="button" className="fm-outra-mais" aria-label="Acrescentar" disabled={!nova.trim()} onClick={acrescentarOutra}>
            <Plus size={16} aria-hidden="true" />
          </button>
        </div>
      ) : null}
      <AjudaErro pergunta={p} erro={erro} idAjuda={idAjuda} idErro={idErro} />
    </fieldset>
  );
}
