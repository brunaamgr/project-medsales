"use client";

// Ficha da paciente (copiada de producao). SaaS (ADR 0013), AC04a: a ficha, o Resumo, a Agenda e
// o menu Acoes. As secoes Consultas, Acompanhamentos e Respostas entram no AC04b; a Evolucao, no
// AC06. O plano so para ver no Resumo (renderPlano) e o "o que mudou" do plano chegam com os
// planos (AC04b); a nova consulta dentro da ficha (renderConsulta), no AC05.
import { Suspense, useCallback, useEffect, useState } from "react";
import { useParams, useRouter, useSearchParams } from "next/navigation";
import { abaValida, FichaPaciente, type ChaveAba, type ChaveBloco } from "@/componentes/painel/FichaPaciente";
import {
  abasQueSaem,
  carregarFormularioAtual,
  carregarOpcoesAtendimento,
  carregarTiposAcompDoAtendimento,
  definirTiposAcomp,
  trocarFormulario,
} from "@/lib/dados/anamnese";
import { Cartao } from "@/componentes/ui/Cartao";
import { queixasNoAtendimento } from "@/lib/dados/queixas";
import { carregarQueixas, criarQueixa, definirInicial, mudarQueixaAtiva } from "@/lib/dados/queixas";
import { carregarHorariosDaPaciente } from "@/lib/dados/agendar";
import { carregarRespostasEquipe } from "@/lib/dados/respostas-abas";
import {
  arquivarPaciente,
  reativarPaciente,
  definirAcessoApp,
  excluirPaciente,
  encerrarAcompanhamento,
  carregarFicha,
  gerarConvite,
  mudarDataConsulta,
  transformarEmAcompanhamento,
  type Ficha,
} from "@/lib/dados/paciente";
import { hojeSP } from "@/lib/nutri/datas";
import { criarClienteNavegador } from "@/lib/supabase-navegador";

type Estado = { fase: "carregando" } | { fase: "erro" } | { fase: "nao-achou" } | { fase: "pronto"; ficha: Ficha };

/** Secoes que ainda nao foram copiadas: o card em que cada uma entra. */
const CARD_DA_SECAO: Record<ChaveBloco, string | null> = {
  consultas: "AC04b",
  plano: "AC04b",
  respostas: "AC04b",
  evolucao: "AC06",
  agenda: null,
};

function Conteudo() {
  const { id } = useParams<{ id: string }>();
  const aba = abaValida(useSearchParams().get("aba"));
  const roteador = useRouter();
  const [estado, setEstado] = useState<Estado>({ fase: "carregando" });
  const [hoje] = useState(() => hojeSP());

  const lerRespostas = useCallback(() => carregarRespostasEquipe(criarClienteNavegador(), id), [id]);
  const lerOpcoes = useCallback(() => carregarOpcoesAtendimento(criarClienteNavegador()), []);
  const lerFormularioAtual = useCallback((acompId: string) => carregarFormularioAtual(criarClienteNavegador(), acompId), []);
  const lerTiposDoAtendimento = useCallback((acompId: string) => carregarTiposAcompDoAtendimento(criarClienteNavegador(), acompId), []);
  const previaTroca = useCallback((acompId: string, formularioId: string) => abasQueSaem(criarClienteNavegador(), acompId, formularioId), []);
  // Horarios na agenda do Operacional: a paciente e achada no cadastro de la pelo e-mail ou pelo nome (os da ficha, no servidor).
  const nomePaciente = estado.fase === "pronto" ? estado.ficha.paciente.nome : "";
  const emailPaciente = estado.fase === "pronto" ? estado.ficha.paciente.email : null;
  const lerHorarios = useCallback(
    () => carregarHorariosDaPaciente(criarClienteNavegador(), { id, nome: nomePaciente, email: emailPaciente }),
    [id, nomePaciente, emailPaciente],
  );
  // Principais queixas: ligadas ou nao na anamnese do atendimento atual.
  const lerQueixas = useCallback(() => carregarQueixas(criarClienteNavegador(), id), [id]);
  const atendAtual = estado.fase === "pronto" ? (estado.ficha.atual?.id ?? null) : undefined;
  const [queixasLigadas, setQueixasLigadas] = useState(false);
  useEffect(() => {
    if (atendAtual === undefined) return;
    let vivo = true;
    void queixasNoAtendimento(criarClienteNavegador(), atendAtual).then((v) => vivo && setQueixasLigadas(v));
    return () => {
      vivo = false;
    };
  }, [atendAtual]);
  // Troca de secao: so o ?aba= muda (replaceState nao rola a pagina nem recarrega a ficha).
  const mudarAba = useCallback((a: ChaveAba) => {
    const url = new URL(window.location.href);
    if (a === "resumo") url.searchParams.delete("aba");
    else url.searchParams.set("aba", a);
    window.history.replaceState(window.history.state, "", `${url.pathname}${url.search}${url.hash}`);
  }, []);

  const carregar = useCallback(async () => {
    try {
      const ficha = await carregarFicha(criarClienteNavegador(), id, hoje);
      setEstado(ficha ? { fase: "pronto", ficha } : { fase: "nao-achou" });
    } catch {
      setEstado({ fase: "erro" });
    }
  }, [id, hoje]);

  // Depois de uma acao: recarrega, mas se a leitura falhar mantem a ficha que ja estava na tela
  // (assim um "Tentar de novo" que esta aberto nao some).
  const recarregar = useCallback(async () => {
    try {
      const ficha = await carregarFicha(criarClienteNavegador(), id, hoje);
      setEstado(ficha ? { fase: "pronto", ficha } : { fase: "nao-achou" });
    } catch {
      setEstado((atual) => (atual.fase === "pronto" ? atual : { fase: "erro" }));
    }
  }, [id, hoje]);

  useEffect(() => {
    // Carga inicial da ficha: o estado so muda depois que o banco responde.
    // eslint-disable-next-line react-hooks/set-state-in-effect
    void carregar();
  }, [carregar]);

  if (estado.fase === "carregando") return <p style={{ color: "var(--suave)" }}>Carregando a ficha…</p>;
  if (estado.fase !== "pronto") {
    return (
      <Cartao>
        <h1 style={{ fontSize: 24 }}>{estado.fase === "nao-achou" ? "Paciente não encontrada" : "Não consegui carregar a ficha"}</h1>
        <p style={{ color: "var(--suave)" }}>
          {estado.fase === "nao-achou" ? "Confira o endereço ou volte para a lista." : "Atualize a página. Se continuar, avise a equipe de suporte."}
        </p>
      </Cartao>
    );
  }
  const ficha = estado.ficha;
  return (
    <FichaPaciente
      ficha={ficha}
      hoje={hoje}
      aba={aba}
      onMudarAba={mudarAba}
      onGerarConvite={() => gerarConvite(criarClienteNavegador(), id)}
      carregarOpcoes={lerOpcoes}
      carregarFormularioAtual={lerFormularioAtual}
      previaTroca={previaTroca}
      onTrocarFormulario={(acompId, formularioId, removerAbas, versaoId) =>
        trocarFormulario(criarClienteNavegador(), acompId, formularioId, removerAbas, versaoId)
      }
      carregarTiposDoAtendimento={lerTiposDoAtendimento}
      onDefinirTipos={(acompId, tipos) => definirTiposAcomp(criarClienteNavegador(), { id: acompId }, tipos)}
      onEncerrar={async () => {
        if (!ficha.vigente) return { ok: false, mensagem: "Não há acompanhamento em andamento." };
        const r = await encerrarAcompanhamento(criarClienteNavegador(), ficha.vigente.id);
        await carregar();
        return r;
      }}
      onTransformar={async (dados, anterior) => {
        const consulta = ficha.modalidade === "consulta" ? ficha.atual : null;
        if (!consulta) return { progresso: anterior, falha: { etapa: "periodo", mensagem: "Este atendimento não é mais uma consulta. Recarregue a página." } };
        const r = await transformarEmAcompanhamento(criarClienteNavegador(), consulta, dados, anterior);
        // Parou no meio: o que ja foi feito fica (o progresso retoma dali). Se a recarga falhar,
        // a ficha anterior fica na tela e o "Tentar de novo" continua la.
        await recarregar();
        return r;
      }}
      onCorrigirData={async (data) => {
        const consulta = ficha.modalidade === "consulta" ? ficha.atual : null;
        if (!consulta) return { ok: false, mensagem: "Este atendimento não é mais uma consulta. Recarregue a página." };
        const r = await mudarDataConsulta(criarClienteNavegador(), consulta.id, data);
        if (r.ok) await recarregar();
        return r;
      }}
      carregarRespostas={lerRespostas}
      queixas={
        queixasLigadas
          ? {
              carregar: lerQueixas,
              criar: (queixaId, texto, medida, unidade, inicial) => criarQueixa(criarClienteNavegador(), id, queixaId, texto, medida, unidade, inicial ?? null),
              mudarAtiva: (queixaId, ativa) => mudarQueixaAtiva(criarClienteNavegador(), queixaId, ativa),
              definirInicial: (queixaId, medida, valor) => definirInicial(criarClienteNavegador(), queixaId, medida, valor),
            }
          : undefined
      }
      horarios={{ carregar: lerHorarios }}
      onConsultaRegistrada={() => void recarregar()}
      renderAba={(a) => {
        const card = CARD_DA_SECAO[a];
        return card ? <p className="prog-lead">{`Esta seção ainda não foi copiada: entra no card ${card} da cópia do Acompanhamento.`}</p> : null;
      }}
      onArquivar={async () => {
        const r = await arquivarPaciente(criarClienteNavegador(), id);
        if (r.ok) roteador.replace("/painel/pacientes");
        return r;
      }}
      onExcluir={async () => {
        const r = await excluirPaciente(criarClienteNavegador(), id);
        if (!r.ok) return r;
        roteador.replace(r.valor.arquivosFicaram ? "/painel/pacientes?excluida=parcial" : "/painel/pacientes?excluida=1");
        return { ok: true, valor: null };
      }}
      onReativar={async () => {
        const r = await reativarPaciente(criarClienteNavegador(), id);
        if (r.ok) await recarregar();
        return r;
      }}
      onAcessoApp={async (liberado) => {
        const r = await definirAcessoApp(criarClienteNavegador(), id, liberado);
        if (r.ok) await recarregar();
        return r;
      }}
    />
  );
}

export default function PaginaFicha() {
  return (
    <Suspense fallback={<p style={{ color: "var(--suave)" }}>Carregando a ficha…</p>}>
      <Conteudo />
    </Suspense>
  );
}
