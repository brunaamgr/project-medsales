import { PDFDocument, StandardFonts, rgb, type PDFEmbeddedPage, type PDFFont, type PDFImage, type PDFPage } from "pdf-lib";

/** Dados que saem no receituario (Configuracoes › Gerais). */
export type DadosReceituario = {
  nome: string;
  registro: string;
  especialidade: string;
  telefone: string;
  email: string;
  instagram: string;
  endereco: string;
  /** Modelo proprio (papel timbrado) no armazenamento; null = modelo padrao. */
  modeloCaminho: string | null;
  /** Modelo proprio: onde o texto comeca e termina (mm a partir das bordas). */
  margemTopo: number;
  margemBase: number;
};

export type ItemReceita = { id: string; titulo: string; posologia: string };

/** Arquivos que desenham a pagina: o modelo enviado OU o logo do modelo padrao. */
export type Arte = {
  modelo?: { bytes: Uint8Array; tipo: "pdf" | "png" | "jpg" } | null;
  logo?: Uint8Array | null;
};

const MM = 72 / 25.4;
const A4 = { l: 595.28, a: 841.89 };
const MARCA = rgb(0x76 / 255, 0x4f / 255, 0x46 / 255);
const TEXTO = rgb(0x2b / 255, 0x22 / 255, 0x1e / 255);
const SUAVE = rgb(0x8a / 255, 0x7a / 255, 0x72 / 255);
const FAIXA = rgb(0xec / 255, 0xe4 / 255, 0xdc / 255);
const LINHA = rgb(0xd9 / 255, 0xcc / 255, 0xc0 / 255);

/** As fontes padrao do PDF so escrevem o alfabeto latino: troca o que der e tira o resto. */
export function limparTexto(t: string): string {
  return t
    .replace(/[“”«»]/g, '"')
    .replace(/[‘’]/g, "'")
    .replace(/[\u2013\u2014]/g, "-")
    .replace(/[•·]/g, "-")
    .replace(/…/g, "...")
    .replace(/[µμ]/g, "mc")
    .replace(/\t/g, " ")
    .replace(/[^\n\x20-\x7E -ÿ]/g, "");
}

/** Quebra o texto em linhas que cabem na largura (respeita as quebras que a pessoa escreveu). */
export function quebrar(texto: string, fonte: Pick<PDFFont, "widthOfTextAtSize">, tamanho: number, largura: number): string[] {
  const linhas: string[] = [];
  for (const paragrafo of limparTexto(texto).split("\n")) {
    const palavras = paragrafo.split(/\s+/).filter(Boolean);
    if (!palavras.length) {
      linhas.push("");
      continue;
    }
    let atual = "";
    for (const p of palavras) {
      const tentativa = atual ? `${atual} ${p}` : p;
      if (fonte.widthOfTextAtSize(tentativa, tamanho) <= largura) atual = tentativa;
      else {
        if (atual) linhas.push(atual);
        atual = p;
      }
    }
    if (atual) linhas.push(atual);
  }
  return linhas;
}

const dataBr = (d: string) => d.split("-").reverse().join("/");
const espacado = (t: string) => limparTexto(t).toUpperCase().split("").join(" ");

type Fontes = { normal: PDFFont; negrito: PDFFont };
type Fundo = (p: PDFPage) => void;

/**
 * PDF da receita (A4). Com modelo proprio: ele vai de fundo e o texto ocupa a
 * area entre as margens. Sem: o modelo padrao (nome no alto, linha fina a
 * esquerda e a faixa do endereco embaixo).
 */
export async function gerarPdfReceita(o: { dados: DadosReceituario; paciente: string; data: string; itens: ItemReceita[]; arte?: Arte }): Promise<Uint8Array> {
  const doc = await PDFDocument.create();
  doc.setTitle(limparTexto(`Receita - ${o.paciente}`));
  doc.setCreator("Painel de Acompanhamento");
  const f: Fontes = { normal: await doc.embedFont(StandardFonts.Helvetica), negrito: await doc.embedFont(StandardFonts.HelveticaBold) };
  const d = o.dados;
  const proprio = o.arte?.modelo ?? null;

  let fundo: Fundo;
  let topo: number;
  let base: number;
  if (proprio) {
    let pagina: PDFEmbeddedPage | null = null;
    let imagem: PDFImage | null = null;
    if (proprio.tipo === "pdf") [pagina] = await doc.embedPdf(proprio.bytes, [0]);
    else imagem = proprio.tipo === "png" ? await doc.embedPng(proprio.bytes) : await doc.embedJpg(proprio.bytes);
    fundo = (p) => {
      if (pagina) p.drawPage(pagina, { x: 0, y: 0, width: A4.l, height: A4.a });
      if (imagem) p.drawImage(imagem, { x: 0, y: 0, width: A4.l, height: A4.a });
    };
    topo = A4.a - d.margemTopo * MM;
    base = d.margemBase * MM;
  } else {
    const logo = o.arte?.logo ? (await doc.embedPdf(o.arte.logo, [0]))[0] : null;
    fundo = (p) => modeloPadrao(p, f, d, logo);
    topo = A4.a - 150;
    base = 150;
  }

  const esquerda = proprio ? 22 * MM : 70;
  const largura = A4.l - esquerda - (proprio ? 22 * MM : 60);
  let pagina = doc.addPage([A4.l, A4.a]);
  fundo(pagina);
  let y = topo;

  const novaPagina = () => {
    pagina = doc.addPage([A4.l, A4.a]);
    fundo(pagina);
    y = topo;
  };
  const escrever = (texto: string, x: number, tamanho: number, fonte: PDFFont, cor = TEXTO, larguraMax = largura - (x - esquerda)) => {
    for (const linha of quebrar(texto, fonte, tamanho, larguraMax)) {
      if (y - tamanho < base + 70) novaPagina();
      pagina.drawText(linha, { x, y: y - tamanho, size: tamanho, font: fonte, color: cor });
      y -= tamanho * 1.45;
    }
  };

  // Paciente e data.
  pagina.drawText(limparTexto(`Paciente: ${o.paciente}`), { x: esquerda, y: y - 11, size: 11, font: f.negrito, color: TEXTO });
  const textoData = `Data: ${dataBr(o.data)}`;
  pagina.drawText(textoData, { x: esquerda + largura - f.normal.widthOfTextAtSize(textoData, 10), y: y - 11, size: 10, font: f.normal, color: SUAVE });
  y -= 34;

  o.itens.forEach((item, i) => {
    if (y - 30 < base + 70) novaPagina();
    const numero = `${i + 1}.`;
    pagina.drawText(numero, { x: esquerda, y: y - 11, size: 11, font: f.negrito, color: MARCA });
    escrever(item.titulo.trim() || "Item", esquerda + 18, 11, f.negrito);
    if (item.posologia.trim()) {
      y -= 2;
      escrever(item.posologia.trim(), esquerda + 18, 10.5, f.normal, TEXTO);
    }
    y -= 14;
  });

  // Assinatura (na ultima pagina, acima da base).
  const linhaY = base + 40;
  const meio = esquerda + largura / 2;
  pagina.drawLine({ start: { x: meio - 110, y: linhaY }, end: { x: meio + 110, y: linhaY }, thickness: 0.6, color: SUAVE });
  const nome = limparTexto(d.nome);
  if (nome) pagina.drawText(nome, { x: meio - f.normal.widthOfTextAtSize(nome, 10) / 2, y: linhaY - 14, size: 10, font: f.normal, color: TEXTO });
  const registro = limparTexto(d.registro);
  if (registro) pagina.drawText(registro, { x: meio - f.normal.widthOfTextAtSize(registro, 9) / 2, y: linhaY - 27, size: 9, font: f.normal, color: SUAVE });

  return doc.save();
}

/** Modelo padrao, no estilo do papel timbrado de referencia. */
function modeloPadrao(p: PDFPage, f: Fontes, d: DadosReceituario, logo: PDFEmbeddedPage | null) {
  const { l, a } = { l: A4.l, a: A4.a };
  // Cabecalho: logo (ou o nome, espacado) e, logo abaixo, a especialidade.
  let abaixoDoNome = a - 92;
  if (logo) {
    const w = 190;
    const h = (logo.height / logo.width) * w;
    p.drawPage(logo, { x: (l - w) / 2, y: a - 40 - h, width: w, height: h });
    abaixoDoNome = a - 40 - h - 16;
  } else if (d.nome.trim()) {
    const t = espacado(d.nome);
    p.drawText(t, { x: (l - f.normal.widthOfTextAtSize(t, 16)) / 2, y: a - 80, size: 16, font: f.normal, color: MARCA });
  }
  const linhaSub = [d.especialidade, d.registro].map((x) => limparTexto(x.trim())).filter(Boolean).join("  |  ").toUpperCase();
  if (linhaSub) {
    const tam = 7.5;
    p.drawText(linhaSub, { x: (l - f.normal.widthOfTextAtSize(linhaSub, tam)) / 2, y: abaixoDoNome, size: tam, font: f.normal, color: SUAVE });
  }
  // Linha fina a esquerda.
  p.drawLine({ start: { x: 48, y: 64 }, end: { x: 48, y: a - 150 }, thickness: 0.5, color: LINHA });
  // Contatos acima da faixa e a faixa do endereco.
  const contatos = [d.telefone, d.instagram, d.email].map((x) => limparTexto(x.trim())).filter(Boolean);
  contatos.forEach((c, i) => p.drawText(c, { x: 62, y: 104 - i * 13, size: 8.5, font: f.normal, color: SUAVE }));
  p.drawRectangle({ x: 0, y: 0, width: l, height: 34, color: FAIXA });
  const endereco = limparTexto(d.endereco.trim());
  if (endereco) p.drawText(endereco, { x: 62, y: 13, size: 8, font: f.normal, color: MARCA });
}
