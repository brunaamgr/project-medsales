"use client";

import { TrendingDown } from "lucide-react";
import { Select } from "@/componentes/ui/Select";

/**
 * "Principais queixas" no editor de cada anamnese: liga ou desliga para os
 * atendimentos que usarem esta anamnese (vale ao publicar). Ligadas, a ficha
 * mostra as queixas com o grafico (Resumo, Anamnese e Evolucao), a consulta
 * pede a nota e o Novo atendimento mostra o cartao. Desligadas, quem quiser
 * escreve a queixa como pergunta de texto.
 */
export function QueixasPadrao({
  ligadas,
  onMudar,
  desabilitado,
  perguntas = [],
  depois = "",
  onMudarPosicao,
}: {
  ligadas: boolean;
  onMudar: (v: boolean) => void;
  desabilitado?: boolean;
  /** Perguntas da anamnese, na ordem: o bloco pode aparecer depois de qualquer uma. */
  perguntas?: { id: string; rotulo: string }[];
  /** Pergunta depois da qual aparece ("" ou uma que nao existe mais: no fim). */
  depois?: string;
  onMudarPosicao?: (depois: string) => void;
}) {
  const valorPosicao = perguntas.some((p) => p.id === depois) ? depois : "";
  return (
    <section className="queixas-padrao" aria-labelledby="titulo-queixas-padrao" data-desligada={ligadas ? undefined : ""}>
      <span className="queixas-padrao-icone" aria-hidden="true">
        <TrendingDown size={18} />
      </span>
      <div style={{ display: "grid", gap: 4, minWidth: 0 }}>
        <p id="titulo-queixas-padrao" style={{ margin: 0, fontSize: 17, fontWeight: 600, textWrap: "balance" }}>
          Principais queixas <span className="queixas-padrao-selo">com gráfico de evolução</span>
        </p>
        <p style={{ margin: 0, color: "var(--suave)", fontSize: 13, textWrap: "pretty" }}>
          {ligadas
            ? "Ligado: a equipe cadastra as queixas da paciente, a doutora registra a evolução em cada consulta (intensidade de 0 a 10 ou um número, como o peso) e a ficha mostra o gráfico. Não precisa criar pergunta de queixa."
            : "Desligado: nesta anamnese não há bloco de queixas. Se quiser registrar a queixa, crie uma pergunta (ex.: texto)."}
        </p>
      </div>
      <label className="ed-evento-chave">
        <input
          type="checkbox"
          role="switch"
          className="ed-chave"
          checked={ligadas}
          disabled={desabilitado}
          onChange={(e) => onMudar(e.target.checked)}
          aria-label="Principais queixas nesta anamnese"
        />
        <span>{ligadas ? "Ligado" : "Desligado"}</span>
      </label>
      {ligadas && onMudarPosicao && perguntas.length ? (
        <label className="queixas-padrao-posicao">
          <span className="ui-rotulo">Onde aparece na anamnese</span>
          <Select value={valorPosicao} disabled={desabilitado} onChange={(e) => onMudarPosicao(e.target.value)}>
            {perguntas.map((p) => (
              <option key={p.id} value={p.id}>
                {`Depois de: ${p.rotulo || "pergunta sem texto"}`}
              </option>
            ))}
            <option value="">No fim da anamnese</option>
          </Select>
        </label>
      ) : null}
    </section>
  );
}
