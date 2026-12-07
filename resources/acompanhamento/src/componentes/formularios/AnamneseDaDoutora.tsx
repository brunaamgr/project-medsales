"use client";

import { temPerguntas } from "@/lib/dados/anamnese";
import type { Formulario as TFormulario, Respostas } from "@/lib/formularios/tipos";
import { Formulario } from "./Formulario";

/** A anamnese da doutora num atendimento (ficha e novo atendimento): todas as perguntas numa lista so. */
export function AnamneseDaDoutora({
  form,
  valor,
  onChange,
  erros,
  recolhivel,
  semPrimeiroTitulo,
  extra,
}: {
  form: TFormulario;
  valor: Respostas;
  onChange: (r: Respostas) => void;
  erros?: Record<string, string>;
  recolhivel?: boolean;
  semPrimeiroTitulo?: boolean;
  /** Principais queixas no lugar escolhido na anamnese. */
  extra?: { depois?: string; conteudo: React.ReactNode };
}) {
  if (!temPerguntas(form, "equipe")) {
    return <p className="partes-vazia">Este tipo de consulta ainda não tem perguntas. Monte em Configurações › Tipos de consulta.</p>;
  }
  return (
    <Formulario
      form={form}
      valor={valor}
      onChange={onChange}
      erros={erros}
      modo="equipe"
      recolhivel={recolhivel}
      semPrimeiroTitulo={semPrimeiroTitulo}
      extra={extra}
    />
  );
}
