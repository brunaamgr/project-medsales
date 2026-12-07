"use client";

import { useId } from "react";
import { Cartao } from "@/componentes/ui/Cartao";
import { BotaoRemover, LinhaRepetida } from "@/componentes/ui/LinhaRepetida";
import { Rotulo } from "@/componentes/ui/Rotulo";
import { Select } from "@/componentes/ui/Select";
import type { TipoAcompanhamento } from "@/lib/dados/catalogos";
import { linhaAgendamento, linhaQueixa, type LinhaAgendamento, type LinhaQueixa } from "@/lib/dados/novo-atendimento";
import { estiloEntrada } from "./estilos";
import { CampoData } from "@/componentes/ui/CampoData";
import { MenuUnidade } from "@/componentes/config/MenuUnidade";
import { MEDIDAS_QUEIXA, type MedidaQueixa } from "@/lib/dados/queixas";

/** Mensagem de erro de um campo de linha (chave como em ErrosNovoAtendimento.campos). */
function erroDe(erros: Record<string, string>, chave: string) {
  const id = `erro-${chave.replace(/:/g, "-")}`;
  const texto = erros[chave];
  return { texto, id, props: texto ? { "aria-invalid": true as const, "aria-describedby": id } : {} };
}

function Erros({ lista }: { lista: { texto?: string; id: string }[] }) {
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

/**
 * Tipos de acompanhamento como etiquetas com ×: o menu comeca em
 * "+ adicionar tipo" e cada escolha vira uma etiqueta.
 */
export function TiposEtiquetas({
  opcoes,
  marcados,
  onChange,
}: {
  opcoes: TipoAcompanhamento[];
  marcados: string[];
  onChange: (ids: string[]) => void;
}) {
  const id = useId();
  const nome = (t: string) => opcoes.find((o) => o.id === t)?.nome ?? t;
  const livres = opcoes.filter((o) => !marcados.includes(o.id));
  return (
    <div className="ui-campo">
      <Rotulo htmlFor={id}>Tipos de acompanhamento</Rotulo>
      {marcados.length ? (
        <ul className="na-chips" aria-label="Tipos marcados">
          {marcados.map((t) => (
            <li key={t} className="na-chip">
              {nome(t)}
              <BotaoRemover rotulo={`Tirar ${nome(t)}`} onClick={() => onChange(marcados.filter((x) => x !== t))} />
            </li>
          ))}
        </ul>
      ) : null}
      {opcoes.length ? (
        <Select id={id} value="" onChange={(e) => e.target.value && onChange([...marcados, e.target.value])} disabled={!livres.length} aria-describedby={`${id}-dica`}>
          <option value="">{livres.length ? "+ adicionar tipo" : "Todos já marcados"}</option>
          {livres.map((o) => (
            <option key={o.id} value={o.id}>
              {o.nome}
            </option>
          ))}
        </Select>
      ) : null}
      <small id={`${id}-dica`} className="ui-dica">
        {opcoes.length
          ? "Ex.: Climatério e Candidíase ao mesmo tempo. Só para registrar e filtrar a lista."
          : "Nenhum tipo de acompanhamento ativo. Crie em Configurações, se quiser usar."}
      </small>
    </div>
  );
}

/** Proximas consultas (profissional, data, descricao) ou proximas tecnologias (nome, profissional, data). */
export function CartaoAgendamentos({
  tipo,
  linhas,
  onChange,
  erros,
}: {
  tipo: LinhaAgendamento["tipo"];
  /** Todas as linhas (consultas e tecnologias); aqui so as do tipo. */
  linhas: LinhaAgendamento[];
  onChange: (linhas: LinhaAgendamento[]) => void;
  erros: Record<string, string>;
}) {
  const idTitulo = useId();
  const doTipo = linhas.filter((l) => l.tipo === tipo);
  const consulta = tipo === "consulta";
  const mudar = (id: string, p: Partial<LinhaAgendamento>) => onChange(linhas.map((l) => (l.id === id ? { ...l, ...p } : l)));
  return (
    <Cartao className="na-cartao">
      <section aria-labelledby={idTitulo} className="na-cartao-corpo">
        <div>
          <h2 id={idTitulo} className="na-titulo">
            {consulta ? "Próximas consultas" : "Próximas tecnologias"}
          </h2>
          <p className="na-lead">
            {consulta
              ? "Profissional e data prevista. A paciente vê o profissional, a data e a descrição no app dela: escreva a descrição pensando nela."
              : "Procedimentos e tecnologias agendados. A paciente vê o nome, o profissional e a data no app dela."}
          </p>
        </div>
        <LinhaRepetida
          itens={doTipo}
          chave={(l) => l.id}
          rotuloRemover={(_, i) => `Remover ${consulta ? "consulta" : "tecnologia"} ${i + 1}`}
          aoRemover={(i) => onChange(linhas.filter((l) => l.id !== doTipo[i].id))}
          rotuloAdicionar={consulta ? "adicionar consulta" : "adicionar tecnologia"}
          aoAdicionar={() => onChange([...linhas, linhaAgendamento(tipo)])}
        >
          {(l, i) => {
            const n = i + 1;
            const prof = erroDe(erros, `agendamento:${l.id}:profissional`);
            const desc = erroDe(erros, `agendamento:${l.id}:descricao`);
            const data = erroDe(erros, `agendamento:${l.id}:data`);
            const campoProf = (
              <input
                key="prof"
                aria-label={`Profissional: ${consulta ? "consulta" : "tecnologia"} ${n}`}
                placeholder="Profissional"
                value={l.profissional}
                onChange={(e) => mudar(l.id, { profissional: e.target.value })}
                style={estiloEntrada}
                {...prof.props}
              />
            );
            const campoData = (
              <CampoData
                key="data"
                aria-label={`Data prevista: ${consulta ? "consulta" : "tecnologia"} ${n}`}
                value={l.data}
                onChange={(e) => mudar(l.id, { data: e.target.value })}
                style={estiloEntrada}
                {...data.props}
              />
            );
            const campoDesc = (
              <input
                key="desc"
                aria-label={consulta ? `Descrição para a paciente: consulta ${n}` : `Tecnologia ${n}`}
                placeholder={consulta ? "Descrição (a paciente vê)" : "Tecnologia"}
                value={l.descricao}
                onChange={(e) => mudar(l.id, { descricao: e.target.value })}
                style={estiloEntrada}
                {...desc.props}
              />
            );
            return (
              <div className="na-item na-item-agenda">
                {consulta ? [campoProf, campoData, campoDesc] : [campoDesc, campoProf, campoData]}
                <Erros lista={consulta ? [prof, data, desc] : [desc, prof, data]} />
              </div>
            );
          }}
        </LinhaRepetida>
      </section>
    </Cartao>
  );
}

/** Queixas principais: cada uma numa linha (a evolucao e avaliada nas consultas). */
export function CartaoQueixas({
  linhas,
  onChange,
  existentes,
  erros,
}: {
  linhas: LinhaQueixa[];
  onChange: (linhas: LinhaQueixa[]) => void;
  /** Queixas que ela ja tem (paciente ja cadastrada). */
  existentes: { id: string; texto: string }[];
  erros: Record<string, string>;
}) {
  const idTitulo = useId();
  return (
    <Cartao className="na-cartao">
      <section aria-labelledby={idTitulo} className="na-cartao-corpo">
        <div>
          <h2 id={idTitulo} className="na-titulo">
            Queixas principais
          </h2>
          <p className="na-lead">Cada queixa fica separada, para acompanhar a evolução nas próximas consultas. Só a equipe vê.</p>
        </div>
        {existentes.length ? (
          <div className="na-existentes">
            <span className="ui-rotulo">Já acompanhadas</span>
            <ul>
              {existentes.map((q) => (
                <li key={q.id}>{q.texto}</li>
              ))}
            </ul>
          </div>
        ) : null}
        <LinhaRepetida
          itens={linhas}
          chave={(l) => l.id}
          rotuloRemover={(_, i) => `Remover queixa ${i + 1}`}
          aoRemover={(i) => onChange(linhas.filter((_, k) => k !== i))}
          rotuloAdicionar="adicionar queixa"
          aoAdicionar={() => onChange([...linhas, linhaQueixa()])}
          vazio={existentes.length ? undefined : "Nenhuma queixa ainda."}
        >
          {(l, i) => {
            const e = erroDe(erros, `queixa:${l.id}`);
            const eu = erroDe(erros, `queixa:${l.id}:unidade`);
            const mudar = (m: Partial<LinhaQueixa>) => onChange(linhas.map((x) => (x.id === l.id ? { ...x, ...m } : x)));
            return (
              <div className="na-item na-item-uma">
                <div className="na-queixa">
                  <input
                    aria-label={`Queixa ${i + 1}`}
                    placeholder="Ex.: ardência ao urinar"
                    value={l.texto}
                    onChange={(ev) => mudar({ texto: ev.target.value })}
                    style={estiloEntrada}
                    {...e.props}
                  />
                  <Select aria-label={`Como acompanhar a queixa ${i + 1}`} value={l.medida} onChange={(ev) => mudar({ medida: ev.target.value as MedidaQueixa })}>
                    {MEDIDAS_QUEIXA.map((m) => (
                      <option key={m.valor} value={m.valor}>
                        {m.rotulo}
                      </option>
                    ))}
                  </Select>
                  {l.medida === "numero" ? <MenuUnidade valor={l.unidade} onChange={(u) => mudar({ unidade: u })} rotulo={`Unidade da queixa ${i + 1}`} /> : null}
                </div>
                <Erros lista={[e, eu]} />
              </div>
            );
          }}
        </LinhaRepetida>
      </section>
    </Cartao>
  );
}
