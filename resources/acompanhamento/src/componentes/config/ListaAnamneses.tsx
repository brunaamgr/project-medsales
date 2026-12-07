"use client";

import type { SupabaseClient } from "@supabase/supabase-js";
import { EditorAnamnese } from "./EditorAnamnese";
import { ListaModelos, type TextosLista } from "./ListaModelos";

const TEXTOS: TextosLista = {
  titulo: "Anamneses",
  rotuloNovo: "Nome da nova anamnese",
  botaoNovo: "Nova anamnese",
  botaoCriar: "Criar anamnese",
  vazio: "Nenhuma anamnese ativa",
  ultimoAtivo: "Mantenha pelo menos uma anamnese ativa e publicada.",
};

/** Configuracoes > Anamneses. */
export function ListaAnamneses({ sb }: { sb?: SupabaseClient }) {
  return <ListaModelos especie="anamnese" textos={TEXTOS} sb={sb} editor={(p) => <EditorAnamnese {...p} />} podeExcluir />;
}

const TEXTOS_CONSULTA: TextosLista = {
  titulo: "Tipos de consulta",
  rotuloNovo: "Nome do novo tipo de consulta",
  botaoNovo: "Novo tipo de consulta",
  botaoCriar: "Criar tipo de consulta",
  vazio: "Nenhum tipo de consulta ainda",
};

/** Configuracoes > Tipos de consulta: o modelo de cada consulta depois da primeira (retorno, acompanhamento...). */
export function ListaTiposConsulta({ sb }: { sb?: SupabaseClient }) {
  return <ListaModelos especie="consulta" textos={TEXTOS_CONSULTA} sb={sb} editor={(p) => <EditorAnamnese {...p} especie="consulta" />} podeExcluir />;
}
