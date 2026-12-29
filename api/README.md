# TV Indoor API

API Laravel 13 do monorepo. As ME-01–ME-05 implementam a fundação de identidade e acesso do painel e os módulos comercial, mídia, TV e BI: sessão humana stateful, CSRF via Sanctum, Fortify, recuperação/troca de senha, TOTP opcional, perfil/avatar, papéis editáveis, permissões por ação, escopo matriz/cliente, atribuição, janelas de acesso, auditoria, clientes, faturamento cadastral, unidades/pontos/TVs, branding, planos versionados, assinaturas, faturas, Mercado Pago, mídia privada, publicidade, player, telemetria, dashboard, alertas e retenção.

## Requisitos

- PHP compatível com Laravel 13 e extensões GD, mbstring, openssl, pdo_mysql e fileinfo;
- Composer 2;
- MySQL 8.x para execução/homologação.

## Instalação

    composer install
    cp .env.example .env
    php artisan key:generate
    php artisan migrate --seed
    php artisan indoor:admin admin@example.test
    php artisan billing:process
    php artisan serve

O comando indoor:admin solicita senha sem valor padrão. DemoSeeder só aceita local/testing e exige DEMO_PASSWORD; nunca usar dados demo em produção.

## Testes e qualidade

    vendor/bin/pint --test
    vendor/bin/phpunit
    php artisan route:list --json

A suíte usa SQLite em memória para feedback rápido. Isso não substitui o gate MySQL: constraints, collation, índices, transações e concorrência precisam ser executados com MySQL de homologação antes de marcar ME-01/ME-02 como verificadas. A ME-02 não cria plano ou preço fictício no seeder; a matriz deve cadastrar os valores comerciais.

Para a ME-06, executar também na raiz `node scripts/qa-static.mjs --run-frontend --strict` e seguir o [runbook de QA](../docs/qa/README.md). Um bloqueio externo deve permanecer registrado como bloqueio, nunca como teste aprovado.

A API registra headers globais de segurança; HSTS só aparece em requisições HTTPS. Upload de mídia usa MIME detectado no servidor, rejeita arquivo vazio e deriva a extensão de uma lista canônica, sem confiar no nome ou MIME informado pelo cliente.

## Segurança

O painel não usa JWT. Login/logout e 2FA são endpoints Fortify sob /api/v1/auth; as rotas protegidas usam cookie de sessão web, e mutações exigem o cookie/token CSRF Sanctum. Não enviar Authorization: Bearer para estas rotas. Segredos de integração são cifrados no banco e somente o estado configured volta para o frontend.

O player não usa a sessão humana. Pareamento, credencial, manifesto, heartbeat e reprodução já estão implementados; compatibilidade física, AWS, filas, gateway real, MySQL e produção continuam gates da ME-06.
