"use client";

import { useEffect, useRef, useState } from "react";
import { RotateCcw } from "lucide-react";
import { Formulario } from "@/componentes/formularios/Formulario";
import type { Formulario as TFormulario, Respostas } from "@/lib/formularios/tipos";

/**
 * Previa ao vivo na coluna da direita do editor: ocupa a coluna inteira e fica
 * presa na tela enquanto o editor rola. Acompanha o que se edita a esquerda:
 * a pergunta em foco (`foco`) rola para o meio da previa e fica destacada.
 * Da para clicar e testar: as respostas ficam so na tela e nao sao salvas.
 */
export function PreviaCelular({
  titulo,
  form,
  texto,
  modo,
  foco,
  extra,
}: {
  /** Bloco a mais na previa (ex.: onde ficam as Principais queixas). */
  extra?: { depois?: string; conteudo: React.ReactNode };
  titulo: string;
  form?: TFormulario;
  texto?: string;
  /** equipe: anamnese da doutora; previa: como a paciente ve. */
  modo: "previa" | "equipe";
  /** Pergunta que esta sendo editada (a previa vai ate ela). */
  foco?: string | null;
}) {
  const [valor, setValor] = useState<Respostas>({});
  const tela = useRef<HTMLDivElement>(null);

  // Rola so dentro da previa (a pagina fica onde esta) ate a pergunta em foco.
  useEffect(() => {
    const caixa = tela.current;
    if (!foco || !caixa) return;
    const id = typeof CSS !== "undefined" && CSS.escape ? CSS.escape(foco) : foco.replace(/["\\]/g, "\\$&");
    const alvo = caixa.querySelector<HTMLElement>(`[data-pergunta="${id}"]`);
    if (!alvo) return;
    const topo = alvo.offsetTop - caixa.clientHeight / 2 + alvo.clientHeight / 2;
    caixa.scrollTo?.({ top: Math.max(0, topo), behavior: "smooth" });
  }, [foco, form]);

  const temPerguntas = !!form?.secoes.some((s) => s.perguntas.some((p) => !p.escondida));
  return (
    <aside className="previa-viva" aria-label="Prévia">
      <div className="previa-topo">
        <span className="previa-ao-vivo">
          <span className="previa-ponto" aria-hidden="true" />
          Prévia
        </span>
        {form && Object.keys(valor).length ? (
          <button type="button" className="previa-limpar" onClick={() => setValor({})} title="Limpar as respostas de teste">
            <RotateCcw size={13} aria-hidden="true" />
            Limpar
          </button>
        ) : null}
      </div>
      <div ref={tela} className="previa-tela" data-testid="previa-celular">
        <h2 className="previa-titulo">{titulo}</h2>
        {form ? (
          temPerguntas ? (
            <Formulario form={form} valor={valor} onChange={setValor} modo={modo} marcarPerguntas emFoco={foco} semPrimeiroTitulo extra={extra} />
          ) : (
            <p className="previa-vazia">As perguntas aparecem aqui conforme você cria.</p>
          )
        ) : texto?.trim() ? (
          <p className="previa-texto">{texto}</p>
        ) : (
          <p className="previa-vazia">Sem mensagem de boas-vindas.</p>
        )}
      </div>
      <p className="previa-rodape">Teste à vontade: nada do que você marcar aqui é salvo.</p>
    </aside>
  );
}
