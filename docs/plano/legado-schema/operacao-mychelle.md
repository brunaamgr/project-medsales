# Estrutura das tabelas da Operação (Supabase srby, só estrutura)

> Lida em 02/12/2026 com `list_tables` (somente leitura, sem dados). `rows` omitido de propósito. `cliente_id` vira `tenant_id` no SaaS.

## beneficiarios

| coluna | tipo | padrão | opções |
|---|---|---|---|
| id | uuid | gen_random_uuid() | updatable |
| cliente_id | uuid | meu_cliente_id() | updatable |
| nome | text |  | updatable |
| criado_em | timestamp with time zone | now() | updatable |
| categoria_padrao | text |  | nullable, updatable |
| subcategoria_padrao | text |  | nullable, updatable |
| sem_padrao | boolean | false | updatable |

PK: id
- FK cliente_id → public.clientes(id)

## cadastro_pacientes

| coluna | tipo | padrão | opções |
|---|---|---|---|
| id | uuid | gen_random_uuid() | updatable |
| cliente_id | uuid | COALESCE(meu_cliente_id(), '<uuid do cliente omitido>'::uuid) | updatable |
| codigo | text |  | nullable, updatable |
| nome | text |  | updatable |
| email | text |  | nullable, updatable |
| nascimento | date |  | nullable, updatable |
| celular | text |  | nullable, updatable |
| cpf | text |  | nullable, updatable |
| cep | text |  | nullable, updatable |
| endereco | text |  | nullable, updatable |
| numero | text |  | nullable, updatable |
| complemento | text |  | nullable, updatable |
| bairro | text |  | nullable, updatable |
| cidade_uf | text |  | nullable, updatable |
| quark_id | text |  | nullable, updatable |
| quark_status | text |  | nullable, updatable |
| criado_em | timestamp with time zone | now() | updatable |
| genero | text |  | nullable, updatable |
| rg | text |  | nullable, updatable |
| convenio | text |  | nullable, updatable |
| cadastro_finalizado | boolean | false | updatable |

PK: id
- FK cliente_id → public.clientes(id)

## catalogo_categorias_despesa

| coluna | tipo | padrão | opções |
|---|---|---|---|
| id | uuid | gen_random_uuid() | updatable |
| cliente_id | uuid | meu_cliente_id() | updatable |
| nome | text |  | updatable |
| ordem | integer | 0 | nullable, updatable |
| criado_em | timestamp with time zone | now() | updatable |
| nao_operacional | boolean | false | updatable |

PK: id
- FK cliente_id → public.clientes(id)

## catalogo_subcategorias_despesa

| coluna | tipo | padrão | opções |
|---|---|---|---|
| id | uuid | gen_random_uuid() | updatable |
| cliente_id | uuid | meu_cliente_id() | updatable |
| categoria_id | uuid |  | updatable |
| nome | text |  | updatable |
| ordem | integer | 0 | nullable, updatable |
| criado_em | timestamp with time zone | now() | updatable |

PK: id
- FK cliente_id → public.clientes(id)
- FK categoria_id → public.catalogo_categorias_despesa(id)

## catalogos

| coluna | tipo | padrão | opções |
|---|---|---|---|
| id | uuid | gen_random_uuid() | updatable |
| cliente_id | uuid | meu_cliente_id() | updatable |
| tipo | text |  | updatable |
| nome | text |  | updatable |
| valor | numeric | 0 | updatable |

PK: id
- FK cliente_id → public.clientes(id)

## consultas

| coluna | tipo | padrão | opções |
|---|---|---|---|
| id | uuid | gen_random_uuid() | updatable |
| cliente_id | uuid | meu_cliente_id() | updatable |
| data_consulta | date |  | nullable, updatable |
| paciente | text |  | nullable, updatable |
| consultora | text |  | nullable, updatable |
| medico | text |  | nullable, updatable |
| tipo_atendimento | text |  | nullable, updatable |
| tipo_consulta | text |  | nullable, updatable |
| valor_consulta | numeric |  | nullable, updatable |
| status | text |  | nullable, updatable |
| codigo | text |  | nullable, updatable |
| data_agendamento | date |  | nullable, updatable |
| reserva | text |  | nullable, updatable |
| nota_fiscal | text |  | nullable, updatable |
| operador | text |  | nullable, updatable |
| observacoes | text |  | nullable, updatable |
| paciente_codigo | text |  | nullable, updatable |
| codigo_servico_pai | text |  | nullable, updatable |
| horario | time without time zone |  | nullable, updatable |
| horario_fim | time without time zone |  | nullable, updatable |
| modalidade_pagamento | text |  | nullable, updatable |
| convenio_nome | text |  | nullable, updatable |
| guia_status | text |  | nullable, updatable |
| guia_em | timestamp with time zone |  | nullable, updatable |
| guia_por | text |  | nullable, updatable |
| guia_obs | text |  | nullable, updatable |
| convidados | text |  | nullable, updatable |
| google_event_id | text |  | nullable, updatable |
| observacao | text |  | nullable, updatable |
| profissional | text |  | nullable, updatable |
| valor | numeric |  | nullable, updatable |

PK: id
- FK cliente_id → public.clientes(id)

## despesas_fixas

| coluna | tipo | padrão | opções |
|---|---|---|---|
| id | uuid | gen_random_uuid() | updatable |
| cliente_id | uuid | meu_cliente_id() | updatable |
| nome | text |  | updatable |
| valor_padrao | numeric |  | nullable, updatable |
| subcategoria | text |  | nullable, updatable |
| forma_pagamento | text |  | nullable, updatable |
| recorrencia | text | 'mensal'::text | updatable |
| dia_vencimento | integer |  | nullable, updatable |
| ativo | boolean | true | updatable |
| criado_em | timestamp with time zone | now() | updatable |
| atualizado_em | timestamp with time zone | now() | updatable |
| categoria | text |  | nullable, updatable |
| observacao | text |  | nullable, updatable |

PK: id
- FK cliente_id → public.clientes(id)

## fechamento_cirurgia

| coluna | tipo | padrão | opções |
|---|---|---|---|
| id | uuid | gen_random_uuid() | updatable |
| cliente_id | uuid | meu_cliente_id() | updatable |
| codigo | text |  | nullable, updatable |
| paciente | text |  | nullable, updatable |
| consultora | text |  | nullable, updatable |
| valor | numeric |  | nullable, updatable |
| data_fechamento | date |  | nullable, updatable |
| data_cirurgia | text |  | nullable, updatable |
| status | text |  | nullable, updatable |
| paciente_codigo | text |  | nullable, updatable |
| tipo | text |  | nullable, updatable |
| operador | text |  | nullable, updatable |
| observacao | text |  | nullable, updatable |

PK: id
- FK cliente_id → public.clientes(id)

## operacao_agenda_procedimentos

| coluna | tipo | padrão | opções |
|---|---|---|---|
| id | uuid | gen_random_uuid() | updatable |
| cliente_id | uuid | meu_cliente_id() | updatable |
| paciente | text |  | updatable |
| paciente_codigo | text |  | nullable, updatable |
| procedimento | text |  | nullable, updatable |
| data_marcada | date |  | nullable, updatable |
| situacao | text |  | nullable, updatable |
| local | text |  | nullable, updatable |
| operador | text |  | nullable, updatable |
| criado_em | timestamp with time zone | now() | updatable |
| atualizado_em | timestamp with time zone | now() | updatable |

PK: id
- FK cliente_id → public.clientes(id)

## operacao_auditoria

| coluna | tipo | padrão | opções |
|---|---|---|---|
| id | uuid | gen_random_uuid() | updatable |
| cliente_id | uuid | meu_cliente_id() | updatable |
| operador | text |  | nullable, updatable |
| tabela | text |  | nullable, updatable |
| dados | jsonb | '{}'::jsonb | updatable |
| criado_em | timestamp with time zone | now() | updatable |

PK: id
- FK cliente_id → public.clientes(id)

## operacao_config

| coluna | tipo | padrão | opções |
|---|---|---|---|
| cliente_id | uuid | meu_cliente_id() | updatable |
| dados | jsonb | '{}'::jsonb | updatable |
| atualizado_em | timestamp with time zone | now() | updatable |

PK: cliente_id
- FK cliente_id → public.clientes(id)

## operacao_configuracoes

| coluna | tipo | padrão | opções |
|---|---|---|---|
| id | uuid | gen_random_uuid() | updatable |
| cliente_id | uuid | meu_cliente_id() | updatable |
| chave | text |  | updatable |
| valor | text |  | nullable, updatable |
| created_at | timestamp with time zone | now() | nullable, updatable |
| updated_at | timestamp with time zone | now() | nullable, updatable |

PK: id
- FK cliente_id → public.clientes(id)

## operacao_entradas

| coluna | tipo | padrão | opções |
|---|---|---|---|
| id | uuid | gen_random_uuid() | updatable |
| cliente_id | uuid | meu_cliente_id() | updatable |
| paciente_codigo | text |  | nullable, updatable |
| paciente | text |  | nullable, updatable |
| codigo_servico | text |  | nullable, updatable |
| tipo_entrada_id | text |  | nullable, updatable |
| data | date |  | nullable, updatable |
| forma_pagamento | text |  | nullable, updatable |
| parcelas | integer | 1 | updatable |
| valor | numeric | 0 | updatable |
| chave | text |  | nullable, updatable |
| tipo_entrada | text |  | nullable, updatable |
| operador | text |  | nullable, updatable |
| criado_em | timestamp with time zone | now() | updatable |
| atualizado_em | timestamp with time zone | now() | updatable |
| codigo | text |  | nullable, updatable |
| status | text |  | nullable, updatable |
| tipo_lancamento | text |  | nullable, updatable |
| origem | text |  | nullable, updatable |
| nf_solicitada | text |  | nullable, updatable |
| status_nf | text |  | nullable, updatable |
| data_envio_nf | date |  | nullable, updatable |
| valor_nf | numeric |  | nullable, updatable |
| status_pagamento | text | 'confirmado'::text | updatable |

PK: id
- FK cliente_id → public.clientes(id)

## operacao_estoque_catalogo

| coluna | tipo | padrão | opções |
|---|---|---|---|
| id | uuid | gen_random_uuid() | updatable |
| cliente_id | uuid | meu_cliente_id() | updatable |
| nome | text |  | updatable |
| categoria | text |  | updatable |
| unidade_medida | text | 'un'::text | nullable, updatable |
| estoque_minimo | numeric | 0 | nullable, updatable |
| ativo | boolean | true | updatable |
| observacao | text |  | nullable, updatable |
| operador | text |  | nullable, updatable |
| criado_em | timestamp with time zone | now() | updatable |
| atualizado_em | timestamp with time zone |  | nullable, updatable |

PK: id
- FK cliente_id → public.clientes(id)

## operacao_estoque_movimentos

| coluna | tipo | padrão | opções |
|---|---|---|---|
| id | uuid | gen_random_uuid() | updatable |
| cliente_id | uuid | meu_cliente_id() | updatable |
| tipo | text |  | updatable |
| produto | text |  | updatable |
| numeracao | text |  | nullable, updatable |
| quantidade | numeric |  | updatable |
| data | date | CURRENT_DATE | updatable |
| origem | text |  | nullable, updatable |
| ref_id | uuid |  | nullable, updatable |
| observacao | text |  | nullable, updatable |
| operador | text |  | nullable, updatable |
| criado_em | timestamp with time zone | now() | updatable |
| atualizado_em | timestamp with time zone |  | nullable, updatable |
| categoria | text |  | nullable, updatable |
| lote | text |  | nullable, updatable |
| validade | date |  | nullable, updatable |
| custo_unitario | numeric |  | nullable, updatable |

PK: id
- FK cliente_id → public.clientes(id)

## operacao_fechamentos

| coluna | tipo | padrão | opções |
|---|---|---|---|
| id | uuid | gen_random_uuid() | updatable |
| cliente_id | uuid | meu_cliente_id() | updatable |
| codigo | text |  | updatable |
| categoria | text |  | updatable |
| tipo | text |  | nullable, updatable |
| paciente | text |  | updatable |
| paciente_codigo | text |  | nullable, updatable |
| tempo_meses | numeric |  | nullable, updatable |
| data_fechamento | date |  | nullable, updatable |
| valor | numeric | 0 | updatable |
| status | text | 'Fechado'::text | updatable |
| operador | text |  | nullable, updatable |
| criado_em | timestamp with time zone | now() | updatable |
| atualizado_em | timestamp with time zone | now() | updatable |
| observacao | text |  | nullable, updatable |
| forma_pagamento | text |  | nullable, updatable |
| entregaveis | ARRAY | '{}'::text[] | updatable |

PK: id
- FK cliente_id → public.clientes(id)

## operacao_laboratorio

| coluna | tipo | padrão | opções |
|---|---|---|---|
| id | uuid | gen_random_uuid() | updatable |
| cliente_id | uuid | meu_cliente_id() | updatable |
| data_entrega | date |  | nullable, updatable |
| data_retirada | date |  | nullable, updatable |
| local | text |  | nullable, updatable |
| paciente | text |  | updatable |
| exame | text |  | nullable, updatable |
| tipo_atendimento | text |  | nullable, updatable |
| situacao | text | 'Enviado'::text | updatable |
| operador | text |  | nullable, updatable |
| criado_em | timestamp with time zone | now() | updatable |
| atualizado_em | timestamp with time zone | now() | updatable |
| paciente_codigo | text |  | nullable, updatable |

PK: id
- FK cliente_id → public.clientes(id)

## operacao_orcamentos

| coluna | tipo | padrão | opções |
|---|---|---|---|
| id | uuid | gen_random_uuid() | updatable |
| cliente_id | uuid | meu_cliente_id() | updatable |
| codigo_servico | text |  | updatable |
| paciente_codigo | text |  | nullable, updatable |
| paciente | text |  | updatable |
| categoria | text |  | nullable, updatable |
| tipo | text |  | nullable, updatable |
| tempo_meses | numeric |  | nullable, updatable |
| data | date |  | nullable, updatable |
| valor | numeric | 0 | updatable |
| status | text | 'Negociação em aberto'::text | updatable |
| operador | text |  | nullable, updatable |
| criado_em | timestamp with time zone | now() | updatable |
| atualizado_em | timestamp with time zone | now() | updatable |
| observacao | text |  | nullable, updatable |
| sessoes | integer |  | nullable, updatable |

PK: id
- FK cliente_id → public.clientes(id)

## operacao_saidas

| coluna | tipo | padrão | opções |
|---|---|---|---|
| id | uuid | gen_random_uuid() | updatable |
| cliente_id | uuid | meu_cliente_id() | updatable |
| data | date |  | nullable, updatable |
| descricao | text |  | updatable |
| subcategoria | text |  | nullable, updatable |
| valor | numeric | 0 | updatable |
| forma_pagamento | text |  | nullable, updatable |
| parcelas | integer | 1 | updatable |
| operador | text |  | nullable, updatable |
| criado_em | timestamp with time zone | now() | updatable |
| atualizado_em | timestamp with time zone | now() | updatable |
| status | text |  | nullable, updatable |
| despesa_fixa_id | uuid |  | nullable, updatable |
| pendente_confirmacao | boolean | false | updatable |
| categoria | text |  | nullable, updatable |
| mes_competencia | date |  | nullable, updatable |
| data_vencimento | date |  | nullable, updatable |
| observacao | text |  | nullable, updatable |
| beneficiario | text |  | nullable, updatable |
| codigo | text |  | nullable, updatable |
| parcela1_este_mes | boolean | false | updatable |
| cartao | text |  | nullable, updatable |
| data_compra | date |  | nullable, updatable |
| fatura_mes | date |  | nullable, updatable |

PK: id
- FK despesa_fixa_id → public.despesas_fixas(id)
- FK cliente_id → public.clientes(id)

## operacao_venda_produtos

| coluna | tipo | padrão | opções |
|---|---|---|---|
| id | uuid | gen_random_uuid() | updatable |
| cliente_id | uuid | meu_cliente_id() | updatable |
| codigo | text |  | updatable |
| paciente_codigo | text |  | nullable, updatable |
| paciente | text |  | updatable |
| produto | text |  | updatable |
| data_venda | date |  | nullable, updatable |
| valor | numeric | 0 | updatable |
| status | text | 'Vendido'::text | updatable |
| forma_pagamento | text |  | nullable, updatable |
| parcelas | integer | 1 | nullable, updatable |
| operador | text |  | nullable, updatable |
| criado_em | timestamp with time zone | now() | updatable |
| atualizado_em | timestamp with time zone | now() | updatable |

PK: id
- FK cliente_id → public.clientes(id)

## vendas_servicos

| coluna | tipo | padrão | opções |
|---|---|---|---|
| id | uuid | gen_random_uuid() | updatable |
| cliente_id | uuid | meu_cliente_id() | updatable |
| data | date |  | nullable, updatable |
| paciente | text |  | nullable, updatable |
| consultora | text |  | nullable, updatable |
| servico | text |  | nullable, updatable |
| valor | numeric |  | nullable, updatable |
| forma_pagamento | text |  | nullable, updatable |
| comissao | numeric |  | nullable, updatable |
| status | text |  | nullable, updatable |
| codigo | text |  | nullable, updatable |
| tempo_meses | numeric |  | nullable, updatable |
| paciente_codigo | text |  | nullable, updatable |
| operador | text |  | nullable, updatable |
| observacao | text |  | nullable, updatable |
| comissao_percentual | numeric |  | nullable, updatable |
| comissao_valor | numeric |  | nullable, updatable |

PK: id
- FK cliente_id → public.clientes(id)
