import { nomeCurtoDaMarca } from "@/lib/marca";

const PADRAO = () =>
  `Oi, {nome}! Aqui é da equipe da ${nomeCurtoDaMarca()}. Vimos que a semana ficou corrida. Como podemos te ajudar a voltar para o seu plano?`;

/** Texto padrao fixo do botao do WhatsApp, com o primeiro nome da paciente. */
export function mensagemWhatsapp(primeiroNome: string): string {
  return PADRAO().split("{nome}").join(primeiroNome);
}

/** Link wa.me com so digitos; prefixa 55 quando o numero tem 10 ou 11 digitos. */
export function linkWhatsapp(numero: string, texto: string): string {
  let d = numero.replace(/\D/g, "");
  if (d.length === 10 || d.length === 11) d = "55" + d;
  return `https://wa.me/${d}?text=${encodeURIComponent(texto)}`;
}
