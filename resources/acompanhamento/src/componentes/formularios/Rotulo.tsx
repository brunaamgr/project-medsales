import type { Pergunta } from "@/lib/formularios/tipos";

/** Texto da pergunta. As opcionais nao levam marca: so as obrigatorias sao cobradas ao salvar. */
export function TextoRotulo({ pergunta }: { pergunta: Pergunta }) {
  return (
    <>
      {pergunta.rotulo}
    </>
  );
}

/** Ajuda e erro, ligados ao campo por aria-describedby. */
export function AjudaErro({ pergunta, erro, idAjuda, idErro }: { pergunta: Pergunta; erro?: string; idAjuda: string; idErro: string }) {
  return (
    <>
      {pergunta.ajuda ? (
        <p id={idAjuda} className="fm-ajuda">
          {pergunta.ajuda}
        </p>
      ) : null}
      {erro ? (
        <p id={idErro} role="alert" className="fm-erro">
          {erro}
        </p>
      ) : null}
    </>
  );
}
