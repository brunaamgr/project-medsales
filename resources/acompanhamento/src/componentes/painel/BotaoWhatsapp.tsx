import { linkWhatsapp } from "@/lib/nutri/whatsapp";

export function BotaoWhatsapp({ numero, texto, nome }: { numero: string | null; texto: string; nome: string }) {
  if (!numero) return null;
  return (
    <a
      href={linkWhatsapp(numero, texto)}
      target="_blank"
      rel="noopener noreferrer"
      aria-label={`Chamar ${nome} no WhatsApp`}
      style={{
        background: "var(--marca)",
        color: "#fff",
        borderRadius: 8,
        padding: "6px 12px",
        fontSize: 12,
        fontWeight: 600,
        textDecoration: "none",
        whiteSpace: "nowrap",
        textWrap: "balance",
      }}
    >
      WhatsApp
    </a>
  );
}
