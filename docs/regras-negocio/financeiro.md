# Planos, faturamento e pagamentos

| ID | Regra e critério |
|---|---|
| RN-F01 | Matriz cria, duplica, edita e desativa planos: nome, preço, periodicidade, limites TV/usuários/mídia/armazenamento, recursos e estado. Não hardcode valores comerciais. Plano com histórico não é apagado. |
| RN-F02 | Assinatura guarda referência e versão/snapshot das condições contratadas. Editar plano não altera clientes existentes. Migração é ação explícita da matriz com prévia de impacto, autorização, registro e política para excedentes (pendente). |
| RN-F03 | Antes de ativar assinatura/cobrar, exigir RN-C02. Limites de cadastro/vínculo/upload validados em transação no servidor, inclusive concorrência; cotas não podem ser burladas pelo painel do cliente. |
| RN-F04 | Separar plano, assinatura, fatura e pagamento. Valores monetários em centavos/decimal exato, BRL inicial; nunca float para dinheiro. Ciclo, vencimento, saldo e histórico reconciliáveis. Fatura existente não muda silenciosamente com edição de plano. |
| RN-F05 | Mercado Pago configurável por administrador na matriz: sandbox e produção separados, modo ativo, credenciais criptografadas, teste de conexão e logs redigidos. Sem credencial real no .env/Git/front; bootstrap secreto permanece fora do banco. Nunca usar sandbox para marcar produção paga. |
| RN-F06 | Pagamento via link/checkout, Pix QR e cartão fornecidos pelo gateway. Cliente pode consultar faturas e pagar mesmo suspenso; não armazenar dados de cartão. E-mail inclui link e QR quando aplicável e disponível. |
| RN-F07 | Confirmar pagamento pelo webhook validado e consulta de estado autoritativo ao provedor, conferindo fatura, valor, moeda e ambiente. Retorno do browser não libera o serviço. Idempotência por evento/pagamento, tolerar repetição e eventos fora de ordem, sem duplicar recebimento. |
| RN-F08 | Aviso inicial 5 dias antes do vencimento, no vencimento, durante a tolerância e na suspensão. Prazos e templates configuráveis. O aviso intermediário inicia em 0/desativado e aguarda definição do dia. Um envio por evento/fatura/regra, com filas, retries, estado e sem spam por repetição de scheduler. |
| RN-F09 | Tolerância inicial 5 dias completos após vencimento (interpretar limite exato/timezone na implantação). Durante tolerância reprodução normal. Após prazo, suspensão de reprodução própria e fallback institucional sem aviso público de devedor. Painel/checkout permanece acessível, respeitando permissões. |
| RN-F10 | Regularização por pagamento confirmado restaura automaticamente o direito de reprodução, sem recadastrar TV ou publicidade. Se outras razões bloqueiam (revogação, pausa, conta desativada), não desfazê-las. Regra de múltiplas faturas e estorno pendente; nunca liberar por evento inconclusivo. |
| RN-F11 | Matriz controla financeiro/planos/configuração global; cliente consulta e paga as próprias faturas conforme permissão, não altera preço/status/credenciais. Operador matriz sem financeiro/global por padrão, salvo delegação válida. |
| RN-F12 | Registrar criação, alteração, status, tentativas, notificações e confirmação; evitar duplicação de faturas e pagamentos; retenção fiscal/contratual/contábil conforme validação jurídica. |
| RN-F13 | Exibir valores vencidos/a vencer, status e links de resolução no BI com filtros e escopo. Não expor valores ou motivo de bloqueio na TV. |
| RN-F14 | Falha no gateway/webhook não prova inadimplência nem pagamento. Registrar, tentar novamente, reconciliar e alertar operação. Não liberar manualmente sem procedimento aprovado; não inventar estorno automático. |

## Modelo conceitual de estado
Assinatura: pendente -> ativa -> em tolerância -> suspensa -> ativa (pagamento confirmado e demais requisitos atendidos). Cancelamento/encerramento conforme política pendente. Fatura: aberta / vencida (derivada do prazo) / paga / cancelada ou ajustada conforme política. Pagamento: pendente / confirmado / recusado / outros estados mapeados do provedor; preservar origem e eventos. Tratar transições em serviço transacional com idempotência; estados exatos serão mapeados ao contrato real do Mercado Pago na ME-02.

## Exemplo
Pagamento vence dia 10: aviso inicial na antecedência de cinco dias, aviso no dia 10, outro durante tolerância, suspensão após a janela parametrizada. Durante tolerância anúncios normais; depois fallback. Exemplo didático não fixa horário de corte nem dia intermediário. Quando evento verificado indica regularização, próxima sincronização válida da TV retoma playlist. TV offline não pode manter autorização indefinida.

## Endurecimento de homologação da ME-06

A reconciliação só confirma uma fatura quando o pagamento consultado no provedor contém valor e moeda válidos e exatamente iguais aos dados da fatura. Payload ausente, divergente ou inválido é persistido como tentativa `amount_mismatch`, sem liberar assinatura ou cliente. A criação de uma nova assinatura serializa a linha do cliente antes de verificar outra assinatura em andamento, reduzindo a corrida de duplicidade; a confirmação real continua dependente de MySQL e do gateway autorizado.
