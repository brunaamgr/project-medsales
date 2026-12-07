import { idsDescricao, type PropsCampo } from "./comum";
import { AjudaErro, TextoRotulo } from "./Rotulo";

/** Escalas 1 a 5 e 0 a 10: botoes segmentados (radios), alvos de 44px. */
export function CampoEscala({ pergunta: p, valor, onChange, idBase, erro }: PropsCampo) {
  const { idAjuda, idErro, descritoPor } = idsDescricao(idBase, p, erro);
  const [min, max] = p.tipo === "escala_0_10" ? [0, 10] : [1, 5];
  const notas = Array.from({ length: max - min + 1 }, (_, i) => min + i);
  const [baixo, alto] = p.rotulos_escala ?? [];
  return (
    <fieldset className="fm-pergunta fm-grupo" aria-describedby={descritoPor}>
      <legend id={`${idBase}-rotulo`} className="fm-rotulo">
        <TextoRotulo pergunta={p} />
      </legend>
      {/* aria-invalid vale no radiogroup (nao no fieldset nem em cada radio) */}
      <div
        className={p.tipo === "escala_0_10" ? "fm-escala fm-escala-11" : "fm-escala"}
        role="radiogroup"
        aria-labelledby={`${idBase}-rotulo`}
        aria-invalid={erro ? true : undefined}
      >
        {notas.map((n) => {
          const ponta = n === min ? baixo : n === max ? alto : undefined;
          return (
            <label key={n}>
              <input
                type="radio"
                name={idBase}
                value={n}
                checked={valor === n}
                onChange={() => onChange(n)}
                aria-label={ponta ? `${n} (${ponta})` : String(n)}
              />
              <span aria-hidden="true">{n}</span>
            </label>
          );
        })}
      </div>
      {baixo || alto ? (
        <div className="fm-pontas" aria-hidden="true">
          <span>{baixo}</span>
          <span>{alto}</span>
        </div>
      ) : null}
      <AjudaErro pergunta={p} erro={erro} idAjuda={idAjuda} idErro={idErro} />
    </fieldset>
  );
}
