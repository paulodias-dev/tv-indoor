# Parâmetros e configurações

Defaults abaixo são iniciais e editáveis, não limites constantes no código. RN-S01: distinguir parâmetro global, plano/snapshot, cliente e dispositivo; validar tipo/faixa/tz; alteração auditada, RBAC, versão e efeito explícito. RN-S02: segredos mascarados e criptografados; APP_KEY, conexão inicial DB, chaves de bootstrap, secrets de deploy e acesso mínimo permanecem fora do banco. RN-S03: documentar precedência e snapshot de contrato; não permitir override de cliente acima do plano. RN-S04: configuração sem valor aprovado deve ficar pendente e impedir a ativação da função dependente quando houver risco.

| Parâmetro | Inicial | Escopo / observação |
|---|---|---|
| Identidade nome, logo, cores, fundo | Configurável | Matriz / cliente autorizado |
| Preço, periodicidade, cotas TVs/usuários/mídia/bytes, recursos | A definir pelo operador | Plano; snapshot por assinatura; migração explícita |
| Limite imagem | 10 MB | Global/plano |
| Limite vídeo | 200 MB | Global/plano |
| Duração de vídeo | 60 s | Global/plano |
| Limite áudio | 10 MB | Global/plano |
| Duração imagem/música | Configurável por publicidade; teto pendente | Global/plano |
| Orientação de saída | 16:9 1920x1080 ou 9:16 1080x1920 | TV/variante |
| Perfil de saída | Full HD; H.264/MP4, 3–5 Mbps e áudio 128 kbps como referência técnica | Worker; validar aparelho/custo |
| Vigência, duração, volume, ordem | Por publicidade | Sem data final permitida |
| S3, e-mail, integração gateway | A configurar | Matriz; segredo redigido; IAM bootstrap conforme infra |
| Mercado Pago modo | Sandbox ou produção | Seções isoladas; teste de conexão |
| Antecedência cobrança | 5 dias | Global configurável |
| Aviso no vencimento | Sim | Global |
| Aviso intermediário | Configurável; inicial 0 (desativado) até aprovação do dia | Global |
| Tolerância | 5 dias | Global |
| Aviso suspensão e liberação | Suspensão aprovado; comunicação de liberação a validar | Global |
| Validade código de TV | 60 minutos | Global; uso único |
| Heartbeat | 60 s | Global |
| Offline | 180 s | Global |
| Comunicação atrasada | Pendente | Global; menor que offline |
| Autorização/cache offline | Pendente | Global, não assumir reprodução ilimitada |
| Orçamento técnico de preload do player | 32 MB | Dispositivo; proteção de memória/cache, não substitui autorização |
| Expiração técnica de comando remoto | 15 minutos | Runtime TV; configurável por ambiente/setting antes de expor ao operador |
| Dashboard período | 30 dias | Preferência/filtro |
| Alerta sem login | 7 dias | Global/filtro |
| Não utilização mídia | Filtro por intervalo (ex. 90 dias) | Não implica exclusão automática |
| Retenção segurança/auditoria | 24 meses | Global; validação jurídica |
| Retenção sessão TV | 30 dias | Global |
| Retenção reprodução detalhada | 90 dias | Global |
| Retenção agregados | 12 meses | Global |
| Retenção financeira | A validar | Não aplicar política genérica |
| Expiração ZIP/links temporários | Pendente | Definir com segurança/custo |
| Timezone operação, limite de acesso, formato MB | A validar | UTC persistência; unidade bytes exata documentada |

## Painel de configurações
Seções: identidade matriz, regras comerciais, integrações, mídia, TV/player, alertas/BI, logs/retenção. Campos validam em servidor; teste de conexão não revela token; gravação registra metadados de antes/depois redigidos; mostrar efeito da configuração (atual, futuras assinaturas ou alteração imediata). Sem autosave de credencial. Seeders podem criar defaults aprovados, não credenciais e preço reais.
