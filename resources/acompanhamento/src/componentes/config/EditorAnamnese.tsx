"use client";

import { useMemo, useState } from "react";
import type { SupabaseClient } from "@supabase/supabase-js";
import type { ModeloResumo } from "@/lib/dados/modelos-form";
import { travasDeForms, umaSecao } from "@/lib/formularios/editor";
import { EditorRascunho, type PropsMiolo } from "./EditorRascunho";
import { FileText, HeartHandshake, ListChecks } from "lucide-react";
import { EditorSecao } from "./EditorSecao";
import { QueixasPadrao } from "./QueixasPadrao";
import { BlocoPadrao } from "./BlocoPadrao";
import { PreviaCelular } from "./PreviaCelular";
import { useFocoPergunta } from "./focoPergunta";


type Especie = "anamnese" | "consulta";

/**
 * Editor de um modelo da doutora: secoes e perguntas numa lista so (cada pergunta com o tipo de resposta que precisar).
 * Serve para a anamnese e para o tipo de consulta (mesmo formato).
 */
export function EditorAnamnese({
  sb,
  modelo,
  onVoltar,
  onErroAoSair,
  especie = "anamnese",
}: {
  sb: SupabaseClient;
  modelo: ModeloResumo;
  onVoltar: (aviso?: string) => void;
  onErroAoSair?: (mensagem: string) => void;
  especie?: Especie;
}) {
  return (
    <EditorRascunho<Especie>
      sb={sb}
      especie={especie}
      modelo={modelo}
      rotuloVoltar={especie === "consulta" ? "Voltar aos tipos de consulta" : "Voltar às anamneses"}
      onVoltar={onVoltar}
      onErroAoSair={onErroAoSair}
      Miolo={especie === "consulta" ? MioloConsulta : MioloAnamnese}
    />
  );
}

function MioloConsulta(p: PropsMiolo<Especie>) {
  return <MioloAnamnese {...p} rotulo="Tipo de consulta" consulta />;
}

function MioloAnamnese({ form: guardado, publicadas, ocupado, onForm, nome, rotulo = "Anamnese", consulta = false }: PropsMiolo<Especie> & { rotulo?: string; consulta?: boolean }) {
  const [abertas, setAbertas] = useState<Set<string>>(new Set());
  const travas = useMemo(() => travasDeForms(publicadas), [publicadas]);
  const { foco, setFoco, eventos } = useFocoPergunta();
  // Sem secoes: todas as perguntas numa lista so (a primeira mudanca ja grava assim).
  const form = useMemo(() => umaSecao(guardado, nome), [guardado, nome]);
  // Estado atual de cada bloco embutido (ligado por padrao; so guarda quando desligado).
  const queixasLigadas = guardado.queixas !== false;
  const depois = guardado.queixasDepois ?? ""; // onde as queixas aparecem; sem: no fim
  const condutasLig = guardado.condutas !== false;
  const prescricaoLig = guardado.prescricao !== false;
  const paraPacienteLig = guardado.paraPaciente !== false;
  // Monta o form preservando TODOS os flags; cada campo de `mud` sobrescreve o atual.
  const emitir = (mud: { secoes?: typeof guardado.secoes; queixas?: boolean; depois?: string; condutas?: boolean; prescricao?: boolean; paraPaciente?: boolean }) => {
    const out: typeof guardado = { secoes: mud.secoes ?? guardado.secoes };
    const ql = mud.queixas ?? queixasLigadas;
    if (!ql) out.queixas = false;
    else {
      const p = mud.depois ?? depois;
      if (p) out.queixasDepois = p;
    }
    if (!(mud.condutas ?? condutasLig)) out.condutas = false;
    if (!(mud.prescricao ?? prescricaoLig)) out.prescricao = false;
    if (!(mud.paraPaciente ?? paraPacienteLig)) out.paraPaciente = false;
    onForm(out);
  };
  const mudarForm = (f: typeof guardado) => emitir({ secoes: f.secoes });
  const perguntas = form.secoes.flatMap((s) => s.perguntas).filter((p) => !p.escondida).map((p) => ({ id: p.id, rotulo: p.rotulo }));

  return (
    <div className="ed-grade">
      <fieldset className="ed-coluna" disabled={ocupado} {...eventos}>
        <legend className="sr-only">{`Editor ${rotulo === "Anamnese" ? "da anamnese" : "do tipo de consulta"} ${nome}`}</legend>
        <EditorSecao
          form={form}
          indice={0}
          travas={travas}
          daDoutora
          soPerguntas
          abertas={abertas}
          onAlternar={(id) =>
            setAbertas((a) => {
              const n = new Set(a);
              if (!n.delete(id)) n.add(id);
              return n;
            })
          }
          onAbrir={(id) => {
            setAbertas((a) => new Set(a).add(id));
            setFoco(id);
          }}
          onForm={mudarForm}
        />
        {/* Principais queixas (nao e pergunta): cada tipo de consulta liga ou desliga e escolhe onde entram. */}
        <QueixasPadrao
          ligadas={queixasLigadas}
          desabilitado={ocupado}
          onMudar={(v) => emitir({ queixas: v })}
          perguntas={perguntas}
          depois={depois}
          onMudarPosicao={(pos) => emitir({ queixas: true, depois: pos })}
        />
        {/* Blocos fixos que aparecem ao registrar a consulta: a equipe vê que já existem e pode ligar/desligar. */}
        {consulta ? (
          <>
            <BlocoPadrao
              titulo="Prescrição"
              icone={FileText}
              ligado={prescricaoLig}
              desabilitado={ocupado}
              onMudar={(v) => emitir({ prescricao: v })}
              descricaoLigado="Ao registrar a consulta, aparece o bloco de receita (gerar PDF ou anexar), com leitura automática. Não precisa criar pergunta de prescrição."
              descricaoDesligado="Desligado: este tipo de consulta não mostra o bloco de prescrição."
            />
            <BlocoPadrao
              titulo="Condutas"
              icone={ListChecks}
              ligado={condutasLig}
              desabilitado={ocupado}
              onMudar={(v) => emitir({ condutas: v })}
              descricaoLigado="Ao registrar a consulta, aparece o bloco das condutas, que vira o plano (rotinas) da paciente. Não precisa criar pergunta de conduta."
              descricaoDesligado="Desligado: este tipo de consulta não mexe no plano da paciente."
              aviso="Atenção: sem este bloco, uma consulta deste tipo não cria nem edita o plano/rotinas da paciente."
            />
            <BlocoPadrao
              titulo="Para a paciente"
              icone={HeartHandshake}
              ligado={paraPacienteLig}
              desabilitado={ocupado}
              onMudar={(v) => emitir({ paraPaciente: v })}
              descricaoLigado="Ao registrar a consulta, aparece o bloco dos próximos passos que a paciente vê no app dela. Não precisa criar pergunta disso."
              descricaoDesligado="Desligado: este tipo de consulta não mostra o bloco de próximos passos para a paciente."
            />
          </>
        ) : null}
      </fieldset>

      <div className="ed-previa">
        <PreviaCelular
          titulo={rotulo}
          form={form}
          modo="equipe"
          foco={foco}
          extra={
            queixasLigadas
              ? {
                  depois: depois || undefined,
                  conteudo: (
                    <div className="previa-queixas">
                      <span className="ui-rotulo">Principais queixas</span>
                      <span>Na consulta, a equipe cadastra as queixas e dá a nota de hoje. A ficha mostra o gráfico de evolução.</span>
                    </div>
                  ),
                }
              : undefined
          }
        />
      </div>
    </div>
  );
}
