import { useState } from "react";

/**
 * Qual pergunta esta sendo editada (para a previa ir ate ela): a do ultimo
 * clique ou foco dentro do editor, ou a que acabou de ser aberta/criada.
 */
export function useFocoPergunta() {
  const [foco, setFoco] = useState<string | null>(null);
  const seguir = (e: { target: EventTarget | null }) => {
    const id = (e.target as HTMLElement | null)?.closest?.("[data-pergunta-editor]")?.getAttribute("data-pergunta-editor");
    if (id) setFoco(id);
  };
  return { foco, setFoco, eventos: { onFocusCapture: seguir, onClickCapture: seguir } };
}
