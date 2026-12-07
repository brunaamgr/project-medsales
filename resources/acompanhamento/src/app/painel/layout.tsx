import { CabecalhoPainel } from "./CabecalhoPainel";
import { GuardaSaida } from "@/componentes/painel/GuardaSaida";

export default function LayoutPainel({ children }: { children: React.ReactNode }) {
  return (
    <div style={{ minHeight: "100vh" }}>
      <GuardaSaida />
      <CabecalhoPainel />
      <main style={{ maxWidth: 1100, margin: "0 auto", padding: "24px 16px" }}>{children}</main>
    </div>
  );
}
