import { LIMITE_TEXTO, LIMITE_TEXTO_LONGO } from "@/lib/formularios/validar";
import { idsDescricao, type PropsCampo } from "./comum";
import { AjudaErro, TextoRotulo } from "./Rotulo";
import { CampoData } from "@/componentes/ui/CampoData";

/** Texto curto, texto longo, numero (com unidade) e data. */
export function CampoTexto({ pergunta: p, valor, onChange, idBase, erro }: PropsCampo) {
  const { idAjuda, idErro, descritoPor } = idsDescricao(idBase, p, erro);
  const idCampo = `${idBase}-campo`;
  const texto = typeof valor === "string" || typeof valor === "number" ? String(valor) : "";
  const comum = {
    id: idCampo,
    className: "fm-entrada",
    value: texto,
    "aria-describedby": descritoPor,
    "aria-invalid": erro ? true : undefined,
    "aria-required": p.obrigatoria ? true : undefined,
  } as const;
  const mudar = (v: string) => onChange(v === "" ? undefined : v);

  let controle;
  if (p.tipo === "texto_longo") {
    controle = <textarea {...comum} rows={4} maxLength={LIMITE_TEXTO_LONGO} onChange={(e) => mudar(e.target.value)} />;
  } else if (p.tipo === "numero") {
    controle = (
      <span className="fm-numero">
        <input {...comum} type="text" inputMode="decimal" autoComplete="off" onChange={(e) => mudar(e.target.value)} />
        {p.unidade ? <span className="fm-unidade">{p.unidade}</span> : null}
      </span>
    );
  } else if (p.tipo === "data" && p.com_hora) {
    // Data e hora: os dois campos lado a lado, gravados juntos ("AAAA-MM-DDTHH:MM").
    const [dia = "", hora = ""] = texto.split("T");
    const juntar = (d: string, h: string) => mudar(d || h ? `${d}T${h}` : "");
    controle = (
      <span className="fm-data-hora">
        <CampoData {...comum} value={dia} onChange={(e) => juntar(e.target.value, hora)} />
        <input
          className="fm-entrada"
          type="time"
          aria-label={`Hora de "${p.rotulo}"`}
          aria-invalid={erro ? true : undefined}
          value={hora}
          onChange={(e) => juntar(dia, e.target.value)}
        />
      </span>
    );
  } else if (p.tipo === "data") {
    controle = <CampoData {...comum} onChange={(e) => mudar(e.target.value)} />;
  } else {
    controle = <input {...comum} type="text" maxLength={LIMITE_TEXTO} onChange={(e) => mudar(e.target.value)} />;
  }

  return (
    <div className="fm-pergunta">
      <label htmlFor={idCampo} className="fm-rotulo">
        <TextoRotulo pergunta={p} />
      </label>
      {controle}
      <AjudaErro pergunta={p} erro={erro} idAjuda={idAjuda} idErro={idErro} />
    </div>
  );
}
