// Receituario (Configuracoes › Gerais). Copia do legado (lib/dados/receituario.ts).
// SaaS (ADR 0013): a linha vem de receituario.carregar/salvar (tabela ac_receituarios) e o
// papel timbrado vai pelas rotas do receituario (disco privado, pasta do cliente), no lugar do
// Storage do Supabase. O nome padrao vem da identidade do cliente.

import type { SupabaseClient } from "@supabase/supabase-js";
import { contexto } from "../../../adaptadores/contexto";
import { nomeDaMarca } from "@/lib/marca";
import { gerarPdfReceita, type Arte, type DadosReceituario, type ItemReceita } from "@/lib/receita/pdf";
import { mensagemDaApi } from "./erro-api";
import type { Resultado } from "./paciente";

/** Antes de configurar: o nome do cliente. */
export const RECEITUARIO_PADRAO: DadosReceituario = {
  nome: nomeDaMarca(),
  registro: "",
  especialidade: "",
  telefone: "",
  email: "",
  instagram: "",
  endereco: "",
  modeloCaminho: null,
  margemTopo: 55,
  margemBase: 45,
};

export const LIMITES_RECEITUARIO = { nome: 120, registro: 60, especialidade: 120, telefone: 40, email: 120, instagram: 60, endereco: 240 } as const;
export const TAMANHO_MAX_MODELO = 10 * 1024 * 1024;

type Linha = {
  nome: string | null;
  registro: string | null;
  especialidade: string | null;
  telefone: string | null;
  email: string | null;
  instagram: string | null;
  endereco: string | null;
  modeloCaminho: string | null;
  margemTopo: number | null;
  margemBase: number | null;
};

/** Le o receituario da clinica; sem linha (ou sem conseguir ler), o padrao. */
export async function carregarReceituario(sb: SupabaseClient): Promise<DadosReceituario> {
  try {
    const l = await sb.chamar<Linha | null>("receituario.carregar");
    if (!l) return RECEITUARIO_PADRAO;
    return {
      nome: l.nome ?? RECEITUARIO_PADRAO.nome,
      registro: l.registro ?? "",
      especialidade: l.especialidade ?? RECEITUARIO_PADRAO.especialidade,
      telefone: l.telefone ?? "",
      email: l.email ?? "",
      instagram: l.instagram ?? "",
      endereco: l.endereco ?? "",
      modeloCaminho: l.modeloCaminho,
      margemTopo: l.margemTopo ?? RECEITUARIO_PADRAO.margemTopo,
      margemBase: l.margemBase ?? RECEITUARIO_PADRAO.margemBase,
    };
  } catch {
    return RECEITUARIO_PADRAO;
  }
}

/** Confere os campos (limites do banco) e as margens do modelo proprio. */
export function validarReceituario(d: DadosReceituario): { ok: true; valor: DadosReceituario } | { ok: false; erros: Partial<Record<keyof DadosReceituario, string>> } {
  const erros: Partial<Record<keyof DadosReceituario, string>> = {};
  const limpo = { ...d };
  for (const k of Object.keys(LIMITES_RECEITUARIO) as (keyof typeof LIMITES_RECEITUARIO)[]) {
    limpo[k] = d[k].trim();
    if (limpo[k].length > LIMITES_RECEITUARIO[k]) erros[k] = `Use até ${LIMITES_RECEITUARIO[k]} letras.`;
  }
  if (!limpo.nome) erros.nome = "Escreva o nome que sai na receita.";
  for (const k of ["margemTopo", "margemBase"] as const) {
    if (!Number.isInteger(d[k]) || d[k] < 10 || d[k] > 200) erros[k] = "Use de 10 a 200 mm.";
  }
  return Object.keys(erros).length ? { ok: false, erros } : { ok: true, valor: limpo };
}

// SaaS: quem salvou vem da sessao (o servidor grava o nome de quem esta logado).
export async function salvarReceituario(sb: SupabaseClient, d: DadosReceituario, _operadora: string | null): Promise<Resultado<null>> {
  const v = validarReceituario(d);
  if (!v.ok) return { ok: false, mensagem: Object.values(v.erros)[0] ?? "Confira os campos." };
  const x = v.valor;
  try {
    await sb.chamar("receituario.salvar", {
      nome: x.nome,
      registro: x.registro,
      especialidade: x.especialidade,
      telefone: x.telefone,
      email: x.email,
      instagram: x.instagram,
      endereco: x.endereco,
      modeloCaminho: x.modeloCaminho,
      margemTopo: x.margemTopo,
      margemBase: x.margemBase,
    });
    return { ok: true, valor: null };
  } catch (e) {
    return { ok: false, mensagem: mensagemDaApi(e, "Não consegui salvar o receituário. Tente de novo.") };
  }
}

/** Tipo do modelo pelo arquivo: PDF, PNG ou JPG (A4). */
export function tipoDoModelo(a: { name: string; type: string; size: number }): { ok: true; ext: "pdf" | "png" | "jpg" } | { ok: false; mensagem: string } {
  if (a.size > TAMANHO_MAX_MODELO) return { ok: false, mensagem: "O modelo pode ter até 10 MB." };
  const nome = a.name.toLowerCase();
  if (a.type === "application/pdf" || nome.endsWith(".pdf")) return { ok: true, ext: "pdf" };
  if (a.type === "image/png" || nome.endsWith(".png")) return { ok: true, ext: "png" };
  if (a.type === "image/jpeg" || /\.jpe?g$/.test(nome)) return { ok: true, ext: "jpg" };
  return { ok: false, mensagem: "Envie o modelo em PDF, PNG ou JPG (tamanho A4)." };
}

/** Pedido as rotas do papel timbrado (mesma sessao e CSRF da API). Sessao vencida volta para a entrada. */
async function pedirModelo(metodo: "POST" | "GET" | "DELETE", arquivo: string | null, corpo?: FormData): Promise<Response> {
  const c = contexto();
  const r = await fetch(arquivo ? `${c.receituarioModeloUrl}/${encodeURIComponent(arquivo)}` : c.receituarioModeloUrl, {
    method: metodo,
    credentials: "same-origin",
    headers: { Accept: "application/json", "X-CSRF-TOKEN": c.csrf, "X-Requested-With": "XMLHttpRequest" },
    body: corpo,
  });
  if (r.status === 401 || r.status === 419) {
    window.location.assign(c.entrarUrl);
    throw new Error("Sessão encerrada.");
  }
  return r;
}

/** Sobe o modelo proprio para a pasta da clinica; devolve o caminho (guardar depois com salvarReceituario). */
export async function enviarModelo(_sb: SupabaseClient, arquivo: File): Promise<Resultado<string>> {
  const t = tipoDoModelo(arquivo);
  if (!t.ok) return { ok: false, mensagem: t.mensagem };
  const corpo = new FormData();
  corpo.append("arquivo", arquivo);
  try {
    const r = await pedirModelo("POST", null, corpo);
    const json = (await r.json().catch(() => null)) as { caminho?: string; erro?: string } | null;
    if (!r.ok || !json?.caminho) return { ok: false, mensagem: json?.erro ?? "Não consegui enviar o modelo. Tente de novo." };
    return { ok: true, valor: json.caminho };
  } catch {
    return { ok: false, mensagem: "Sem conexão. Confira a internet e tente de novo." };
  }
}

/** Tira o arquivo antigo do armazenamento (melhor esforco). */
export async function apagarModelo(_sb: SupabaseClient, caminho: string): Promise<void> {
  try {
    await pedirModelo("DELETE", caminho);
  } catch {
    /* fica no armazenamento; nao atrapalha */
  }
}

/** O que desenha a pagina: o modelo proprio (do armazenamento) ou o logo do modelo padrao. */
export async function carregarArte(_sb: SupabaseClient, d: DadosReceituario): Promise<Resultado<Arte>> {
  if (d.modeloCaminho) {
    const falha = { ok: false as const, mensagem: "Não consegui abrir o modelo da receita. Confira em Configurações › Gerais." };
    try {
      const r = await pedirModelo("GET", d.modeloCaminho);
      if (!r.ok) return falha;
      const ext = d.modeloCaminho.split(".").pop();
      return { ok: true, valor: { modelo: { bytes: new Uint8Array(await r.arrayBuffer()), tipo: ext === "png" ? "png" : ext === "jpg" ? "jpg" : "pdf" } } };
    } catch {
      return falha;
    }
  }
  // Sem logo padrao: a receita sai sem cabecalho ate a clinica subir um modelo
  // proprio em Configuracoes › Gerais (modeloCaminho).
  return { ok: true, valor: { logo: null } };
}

/** PDF da receita com o receituario da clinica. */
export async function montarReceita(sb: SupabaseClient, p: { paciente: string; data: string; itens: ItemReceita[]; dados?: DadosReceituario }): Promise<Resultado<Uint8Array>> {
  const dados = p.dados ?? (await carregarReceituario(sb));
  const arte = await carregarArte(sb, dados);
  if (!arte.ok) return arte;
  try {
    return { ok: true, valor: await gerarPdfReceita({ dados, paciente: p.paciente, data: p.data, itens: p.itens, arte: arte.valor }) };
  } catch {
    return { ok: false, mensagem: dados.modeloCaminho ? "Não consegui usar o modelo da receita. Envie outro em Configurações › Gerais." : "Não consegui gerar o PDF da receita." };
  }
}
