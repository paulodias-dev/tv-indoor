# Dashboard BI, monitoramento e retenção

| ID | Regra |
|---|---|
| RN-B01 | Primeira tela: central de decisão, dados reais, período padrão últimos 30 dias, filtros por período/cliente/unidade conforme escopo. Cada widget abre lista correspondente com filtro e contagem consistente; exibir atualização e estados vazio/erro/carregando. |
| RN-B02 | Cliente sem login no painel há 7 dias, configurável, incluindo nunca logou em grupo separado. Definir por último login bem-sucedido de usuário do cliente, não heartbeat. Atividades da matriz em nome do cliente são distintas. |
| RN-B03 | Ausência de TV por horas/dias independente do login. Identificar cliente/unidade/ponto, último contato, status, última reprodução e comparar TVs contratadas/cadastradas/online. |
| RN-B04 | Clientes novos, ativos, inativos e inadimplentes; faturamento vencido/a vencer, quantidade e valores; filtros e drilldown. Não misturar situação cadastral, financeira e conectividade. |
| RN-B05 | Monitoramento dedicado conforme RN-T10 e alertas de novo dispositivo aguardando pareamento, atraso, offline, nunca conectada, sem conteúdo, bloqueio, pagamento e processamento (quando autorizado). Deduplicar alertas, leitura e resolução explícitas. |
| RN-B06 | Dados agregados e paginados para escala, sem N+1 e sem scans repetidos; indicadores por escopo e horário definido, não mostrar financeira a operador sem permissão. Cliente vê só próprio ambiente. |
| RN-B07 | Segurança, logins, falhas, alterações e permissões: retenção inicial 24 meses; sessões TV detalhadas 30 dias; eventos reprodução 90 dias, resumo 12 meses; configuráveis, limpeza automatizada; exceções de incidente/disputa preservadas mediante controle. |
| RN-B08 | Registrar reprodução confirmada, não contar download, prévia, programação ou heartbeat como impressão. Eventos offline reenviados com ID idempotente, timestamp do dispositivo e recebimento; qualidade/ausência de telemetria explícita. |
| RN-B09 | Cobrança segue retenção fiscal/contratual aplicável, sujeita a validação jurídica. Não registrar segredos; minimizar dados pessoais; exportação e consulta por permissão e escopo. |
| RN-B10 | Processo de agregação e limpeza auditável, com checkpoint, retries, dry-run e proteção contra apagar registros em retenção excepcional. Testar bordas da janela temporal e contagens coerentes antes/depois. |

## Dicionário de indicadores (definições propostas)
| Indicador | Definição e destino do clique |
|---|---|
| Clientes ativos/inativos | status cadastral atual; lista filtrada |
| Novos clientes | criação no intervalo; lista por criação |
| Sem login | last_successful_client_login anterior ao limite, separar nunca; lista |
| Inadimplentes | faturas vencidas, distinguir ainda em tolerância e suspenso; lista financeira |
| A vencer/vencido | saldo comprovado de faturas abertas por prazo; lista e valor, não receita recebida |
| Recebido | pagamentos confirmados no período; conciliar fonte MP |
| TVs contratadas | soma das cotas contratuais pertinentes, sem contar planilhas ou planos históricos; detalhes |
| TVs cadastradas/online | inventário ativo e last_seen dentro do limiar; monitoramento |
| TVs não utilizadas | qualificar nunca conectada, offline por período e capacidade não cadastrada; lista |
| Sem conteúdo/fallback | estado ou manifesto atual, motivo só no painel autorizado |
| Espaço S3 | ledger reconciliado por cliente/objeto, bytes físicos e temporários; biblioteca |
| Publicidades | rascunho, ativa, pausada, agendada, expirada e erro de mídia; lista |
| Reproduções | eventos válidos confirmados agregados por TV/campanha/período, sem duplicar |

Gráficos recomendados: evolução de novos clientes/pagamentos, status e utilização de TVs, ocupação por cliente, exibições por período. Visualização e definição final refinadas em ME-05; não inventar números.

## Implementação da ME-05

- O endpoint de resumo é único, escopado pelo serviço Access, recebe período e filtros validados e retorna widgets, séries e top clientes. O período padrão é controlado por bi_days (30 dias seedados); o limite da consulta é 367 dias.
- Cada métrica sensível possui visible e drilldown. Financeiro só aparece com invoices.view, storage com media.view, reprodução com playback.view, TVs com tv.monitor e alertas com alert.view. O Admin não usa a ausência de permissão para autorizar mutação.
- O serviço de alertas gera fingerprints estáveis, reabre um alerta somente quando a condição volta a existir, resolve condições que desapareceram e expõe leitura/resolução auditadas. Pareamento pendente é global; login, TV, cobrança e mídia são associados ao cliente.
- A agregação consolida started, completed, failed e duração por dia/cliente/TV/publicidade/mídia em bi_playback_daily. A chave de agregação é determinística e o upsert torna a rotina repetível.
- O scheduler sincroniza alertas de hora em hora, agrega o dia anterior diariamente e executa a retenção configurada diariamente. Esses jobs não registram heartbeat individual e não tratam download, preview ou programação como reprodução confirmada.
- Retenção inicial: auditoria 24 meses, sessões 30 dias, eventos detalhados 90 dias e agregados 12 meses. A aplicação financeira permanece fora da política genérica. retention_holds protege entidades de incidente/disputa; toda simulação, aplicação, criação e liberação é auditada.
