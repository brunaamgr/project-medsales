"use client";

import type { SupabaseClient } from "@supabase/supabase-js";
import { EditorFormularioPaciente } from "./EditorFormularioPaciente";
import { ListaModelos, type TextosLista } from "./ListaModelos";

const TEXTOS: TextosLista = {
  titulo: "Formulários da paciente",
  rotuloNovo: "Nome do novo formulário",
  botaoNovo: "Novo formulário",
  botaoCriar: "Criar formulário",
  vazio: "Nenhum formulário ativo",
  ultimoAtivo: "Mantenha pelo menos um formulário ativo e publicado.",
};

/** Configuracoes > Formularios da paciente. */
export function ListaFormularios({ sb }: { sb?: SupabaseClient }) {
  return <ListaModelos especie="formulario" textos={TEXTOS} sb={sb} editor={(p) => <EditorFormularioPaciente {...p} />} podeExcluir />;
}
