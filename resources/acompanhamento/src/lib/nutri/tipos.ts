// Tipos que espelham as colunas das tabelas nutri_* (usar so o que as regras precisam).
export type Categoria =
  | "dieta"
  | "suplemento"
  | "medicacao"
  | "treino"
  | "hidratacao"
  | "sono"
  | "habito";

export type Registro = {
  cliente_id?: string;
  paciente_id?: string;
  item_id: string;
  data: string; // 'YYYY-MM-DD'
  feito: boolean;
  registrado_em?: string;
};

export type ProximoPasso = {
  id: string;
  cliente_id?: string;
  paciente_id?: string;
  consulta_id?: string | null;
  descricao?: string;
  prazo: string | null; // 'YYYY-MM-DD'
  tipo: "retorno" | "exame" | "outro";
  concluido_em: string | null;
};

export type Situacao = "normal" | "baixo" | "alto" | "sem_referencia";

export type Marcador = {
  id?: string;
  cliente_id?: string;
  paciente_id?: string;
  exame_id?: string;
  chave: string;
  nome_original?: string;
  valor: number | null;
  valor_texto?: string | null;
  unidade: string | null;
  ref_min?: number | null;
  ref_max?: number | null;
  ref_texto?: string | null;
  situacao?: Situacao;
  data_coleta: string; // 'YYYY-MM-DD'
  corrigido?: boolean;
};
