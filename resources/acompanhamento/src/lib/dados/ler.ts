// O PostgREST devolve no maximo 1000 linhas por consulta. Esta funcao pagina com
// .range() ate vir uma pagina curta e lanca erro se qualquer pagina falhar.
export async function lerTodas<T>(
  montar: (de: number, ate: number) => PromiseLike<{ data: T[] | null; error: unknown }>,
  pagina = 1000,
): Promise<T[]> {
  const tudo: T[] = [];
  for (let de = 0; ; de += pagina) {
    const { data, error } = await montar(de, de + pagina - 1);
    if (error) throw error instanceof Error ? error : new Error(String((error as { message?: string })?.message ?? error));
    const lote = data ?? [];
    tudo.push(...lote);
    if (lote.length < pagina) return tudo;
  }
}
