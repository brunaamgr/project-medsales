"use client";

import { useCallback, useEffect, useId, useRef, useState } from "react";
import { useRouter } from "next/navigation";
import { Search } from "lucide-react";
import { criarClienteNavegador } from "@/lib/supabase-navegador";
import { confirmarSaida } from "@/lib/guarda-saida";
import { carregarLista, filtrarPorNome, type LinhaLista } from "@/lib/dados/paciente";

const MAXIMO = 8;

// Busca rápida de paciente pelo nome (botão da lupa ou Ctrl/Cmd+K).
// A lista vem do banco com o RLS da equipe (só pacientes desta clínica, não arquivadas)
// na primeira abertura e fica guardada enquanto o painel estiver aberto.
export function BuscaPaciente() {
  const roteador = useRouter();
  const [aberta, setAberta] = useState(false);
  const [busca, setBusca] = useState("");
  const [lista, setLista] = useState<LinhaLista[] | null>(null);
  const [erro, setErro] = useState(false);
  const [ativo, setAtivo] = useState(0);
  const carregando = useRef(false);
  const caixa = useRef<HTMLDivElement>(null);
  const campo = useRef<HTMLInputElement>(null);
  const gatilho = useRef<HTMLButtonElement>(null);
  const abertaRef = useRef(false);
  const idLista = useId();
  const idTitulo = useId();

  const resultados = busca.trim() && lista ? filtrarPorNome(lista, busca).slice(0, MAXIMO) : [];

  const abrir = useCallback(() => {
    setAberta(true);
    setBusca("");
    setAtivo(0);
    if (carregando.current) return;
    carregando.current = true;
    setErro(false);
    carregarLista(criarClienteNavegador())
      .then((l) => setLista(l))
      .catch(() => {
        setErro(true);
        carregando.current = false; // deixa tentar de novo na próxima abertura
      });
  }, []);

  const fechar = useCallback(() => {
    setAberta(false);
    gatilho.current?.focus();
  }, []);

  useEffect(() => {
    abertaRef.current = aberta;
  }, [aberta]);

  // Atalho Ctrl/Cmd+K em qualquer tela do painel. Já aberta: só volta o foco ao campo, sem apagar o texto.
  useEffect(() => {
    function tecla(e: KeyboardEvent) {
      if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === "k") {
        e.preventDefault();
        if (abertaRef.current) campo.current?.focus();
        else abrir();
      }
    }
    window.addEventListener("keydown", tecla);
    return () => window.removeEventListener("keydown", tecla);
  }, [abrir]);

  useEffect(() => {
    if (!aberta) return;
    campo.current?.focus();
    function fora(e: PointerEvent) {
      const alvo = e.target as Node;
      if (caixa.current?.contains(alvo) || gatilho.current?.contains(alvo)) return;
      setAberta(false);
    }
    document.addEventListener("pointerdown", fora);
    return () => document.removeEventListener("pointerdown", fora);
  }, [aberta]);

  function ir(id: string) {
    if (!confirmarSaida()) return;
    setAberta(false);
    roteador.push(`/painel/pacientes/${id}`);
  }

  function teclaNoCampo(e: React.KeyboardEvent<HTMLInputElement>) {
    if (e.key === "ArrowDown" && resultados.length) {
      e.preventDefault();
      setAtivo((a) => (a + 1) % resultados.length);
    } else if (e.key === "ArrowUp" && resultados.length) {
      e.preventDefault();
      setAtivo((a) => (a - 1 + resultados.length) % resultados.length);
    } else if (e.key === "Enter" && resultados.length) {
      e.preventDefault();
      ir(resultados[Math.min(ativo, resultados.length - 1)].id);
    }
  }

  let aviso: string | null = null;
  if (erro) aviso = "Não consegui carregar as pacientes. Feche e tente de novo.";
  else if (!lista) aviso = "Carregando pacientes...";
  else if (!busca.trim()) aviso = "Digite parte do nome. Acentos e maiúsculas não importam.";
  else if (!resultados.length) aviso = "Nenhuma paciente com esse nome.";

  return (
    <div className="barra-ancora">
      <button
        ref={gatilho}
        type="button"
        className="barra-icone"
        aria-label="Buscar paciente (Ctrl+K)"
        aria-haspopup="dialog"
        aria-expanded={aberta}
        onClick={() => (aberta ? fechar() : abrir())}
      >
        <Search size={17} strokeWidth={1.8} aria-hidden />
      </button>
      {aberta ? (
        <div
          ref={caixa}
          role="dialog"
          aria-labelledby={idTitulo}
          className="barra-popover barra-busca"
          onKeyDown={(e) => {
            if (e.key === "Escape") {
              e.preventDefault();
              fechar();
            }
          }}
        >
          <label id={idTitulo} htmlFor={`${idLista}-campo`} className="so-leitor">
            Buscar paciente pelo nome
          </label>
          <div className="barra-busca-campo">
            <Search size={16} strokeWidth={1.8} aria-hidden />
            <input
              ref={campo}
              id={`${idLista}-campo`}
              type="search"
              role="combobox"
              aria-expanded={resultados.length > 0}
              aria-controls={idLista}
              aria-autocomplete="list"
              aria-activedescendant={resultados.length ? `${idLista}-${Math.min(ativo, resultados.length - 1)}` : undefined}
              placeholder="Buscar paciente pelo nome"
              autoComplete="off"
              value={busca}
              onChange={(e) => {
                setBusca(e.target.value);
                setAtivo(0);
              }}
              onKeyDown={teclaNoCampo}
            />
            <kbd aria-hidden>Esc</kbd>
          </div>
          <ul id={idLista} role="listbox" aria-label="Pacientes encontradas" className="barra-busca-lista">
            {resultados.map((p, i) => (
              <li
                key={p.id}
                id={`${idLista}-${i}`}
                role="option"
                aria-selected={i === ativo}
                className={i === ativo ? "ativo" : undefined}
                onMouseEnter={() => setAtivo(i)}
                onClick={() => ir(p.id)}
              >
                {p.nome}
              </li>
            ))}
          </ul>
          {aviso ? (
            <p className="barra-busca-aviso" role="status">
              {aviso}
            </p>
          ) : null}
        </div>
      ) : null}
    </div>
  );
}
