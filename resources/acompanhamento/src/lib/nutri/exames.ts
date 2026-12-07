// Regra unica de "exame a analisar" (Inicio e ficha da paciente): tudo que a
// equipe ainda nao marcou como analisado (lendo, lido ou com falha na leitura).
export function exameParaAnalisar(e: { status: string }): boolean {
  return e.status !== "analisado";
}
