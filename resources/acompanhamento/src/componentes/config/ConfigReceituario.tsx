"use client";

import { useEffect, useRef, useState } from "react";
import { Botao } from "@/componentes/ui/Botao";
import { Campo } from "@/componentes/ui/Campo";
import { Cartao } from "@/componentes/ui/Cartao";
import { estiloEntrada } from "@/componentes/painel/estilos";
import { operadoraAtual } from "@/lib/papel";
import { criarClienteNavegador } from "@/lib/supabase-navegador";
import { hojeSP } from "@/lib/nutri/datas";
import type { DadosReceituario } from "@/lib/receita/pdf";
import { apagarModelo, carregarReceituario, enviarModelo, montarReceita, salvarReceituario, validarReceituario } from "@/lib/dados/receituario";

type CampoTexto = "nome" | "registro" | "especialidade" | "telefone" | "email" | "instagram" | "endereco";
const CAMPOS: { k: CampoTexto; rotulo: string; dica?: string; exemplo: string }[] = [
  { k: "nome", rotulo: "Nome na receita", exemplo: "Dra. Nome Sobrenome" },
  { k: "registro", rotulo: "Registro (CRM e estado)", exemplo: "CRM-PI 12345" },
  { k: "especialidade", rotulo: "Especialidade", exemplo: "Nutrologia e Medicina de Estilo de Vida" },
  { k: "telefone", rotulo: "Telefone", exemplo: "(86) 99999-0000" },
  { k: "email", rotulo: "E-mail", exemplo: "contato@suaclinica.com.br" },
  { k: "instagram", rotulo: "Instagram", exemplo: "@suaclinica" },
  { k: "endereco", rotulo: "Endereço", exemplo: "Av. Exemplo, 1000, Sala 101, Centro, Teresina - PI" },
];

/** Receituario (Configuracoes › Gerais): o que sai no PDF da receita e, se quiser, o modelo feito pela designer. */
export function ConfigReceituario() {
  const [sb] = useState(() => criarClienteNavegador());
  const [dados, setDados] = useState<DadosReceituario | null>(null);
  const [erros, setErros] = useState<Partial<Record<keyof DadosReceituario, string>>>({});
  const [ocupado, setOcupado] = useState(false);
  const [aviso, setAviso] = useState<{ ok: boolean; texto: string } | null>(null);
  const arquivo = useRef<HTMLInputElement>(null);

  useEffect(() => {
    carregarReceituario(sb).then(setDados, () => setAviso({ ok: false, texto: "Não consegui carregar o receituário. Atualize a página." }));
  }, [sb]);

  if (!dados) return <p style={{ color: "var(--suave)" }}>Carregando o receituário…</p>;
  const mudar = (p: Partial<DadosReceituario>) => {
    setDados({ ...dados, ...p });
    setAviso(null);
  };

  async function salvar(d: DadosReceituario, texto = "Receituário salvo.") {
    const v = validarReceituario(d);
    if (!v.ok) {
      setErros(v.erros);
      return false;
    }
    setErros({});
    setOcupado(true);
    const r = await salvarReceituario(sb, v.valor, operadoraAtual());
    setOcupado(false);
    setAviso(r.ok ? { ok: true, texto } : { ok: false, texto: r.mensagem });
    return r.ok;
  }

  async function trocarModelo(f: File | null) {
    if (!f || !dados) return;
    setOcupado(true);
    setAviso(null);
    const up = await enviarModelo(sb, f);
    setOcupado(false);
    if (arquivo.current) arquivo.current.value = "";
    if (!up.ok) return setAviso({ ok: false, texto: up.mensagem });
    const antigo = dados.modeloCaminho;
    const novo = { ...dados, modeloCaminho: up.valor };
    if (await salvar(novo, "Modelo novo salvo. As próximas receitas já saem nele.")) {
      setDados(novo);
      if (antigo) void apagarModelo(sb, antigo);
    } else void apagarModelo(sb, up.valor);
  }

  async function voltarAoPadrao() {
    if (!dados?.modeloCaminho) return;
    const antigo = dados.modeloCaminho;
    const novo = { ...dados, modeloCaminho: null };
    if (await salvar(novo, "Voltou para o modelo padrão.")) {
      setDados(novo);
      void apagarModelo(sb, antigo);
    }
  }

  async function verExemplo() {
    if (!dados) return;
    const aba = window.open("", "_blank");
    setOcupado(true);
    const r = await montarReceita(sb, {
      dados,
      paciente: "Paciente de exemplo",
      data: hojeSP(),
      itens: [
        { id: "1", titulo: "Vitamina D3 (colecalciferol) 50.000 UI, 8 cápsulas", posologia: "Tomar 1 cápsula por semana, após o almoço, por 8 semanas." },
        { id: "2", titulo: "Magnésio dimalato 300 mg (manipulado)", posologia: "Tomar 1 cápsula à noite, por 60 dias." },
      ],
    });
    setOcupado(false);
    if (!r.ok) {
      aba?.close();
      return setAviso({ ok: false, texto: r.mensagem });
    }
    const url = URL.createObjectURL(new Blob([r.valor as BlobPart], { type: "application/pdf" }));
    if (aba) aba.location.href = url;
    else window.location.assign(url);
  }

  return (
    <section aria-labelledby="titulo-receituario" style={{ display: "grid", gap: 10 }}>
      <div style={{ display: "grid", gap: 4 }}>
        <h2 id="titulo-receituario" style={{ fontSize: 24, textWrap: "balance" }}>
          Receituário
        </h2>
        <p style={{ margin: 0, color: "var(--suave)", fontSize: 14, textWrap: "pretty" }}>
          O que sai no PDF da receita feita na consulta. Sem certificado digital, a receita sai para imprimir e assinar.
        </p>
      </div>
      <Cartao className="cfg-bloco">
        <div className="na-grade na-grade-2">
          {CAMPOS.map((c) => (
            <Campo key={c.k} rotulo={c.rotulo} erro={erros[c.k]} idErro={`erro-receituario-${c.k}`}>
              <input
                value={dados[c.k]}
                placeholder={`Ex.: ${c.exemplo}`}
                disabled={ocupado}
                onChange={(e) => mudar({ [c.k]: e.target.value })}
                aria-invalid={erros[c.k] ? true : undefined}
                aria-describedby={erros[c.k] ? `erro-receituario-${c.k}` : undefined}
                style={estiloEntrada}
              />
            </Campo>
          ))}
        </div>
      </Cartao>
      <Cartao className="cfg-bloco">
        <div style={{ display: "grid", gap: 2 }}>
          <h3 style={{ fontSize: 19, textWrap: "balance" }}>Modelo da receita</h3>
          <p style={{ margin: 0, color: "var(--suave)", fontSize: 13, textWrap: "pretty" }}>
            {dados.modeloCaminho
              ? "Usando o modelo enviado (papel timbrado). O texto da receita fica entre as margens abaixo."
              : "Usando o modelo padrão: logo no alto e o endereço no rodapé. Quando a designer fizer um papel timbrado, envie aqui (PDF, PNG ou JPG em tamanho A4)."}
          </p>
        </div>
        {dados.modeloCaminho ? (
          <div className="na-grade na-grade-2">
            <Campo rotulo="Margem de cima (mm)" dica="Onde o texto começa, abaixo do cabeçalho do modelo." erro={erros.margemTopo} idErro="erro-receituario-topo">
              <input type="number" min={10} max={200} value={dados.margemTopo} disabled={ocupado} onChange={(e) => mudar({ margemTopo: Math.round(Number(e.target.value) || 0) })} style={estiloEntrada} />
            </Campo>
            <Campo rotulo="Margem de baixo (mm)" dica="Onde o texto termina, acima do rodapé do modelo." erro={erros.margemBase} idErro="erro-receituario-base">
              <input type="number" min={10} max={200} value={dados.margemBase} disabled={ocupado} onChange={(e) => mudar({ margemBase: Math.round(Number(e.target.value) || 0) })} style={estiloEntrada} />
            </Campo>
          </div>
        ) : null}
        <div className="receita-acoes">
          <label className="ui-botao secundario" style={{ cursor: ocupado ? "not-allowed" : "pointer" }}>
            {dados.modeloCaminho ? "Enviar outro modelo" : "Enviar modelo próprio"}
            <input ref={arquivo} type="file" accept="application/pdf,image/png,image/jpeg,.pdf,.png,.jpg,.jpeg" className="so-leitor" disabled={ocupado} onChange={(e) => void trocarModelo(e.target.files?.[0] ?? null)} />
          </label>
          {dados.modeloCaminho ? (
            <button type="button" className="atend-link" disabled={ocupado} onClick={() => void voltarAoPadrao()}>
              Voltar ao modelo padrão
            </button>
          ) : null}
        </div>
      </Cartao>
      <div className="receita-acoes">
        <Botao disabled={ocupado} onClick={() => void salvar(dados)}>
          {ocupado ? "Salvando…" : "Salvar receituário"}
        </Botao>
        <button type="button" className="atend-link" disabled={ocupado} onClick={() => void verExemplo()}>
          Ver uma receita de exemplo
        </button>
        {aviso ? (
          <span role={aviso.ok ? "status" : "alert"} style={{ fontSize: 14, color: aviso.ok ? "var(--ok-texto)" : "var(--alerta)" }}>
            {aviso.texto}
          </span>
        ) : null}
      </div>
    </section>
  );
}
