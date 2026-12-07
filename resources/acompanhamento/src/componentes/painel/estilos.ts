/**
 * Estilo das entradas de texto do painel (estilo Mychelle): padding 10x14, raio 8.
 * Sem fontSize de proposito: o CSS global da 14px no computador e 16px no celular
 * (o iPhone nao da zoom). O foco (borda da marca + halo) tambem vem do CSS global.
 * Para listas de escolha use o componente Select (seta na cor da marca).
 */
export const estiloEntrada = {
  width: "100%",
  minHeight: 40,
  padding: "10px 14px",
  border: "1px solid var(--borda)",
  borderRadius: "var(--raio-entrada)",
  fontFamily: "inherit",
  backgroundColor: "#fff",
  color: "var(--texto)",
} as const;
