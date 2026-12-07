import { Select } from "@/componentes/ui/Select";

/** Filtro por tipo de acompanhamento (lista de pacientes, ao lado de Acompanhamento). Sem tipos cadastrados, nao aparece. */
export function FiltroTipoAcomp({
  tipos,
  valor,
  onChange,
  id,
}: {
  tipos: { id: string; nome: string }[];
  valor: string;
  onChange: (id: string) => void;
  id: string;
}) {
  if (!tipos.length) return null;
  return (
    <label htmlFor={id} style={{ display: "grid", gap: 4, minWidth: 0 }}>
      <span style={{ fontSize: 13, fontWeight: 600, color: "var(--suave)", textWrap: "balance" }}>Tipo de acompanhamento</span>
      <Select id={id} value={valor} onChange={(e) => onChange(e.target.value)} pequeno>
        <option value="">Todos</option>
        {tipos.map((t) => (
          <option key={t.id} value={t.id}>
            {t.nome}
          </option>
        ))}
      </Select>
    </label>
  );
}
