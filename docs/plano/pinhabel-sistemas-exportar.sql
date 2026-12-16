-- ADR 0021: exporta POPs, scripts, bonificacoes e precos da Pinhabel. So leitura (SELECT).
-- Rode no SQL Editor do Supabase e use Export > Download CSV.
-- O arquivo tem salarios e nomes de pacientes: nao mande por e-mail ou WhatsApp e apague depois de importar.
select 'pops' as tabela, coalesce((select json_agg(t) from public.pops t), '[]'::json)::text as dados
union all
select 'rotinas' as tabela, coalesce((select json_agg(t) from public.rotinas t), '[]'::json)::text as dados
union all
select 'jornada' as tabela, coalesce((select json_agg(t) from public.jornada t), '[]'::json)::text as dados
union all
select 'rotinas_checks' as tabela, coalesce((select json_agg(t) from public.rotinas_checks t), '[]'::json)::text as dados
union all
select 'scripts_profissionais' as tabela, coalesce((select json_agg(t) from public.scripts_profissionais t), '[]'::json)::text as dados
union all
select 'scripts_tipos_atendimento' as tabela, coalesce((select json_agg(t) from public.scripts_tipos_atendimento t), '[]'::json)::text as dados
union all
select 'scripts_jornadas' as tabela, coalesce((select json_agg(t) from public.scripts_jornadas t), '[]'::json)::text as dados
union all
select 'scripts_categorias' as tabela, coalesce((select json_agg(t) from public.scripts_categorias t), '[]'::json)::text as dados
union all
select 'scripts_videos' as tabela, coalesce((select json_agg(t) from public.scripts_videos t), '[]'::json)::text as dados
union all
select 'simulador_bonificacao_estado' as tabela, coalesce((select json_agg(t) from public.simulador_bonificacao_estado t), '[]'::json)::text as dados
union all
select 'simulador_bonificacao_backup' as tabela, coalesce((select json_agg(t) from public.simulador_bonificacao_backup t), '[]'::json)::text as dados
union all
select 'precificacao_estado' as tabela, coalesce((select json_agg(t) from public.precificacao_estado t), '[]'::json)::text as dados
union all
select 'precificacao_estrutura' as tabela, coalesce((select json_agg(t) from public.precificacao_estrutura t), '[]'::json)::text as dados
union all
select 'precificacao_pessoas' as tabela, coalesce((select json_agg(t) from public.precificacao_pessoas t), '[]'::json)::text as dados
union all
select 'precificacao_maquinetas' as tabela, coalesce((select json_agg(t) from public.precificacao_maquinetas t), '[]'::json)::text as dados
union all
select 'precificacao_impostos' as tabela, coalesce((select json_agg(t) from public.precificacao_impostos t), '[]'::json)::text as dados
union all
select 'precificacao_outros_variaveis' as tabela, coalesce((select json_agg(t) from public.precificacao_outros_variaveis t), '[]'::json)::text as dados
union all
select 'precificacao_config' as tabela, coalesce((select json_agg(t) from public.precificacao_config t), '[]'::json)::text as dados
union all
select 'precificacao_servicos' as tabela, coalesce((select json_agg(t) from public.precificacao_servicos t), '[]'::json)::text as dados
union all
select 'precificacao_protocolos' as tabela, coalesce((select json_agg(t) from public.precificacao_protocolos t), '[]'::json)::text as dados
union all
select 'precificacao_programas' as tabela, coalesce((select json_agg(t) from public.precificacao_programas t), '[]'::json)::text as dados
union all
select 'precificacao_propostas' as tabela, coalesce((select json_agg(t) from public.precificacao_propostas t), '[]'::json)::text as dados
union all
select 'precificacao_produtos' as tabela, coalesce((select json_agg(t) from public.precificacao_produtos t), '[]'::json)::text as dados
union all
select 'precificacao_revisoes' as tabela, coalesce((select json_agg(t) from public.precificacao_revisoes t), '[]'::json)::text as dados
union all
select 'operacao_mounjaro_produtos' as tabela, coalesce((select json_agg(t) from public.operacao_mounjaro_produtos t), '[]'::json)::text as dados
union all
select 'operacao_medicamento_marcas' as tabela, coalesce((select json_agg(t) from public.operacao_medicamento_marcas t), '[]'::json)::text as dados
union all
select 'operacao_medicamentos' as tabela, coalesce((select json_agg(t) from public.operacao_medicamentos t), '[]'::json)::text as dados
union all
select 'operacao_produtos_fabricante' as tabela, coalesce((select json_agg(t) from public.operacao_produtos_fabricante t), '[]'::json)::text as dados
union all
select 'operacao_medicamento_lotes' as tabela, coalesce((select json_agg(t) from public.operacao_medicamento_lotes t), '[]'::json)::text as dados
union all
select 'operacao_medicamento_saidas' as tabela, coalesce((select json_agg(t) from public.operacao_medicamento_saidas t), '[]'::json)::text as dados
union all
select 'operacao_suplemento_componentes' as tabela, coalesce((select json_agg(t) from public.operacao_suplemento_componentes t), '[]'::json)::text as dados
union all
select 'operacao_suplementos' as tabela, coalesce((select json_agg(t) from public.operacao_suplementos t), '[]'::json)::text as dados
union all
select 'operacao_suplemento_composicao' as tabela, coalesce((select json_agg(t) from public.operacao_suplemento_composicao t), '[]'::json)::text as dados
union all
select 'operacao_suplemento_apresentacoes' as tabela, coalesce((select json_agg(t) from public.operacao_suplemento_apresentacoes t), '[]'::json)::text as dados
union all
select 'operacao_suplemento_produtos_fabricante' as tabela, coalesce((select json_agg(t) from public.operacao_suplemento_produtos_fabricante t), '[]'::json)::text as dados
union all
select 'operacao_suplemento_lotes' as tabela, coalesce((select json_agg(t) from public.operacao_suplemento_lotes t), '[]'::json)::text as dados
union all
select 'operacao_insumos' as tabela, coalesce((select json_agg(t) from public.operacao_insumos t), '[]'::json)::text as dados
union all
select 'operacao_insumo_apresentacoes' as tabela, coalesce((select json_agg(t) from public.operacao_insumo_apresentacoes t), '[]'::json)::text as dados
union all
select 'operacao_insumo_produtos_fabricante' as tabela, coalesce((select json_agg(t) from public.operacao_insumo_produtos_fabricante t), '[]'::json)::text as dados
union all
select 'operacao_insumo_lotes' as tabela, coalesce((select json_agg(t) from public.operacao_insumo_lotes t), '[]'::json)::text as dados
union all
select 'operacao_produtos' as tabela, coalesce((select json_agg(t) from public.operacao_produtos t), '[]'::json)::text as dados
union all
select 'operacao_produto_apresentacoes' as tabela, coalesce((select json_agg(t) from public.operacao_produto_apresentacoes t), '[]'::json)::text as dados
union all
select 'operacao_produto_fabricantes' as tabela, coalesce((select json_agg(t) from public.operacao_produto_fabricantes t), '[]'::json)::text as dados;
