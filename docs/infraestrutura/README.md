# Infraestrutura, ambientes e operação

## Ambientes
Dev/teste isolados com dados de exemplo, staging com MySQL real e serviços sandbox, produção com domínio/credenciais específicas. PHP compatível Laravel 13, Composer, extensões documentadas no composer.lock, MySQL, Node/npm compatíveis com Vite, FFmpeg com codecs necessários, storage S3, e-mail, HTTPS e scheduler/workers. Versões exatas serão fixadas e testadas na ME-01 e na homologação. Não compartilhar credenciais/dados reais entre ambientes.
Domínios ainda não escolhidos; API/admin/player podem ter subdomínios separados com CORS restrito. URL de ativação curta, HTTPS válido para TVs. Configurar rewrite SPA no admin/player, evitar cache indevido de HTML/manifestos. Não supor Service Worker ou navegador moderno em TV.

## Variáveis e segredo
Mínimo obrigatório de bootstrap/configuração: APP_ENV, APP_KEY, APP_URL, DB_HOST/PORT/DATABASE/USERNAME/PASSWORD, queue/cache drivers, origins autorizadas, credencial bootstrap indispensável (secret store), ambiente mail/S3 mínimo quando necessário para iniciar. .env.example só valores vazios/exemplo; não versionar arquivos reais. Mercado Pago e parâmetros operacionais gerenciáveis no painel em banco criptografado; credenciais e modo isolados, acesso restrito, rotação e teste de conexão. Chave de criptografia e bootstrap não armazenar somente no banco que dependem da chave para abrir.

## Storage e custo
S3 privado, IAM mínimo e prefixos/opacidade; CORS necessário ao player, signed URLs e validade curta. Upload e derivados separados, uso real por cliente, temporários e versões; políticas de lifecycle S3 para temporários compatíveis com retenção e backup. Não aplicar lifecycle destrutivo automático a mídia ativa. S3 versioning/retention pode manter custo após delete; medir versões físicas. CDN/CloudFront conforme medição de egress e hits; cache/preload evita refetch de cada loop. Métricas de bytes armazenados, transferidos, pacotes ZIP, transcodes e repetição por TV. Não fixar preço AWS sem região, tarifa e uso reais.

## Jobs e agendamento
Workers com timeouts/retries/backoff específicos: e-mail, renderização FFmpeg, cancelamento/retirada de mídia, reconciliar S3, export ZIP, processar eventos/BI, cobrança e webhooks. Limite de concorrência/cotas, monitorar failed jobs, idempotência e escopo. Scheduler vence/avisa/suspende, reconcilia, agrega, limpa temporários e retém logs; locks contra duplicação, timezone explícito.
Redis opcional inicialmente; banco como fila/cache se suficiente, não introduzir infraestrutura adicional por antecipação.
## Segurança de transporte e resposta

A API adiciona headers globais `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy` e uma política mínima de conteúdo. HSTS é emitido somente quando a requisição já está em HTTPS e pode ser controlado por `SECURITY_HSTS`; nunca usar HSTS como substituto de certificado válido. CORS permanece sem wildcard quando cookies stateful estão habilitados, e a SPA deve usar proxy de mesma origem ou uma lista de origens explicitamente autorizada.

## Implantação e recuperação
Checklist: permissões, HTTPS, MySQL real, migrações não destrutivas, build lockado, APP_DEBUG false, workers/scheduler vivos, e-mail, sandbox gateway, bucket policy, teste pareamento, backup/restauração de DB e arquivos necessários, alerta e rollback. Backups operacionais incluem banco e metadados; distinguir dos downloads de mídia do cliente; validar RPO/RTO e retenção com proprietário. Backup de credenciais/chaves protegido. Rollback não deve apagar pagamentos recebidos nem misturar ambiente de gateway. Monitorar taxas de erro, latência, fila, falhas, offline, storage/egress, webhooks; alertas sem segredos.
## Gates externos
Domínios/DNS/certificados, credenciais Mercado Pago sandbox/prod, S3 IAM/bucket/region e custos, envio de e-mails, workers/scheduler, MySQL e TVs físicas, retenção jurídica. Exigem ambiente/contas da operação. Não executar cobrança real, excluir mídia real ou efetuar deploy sem autorização. Registrar pendências e evidência em roadmap/histórico.
