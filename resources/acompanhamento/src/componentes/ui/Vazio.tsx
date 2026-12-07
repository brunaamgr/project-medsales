/** `children`: acao opcional embaixo do texto (ex.: um botao). */
export function Vazio({ titulo, texto, children }: { titulo: string; texto?: string; children?: React.ReactNode }) {
  return (
    <div style={{ textAlign: "center", padding: "32px 16px", color: "var(--suave)" }}>
      <h3 style={{ color: "var(--texto)", fontSize: 22 }}>{titulo}</h3>
      {texto ? <p style={{ margin: "8px 0 0" }}>{texto}</p> : null}
      {children ? <div style={{ marginTop: 16 }}>{children}</div> : null}
    </div>
  );
}
