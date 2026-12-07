"use client";

import { useRef, useState } from "react";
import { Botao } from "@/componentes/ui/Botao";
import { Cartao } from "@/componentes/ui/Cartao";
import { preencher } from "@/lib/dados/mensagens";
import { montarLinkConvite, type Resultado } from "@/lib/dados/paciente";
import { linkWhatsapp } from "@/lib/nutri/whatsapp";
import { useModeloMensagem } from "./useModeloMensagem";

type Props = {
  nome: string;
  whatsapp: string | null;
  /** Token do convite vigente, se acabou de ser gerado. Nunca e logado. */
  token: string | null;
  /** Gera um novo convite (invalida o anterior) e devolve o token. */
  onGerar: () => Promise<Resultado<string>>;
  /** Para testes: origem do link. Por padrao, o endereco atual do painel. */
  origem?: string;
  /** Ela ja entrou: o cartao vira "Acesso ao app", com o endereco de entrada (e-mail e codigo), sem convite. */
  contaAtiva?: boolean;
};

export function CartaoConvite({ nome, whatsapp, token: tokenInicial, onGerar, origem, contaAtiva = false }: Props) {
  const [token, setToken] = useState<string | null>(tokenInicial);
  const [gerando, setGerando] = useState(false);
  const [aviso, setAviso] = useState<{ tom: "ok" | "erro"; texto: string } | null>(null);

  const base = origem ?? (typeof window === "undefined" ? "" : window.location.origin);
  const link = contaAtiva ? `${base}/entrar` : token ? montarLinkConvite(base, token) : null;
  // Texto do WhatsApp: o configurado em Configuracoes > Usuarios (ou o padrao).
  const modelo = useModeloMensagem("whatsapp_convite");
  const texto = (l: string) => preencher(modelo, { nome: nome.trim().split(/\s+/)[0] ?? nome, link: l });

  const ocupado = useRef(false);

  async function gerar() {
    if (ocupado.current) return;
    ocupado.current = true;
    setGerando(true);
    setAviso(null);
    let r: Resultado<string>;
    try {
      r = await onGerar();
    } finally {
      ocupado.current = false;
      setGerando(false);
    }
    if (r.ok) {
      setToken(r.valor);
      setAviso({ tom: "ok", texto: "Link novo gerado. O anterior deixou de valer." });
    } else {
      setAviso({ tom: "erro", texto: r.mensagem });
    }
  }

  async function copiar() {
    if (!link) return;
    try {
      await navigator.clipboard.writeText(link);
      setAviso({ tom: "ok", texto: "Link copiado." });
    } catch {
      setAviso({ tom: "erro", texto: "Não consegui copiar sozinho. Selecione o link acima e copie à mão." });
    }
  }

  // Ainda sem link: texto a esquerda e o botao a direita, numa linha so (empilha no celular).
  if (!link) {
    return (
      <Cartao style={{ padding: 16, display: "grid", gap: 12 }}>
        <div className="convite-linha">
          <div style={{ display: "grid", gap: 6, minWidth: 0 }}>
            <h3 style={{ fontSize: 20, color: "var(--marca)" }}>Convite de acesso</h3>
            <p style={{ margin: 0, color: "var(--suave)", textWrap: "pretty" }}>Gere um link para enviar à paciente. Ao abrir, ela cria o acesso dela.</p>
          </div>
          <Botao onClick={gerar} disabled={gerando}>
            {gerando ? "Gerando…" : "Gerar link de acesso"}
          </Botao>
        </div>
        {aviso ? (
          <p role={aviso.tom === "erro" ? "alert" : "status"} style={{ margin: 0, fontSize: 13, color: aviso.tom === "erro" ? "var(--alerta)" : "var(--ok-texto)" }}>
            {aviso.texto}
          </p>
        ) : null}
      </Cartao>
    );
  }

  return (
    <Cartao style={{ padding: 16, display: "grid", gap: 12 }}>
      <h3 style={{ fontSize: 20, color: "var(--marca)" }}>{contaAtiva ? "Acesso ao app" : "Convite de acesso"}</h3>
      {contaAtiva ? (
        <p style={{ margin: 0, color: "var(--suave)", fontSize: 14, textWrap: "pretty" }}>
          Ela já tem acesso. Para entrar, abre este link, digita o e-mail e recebe um código.
        </p>
      ) : null}
      {link ? (
        <>
          <input
            readOnly
            aria-label="Link de acesso da paciente"
            value={link}
            onFocus={(e) => e.currentTarget.select()}
            style={{
              width: "100%",
              padding: "10px 12px",
              border: "1px solid var(--borda)",
              borderRadius: 10,
              fontFamily: "inherit",
              fontSize: 13,
              background: "var(--fundo)",
            }}
          />
          <div style={{ display: "flex", gap: 8, flexWrap: "wrap" }}>
            <Botao onClick={copiar}>Copiar</Botao>
            <a
              href={whatsapp ? linkWhatsapp(whatsapp, texto(link)) : `https://wa.me/?text=${encodeURIComponent(texto(link))}`}
              target="_blank"
              rel="noopener noreferrer"
              style={{
                background: "var(--cartao)",
                color: "var(--marca)",
                border: "1px solid var(--borda)",
                borderRadius: 10,
                padding: "12px 20px",
                fontSize: 15,
                fontWeight: 600,
                textDecoration: "none",
                textWrap: "balance",
              }}
            >
              Enviar no WhatsApp
            </a>
            {contaAtiva ? null : (
              <Botao variante="secundario" onClick={gerar} disabled={gerando}>
                {gerando ? "Gerando…" : "Gerar novo link"}
              </Botao>
            )}
          </div>
        </>
      ) : null}
      {aviso ? (
        <p role={aviso.tom === "erro" ? "alert" : "status"} style={{ margin: 0, fontSize: 13, color: aviso.tom === "erro" ? "var(--alerta)" : "var(--ok-texto)" }}>
          {aviso.texto}
        </p>
      ) : null}
    </Cartao>
  );
}
