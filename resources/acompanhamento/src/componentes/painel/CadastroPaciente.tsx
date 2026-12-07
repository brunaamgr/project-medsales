"use client";

import { useState } from "react";
import Link from "next/link";
import type { SupabaseClient } from "@supabase/supabase-js";
import { Campo } from "@/componentes/ui/Campo";
import { CampoData } from "@/componentes/ui/CampoData";
import { Cartao } from "@/componentes/ui/Cartao";
import { BotaoPrincipal } from "@/componentes/ui/BotaoPrincipal";
import { inserirPaciente, normalizarEmail, soDigitos, dataValida } from "@/lib/dados/paciente";
import { hojeSP } from "@/lib/nutri/datas";
import { estiloEntrada } from "./estilos";

type Erros = Partial<Record<"nome" | "email" | "whatsapp" | "nascimento", string>>;

/** So os dados cadastrais (o atendimento comeca depois, na ficha). */
export function validarSoCadastro(e: { nome: string; email: string; whatsapp: string; nascimento: string }, hoje: string = hojeSP()) {
  const erros: Erros = {};
  const nome = e.nome.trim().replace(/\s+/g, " ");
  if (nome.length < 3) erros.nome = "Informe o nome completo (mínimo de 3 letras).";
  const email = normalizarEmail(e.email);
  if (!/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(email)) erros.email = "Informe um e-mail válido.";
  const digitos = soDigitos(e.whatsapp);
  if (digitos.length > 0 && (digitos.length < 10 || digitos.length > 13)) erros.whatsapp = "O WhatsApp deve ter de 10 a 13 números, com DDD.";
  const nasc = e.nascimento.trim();
  if (nasc) {
    if (!dataValida(nasc)) erros.nascimento = "Informe uma data de nascimento válida.";
    else if (nasc > hoje) erros.nascimento = "A data de nascimento não pode ser no futuro.";
  }
  return Object.keys(erros).length
    ? ({ ok: false, erros } as const)
    : ({ ok: true, valores: { nome, email, whatsapp: e.whatsapp.trim() || null, nascimento: nasc || null } } as const);
}

/**
 * "Cadastrar paciente": so os dados dela. Salvou, vai para a ficha, onde a
 * equipe inicia o atendimento quando for a hora (muitas vezes a paciente ja
 * chega cadastrada pelo agendamento).
 */
export function CadastroPaciente({ sb, nomeInicial, aoCadastrar }: { sb: SupabaseClient; nomeInicial?: string; aoCadastrar: (id: string) => void }) {
  const [c, setC] = useState({ nome: nomeInicial ?? "", email: "", whatsapp: "", nascimento: "" });
  const [erros, setErros] = useState<Erros>({});
  const [falha, setFalha] = useState<string | null>(null);
  const [salvando, setSalvando] = useState(false);
  const mudar = (k: keyof typeof c, v: string) => setC((x) => ({ ...x, [k]: v }));
  const erroCampo = (k: keyof Erros) => (erros[k] ? { "aria-invalid": true as const, "aria-describedby": `cad-erro-${k}` } : {});

  async function salvar(ev: React.FormEvent) {
    ev.preventDefault();
    setFalha(null);
    const v = validarSoCadastro(c);
    if (!v.ok) return setErros(v.erros);
    setErros({});
    setSalvando(true);
    // inserirPaciente so grava os dados da paciente; o resto do tipo e do atendimento (nao usado aqui).
    const r = await inserirPaciente(sb, { ...v.valores } as Parameters<typeof inserirPaciente>[1]);
    setSalvando(false);
    if (!r.ok) return setFalha(r.mensagem);
    aoCadastrar(r.valor);
  }

  return (
    <form onSubmit={(e) => void salvar(e)} noValidate style={{ display: "grid", gap: 18 }}>
      <div>
        <h1 className="na-h1">Cadastrar paciente</h1>
        <p style={{ margin: "4px 0 0", color: "var(--suave)", textWrap: "pretty" }}>
          Só os dados dela. A primeira consulta você inicia depois, na ficha, em Consultas.
        </p>
      </div>
      <Cartao className="na-cartao">
        <section aria-labelledby="cad-titulo" className="na-cartao-corpo">
          <h2 id="cad-titulo" className="na-titulo">
            Dados cadastrais
          </h2>
          <div className="na-grade na-grade-2">
            <Campo rotulo="Nome completo" erro={erros.nome} idErro="cad-erro-nome">
              <input value={c.nome} onChange={(e) => mudar("nome", e.target.value)} autoComplete="off" style={estiloEntrada} {...erroCampo("nome")} />
            </Campo>
            <Campo rotulo="E-mail" erro={erros.email} idErro="cad-erro-email" dica="O convite e o acesso dela usam este e-mail.">
              <input type="email" value={c.email} onChange={(e) => mudar("email", e.target.value)} autoComplete="off" style={estiloEntrada} {...erroCampo("email")} />
            </Campo>
            <Campo rotulo="WhatsApp" erro={erros.whatsapp} idErro="cad-erro-whatsapp" dica="Com DDD. Pode digitar com parênteses e traço.">
              <input type="tel" inputMode="tel" value={c.whatsapp} onChange={(e) => mudar("whatsapp", e.target.value)} autoComplete="off" style={estiloEntrada} {...erroCampo("whatsapp")} />
            </Campo>
            <Campo rotulo="Data de nascimento" erro={erros.nascimento} idErro="cad-erro-nascimento">
              <CampoData value={c.nascimento} onChange={(e) => mudar("nascimento", e.target.value)} style={estiloEntrada} {...erroCampo("nascimento")} />
            </Campo>
          </div>
        </section>
      </Cartao>
      {falha ? (
        <p role="alert" className="ui-erro">
          {falha}
        </p>
      ) : null}
      <div style={{ display: "flex", gap: 12, flexWrap: "wrap", alignItems: "center" }}>
        <BotaoPrincipal type="submit" disabled={salvando}>
          {salvando ? "Salvando…" : "Cadastrar paciente"}
        </BotaoPrincipal>
        <Link href="/painel/pacientes" style={{ color: "var(--marca)", fontWeight: 600 }}>
          Cancelar
        </Link>
      </div>
    </form>
  );
}
