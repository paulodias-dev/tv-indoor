# Publicidades, programação e publicação

| ID | Regra e comportamento |
|---|---|
| RN-P01 | Publicidade é registro lógico do cliente: título, categoria, mídia(s), duração por peça, início/fim, status e destino/ordem. Categoria auxilia busca e organização; não implica autorização automática para qualquer TV. |
| RN-P02 | Destinos selecionáveis por unidade, ponto/setor ou TV do mesmo cliente. Resolver para TVs válidas, deduplicar sobreposições, não publicar em outro cliente. Exemplo: anúncio de frutas selecionado só para Hortifrúti nunca aparece no Açougue salvo nova seleção. |
| RN-P03 | Vigência por anúncio, inclusive sem data final, e duração editável. Início/fim coerentes, considerar timezone da operação, não reproduzir expirados ou não iniciados. Promoção do dia e Natal têm prazos independentes. |
| RN-P04 | Imagem ou vídeo; imagem pode ter música de fundo opcional, volume e duração. Processar em fila com FFmpeg para gerar peça audiovisual; mídia enviada deve ter autorização de uso. Sem editor avançado. |
| RN-P05 | TV horizontal 16:9 1920x1080, vertical 9:16 1080x1920. Anúncio pode ter ambas as versões, prévia por orientação; em incompatibilidade, avisar e ajustar sem perda de conteúdo essencial conforme política validada. Sem 4K inicial. |
| RN-P06 | Pré-visualização obrigatória antes da publicação: imagem/vídeo, proporção, duração, áudio, datas e destino. Mudança relevante após prévia exige revisão da versão (diretriz técnica); publicação só de mídia pronta e dentro das cotas. |
| RN-P07 | Estados de proposta: rascunho, agendada, ativa, pausada, expirada, arquivada. Derivar vigência e status de exibição; falha no processamento fica em estado de mídia e impede publicar. Não confundir expirada com exclusão. |
| RN-P08 | Cliente/matriz autorizados podem editar/alterar vídeos, substituir mídia, reordenar, pausar e dar play, inclusive nas próprias TVs. Mudança atualiza versão da programação, preserva histórico, não reativa peça bloqueada/expirada. Sem direitos, UI e API impedem. |
| RN-P09 | Reprodução contínua em loop enquanto houver conteúdo válido, um ou vários. 60 s padrão é limite por vídeo, não duração da sessão ou vigência. Ordem modificável; empate exige ordenação determinística. Ao terminar peça, passar à próxima; se única, repetir. |
| RN-P10 | Fallback institucional da matriz, gerenciável com imagem/vídeo/áudio e variantes/orientação, para cliente sem conteúdo válido ou suspensão. Nenhuma mensagem de inadimplência ou dado financeiro na TV. Cliente não edita fallback global. |
| RN-P11 | TV não pareada mostra ativação/código e não recebe anúncios privados. TV revogada não recebe programação. Fallback disponível quando corpo da programação perde autorização; comportamento sem fallback deve ser neutro (proposta) e validado. |
| RN-P12 | Pausa/play por anúncio e por TV distintos de suspensão financeira. Pausar altera disponibilidade operacional de forma autorizada; play não contorna plano/vigência/financeiro. UX e tela exibida durante pausa total são pendentes (DEC-028). |
| RN-P13 | Armazenar versão publicada e atualizar manifestos de TVs afetadas. Substituição/exclusão não deixa referência quebrada; próxima peça válida ou fallback. Fila de atualização idempotente, respeitar versão mais nova após reconexão. |
| RN-P14 | Cliente opera qualquer ação liberada em seu ambiente; matriz administra a todos; cada alteração/ publicação/pausa/ordem fica auditada. |

## Fluxo de publicação
Enviar/selecionar arquivo -> processamento -> título/categoria e dados de exibição -> variantes/áudio -> destinos/ordem -> prévia -> publicar ou salvar rascunho -> TV sincroniza -> confirmação de reprodução. Reprocessamento e erro visíveis, não publicar mídia em estado incompleto. Não confundir preview em navegador com homologação real de áudio e codecs na TV.
