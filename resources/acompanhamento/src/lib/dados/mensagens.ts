// Mensagens para as pacientes (Configuracoes > Usuarios). A tabela
// nutri_mensagens (21-mensagens.sql) guarda so o que a equipe mudou; campo
// vazio = o padrao daqui. Os padroes das notificacoes repetem os de
// supabase/functions/nutri-lembretes-mychelle/agenda.ts e o do e-mail os de
// nutri-enviar-codigo-mychelle (mudou la, muda aqui).
// SaaS (ADR 0013): tabela ac_mensagens; o nome da doutora nos padroes vem da
// identidade do cliente. Salvar e restaurar (AC03c) vao pela API, que confere de novo.

import type { SupabaseClient } from "@supabase/supabase-js";
import { nomeCurtoDaMarca, nomeDaMarca } from "@/lib/marca";
import { mensagemDaApi } from "./erro-api";
import type { Resultado } from "./paciente";

export type ChaveMensagem =
  | "push_hora"
  | "push_fim_dia"
  | "push_semana"
  | "push_mes"
  | "push_unica"
  | "push_passo_amanha"
  | "push_passo_atrasado"
  | "push_medidas"
  | "push_prescricao"
  | "app_dia_completo"
  | "app_sequencia"
  | "app_peso"
  | "whatsapp_convite"
  | "whatsapp_sem_checkin"
  | "email_codigo";

export type GrupoMensagem = "notificacoes" | "app" | "whatsapp" | "email";

export type DefMensagem = {
  chave: ChaveMensagem;
  grupo: GrupoMensagem;
  nome: string;
  /** Quando sai (texto para a tela). */
  quando: string;
  /** Rotulo do titulo (null: a mensagem nao tem titulo). */
  rotuloTitulo: string | null;
  rotuloCorpo: string;
  titulo: string | null;
  corpo: string;
  /** Palavras automaticas: {chave} e o que ela vira. */
  variaveis: { chave: string; explica: string }[];
  /** Variaveis que o texto precisa ter (ex.: {link} no convite). */
  obrigatorias?: string[];
  /** Pode ser desligada. */
  desligavel: boolean;
  /** Horario padrao 'HH:MM' (null: nao tem horario configuravel). */
  horario: string | null;
};

export const TITULO_MAX = 120;
export const CORPO_MAX = 1000;
/** Os lembretes nao saem depois das 21h; o horario mais tarde e 20:45 (o agendador roda de 15 em 15). */
export const HORARIO_MIN = "06:00";
export const HORARIO_MAX = "20:45";

export const GRUPOS: { id: GrupoMensagem; titulo: string; explica: string }[] = [
  { id: "notificacoes", titulo: "Notificações do app", explica: "Chegam no celular de quem ativou os lembretes no app." },
  { id: "app", titulo: "Comemorações no app", explica: "Aparecem na tela do app quando ela alcança algo. Não são notificação: ela vê ao abrir." },
  { id: "whatsapp", titulo: "WhatsApp", explica: "Texto que já vem escrito quando a equipe toca no botão do WhatsApp." },
  { id: "email", titulo: "E-mail", explica: "O código de acesso que ela recebe para entrar no app." },
];

const ROTINA = { chave: "rotina", explica: "nome da rotina" };

/** Lista das mensagens; o nome da doutora vem da identidade do cliente. */
function montarMensagens(marca: string, curta: string): DefMensagem[] {
  return [
  {
    chave: "push_hora",
    grupo: "notificacoes",
    nome: "Hora da rotina",
    quando: "No horário do lembrete de cada rotina diária ou semanal, se ela ainda não marcou.",
    rotuloTitulo: "Título",
    rotuloCorpo: "Texto",
    titulo: "Hora de: {rotina}",
    corpo: "Quando fizer, marque no app.",
    variaveis: [ROTINA],
    desligavel: true,
    horario: null,
  },
  {
    chave: "push_fim_dia",
    grupo: "notificacoes",
    nome: "Fim do dia",
    quando: "Quando metade ou mais das rotinas diárias ainda estão sem marcar.",
    rotuloTitulo: "Título",
    rotuloCorpo: "Texto",
    titulo: "Ainda dá tempo de marcar seu dia",
    corpo: "Faltam {faltam} de {total} itens de hoje.",
    variaveis: [
      { chave: "faltam", explica: "quantos itens faltam" },
      { chave: "total", explica: "quantos itens o dia tem" },
    ],
    desligavel: true,
    horario: "20:00",
  },
  {
    chave: "push_semana",
    grupo: "notificacoes",
    nome: "Lembrete da semana",
    quando: "No domingo, para rotina semanal sem horário que ainda não cumpriu a meta.",
    rotuloTitulo: "Título",
    rotuloCorpo: "Texto",
    titulo: "Esta semana: {rotina}",
    corpo: "Feito {feitos} de {meta} nesta semana.",
    variaveis: [ROTINA, { chave: "feitos", explica: "quantas vezes fez" }, { chave: "meta", explica: "quantas vezes na semana" }],
    desligavel: true,
    horario: "10:00",
  },
  {
    chave: "push_mes",
    grupo: "notificacoes",
    nome: "Lembrete do mês",
    quando: "A partir do dia 25, para rotina mensal ainda não feita no mês.",
    rotuloTitulo: "Título",
    rotuloCorpo: "Texto",
    titulo: "Este mês: {rotina}",
    corpo: "Ainda não marcado neste mês.",
    variaveis: [ROTINA],
    desligavel: true,
    horario: "10:00",
  },
  {
    chave: "push_unica",
    grupo: "notificacoes",
    nome: "Tarefa de uma vez só",
    quando: "Todo dia, enquanto uma rotina de uma vez só não foi feita.",
    rotuloTitulo: "Título",
    rotuloCorpo: "Texto",
    titulo: "Falta fazer: {rotina}",
    corpo: "Quando fizer, marque no app.",
    variaveis: [ROTINA],
    desligavel: true,
    horario: "10:00",
  },
  {
    chave: "push_passo_amanha",
    grupo: "notificacoes",
    nome: "Próximo passo amanhã",
    quando: "Na véspera do prazo de um próximo passo.",
    rotuloTitulo: "Título",
    rotuloCorpo: "Texto",
    titulo: "Amanhã: {passo}",
    corpo: "Veja os detalhes no app.",
    variaveis: [{ chave: "passo", explica: "o próximo passo" }],
    desligavel: true,
    horario: "09:00",
  },
  {
    chave: "push_passo_atrasado",
    grupo: "notificacoes",
    nome: "Próximo passo atrasado",
    quando: "No dia seguinte ao prazo, se o passo não foi concluído.",
    rotuloTitulo: "Título",
    rotuloCorpo: "Texto",
    titulo: "Ficou para trás: {passo}",
    corpo: "O prazo era ontem. Se já fez, avise a equipe.",
    variaveis: [{ chave: "passo", explica: "o próximo passo" }],
    desligavel: true,
    horario: "09:00",
  },
  {
    chave: "push_medidas",
    grupo: "notificacoes",
    nome: "Medidas",
    quando: "No domingo, se ela não registra peso e medidas há 15 dias (só com a aba Medidas no plano).",
    rotuloTitulo: "Título",
    rotuloCorpo: "Texto",
    titulo: "Hora de registrar suas medidas",
    corpo: "Peso e medidas levam um minuto.",
    variaveis: [],
    desligavel: true,
    horario: "10:00",
  },
  {
    chave: "push_prescricao",
    grupo: "notificacoes",
    nome: "Prescrição no app",
    quando: "Depois da consulta salva com o arquivo da prescrição (uma vez por consulta).",
    rotuloTitulo: "Título",
    rotuloCorpo: "Texto",
    titulo: "Sua prescrição está no app",
    corpo: `Toque para ver o que a ${curta} preparou para você.`,
    variaveis: [],
    desligavel: true,
    horario: "07:00",
  },
  {
    chave: "app_dia_completo",
    grupo: "app",
    nome: "Dia completo",
    quando: "Em Rotinas, quando ela marca tudo o que é do dia.",
    rotuloTitulo: null,
    rotuloCorpo: "Mensagem",
    titulo: null,
    corpo: "Você fez tudo hoje! 🎉",
    variaveis: [],
    desligavel: true,
    horario: null,
  },
  {
    chave: "app_sequencia",
    grupo: "app",
    nome: "Dias seguidos",
    quando: "Em Rotinas, a partir de 3 dias seguidos fazendo tudo o que é do dia.",
    rotuloTitulo: null,
    rotuloCorpo: "Mensagem",
    titulo: null,
    corpo: "🔥 {dias} dias seguidos! Continue assim.",
    variaveis: [{ chave: "dias", explica: "quantos dias seguidos" }],
    desligavel: true,
    horario: null,
  },
  {
    chave: "app_peso",
    grupo: "app",
    nome: "Peso caindo",
    quando: "Em Evolução, quando o último peso está abaixo do primeiro do acompanhamento.",
    rotuloTitulo: null,
    rotuloCorpo: "Mensagem",
    titulo: null,
    corpo: "Você já perdeu {kg} kg desde o início. Que orgulho!",
    variaveis: [{ chave: "kg", explica: "quantos kg a menos" }],
    desligavel: true,
    horario: null,
  },
  {
    chave: "whatsapp_convite",
    grupo: "whatsapp",
    nome: "Convite com o link de acesso",
    quando: 'No botão do WhatsApp do link de acesso, na ficha da paciente.',
    rotuloTitulo: null,
    rotuloCorpo: "Mensagem",
    titulo: null,
    corpo: `Olá, {nome}! Este é o seu acesso ao acompanhamento com a ${marca}: {link}`,
    variaveis: [
      { chave: "nome", explica: "primeiro nome da paciente" },
      { chave: "link", explica: "o link de acesso" },
    ],
    obrigatorias: ["link"],
    desligavel: false,
    horario: null,
  },
  {
    chave: "whatsapp_sem_checkin",
    grupo: "whatsapp",
    nome: "Paciente sem check-in",
    quando: 'No botão do WhatsApp do quadro "Sem check-in", no Início.',
    rotuloTitulo: null,
    rotuloCorpo: "Mensagem",
    titulo: null,
    corpo: `Oi, {nome}! Aqui é da equipe da ${curta}. Vimos que a semana ficou corrida. Como podemos te ajudar a voltar para o seu plano?`,
    variaveis: [{ chave: "nome", explica: "primeiro nome da paciente" }],
    desligavel: false,
    horario: null,
  },
  {
    chave: "email_codigo",
    grupo: "email",
    nome: "Código de acesso",
    quando: "Quando ela pede para entrar no app. O código e o aviso de validade (1 hora) vêm sempre.",
    rotuloTitulo: "Assunto",
    rotuloCorpo: "Frase acima do código",
    titulo: `Seu código de acesso · ${marca}`,
    corpo: "Use o código abaixo para entrar no seu acompanhamento.",
    variaveis: [],
    desligavel: false,
    horario: null,
  },
  ];
}

export const MENSAGENS: DefMensagem[] = montarMensagens(nomeDaMarca(), nomeCurtoDaMarca());

export const defDe = (chave: ChaveMensagem): DefMensagem => MENSAGENS.find((m) => m.chave === chave)!;

/** O que esta guardado (so o que mudou; null = padrao). */
export type MensagemSalva = { chave: ChaveMensagem; ativo: boolean; titulo: string | null; corpo: string | null; horario: string | null };
/** Mensagem como vale agora (padrao + o que mudou). */
export type MensagemFinal = { chave: ChaveMensagem; ativo: boolean; titulo: string | null; corpo: string; horario: string | null; personalizada: boolean };

export function mensagemFinal(def: DefMensagem, salva?: MensagemSalva | null): MensagemFinal {
  const titulo = def.rotuloTitulo ? (salva?.titulo ?? def.titulo) : null;
  const horario = def.horario ? (salva?.horario?.slice(0, 5) ?? def.horario) : null;
  return {
    chave: def.chave,
    ativo: def.desligavel ? (salva?.ativo ?? true) : true,
    titulo,
    corpo: salva?.corpo ?? def.corpo,
    horario,
    personalizada: !!salva,
  };
}

/** Troca {chave} pelos valores; chave desconhecida fica como esta. */
export function preencher(modelo: string, valores: Record<string, string | number>): string {
  return modelo.replace(/\{(\w+)\}/g, (m, k: string) => (k in valores ? String(valores[k]) : m));
}

/** Erros do que ela escreveu (por campo); vazio = ok. */
export function conferirMensagem(def: DefMensagem, m: { titulo: string | null; corpo: string; horario: string | null }): Partial<Record<"titulo" | "corpo" | "horario", string>> {
  const erros: Partial<Record<"titulo" | "corpo" | "horario", string>> = {};
  const conhecidas = new Set(def.variaveis.map((v) => v.chave));
  const desconhecida = (t: string) => [...t.matchAll(/\{(\w+)\}/g)].map((x) => x[1]).find((k) => !conhecidas.has(k));
  if (def.rotuloTitulo) {
    const t = (m.titulo ?? "").trim();
    if (!t) erros.titulo = `Escreva o ${def.rotuloTitulo.toLowerCase()}.`;
    else if (t.length > TITULO_MAX) erros.titulo = `Use até ${TITULO_MAX} letras.`;
    else if (desconhecida(t)) erros.titulo = `{${desconhecida(t)}} não existe nesta mensagem.`;
  }
  const c = m.corpo.trim();
  if (!c) erros.corpo = "Escreva a mensagem.";
  else if (c.length > CORPO_MAX) erros.corpo = `Use até ${CORPO_MAX} letras.`;
  else if (desconhecida(c)) erros.corpo = `{${desconhecida(c)}} não existe nesta mensagem.`;
  else {
    const falta = (def.obrigatorias ?? []).find((k) => !c.includes(`{${k}}`));
    if (falta) erros.corpo = `A mensagem precisa ter {${falta}}.`;
  }
  if (def.horario) {
    const h = m.horario ?? "";
    if (!/^\d{2}:\d{2}$/.test(h)) erros.horario = "Escolha o horário.";
    else if (h < HORARIO_MIN || h > HORARIO_MAX) erros.horario = `Escolha entre ${HORARIO_MIN} e ${HORARIO_MAX} (nada de notificação de noite).`;
  }
  return erros;
}

/** O que a clinica mudou (RLS: so a equipe da propria clinica). */
export async function carregarMensagens(sb: SupabaseClient): Promise<Map<ChaveMensagem, MensagemSalva>> {
  const data = await sb.chamar<MensagemSalva[]>("mensagens.carregar");
  return new Map(data.map((m) => [m.chave, m]));
}

/** Uma mensagem como vale agora; sem conseguir ler, o padrao (nunca trava o botao). */
export async function lerMensagem(sb: SupabaseClient, chave: ChaveMensagem): Promise<MensagemFinal> {
  const def = defDe(chave);
  try {
    const data = await sb.chamar<MensagemSalva | null>("mensagens.ler", { chave });
    return mensagemFinal(def, data ?? null);
  } catch {
    return mensagemFinal(def, null);
  }
}

const MSG_FALHA = "Não consegui salvar. Tente de novo.";

/**
 * Grava so o que mudou do padrao (campo igual ao padrao vai null). Sem nada mudado e
 * ligada, volta ao padrao. SaaS: quem salvou vem da sessao, no servidor.
 */
export async function salvarMensagem(
  sb: SupabaseClient,
  def: DefMensagem,
  m: { ativo: boolean; titulo: string | null; corpo: string; horario: string | null },
  _operadora: string | null,
): Promise<Resultado<null>> {
  const titulo = def.rotuloTitulo && m.titulo?.trim() && m.titulo.trim() !== def.titulo ? m.titulo.trim() : null;
  const corpo = m.corpo.trim() && m.corpo.trim() !== def.corpo ? m.corpo.trim() : null;
  const horario = def.horario && m.horario && m.horario !== def.horario ? m.horario : null;
  const ativo = def.desligavel ? m.ativo : true;
  if (ativo && titulo === null && corpo === null && horario === null) return restaurarMensagem(sb, def.chave);
  try {
    await sb.chamar("mensagens.salvar", { chave: def.chave, ativo, titulo, corpo, horario });
    return { ok: true, valor: null };
  } catch (e) {
    return { ok: false, mensagem: mensagemDaApi(e, MSG_FALHA) };
  }
}

/** Volta ao texto padrao (apaga o que a clinica mudou). */
export async function restaurarMensagem(sb: SupabaseClient, chave: ChaveMensagem): Promise<Resultado<null>> {
  try {
    await sb.chamar("mensagens.restaurar", { chave });
    return { ok: true, valor: null };
  } catch (e) {
    return { ok: false, mensagem: mensagemDaApi(e, MSG_FALHA) };
  }
}
