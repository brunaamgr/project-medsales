"use client";

import Link from "next/link";
import { Cartao } from "@/componentes/ui/Cartao";
import { Vazio } from "@/componentes/ui/Vazio";
import { DIAS_SEM_CHECKIN, type LinhaPaciente } from "@/lib/dados/inicio";
import { preencher } from "@/lib/dados/mensagens";
import { useModeloMensagem } from "./useModeloMensagem";
import { BotaoWhatsapp } from "./BotaoWhatsapp";
import { iniciais, primeiroNome } from "./formatos";

function plural(n: number): string {
  return n === 1 ? "1 dia" : `${n} dias`;
}

export function descreverCheckin(l: LinhaPaciente): string {
  if (l.nuncaMarcou) return "nenhum check-in desde o início";
  if (l.semRegistroHaMaisDe !== null) return `último check-in há mais de ${l.semRegistroHaMaisDe} dias`;
  return `último check-in há ${plural(l.diasSemRegistro)}`;
}

export function QuadroSemCheckin({ linhas }: { linhas: LinhaPaciente[] }) {
  // Texto do WhatsApp: o configurado em Configuracoes > Usuarios (ou o padrao).
  const modelo = useModeloMensagem("whatsapp_sem_checkin");
  return (
    <Cartao role="region" style={{ padding: 16 }} aria-labelledby="titulo-fora">
      <h2 id="titulo-fora" style={{ fontSize: 22, color: "var(--marca)", marginBottom: 12 }}>
        Sem check-in há {plural(DIAS_SEM_CHECKIN)} · {linhas.length}
      </h2>
      {linhas.length === 0 ? (
        <Vazio titulo={`Todas as pacientes marcaram nos últimos ${plural(DIAS_SEM_CHECKIN)}.`} />
      ) : (
        <ul style={{ listStyle: "none", margin: 0, padding: 0 }}>
          {linhas.map((l) => (
            <li key={l.paciente_id} className="linha-pac">
              <span className="avatar-ini" aria-hidden="true">
                {iniciais(l.nome)}
              </span>
              <div className="corpo">
                <Link href={`/painel/pacientes/${l.paciente_id}`} className="link-nome" aria-label={`Abrir ficha de ${l.nome}`}>
                  {l.nome}
                </Link>
                <small>{descreverCheckin(l)}</small>
              </div>
              <BotaoWhatsapp
                numero={l.whatsapp}
                nome={l.nome}
                texto={preencher(modelo, { nome: primeiroNome(l.nome) })}
              />
            </li>
          ))}
        </ul>
      )}
    </Cartao>
  );
}
