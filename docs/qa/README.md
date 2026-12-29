# ME-06 — Runbook de homologação, certificação e ativação

Este documento separa o que pode ser verificado no repositório do que depende de contas, infraestrutura, dispositivos ou autorização operacional. Um teste local, fake ou SQLite não certifica produção e não muda um item para `Verificado` sozinho.

## Estado desta macro

| Gate | Escopo | Evidência exigida | Estado inicial desta entrega |
|---|---|---|---|
| QA-01 | Segurança e isolamento ponta a ponta | testes negativos, IDOR, escalada, sessão/CSRF, URLs, upload, rate limit, revisão de segredos e API | Em revisão: fronteiras, headers, MIME de upload e verificador adicionados; runtime completo bloqueado sem PHP/MySQL |
| QA-02 | Jornada comercial E2E | cliente → plano → fatura → Mercado Pago sandbox → tolerância → pagamento → retomada | Bloqueado: credencial sandbox e executor PHP/MySQL não disponíveis |
| QA-03 | Jornada TV E2E | dois clientes, H/V, segmentação, pareamento, loop, pausa, fallback, reconexão/cache | Bloqueado: navegador/aparelhos e ambiente API não disponíveis |
| QA-04 | Storage, backup e retenção | AWS autorizado, checksum, exclusão/reconciliação, holds e retenção | Bloqueado: S3/IAM/worker/ZipArchive não disponíveis |
| QA-05 | Capacidade, custos e observabilidade | workload representativo, P95, filas, S3/egress, query plans e alertas | Bloqueado: workload, infraestrutura e metas aprovadas pendentes |
| QA-06 | Smart TVs físicas | matriz modelo/ano/browser, áudio, rotação, autoplay, cache e reconexão | Bloqueado: aparelhos físicos não disponíveis |
| QA-07 | Deploy e recuperação | MySQL, backup/restore, HTTPS, workers, scheduler, rollback e configuração real | Bloqueado: domínio, contas e política operacional pendentes |
| QA-08 | Aceite e produção | sandbox aprovado, produção autorizada, checklist assinada e plano de suporte | Bloqueado: depende de QA-01–07 e autorização explícita |

## Verificação automatizável

Na raiz do monorepo:

```bash
node scripts/qa-static.mjs --run-frontend
```

O comando verifica layout, lockfiles, `.env` real versionado, padrões de segredo, fronteira de autenticação humana/player, contrato OpenAPI, presença dos gates, endurecimento de cobrança e executa `npm test`/`npm run build` do Admin e do player. O resultado `BLOCKED` significa dependência não solicitada ou indisponível; `--strict` transforma bloqueios em falha:

```bash
node scripts/qa-static.mjs --run-frontend --strict --json > /tmp/tv-indoor-qa-static.json
```

O arquivo de relatório deve ser armazenado fora do Git se contiver dados de ambiente. Não colocar tokens, URLs assinadas, payloads reais ou dados pessoais no relatório.

## Hardening codificado nesta continuação da ME-06

- respostas da API recebem headers de proteção; HSTS só é emitido quando a requisição é HTTPS;
- CORS continua sem wildcard com cookies stateful;
- mídia usa MIME detectado no servidor, rejeita arquivo vazio e grava extensão canônica, sem usar a extensão ou o MIME declarado pelo cliente;
- o rate limit de download do player combina IP e identificador do dispositivo, evitando que uma chave vazia se torne um limite global acidental;
- `SecurityBoundaryTest.php` valida os headers em HTTP e mantém explícita a ausência de HSTS fora de HTTPS.

## Executor API e banco

Em um ambiente de homologação descartável, com PHP 8.3+, Composer 2 e MySQL 8.x:

```bash
cd api
composer install --no-interaction
cp .env.example .env.qa
# preencher somente credenciais do ambiente de QA, fora do Git
php artisan key:generate --env=qa
php artisan migrate:fresh --seed --env=qa
vendor/bin/pint --test
vendor/bin/phpunit --colors=never
php artisan route:list --path=api/v1 --json
```

O banco real deve ser descartável e isolado. Não executar `migrate:fresh`, exclusão definitiva de mídia ou cobrança real em produção. Para concorrência, executar a suíte contra MySQL, não promover SQLite como evidência de constraints, locks ou collation.

## QA-01 — segurança e isolamento

1. Usuário anônimo não acessa painel, configurações, clientes, faturas, BI ou auditoria.
2. Cliente A não lê, atualiza, baixa, exporta ou agenda recursos de B; operador atribuído não enxerga carteira fora da regra; operador sem permissão recebe 403.
3. Sessão humana usa cookie stateful + CSRF; bearer de TV não autentica `/me`; credencial de TV não acessa painel.
4. Upload valida MIME real, tamanho, duração, orientação, escopo e cota sob concorrência; S3 continua privado e links expiram.
5. Webhook inválido, repetido, fora de ordem, com valor/moeda ausentes ou divergentes não paga fatura. O retorno do navegador não libera assinatura.
6. Alteração de senha/permissão/status revoga sessão conforme `auth_version`; 2FA e reset são de uso único; logs não contêm segredo.
7. Rate limit, CORS, `Origin`, erros genéricos e headers de segurança são capturados no relatório. Não usar `curl -k` como evidência de HTTPS.

## QA-02 — jornada comercial

Usar dois clientes sintéticos, planos configurados para QA e uma conta Mercado Pago sandbox autorizada. Registrar IDs de fatura/pagamento apenas no relatório privado. Confirmar que:

- pagamento pendente/recusado não libera;
- aprovação exige referência, valor, moeda e ambiente compatíveis;
- webhook repetido não duplica `payments` nem notificação;
- evento fora de ordem não regride uma fatura paga;
- cinco dias completos de tolerância são respeitados conforme timezone do ambiente;
- suspensão troca a TV para fallback institucional sem mencionar inadimplência;
- pagamento confirmado restaura a assinatura sem desfazer revogação, pausa ou conta desativada.

Não testar chargeback, múltiplas faturas, tributos ou migração de plano como se fossem aprovados: são pendências da DEC-030.

## QA-03 — jornada de TV

Usar dois clientes, duas unidades, pontos de hortifrúti/açougue e TVs horizontal/vertical. Capturar evidência da tela e dos endpoints sem expor a credencial do dispositivo. Revalidar pareamento concorrente, rotação/revogação, manifesto por ponto, loop de uma única peça, fallback, play/pausa/sync, ACK, eventos deduplicados, heartbeat e retorno de rede.

O cache técnico não autoriza reprodução além da janela aprovada. Como DEC-028 permanece pendente, não certificar reprodução offline ilimitada.

## QA-04/05 — storage, custo e observabilidade

Medir bytes físicos e ledger, objetos derivados, transcode, ZIP, egress e temporários. Validar checksum do backup fora do servidor antes de confirmar exclusão. Executar retenção em dry-run, criar hold de incidente, confirmar que o registro protegido permanece e somente então aplicar em amostra de QA. Guardar P50/P95, erros, fila, uso de CPU/memória, custo estimado baseado em tarifa/região efetivas e plano de alertas.

Não inventar SLA ou preço AWS. Metas só entram no relatório depois do workload representativo e da aprovação do operador.

## QA-06/07/08 — ativação

Publicar a matriz de Smart TVs testadas e limitações. Restaurar banco e metadados de mídia em ambiente limpo. Validar HTTPS, domínio, CORS restrito, workers, scheduler, e-mail, S3, Mercado Pago e rollback. A produção só pode ser liberada com checklist assinada, credenciais autorizadas, política jurídica/financeira revisada e plano de suporte.

## Evidência obrigatória

Cada gate deve registrar: data/hora UTC, commit/PR, ambiente, versão PHP/Node/MySQL/browser/TV, dados sintéticos usados, comando ou passo, resultado, IDs privados, screenshots/logs redigidos, falhas, impacto, responsável e decisão de aceite. Falha ou bloqueio não é sucesso parcial. Atualizar `docs/backlog.md`, `docs/roadmap.md`, `docs/historico.md` e `docs/continuidade.md` somente após evidência verificável.
