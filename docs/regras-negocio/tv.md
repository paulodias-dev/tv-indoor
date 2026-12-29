# Player, pareamento, conectividade e monitoramento

| ID | Regra e critério |
|---|---|
| RN-T01 | Player web separado, leve, abre URL curta facilmente digitável no navegador da Smart TV. Sem usuário/senha de painel no controle remoto; não exigir câmera; QR opcional facilita autorização pelo celular. Compatibilidade real por modelo/ano/navegador. |
| RN-T02 | TV não vinculada solicita sessão de pareamento, código curto legível aleatório e QR. Código de uso único válido inicialmente 1 hora; expira, se aprovado/recusado/cancelado perde validade. Rate limit, segredo de polling distinto do código público, evitar enumeração/força bruta. |
| RN-T03 | Dashboard recebe alerta de dispositivo aguardando; operador confere code informado pelo cliente em outra cidade, escolhe cliente/ponto e autoriza com permissão e limite de TVs. Link de convite curto deve ter validade e finalidade; não vincular automaticamente só pelo conhecimento do código. |
| RN-T04 | Aprovação atômica (não trocar dono por corrida), credencial exclusiva para TV, vinculada à tela, armazenada de modo seguro no servidor (hash quando possível), entregue apenas ao solicitante autorizado. Revogável, rotacionável; não concede acesso humano. Reparear aparelho/substituição por procedimento explícito. |
| RN-T05 | Player consulta manifesto apenas da própria TV, versão, orientação, ordem, mídias prontas, duração, vigência, entitlement temporário, fallback. URLs temporárias e cache controlado; servidor decide conteúdo e permissões. |
| RN-T06 | Cache/preload com limite de bytes/compatibilidade e mecanismo de expiração; ao reconectar, reconciliar versão, status, excluir cache revogado, revalidar autorização. Offline não pode tocar conteúdo próprio ilimitadamente. Janela offline efetiva ainda pendente; antes da aprovação, não habilitar continuação de conteúdo protegido sem autorização atual. |
| RN-T07 | Loop continuamente enquanto autorizado; respeitar início/fim, ordem, pausa/play, suspensão e orientação. Falhas de mídia pulam peça inválida e registram evento resumido, sem travar ciclo. Se nenhuma válida, fallback institucional; se nenhuma disponível, tela neutra é diretriz a validar. |
| RN-T08 | Heartbeat a cada 60 s (configurável) atualiza last_seen, estado, versão e conteúdo atual quando conhecido. Offline após 3 min sem contato (configurável); comunicação atrasada com limiar pendente. Nunca conectada não é offline recente. Não criar linha por sinal. |
| RN-T09 | Autoplay/áudio depende do navegador; primeira interação com controle pode ser necessária. Player informa instrução de ativação sem tornar painel acessível. Testar vídeo H.264, áudio, orientação, fullscreen, reinício, cache e falha de rede em aparelhos reais. |
| RN-T10 | Monitoramento próprio: cliente/unidade/ponto/nome/aparelho, orientação, contratado/cadastrado, online/offline/atrasado/nunca conectada, bloqueada, sem conteúdo, último contato, último conteúdo, versão, estado de reprodução e filtros de ausência por horas/dias. Estados de conectividade e de negócio devem ser dimensões distintas. |
| RN-T11 | Comandos autorizados play/pausa, atualização de sequência/programação, desativação/revogação. Cada comando com identidade, versão, confirmação do executor ou indicação offline/pendente; não declarar TV executou apenas porque comando foi gravado. |
| RN-T12 | Registrar sessão/login/pareamento da TV, desconexão/reconexão, auditoria de comandos, eventos de reprodução (início, conclusão ou falha conforme reportado), data/hora e conteúdo. Dedupe de eventos; lote limitado, retenção e agregação. Heartbeat sem linha por requisição. |
| RN-T13 | Cliente só gerencia TVs próprias se permitido; matriz pode ver todas ou escopo do operador. Contato proativo: plano de três TVs, uma online, duas não utilizadas; identificar causa possível sem afirmar que offline prova TV desligada. |
| RN-T14 | Dispositivo revogado/expirado não recebe mídia privada. Nunca mostrar inadimplência ou detalhes internos na tela. Não prometer revogação instantânea onde não há conexão: autorização temporária e revalidação limitam exposição. |

## Estados independentes
- Pareamento: aguardando/aprovado/recusado/cancelado/expirado; token em uso: válido/revogado.
- Conectividade: nunca conectada/online/atrasada/offline; derivada do último heartbeat e parâmetros.
- Autorização: autorizada/bloqueada por situação/suspensa/revogada; não colapsar com online.
- Reprodução: aguardando, executando, pausada, sem conteúdo, fallback, falha. Última telemetria não equivale a certeza de exibição.

## Exemplos de aceite
1. A TV de outra cidade mostra código válido; matriz vê alerta e aprova após confirmar; segunda aprovação falha; TV toca só seu ponto.
2. Três minutos sem heartbeat: offline no monitoramento, com último contato preservado. Retorno atualiza uma linha de estado.
3. Anúncio único de 60 segundos repete até expirar; um anúncio de hortifrúti não vaza para açougue.
4. Suspensão online troca para institucional; regularização confirmada restaura peças válidas; TV não conectada segue limite de autorização offline quando definido.

## Implementação da ME-04 em revisão

As regras acima foram materializadas no fluxo vertical de API, painel e player. O pareamento usa código público de seis caracteres e segredo de polling separado, expira inicialmente em 60 minutos e só entrega uma credencial opaca após aprovação remota. A aprovação valida cliente, ponto, orientação, escopo e cota dentro de transação; recusa, cancelamento, expiração e revogação são estados distintos e auditáveis.

O player não recebe sessão humana. Após o claim, consulta manifesto próprio com credencial de dispositivo, usa URLs de mídia assinadas e revalida a autorização do asset. O loop aceita imagem, vídeo e áudio, registra início/conclusão/falha e usa fallback institucional ou tela neutra sem informar inadimplência. O cache local possui limite técnico, mas não cria autorização offline: o padrão efetivo continua bloqueado até decisão específica da DEC-028.

Heartbeat, conectividade, autorização, reprodução e cobrança permanecem dimensões independentes. O monitoramento calcula online/atrasada/offline/nunca conectada a partir do último sinal; a API não grava uma linha por heartbeat. A execução local foi coberta por testes/builds do player, mas codecs, autoplay, fullscreen, falhas de rede e rotação em Smart TVs reais continuam pendentes para QA-03/QA-06.
