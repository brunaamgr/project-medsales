"use client";

import { ChevronDown, ChevronUp } from "lucide-react";
import { Campo } from "@/componentes/ui/Campo";
import { BotaoAdicionar, BotaoRemover, useFocoDasLinhas } from "@/componentes/ui/LinhaRepetida";
import {
  deConduta,
  itemVazio,
  textoConduta,
  type FrequenciaUso,
  moverItem,
  removerItem,
  type ItemEditavel,
} from "@/lib/dados/consulta";
import { estiloEntrada } from "./estilos";
import { AcoesIcone, BotaoIcone } from "@/componentes/ui/BotaoIcone";
import { TempoDeUso } from "./TempoDeUso";


type Props = {
  itens: ItemEditavel[];
  onChange: (itens: ItemEditavel[]) => void;
  erros?: Record<string, { titulo?: string; vezes?: string; horario?: string }>;
  desabilitado?: boolean;
  /** Texto da lista vazia. */
  textoVazio?: string;
  /** Aviso opcional por item (aparece logo abaixo do titulo do item). */
  nota?: (item: ItemEditavel) => string | null;
};

export function EditorItens({
  itens,
  onChange,
  erros = {},
  desabilitado,
  textoVazio = "Nenhum item ainda. Leia a prescrição, comece de um protocolo ou acrescente à mão.",
  nota,
}: Props) {
  const mudar = (i: number, parcial: Partial<ItemEditavel>) => onChange(itens.map((x, k) => (k === i ? { ...x, ...parcial } : x)));

  const { listaRef, adicionarRef, adicionou, removeu } = useFocoDasLinhas(itens.length);

  return (
    <div ref={listaRef as React.RefObject<HTMLDivElement | null>} style={{ display: "grid", gap: 12 }}>
      {itens.length === 0 ? (
        <p style={{ margin: 0, color: "var(--suave)" }}>{textoVazio}</p>
      ) : null}
      {itens.map((it, i) => {
        const n = i + 1;
        const e = erros[it.chave] ?? {};
        const idTitulo = `erro-item-${it.chave}-titulo`;
        const idVezes = `erro-item-${it.chave}-vezes`;
        const idHorario = `erro-item-${it.chave}-horario`;
        return (
          <fieldset
            key={it.chave}
            disabled={desabilitado}
            className="ui-bloco-item"
            data-linha
          >
            <legend className="ui-subtitulo">Item {n}</legend>
            <BotaoRemover className="ui-remover-canto" rotulo={`Remover item ${n}`} onClick={() => {
                removeu(i);
                onChange(removerItem(itens, i));
              }} />
            {nota?.(it) ? <p style={{ margin: 0, fontSize: 14, color: "var(--suave)", textWrap: "pretty" }}>{nota(it)}</p> : null}
            <Campo
              rotulo="Conduta"
              erro={e.titulo}
              idErro={idTitulo}
              dica="A primeira linha é o nome que ela vê na lista e no lembrete. Nas linhas de baixo, a explicação."
            >
              <textarea
                value={textoConduta(it)}
                onChange={(ev) => mudar(i, deConduta(ev.target.value))}
                rows={3}
                placeholder={"Ex.: Creatina\n5 g por dia, com água, de manhã"}
                aria-invalid={e.titulo ? true : undefined}
                aria-describedby={e.titulo ? idTitulo : undefined}
                style={{ ...estiloEntrada, resize: "vertical" }}
              />
            </Campo>
            <TempoDeUso
              rotulo={`Tempo de uso do item ${n}`}
              frequencia={it.frequencia}
              vezes={it.vezes_semana}
              duracao={it.duracao}
              erroVezes={e.vezes}
              idErroVezes={idVezes}
              onChange={(m) =>
                mudar(i, {
                  ...(m.frequencia ? { frequencia: m.frequencia as FrequenciaUso } : {}),
                  ...(m.vezes !== undefined ? { vezes_semana: m.vezes } : {}),
                  ...(m.duracao !== undefined ? { duracao: m.duracao } : {}),
                })
              }
            >
              {/* Na mesma linha da frequencia e do "por quanto tempo". */}
              <Campo rotulo="Horário" erro={e.horario} idErro={idHorario}>
                <input
                  type="time"
                  value={it.horario}
                  onChange={(ev) => mudar(i, { horario: ev.target.value })}
                  aria-invalid={e.horario ? true : undefined}
                  aria-describedby={e.horario ? idHorario : undefined}
                  style={estiloEntrada}
                />
              </Campo>
            </TempoDeUso>
            <AcoesIcone>
              <BotaoIcone icone={ChevronUp} rotulo={`Subir item ${n}`} dica="Subir" disabled={i === 0} onClick={() => onChange(moverItem(itens, i, -1))} />
              <BotaoIcone icone={ChevronDown} rotulo={`Descer item ${n}`} dica="Descer" disabled={i === itens.length - 1} onClick={() => onChange(moverItem(itens, i, 1))} />
            </AcoesIcone>
          </fieldset>
        );
      })}
      <BotaoAdicionar
        ref={adicionarRef}
        disabled={desabilitado}
        onClick={() => {
          adicionou();
          onChange([...itens, itemVazio()]);
        }}
      >
        Acrescentar item
      </BotaoAdicionar>
    </div>
  );
}
