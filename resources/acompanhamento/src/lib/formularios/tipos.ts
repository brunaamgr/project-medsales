// Tipos dos formularios configuraveis (anamneses e formularios da paciente
// com abas, 09). O modelo fica em jsonb no banco (versoes publicadas e a
// "foto" de cada atendimento); as respostas sao um objeto
// { [id da pergunta]: valor }.

export const TIPOS_CAMPO = [
  "texto",
  "texto_longo",
  /** Lista que quem responde vai montando na hora (ex.: principais sintomas): varios textos curtos. */
  "lista",
  "sim_nao",
  "escala_0_10",
  "escala_1_5",
  "escolha",
  "multipla",
  "numero",
  "data",
  "imagem",
] as const;

/** "arquivos" (fotos ou PDF) so existe nos anexos de documentos: nao entra nos menus de tipo. */
export type TipoCampo = (typeof TIPOS_CAMPO)[number] | "arquivos";

/** Na anamnese da doutora nao ha "enviar imagem" (so no formulario da paciente). */
export const TIPOS_CAMPO_ANAMNESE: readonly TipoCampo[] = TIPOS_CAMPO.filter((t) => t !== "imagem");

export type Opcao = {
  id: string;
  rotulo: string;
  /** Opcao usada nao se apaga: fica escondida (nao aparece e nao pode ser escolhida). */
  escondida?: boolean;
  /** Id de uma pergunta de texto que aparece logo abaixo quando esta opcao e marcada. */
  complemento?: string;
};

export type Pergunta = {
  id: string;
  tipo: TipoCampo;
  rotulo: string;
  ajuda?: string;
  obrigatoria?: boolean;
  /** escolha e multipla (obrigatorio); sim_nao (opcional, ids "sim" e "nao", para rotulos e complemento). */
  opcoes?: Opcao[];
  /**
   * Seguimento GERAL: id de uma pergunta que aparece quando ESTA pergunta tem
   * qualquer resposta, valendo para todas as opcoes (nao so uma, como o
   * `complemento` da opcao). Ex.: depois de escolher a profissao, perguntar um
   * campo unico comum a qualquer profissao. Tambem pode ser encadeado ate "Nada".
   */
  complementoGeral?: string;
  unidade?: string;
  min?: number;
  max?: number;
  /** Rotulos das pontas da escala, ex.: ["Pouca", "Muita"]. */
  rotulos_escala?: [string, string];
  /** So existe na anamnese da doutora: nao aparece no modo paciente. */
  so_equipe?: boolean;
  /** Pergunta escondida: some do formulario, respostas antigas ficam guardadas. */
  escondida?: boolean;
  /** escolha e multipla: aparece como menu suspenso (em vez de uma lista de opcoes).
   *  Na escolha, um menu nativo (escolhe uma); na multipla, um gatilho que abre
   *  caixinhas (marca varias). Poupa espaco em listas longas. */
  menu?: boolean;
  /** escolha e multipla: NAO deixa a paciente escrever "outra" opcao (so as do modelo). */
  semOutra?: boolean;
  /** numero e escala: mostra a evolucao desta resposta em grafico, ao longo das consultas. */
  grafico?: boolean;
  /** data: pede tambem a hora (valor "AAAA-MM-DDTHH:MM"). */
  com_hora?: boolean;
};

/** Parte da anamnese da doutora: "escrita" (sem valor) ou "selecao" (respostas rapidas). */
export type ParteAnamnese = "escrita" | "selecao";

export type Secao = { id: string; titulo: string; perguntas: Pergunta[]; parte?: "selecao" };
/** `queixas` (so na anamnese): false desliga as Principais queixas nos atendimentos dela (padrao: ligadas). */
/** Anamnese: `queixas` false desliga as Principais queixas; `queixasDepois` e a pergunta depois da qual o bloco aparece (sem ela, no fim).
 *  Tipo de consulta: `condutas`/`prescricao`/`paraPaciente` false escondem esses blocos fixos ao registrar a consulta (padrao: ligados). */
export type Formulario = { secoes: Secao[]; queixas?: boolean; queixasDepois?: string; condutas?: boolean; prescricao?: boolean; paraPaciente?: boolean };

export type FormEquipe = { anamnese_equipe: Formulario };
/**
 * Formato do conteudo padrao (padrao-nutrologico.json): a semente do 09
 * (scripts/gerar-semente-formularios.mjs) monta as abas do formulario
 * "Acompanhamento" a partir de checkin e semanario. Nao e mais lido pelo app.
 */
export type FormPaciente = {
  anamnese_paciente: Formulario;
  checkin: Formulario;
  semanario: Formulario;
  boas_vindas: string;
};

export type Respostas = Record<string, unknown>;

export const TIPOS_ANEXO = ["documentos", "numeros"] as const;
export type TipoAnexo = (typeof TIPOS_ANEXO)[number];

/** Blocos prontos que uma aba do formulario da paciente pode ser. */
export const BLOCOS = ["exames", "medidas", "fotos"] as const;
export type Bloco = (typeof BLOCOS)[number];

/** Aba do formulario da paciente (09). Aba com bloco nao tem perguntas proprias. */
/** Com que frequencia a paciente responde a aba (mesmos valores do plano). */
export const FREQUENCIAS_ABA = ["diaria", "semanal", "mensal", "unica", "quando"] as const;
export type FrequenciaAba = (typeof FREQUENCIAS_ABA)[number];

/**
 * Aba do formulario da paciente. `frequencia` vem de Configuracoes: ao escolher o
 * formulario no atendimento, cada aba entra no plano com ela (sem ela: semanal).
 * `parte: "rotinas"`: as perguntas da parte Rotinas (respondidas todo dia), nao e um evento.
 * `anexo`: anexo criado pela doutora (documentos: fotos ou PDF; numeros: campos com unidade).
 */
export type Aba = { id: string; titulo: string; bloco?: Bloco; parte?: "rotinas"; anexo?: TipoAnexo; frequencia?: FrequenciaAba; secoes: Secao[] };

/**
 * Rotina fixa do formulario (parte Rotinas): toda paciente com este formulario
 * recebe no plano. vezes_semana 7 = todo dia. Mesmo formato do protocolo.
 */
export type RotinaDoFormulario = { categoria: string; titulo: string; detalhe: string | null; vezes_semana: number; horario: string | null };

/** Formulario da paciente (nutri_formulario_versoes.form). */
export type FormularioAbas = { abas: Aba[]; rotinas?: RotinaDoFormulario[]; boas_vindas?: string };
