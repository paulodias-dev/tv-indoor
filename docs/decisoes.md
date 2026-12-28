# Registro de decisões do produto e arquitetura

As decisões abaixo consolidam a conversa de concepção e o PR #1. A data de consolidação é 28/12/2026; não implica que cada decisão tenha sido tomada nesta data.

| ID | Status | Decisão / motivo |
|---|---|---|
| DEC-001 | Aprovado | SaaS TV Indoor simples; matriz, cliente e player, centenas/milhares de clientes; segmentação por TV/setor, não um editor complexo. |
| DEC-002 | Aprovado | Monorepo paulodias-dev/tv-indoor: docs, api, admin, tv, scripts; um React para matriz e cliente, player separado, sem apps nativos inicialmente. |
| DEC-003 | Aprovado | Laravel 13, MySQL, React + TypeScript + Tailwind, Vite; nomes MySQL curtos; AGENTS.md obrigatório. PHP/Node compatíveis devem ser verificados e lockfiles versionados. |
| DEC-004 | Aprovado | Cadastro de usuário, recuperação/troca senha, foto crop com proporção e compressão Intervention Image. 2FA TOTP opcional para administrador, QR, confirmação, recuperação; recomendar ativar. |
| DEC-005 | Aprovado | 4 papéis editáveis, permissões por ação/cliente/horário, admin geral total, cliente restrito ao próprio ambiente, sem delegação acima da própria autoridade, auditoria. Operador matriz pode atuar em clientes livres ou atribuídos. |
| DEC-006 | Aprovado | Cadastro cliente em duas etapas: dados básicos sem logo/endereço obrigatório; CPF/CNPJ válido, razão social/nome, endereço e e-mail financeiro antes de faturar; unidades/filiais, setores e TVs. |
| DEC-007 | Aprovado | Identidade matriz e cliente (nome/logo/cores/imagem de fundo), cliente edita se autorizado. |
| DEC-008 | Aprovado | Planos configuráveis, criar/duplicar/editar/desativar; preços/periodicidade/limites editáveis; contrato existente preservado até migração explícita. |
| DEC-009 | Aprovado | Mercado Pago sandbox/produção, credenciais configuradas e criptografadas no banco, mínimo de .env; pagamento Pix QR/cartão/link; integração confirmada pelo servidor, liberação automática. |
| DEC-010 | Aprovado | Avisar 5 dias antes, no vencimento, durante tolerância e na suspensão (dia intermediário a definir). Após 5 dias de tolerância suspender. |
| DEC-011 | Aprovado | Fallback institucional matriz ao faltar mídia ou suspender, nunca informar inadimplência na TV; painel de pagamento acessível; retomar programação após regularização. |
| DEC-012 | Aprovado | Título/categoria, duração e vigência por publicidade; opcional início/fim, imagens/vídeos; áudio opcional em imagem, volume e prévia antes de publicar. Gerar vídeo com áudio em fila. |
| DEC-013 | Aprovado | Horizontal 1920x1080 e vertical 1080x1920; variantes de orientação; ajuste sem corte indevido; limites configuráveis. Imagem 10 MB, vídeo 200 MB/60 s, áudio 10 MB, Full HD; storage por plano. |
| DEC-014 | Aprovado | Conteúdo válido em loop infinito mesmo com uma peça; limite de duração é por peça. Cliente pode editar, substituir, reordenar, pausar/play conforme permissão. |
| DEC-015 | Aprovado | Pareamento por link curto/código e QR opcional, sem usuário/senha na TV; alerta BI, conferência remota, vínculo cliente/ponto, credencial revogável. Código de uso único: 1 hora. |
| DEC-016 | Aprovado | Heartbeat 60 s, offline após 3 min, configuráveis; cache local prévio e sincronização; sem log a cada heartbeat. Prazo offline ainda não definido. |
| DEC-017 | Aprovado | BI padrão 30 dias; alerta cliente sem login 7 dias separado de TV sem conexão; filtros cliente/unidade/período, widgets clicáveis, monitoramento de TVs explícito e comparação contratado/cadastrado/online. |
| DEC-018 | Aprovado | S3 privado; biblioteca gerencia ocupação total/por cliente, última utilização e filtros ex.: 90 dias, arquivo separado de publicidade, arquivar/restaurar. |
| DEC-019 | Aprovado | Admin exclui mídia definitivamente a qualquer momento com confirmação, vínculos, retirada, fallback, exclusão física de originais e derivados, auditoria sem binário; cliente autorizado no seu ambiente. |
| DEC-020 | Aprovado | Download individual, lote ZIP com manifestação, progresso, URL temporária; backup físico conferido pelo humano antes de excluir nesse fluxo. Nada de exclusão automática por download. |
| DEC-021 | Aprovado | Retenção configurável: auditoria/segurança 24 meses; sessões de TV 30 dias; reprodução detalhe 90 dias; agregados 12 meses; limpeza e exceção por incidente, validação jurídica. |
| DEC-022 | Diretriz técnica | FFmpeg, Intervention Image, filas e scheduler; private storage, links curtos, cache, idempotência, Redis/CDN opcionais conforme medição. |
| DEC-023 | Diretriz técnica | API versionada e OpenAPI; JWT para humanos é proposta inicial a validar (não aprovado explicitamente); tokens de TV separados. Não criar algoritmo criptográfico próprio. |
| DEC-024 | Diretriz técnica | Orientação incompatível: usar versão compatível, ajuste com barras/fundo ou aviso; escolha de política exata será validada; nunca cortar preço/telefone automaticamente. |
| DEC-025 | Diretriz técnica | Saída MP4 H.264, Full HD, referência 3–5 Mbps e AAC 128 kbps, ajustar conforme teste/custo; não confundir limite de upload com tamanho final. |
| DEC-026 | Aprovado | Documentação detalhada e rastreável, roadmap, backlog por módulo, transição entre IA/programadores, PR completo sem draft e sem merge automático (salvo ordem expressa). |
| DEC-027 | Pendente | Valores e limites comerciais reais e periodicidades ofertadas; não fixar planos/preços fictícios de produção. |
| DEC-028 | Pendente | Prazo de autorização offline, política de exibição durante pausa e comportamento quando fallback indisponível, dias exatos do aviso intermediário. |
| DEC-029 | Pendente | Domínios, credenciais, serviços de deploy, workers, e-mail, versão MySQL suportada, dispositivos-alvo, limites de carga/custo, homologação jurídica e operacional. |
| DEC-030 | Pendente | Política de faturas múltiplas, estorno/chargeback, mudança de plano com cotas excedidas, ciclo e tributos; definir antes da cobrança produtiva. |
| DEC-031 | Pendente | Duração máxima de imagem com música (30 s foi apenas sugestão), critério de ordenação de fallback múltiplo, threshold de aviso de comunicação atrasada; parametrizar e validar. |

## Registro de mudança
Para qualquer nova decisão: ID, data, autor da aprovação, regra anterior, regra nova, razão, módulos e contratos afetados, migração dos dados, testes e PR. Não transformar proposta/pêndencia em aprovação por conveniência.
