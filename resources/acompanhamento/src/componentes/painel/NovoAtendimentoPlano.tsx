"use client";

import { useId, useState } from "react";
import { Botao } from "@/componentes/ui/Botao";
import { Campo } from "@/componentes/ui/Campo";
import { Cartao } from "@/componentes/ui/Cartao";
import { LinhaRepetida } from "@/componentes/ui/LinhaRepetida";
import { Select } from "@/componentes/ui/Select";
import { CATEGORIAS } from "@/lib/dados/consulta";
import type { Modelo } from "@/lib/dados/modelos";
import { acrescentarProtocolo, linhaAba, linhaRotina, type LinhaPlano } from "@/lib/dados/novo-atendimento";
import { DURACAO_PADRAO, FREQUENCIAS, itemDeProtocolo, OPCOES_DURACAO, type AbaDoFormulario, type Frequencia } from "@/lib/dados/plano";
import type { ItemModelo } from "@/lib/dados/consulta";
import type { Resultado } from "@/lib/dados/paciente";
import { SalvarComoModelo } from "./SalvarComoModelo";
import { TempoDeUso } from "./TempoDeUso";
import type { Categoria } from "@/lib/nutri/tipos";
import { estiloEntrada } from "./estilos";

type Props = {
  linhas: LinhaPlano[];
  onChange: (linhas: LinhaPlano[]) => void;
  /** Abas do formulario escolhido (null enquanto carrega). */
  abas: AbaDoFormulario[] | null;
  /** Protocolos prontos ("Usar um protocolo"). */
  modelos: Modelo[];
  erros: Record<string, string>;
  desabilitado?: boolean;
  /** "Salvar como protocolo": guarda as rotinas desta tela como protocolo novo. */
  salvarProtocolo?: (nome: string, itens: ItemModelo[]) => Promise<Resultado<null>>;
};

/** Ligacao campo -> mensagem de erro (aria-describedby). */
function erroDe(erros: Record<string, string>, linha: string, campo: string) {
  const chave = `plano:${linha}:${campo}`;
  const id = `erro-${chave.replace(/:/g, "-")}`;
  const texto = erros[chave];
  return {
    texto,
    id,
    props: texto ? { "aria-invalid": true as const, "aria-describedby": id } : {},
  };
}

function ErrosDaLinha({ lista }: { lista: { texto?: string; id: string }[] }) {
  const comTexto = lista.filter((e) => e.texto);
  if (!comTexto.length) return null;
  return (
    <div className="na-item-erros">
      {comTexto.map((e) => (
        <p key={e.id} id={e.id} className="ui-erro">
          {e.texto}
        </p>
      ))}
    </div>
  );
}

/** Rotina: bloco "Tempo de uso". Aba: frequencia e "por quanto tempo". */
function Ritmo({
  linha,
  nome,
  mudar,
  erros,
}: {
  linha: LinhaPlano;
  nome: string;
  mudar: (p: Partial<LinhaPlano>) => void;
  erros: Record<string, string>;
}) {
  const vezes = erroDe(erros, linha.id, "vezesSemana");
  const duracao = erroDe(erros, linha.id, "duracao");
  const valorDuracao = linha.duracao.trim() || DURACAO_PADRAO;
  const opcoesDuracao = OPCOES_DURACAO.includes(valorDuracao) ? OPCOES_DURACAO : [...OPCOES_DURACAO, valorDuracao];
  if (linha.tipo === "rotina") {
    return (
      <>
        <TempoDeUso
          rotulo={`Tempo de uso: ${nome}`}
          frequencia={linha.frequencia}
          vezes={Number(linha.vezesSemana) || 3}
          duracao={valorDuracao}
          onChange={(m) =>
            mudar({
              ...(m.frequencia ? { frequencia: m.frequencia } : {}),
              ...(m.vezes !== undefined ? { vezesSemana: String(m.vezes) } : {}),
              ...(m.duracao !== undefined ? { duracao: m.duracao } : {}),
            })
          }
        />
        <ErrosDaLinha lista={[vezes, duracao]} />
      </>
    );
  }
  return (
    <>
      <div className="na-item-ritmo">
        <Select pequeno aria-label={`Frequência: ${nome}`} value={linha.frequencia} onChange={(e) => mudar({ frequencia: e.target.value as Frequencia })}>
          {FREQUENCIAS.map((f) => (
            <option key={f.valor} value={f.valor}>
              {f.rotulo}
            </option>
          ))}
        </Select>
      </div>
      <div className="na-item-sub">
        <span className="ui-rotulo" aria-hidden="true">
          Por quanto tempo?
        </span>
        <Select pequeno aria-label={`Por quanto tempo: ${nome}`} value={valorDuracao} onChange={(e) => mudar({ duracao: e.target.value })} {...duracao.props}>
          {opcoesDuracao.map((o) => (
            <option key={o} value={o}>
              {o}
            </option>
          ))}
        </Select>
      </div>
      <ErrosDaLinha lista={[duracao]} />
    </>
  );
}

/**
 * Plano inicial da pagina do novo atendimento: rotinas agrupadas por
 * categoria (nome, dose, frequencia, por quanto tempo). As abas do formulario
 * escolhido entram sozinhas no plano ao salvar (sincronizarAbas), sem bloco aqui.
 * Nada e gravado aqui: vai junto com "Criar atendimento".
 */
export function PlanoInicial({ linhas, onChange, abas, modelos, erros, desabilitado, salvarProtocolo }: Props) {
  const idTitulo = useId();
  const [modeloId, setModeloId] = useState("");
  const [aviso, setAviso] = useState("");
  const protocolo = modelos.some((m) => m.id === modeloId) ? modeloId : (modelos[0]?.id ?? "");

  const rotinasProntas = linhas.filter((l) => l.tipo === "rotina" && l.titulo.trim());
  const mudarLinha = (id: string, p: Partial<LinhaPlano>) => onChange(linhas.map((l) => (l.id === id ? { ...l, ...p } : l)));
  const tirar = (id: string) => onChange(linhas.filter((l) => l.id !== id));

  function usarProtocolo() {
    const m = modelos.find((x) => x.id === protocolo);
    if (!m) return;
    const r = acrescentarProtocolo(linhas, m.itens);
    onChange(r.linhas);
    setAviso(
      r.entraram === 0
        ? "Nenhuma rotina nova: as deste protocolo já estão no plano."
        : r.entraram === 1
          ? "1 rotina do protocolo entrou no plano."
          : `${r.entraram} rotinas do protocolo entraram no plano.`,
    );
  }

  function grupo(c: { valor: Categoria; rotulo: string }) {
    const doGrupo = linhas.filter((l) => l.tipo === "rotina" && l.categoria === c.valor);
    const idGrupo = `${idTitulo}-${c.valor}`;
    return (
      <section key={c.valor} className="na-grupo" aria-labelledby={idGrupo}>
        <h3 id={idGrupo} className="ui-subtitulo">
          {c.rotulo}
        </h3>
        <LinhaRepetida
          itens={doGrupo}
          chave={(l) => l.id}
          rotuloRemover={(l, i) => `Remover ${l.titulo.trim() || `${c.rotulo.toLowerCase()} ${i + 1}`}`}
          aoRemover={(i) => tirar(doGrupo[i].id)}
          rotuloAdicionar={`adicionar ${c.rotulo.toLowerCase()}`}
          aoAdicionar={() => onChange([...linhas, linhaRotina(c.valor)])}
          desabilitado={desabilitado}
        >
          {(l, i) => {
            const nome = l.titulo.trim() || `${c.rotulo} ${i + 1}`;
            const titulo = erroDe(erros, l.id, "titulo");
            return (
              <div className="na-item">
                <input
                  aria-label={`Nome: ${c.rotulo} ${i + 1}`}
                  placeholder="Ex.: Tomar 2 ml de X pela manhã, ou Evitar açúcar"
                  value={l.titulo}
                  onChange={(e) => mudarLinha(l.id, { titulo: e.target.value })}
                  disabled={desabilitado}
                  style={estiloEntrada}
                  {...titulo.props}
                />
                {/* Sem campo de dose: a doutora escreve tudo junto (ex.: "Tomar 2 ml de X"). Explicacao que veio
                    de um protocolo ou do plano anterior continua aparecendo e da para mudar. */}
                {l.detalhe.trim() ? (
                  <input
                    aria-label={`Explicação: ${nome}`}
                    value={l.detalhe}
                    onChange={(e) => mudarLinha(l.id, { detalhe: e.target.value })}
                    disabled={desabilitado}
                    style={{ ...estiloEntrada, gridColumn: "1 / -1" }}
                  />
                ) : null}
                <Ritmo linha={l} nome={nome} mudar={(p) => mudarLinha(l.id, p)} erros={erros} />
                <ErrosDaLinha lista={[titulo]} />
              </div>
            );
          }}
        </LinhaRepetida>
      </section>
    );
  }

  return (
    <Cartao className="na-cartao">
      <section aria-labelledby={idTitulo} className="na-cartao-corpo">
        <div>
          <h2 id={idTitulo} className="na-titulo">
            Plano inicial da paciente
          </h2>
          <p className="na-lead">
            O que fazer (com a dose, se tiver), frequência e por quanto tempo. A paciente vê esses itens no app, cada um no seu ritmo. &quot;Quando acontecer&quot; não cobra nem
            lembra: ela registra quando precisar.
          </p>
        </div>
        {modelos.length ? (
          <div className="na-protocolo">
            <div style={{ flex: "1 1 220px" }}>
              <Campo rotulo="Protocolo pronto">
                <Select value={protocolo} onChange={(e) => setModeloId(e.target.value)} disabled={desabilitado}>
                  {modelos.map((m) => (
                    <option key={m.id} value={m.id}>
                      {m.nome}
                    </option>
                  ))}
                </Select>
              </Campo>
            </div>
            <Botao variante="secundario" onClick={usarProtocolo} disabled={desabilitado || !protocolo}>
              Usar um protocolo
            </Botao>
          </div>
        ) : null}
        <p role="status" className="na-aviso">
          {aviso}
        </p>
        {CATEGORIAS.map(grupo)}
        {salvarProtocolo ? (
          <SalvarComoModelo
            prefixo="novo-atendimento"
            desabilitado={desabilitado || !rotinasProntas.length}
            onSalvar={(nome) => salvarProtocolo(nome, rotinasProntas.map(itemDeProtocolo))}
          />
        ) : null}
      </section>
    </Cartao>
  );
}
