# Arquitetura de referência

Status: desenho técnico, não código implementado. Monorepo oficial paulodias-dev/tv-indoor. Modular monolith Laravel 13 + MySQL; React TypeScript Vite + Tailwind no admin; React TypeScript Vite no player. Interfaces distintas, contratos REST /api/v1, OpenAPI. PHP e Node compatíveis com versões efetivamente resolvidas; não trocar stack sem decisão. Sem microserviços ou dependências prematuras.

## Limites e componentes
| Componente | Responsabilidade | Não deve fazer |
|---|---|---|
| api | Autenticação, escopo, regras, transações, persistência, emissão de URLs, job orchestration, programação, BI | Servir todos os bytes de mídia, confiar em filtro do front, autenticar TV como usuário |
| admin | Login, perfil, BI, operações matriz/cliente, prévia, configurações, permissões, validação de UX | Autorizar ações sozinho, guardar credenciais de integração, reproduzir serviço de TV |
| tv | Parear, consultar manifesto próprio, cache/preload, executar loop, status e eventos | Acessar painel, consultar clientes, inferir cobrança, guardar senha humana |
| MySQL | Fonte de verdade de cadastro, autorização, faturamento, catálogo, programação, estado e auditoria | Guardar vídeos/áudios/imagens binárias |
| S3 | Armazenar objetos privados, originais, derivados, pacote temporário | Acesso público, links permanentes |
| Filas + scheduler | Mídias com FFmpeg/Intervention, notificações, reconciliação, expiração, retenção, exportação | Jobs sem escopo/idempotência, processamento pesado em HTTP |

```mermaid
flowchart TD
  A[Admin matriz/cliente] --> B[API Laravel]
  T[Player Smart TV] --> B
  B --> D[(MySQL)]
  B --> Q[Workers e scheduler]
  Q --> D
  Q --> S[(S3 privado)]
  T -->|URLs temporárias| S
  B --> P[Mercado Pago]
  P -->|Webhook validado| B
```

## Organização de código
Laravel: controllers finos, Form Requests, Policies/Gates/middleware, Services/Actions com transações, Models/Resources, Jobs, Events/Listeners quando úteis. Separar identidade, tenancy, clientes, financeiro, mídia, programação, player, BI. Não criar repositórios genéricos/fábricas sem demanda; usar Eloquent e serviços claros. Implementar isolamento por query, policy e invariantes de BD, inclusive filas e artefatos exportados. Não confiar em client_id de entrada. Relação de usuários matriz vs membros do cliente; nenhum superadmin atribuível por CRUD genérico.

React admin: app shell, rotas protegidas, componentes reutilizáveis, API client central, estados de loading/erro/vazio, formulários acessíveis e testes por fluxo. Separar páginas e features por módulo. Traduzir UI pt-BR. Preferir design simples e consistente, responsivo, sem dependência visual do player. Estado de sessão não deve persistir PII de cliente indevidamente; troca de escopo invalida cache.
Player: pacote independente sem dashboard/gráficos/payload excessivo. API de dispositivo isolada, manifesto explícito versionado, controle de reprodução/testes de estado; build target definido por aparelhos reais. Não pressupor Service Worker, IndexedDB, MSE ou autoplay universal; detectar capacidades e degradar com segurança.

## Relações e consistência
Um único banco MySQL com tenant_id/client_id nas entidades escopadas; índices compostos por cliente e consulta; FK que impede cruzar escopo onde possível e teste na aplicação. Configurações globais separadas de cliente; segredos criptografados. Dinheiro exato, UTC no banco, timezone explícito na apresentação; IDs públicos opacos ou autorização rigorosa. Pagamentos e exclusões concorrentes em transação; jobs idempotentes, chave de dedupe e revalidação de escopo; atualização do manifesto por versão e não por polling excessivo.

## Estratégias de custo e falha
Evitar proxy de mídia por Laravel; URL curta/signed e cache local, downloads antecipados; CDN opcional por medição. S3 ledger reconciliado; limpar temporários e não apagar mídia por idade. Heartbeat em update do estado, não log de cada request. Paginar e agregar BI. Redis opcional inicialmente, fila database possível se medições permitirem; workers dedicados quando necessário. Tratar indisponibilidade de provedor com retry/backoff, logs redigidos, estado pendente e alertas. Health liveness não inclui segredos/stacktrace; readiness pode testar dependências sem expor detalhes.
## Contratos e evolução
Versão API humana e TV, tipos e códigos de erro estáveis; endpoint novo com OpenAPI e teste. Mudança incompatível exige migração e compatibilidade do player instalado. Documentar ADRs com decisão, alternativas e consequências. Auth humano JWT permanece a validar com biblioteca mantida, segurança e revogação; não desenvolver criptografia própria.

## Implementação efetiva da ME-01

O painel humano foi implementado com Laravel Fortify, sessão stateful do guard web, Sanctum statefulApi e proteção CSRF. A API não aceita bearer JWT como autenticação de painel. A sessão guarda a versão de autorização; troca de senha, ativação/desativação e alterações sensíveis incrementam auth_version e removem sessões persistidas. O middleware de conta também reavalia status, cliente ativo e janela semanal em cada requisição protegida.

O admin usa um cliente HTTP central com same-origin, credentials same-origin, redirect error, cache no-store e X-XSRF-TOKEN nas mutações. A interface usa permissões somente para navegação/UX; controllers repetem a autorização, escopo e delegação. O disco local privado não tem rota serve automática. A credencial do player continua deliberadamente fora desta fundação e será definida na ME-04.

## Implementação efetiva da ME-02

ME-02 permanece no mesmo monólito modular e não cria um segundo painel. `ClientController`, `BillingProfileController`, `UnitController`, `PointController` e `TvInventoryController` cuidam de escopo e cadastro; `BrandingController` isola identidade e assets privados; `PlanController`, `SubscriptionController` e `InvoiceController` expõem o ciclo financeiro; `MercadoPagoGateway`, `PaymentReconciliation` e `BillingProcessor` concentram integração, idempotência e estados. O Admin usa `Commercial.tsx` como feature vertical, reutilizando o cliente HTTP e o controle de permissões da ME-01.

O branch da ME-02 é encadeado sobre `feat/me01-identidade-acesso` porque o PR da fundação ainda está em revisão. A ordem de incorporação é ME-01 primeiro e ME-02 depois; o branch não deve ser rebaseado para `main` nem duplicar os commits da fundação antes de a revisão dos PRs ser resolvida.

O inventário de TV não autentica nem pareia aparelho. Ele prepara a hierarquia cliente → unidade → ponto → TV, aplica orientação e cota, e deixa a credencial individual, polling, manifesto, heartbeat, cache e playback para ME-04.

O gateway usa um adapter único para Checkout Pro, Pix e consulta de pagamento. O segredo é escolhido pelo modo configurado, mantido cifrado em settings, e nunca é enviado ao Admin. Webhook valida HMAC, consulta estado autoritativo e passa por reconciliação transacional; o retorno do browser é apenas uma forma de iniciar a cobrança.

## Implementação efetiva da ME-03

ME-03 continua no monólito modular. `MediaService` concentra escopo, upload privado, Intervention Image, ledger, URLs assinadas, arquivamento, exclusão e reconciliação; `ProcessMediaJob`, `GenerateMediaExportJob` e `RenderAdVariantJob` executam as rotinas que não devem depender de request pesado. Vídeos e áudios só ficam publicáveis após processamento; a composição de imagem com música gera uma variante MP4 pelo worker FFmpeg e permanece falha explícita quando o binário não está disponível.

`AdvertisementService` mantém o registro lógico separado dos binários, valida o mesmo cliente em todas as associações, grava prévia/snapshot/versionamento e controla rascunho, agendamento, ativo, pausa, expiração e arquivamento. `ManifestService` calcula conteúdo elegível por vigência, orientação e destinos; quando não há peça válida ou o cliente não está operacional, seleciona somente fallback institucional da matriz, sem expor cobrança. O manifesto de administração usa URL temporária e ainda não é o endpoint autenticado do player, que pertence à ME-04.

O Admin ganhou a feature `MediaContent.tsx` com biblioteca, upload, filtros básicos, ocupação, download, backup ZIP e ações de ciclo de publicidade. A UI antecipa limites e estados, mas a API continua sendo autoridade para permissão, escopo, processamento e publicação. S3, worker de fila, telemetria de reprodução e Smart TVs reais continuam gates de homologação.

## Implementação efetiva da ME-04

O fluxo de TV foi fechado verticalmente sem criar um serviço separado. `TvPairingService` cria e expira solicitações, armazena o código público e o segredo de polling de forma distinta, valida o vínculo cliente/unidade/ponto e aprova somente uma vez sob transação. `TvCredentialService` emite credencial opaca exclusiva, mantém apenas prefixo/hash, atualiza uso de forma econômica e revoga/rotaciona sem tocar na autenticação humana.

`TvPlayerController` usa `EnsureTvCredential` antes das rotas de runtime. `TvRuntimeService` concentra sessão, manifesto, heartbeat, fila de comandos e telemetria; o estado atual é uma linha por dispositivo, enquanto sessões, comandos e eventos detalhados são entidades próprias. O manifesto para player usa URL assinada de mídia e revalida a elegibilidade do asset no download, porque o elemento de áudio/vídeo da TV não injeta o bearer da API. `TvMonitoringController` reaplica escopo/policies e expõe resumo, filtros, drilldown, comandos e revogação ao painel.

O player React mantém o mínimo local necessário: token de TV, pareamento pendente e Cache Storage com orçamento técnico de 32 MB. Ele exibe o código, aguarda aprovação, reivindica a entrega única, inicia sessão, consulta manifesto, executa loop de imagem/vídeo/áudio, envia eventos deduplicáveis, faz heartbeat e reconhece comandos. A tela institucional/neutra nunca mostra inadimplência ou detalhes internos. O modo offline ainda não foi autorizado; ao reconectar, manifesto e credencial são revalidados.

Essa separação mantém três fronteiras explícitas: sessão humana, credencial do dispositivo e autorização de conteúdo. Não há JWT para o painel, não há senha humana no controle remoto e o `device_id` de uma requisição nunca é aceito como prova de identidade. MySQL, S3, filas, codecs e aparelhos físicos continuam gates da homologação, não são tratados como validados pelos builds locais.

## Implementação efetiva da ME-05

O BI permanece dentro do monólito modular. `DashboardController` valida filtros e delega a `BiDashboardService`; o serviço reutiliza `Access` para limitar clientes, calcula widgets com consultas agregadas e só materializa drilldowns quando o operador clica. `BiAlertService` centraliza detecção, fingerprint, deduplicação, escopo, leitura e resolução. O Admin renderiza cards, séries simples, tabela de clientes, central de alertas e estados de carregamento/erro/vazio sem biblioteca gráfica adicional.

Os eventos detalhados continuam em `tv_play_events` e são consolidados por `BiAggregationService` em `bi_playback_daily`, reduzindo custo de leitura do dashboard e preservando a distinção entre reprodução confirmada e sinal operacional. `RetentionService` usa os parâmetros globais, simula antes de aplicar, grava `retention_runs` e respeita `retention_holds`. Auditoria é consultável com filtros de evento, resultado, cliente e período.

O scheduler executa sincronização de alertas, agregação diária e retenção aplicada com `withoutOverlapping`. Os jobs são idempotentes ou deduplicados por chave; não criam log por heartbeat. A ME-05 não adiciona exportação BI nem política financeira genérica: exportação e retenção fiscal continuam gates/decisões posteriores.

## Implementação efetiva da ME-06 incorporada na cadeia

A ME-06 não cria um segundo ambiente ou serviço para mascarar a homologação. O código recebeu endurecimento de reconciliação financeira: valor e moeda do pagamento consultado são obrigatórios e precisam coincidir com a fatura; payload incompleto/divergente não libera assinatura. A criação de assinatura serializa o cliente sob transação para reduzir duplicidade concorrente.

Os testes `SecurityBoundaryTest.php` e o caso de webhook incompleto documentam controles negativos no mesmo framework da API. O verificador sem dependências `scripts/qa-static.mjs` confere segredos versionados, fronteiras de autenticação, contratos, lockfiles e os builds/testes React. O runbook `docs/qa/README.md` organiza os oito gates, seus pré-requisitos e a evidência necessária. PHP/MySQL, gateway, AWS, workers, e-mail, carga, deploy e Smart TVs não são declarados validados sem ambiente/autorização correspondentes.

A continuação do QA-01 adiciona `SecurityHeaders` ao pipeline global, HSTS somente em HTTPS, CSP mínima, rate limit de mídia por IP/dispositivo e allowlist de MIME real com extensão canônica para uploads. Esses controles são verificáveis no código e nos testes, mas não substituem a execução em PHP/MySQL, HTTPS real e storage autorizado.

