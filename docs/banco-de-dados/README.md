# Modelo de dados lógico — MySQL

Proposta a verificar nas migrations, não schema já existente. Nomes curtos snake_case inglês, InnoDB/utf8mb4, índices/constraints menores que 64 caracteres. PK/FK com tipos compatíveis; FKs explícitas, impedir cascata destrutiva de auditoria e cobrança; não usar JSON para relacionamentos consultáveis. Datas UTC, dinheiro em unidade exata, bytes inteiros, estados explícitos. IDs de cliente em tabelas escopadas e validação de relações cruzadas; incluir índices por client_id e acesso temporal. Soft delete onde preservação for necessária; exclusão física de mídia é processo separado. Dados pessoais mínimos e retenção.

| Domínio | Entidades propostas | Campos/constraints principais |
|---|---|---|
| Identidade | users, roles, permissions, role_perms, user_roles | email único normalizado, password hash, status, tipo/escopo, last_login_at; escopo de papel; relação única |
| Tenancy | clients, client_users, client_assigns, access_hours | client_id, user_id únicos por relação, status; atribuições explícitas, janelas com timezone, dia/início/fim; admin não é cliente implícito |
| Perfil | avatars, auth_sessions, password_reset_tokens, user_totp, recovery_codes | object key/bytes; sessão revogável com hash; expiração; segredo criptografado; códigos hash/consumo |
| Clientes | clients, billing_profiles, units, display_points, brands | identificadores cliente/unidade/ponto; contato e status; CPF/CNPJ e endereço de cobrança separado; logos/cores/fundo; FK coerente |
| Planos | plans, plan_versions, subscriptions, sub_limits | periodicidade, preço exato, versão imutável e cotas; estado e vigência; migração auditada |
| Financeiro | invoices, payments, pay_events, invoice_notices | referência externa por ambiente/dedupe, moeda/centavos, due_at, confirmed_at; unicidade de fatura/ciclo e evento/pagamento; tipo de aviso e envio |
| Configuração | settings, integration_settings | chave/escopo/tipo/revisão, segredo cifrado, modo sandbox/prod; sem seletor de ambiente externo inseguro |
| Mídia | media, media_objects, media_jobs, storage_usage | client_id ou escopo matriz explícito, tipo/estado, bytes/checksum, orientation/duration, s3_key não pública e única; estado delete pending/failed/deleted; last_played_at derivado |
| Publicidade | ads, ad_variants, ad_targets, ad_order, ad_versions | client_id, categoria, status, start/end, duration; mídia por variante, destino unidade/ponto/TV, ordem, versão; FK coerente; design de targets evitar relações polimórficas sem integridade |
| TV | tvs, tv_pairs, tv_tokens, tv_state, tv_commands | ponto e orientação, convite/código hash/expiry/used_at, token hash/revocation; last_seen, content_id e status; comando idempotente/ack |
| Programação | manifests ou revisão derivada | tv_id, revision, autorização temporal, item order, vigência; sem duplicar binários; avaliar persistir snapshot mínimo vs computar eficientemente |
| Fallback | fallback_ads/ads de escopo matriz | versões por orientação, regra sem conteúdo/suspensão; sem referência de cliente em item global |
| Backup | media_exports, export_items | usuário, escopo, seleção, estado, tamanho/checksum, expiração e confirmação humana |
| Eventos | audit_logs, tv_sessions, play_events, play_daily, alerts | evento/idempotency key, ator, cliente, timestamps UTC, metadados redigidos, last status; índices cliente/TV/data; agregados por dia/TV/mídia; retenção excepcional |
| Runtime | jobs, failed_jobs, cache, locks | tabelas framework conforme driver; jobs com chave de idempotência e rastreio |

## Invariantes
- users de cliente nunca consultam outro cliente; permissões de matriz sempre combinadas com client_assigns e acesso temporal.
- tvs.client_id deve concordar com display_points.client_id e unit.client_id; ad_targets não cruzam cliente; media_objects seguem a mídia; preferir FKs compostas quando viáveis.
- Pareamento de única utilização transacional; limite de TVs e storage verificado sob bloqueio/concurrency.
- Uma fatura/pagamento reconciliado uma vez por chave; histórico preservado por versão de plano.
- Não deletar binário de objeto ainda compartilhado; no MVP evitar compartilhamento cross-tenant; ledger só diminui após remover comprovadamente.
- Índices para listagem por escopo+status, vencimentos, queue jobs, last_seen, last_login_at, last_played_at. Verificar EXPLAIN no MySQL de homologação.
- Migrações incrementais e reversíveis quando seguras; nunca resetar ambiente de produção. Seeders demo só dev/teste com 2+ clientes e TV/ponto diferentes para testar isolamento.

## Entregas do schema
ME-01 identidade, cliente mínimo necessário à autorização, configuração base; ME-02 cadastro comercial, pontos, inventário de TV básico, planos/faturas; ME-03 catálogo, storage, publicidade e manifestos; ME-04 credenciais/estado/telemetria TV; ME-05 agregação/alertas/retenção. Cada migration documenta campos, índices, FK, rollback/compatibilidade e teste real MySQL. Não criar todas as tabelas antes de seus respectivos módulos.

## Schema efetivo da ME-01

A migration inicial implementa somente clients, roles, users, client_assigns, password_reset_tokens, sessions, audit_logs e settings, além das tabelas padrão de cache/jobs. Papéis e permissões são mantidos como JSON versionado no papel nesta fase para manter a fundação curta; relacionamentos operacionais consultáveis das próximas macroentregas continuam planejados em tabelas próprias.

Invariantes já aplicadas: e-mail único, FK de usuário/papel/cliente, papel protegido, conta superadmin fora do CRUD comum, atribuições com chave composta, auditoria sem exclusão em cascata, segredo de setting cifrado e sessão revogável por auth_version. O avatar é objeto privado e não entra no banco como binário.

O schema foi exercitado com SQLite em memória para a suíte rápida. O aceite MySQL ainda é gate: executar migrations, constraints, índices, collation, transações e concorrência em MySQL 8.x de homologação e registrar a saída antes de marcar BL-FUN-01/FUN-11 como Verificado.

## Schema efetivo da ME-02 — comercial e financeiro

A migration `2026_12_28_120000_create_commercial_finance_tables.php` amplia `clients` com contato e situação cadastral e cria, em InnoDB/utf8mb4, as tabelas `billing_profiles`, `units`, `points`, `tv_devices`, `brandings`, `plans`, `plan_versions`, `subscriptions`, `invoices`, `payments`, `payment_events` e `billing_notifications`.

### Invariantes implementadas

- `billing_profiles.client_id` é único e mantém CPF/CNPJ, razão social, e-mail e endereço de cobrança fora da unidade. A API normaliza o documento, valida dígitos e só considera o perfil completo quando todos os campos necessários existem.
- `units`, `points` e `tv_devices` carregam `client_id` e FKs para a estrutura anterior. A API valida que o ponto pertence à unidade e que a TV pertence ao ponto do mesmo cliente. Unidades/pontos/TVs usam soft delete, impedem remoção com dependências e suportam orientação horizontal/vertical.
- `brandings` usa uma identidade por matriz ou cliente, sem binário no MySQL. Os caminhos são privados; os assets são reprocessados e os bytes/metadados permanecem fora do banco de relacionamento.
- `plans` é a família estável; `plan_versions` é o histórico imutável da condição comercial. `subscriptions` guarda a versão e copia preço, moeda, periodicidade e limites como snapshot. Alterar um plano cria versão, não altera contrato antigo.
- `invoices` separa cobrança de assinatura; valores usam `amount_cents`, `price_cents` e `currency`, nunca float. `payments` possui chave única por provedor/ambiente/id externo e `payment_events` possui chave única por provedor/ambiente/evento para idempotência de webhook.
- `billing_notifications` possui chave única por fatura, regra e data de referência, impedindo spam no scheduler. Credenciais/segredos do gateway continuam na tabela de settings cifrados pela aplicação, sem coluna de segredo em entidades comerciais.

### Limites e gates

O serviço `Entitlement` valida limites de usuários e TVs em transação quando há assinatura `active` ou `grace`; antes do contrato ativo o cadastro preparatório pode ser montado. A concorrência real de índices, FKs, locks e unicidade ainda precisa ser certificada em MySQL 8.x. Não há plano, preço ou limite comercial seedado: DEC-027 continua pendente.

## Schema efetivo da ME-03 — mídia, publicidade e manifesto

A migration `2026_12_28_130000_create_media_advertising_tables.php` cria as tabelas `media_assets`, `media_objects`, `media_jobs`, `media_exports`, `media_export_items`, `media_deletion_logs`, `advertisements`, `ad_variants`, `ad_targets`, `ad_versions` e `manifest_revisions`.

- `media_assets` guarda somente metadados, escopo (`client` ou `matrix`), estado, orientação, duração, dimensões, checksum e chave opaca; `media_objects` é o ledger de original, derivado, miniatura e demais objetos, com disco, bytes, checksum e estado de remoção.
- Uploads e derivados ficam no filesystem privado escolhido por `MEDIA_FILESYSTEM` (local privado no desenvolvimento; S3 privado na implantação). Nenhum binário é armazenado no MySQL e nenhuma chave de bucket é usada como autorização.
- `media_jobs` registra processamento idempotente; `media_exports` e `media_export_items` separam a solicitação de backup do conteúdo selecionado; `media_deletion_logs` preserva ator, cliente, motivo, vínculos e resultado sem preservar o binário apagado.
- `advertisements` é o registro lógico; `ad_variants` separa horizontal/vertical e áudio opcional; `ad_targets` usa FKs explícitas para unidade, ponto e TV e um hash de destino para dedupe; `ad_versions` guarda snapshot publicado; `manifest_revisions` permite invalidar e versionar por cliente/matriz e orientação.

As FKs e validações de serviço impedem a associação de mídia, unidade, ponto ou TV de outro cliente. A exclusão mantém o tombstone lógico e os metadados de auditoria, só reduzindo os objetos ativos depois da remoção confirmada. O ledger, a concorrência de cota, S3 versionado e constraints MySQL ainda precisam de homologação real antes de marcar MID/PUB como Verificado.

## Schema efetivo da ME-04 — runtime de TV

A migration `2026_12_28_140000_create_tv_runtime_tables.php` cria `tv_pairings`, `tv_credentials`, `tv_states`, `tv_sessions`, `tv_commands` e `tv_play_events`.

- `tv_pairings` guarda o identificador público, código exibível/hash, segredo de polling hash, validade, status, cliente/ponto escolhidos, contadores de polling e timestamps de aprovação/recusa/cancelamento/claim. A credencial entregue fica cifrada temporariamente para permitir o polling único e é apagada após claim; o código público não é tratado como segredo.
- `tv_credentials` mantém prefixo/hash da credencial opaca, versão, emissão, último uso e revogação. O texto puro não é persistido. Um dispositivo pode ter uma credencial vigente; reparo/aprovação gera rotação e invalida a anterior.
- `tv_states` é a linha operacional única por TV: conectividade, autorização, modo de conteúdo, playback, último heartbeat/manifesto/evento, peça atual, revisão, erro e metadados técnicos. Heartbeat não gera uma nova linha.
- `tv_sessions` separa conexões de player abertas/encerradas e preserva primeiro/último contato; `tv_commands` suporta play/pausa/sync, idempotency key, validade, entrega, tentativa e ACK/erro; `tv_play_events` guarda eventos resumidos com unicidade por dispositivo/event_id.

Invariantes efetivas: pairing público é UUID opaco; segredo de polling e token de TV não são retornados ao painel nem ao log; a aprovação verifica cliente, ponto, orientação, entitlement e escopo; a API de runtime só resolve a TV pela credencial; comandos e eventos revalidam o cliente da TV; revogação desabilita o dispositivo e marca o estado; índices de `tv_states.last_heartbeat_at`, `tv_pairings.status/expires_at`, `tv_commands.status/expires_at` e `tv_play_events.device_id/event_id` apoiam monitoramento e dedupe.

O monitoramento deriva `online` pelo intervalo configurado, `delayed` entre o limite de comunicação e o offline, `offline` após o limite e `never_connected` sem heartbeat. O estado financeiro/operacional da assinatura não é colapsado com conectividade. A retenção detalhada, agregação diária e política de autorização offline ainda pertencem à ME-05/ME-06; a janela efetiva offline permanece zero enquanto DEC-028 não for aprovada.

## Schema efetivo da ME-05

A migration `2026_12_29_150000_create_bi_operation_tables.php` acrescenta quatro tabelas curtas e separadas:

- `bi_alerts`: alerta deduplicado por fingerprint, cliente opcional para alertas matriciais, severidade/status, contexto mínimo e timestamps de detecção/leitura/resolução.
- `bi_playback_daily`: agregado diário por cliente, TV, publicidade e mídia, com contagens started/completed/failed, duração e chave determinística única para upsert idempotente.
- `retention_runs`: histórico de simulação/aplicação, status, ator, contagens elegíveis/protegidas e erro redigido.
- `retention_holds`: retenção excepcional por tipo/ID, motivo, criador, expiração e liberação. O vínculo polimórfico é controlado por whitelist no serviço e não por FK genérica.

Índices priorizam cliente/status/data, tipo/status de alerta, dia/agregação e entidade/status de hold. O processo não apaga financeiro por esta política genérica; registros protegidos por hold ficam fora da seleção de limpeza. A validação real de FKs, índices e planos de consulta no MySQL 8.x permanece gate da ME-06.

