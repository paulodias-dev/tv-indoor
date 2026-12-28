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

