# TV Indoor API

API Laravel 13 do monorepo. As ME-01 e ME-02 implementam a fundação de identidade e acesso do painel e o núcleo comercial: sessão humana stateful, CSRF via Sanctum, Fortify, recuperação/troca de senha, TOTP opcional, perfil/avatar, papéis editáveis, permissões por ação, escopo matriz/cliente, atribuição, janelas de acesso, auditoria, clientes, faturamento cadastral, unidades/pontos/TVs, branding, planos versionados, assinaturas, faturas, Mercado Pago e processamento de tolerância.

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

## Segurança

O painel não usa JWT. Login/logout e 2FA são endpoints Fortify sob /api/v1/auth; as rotas protegidas usam cookie de sessão web, e mutações exigem o cookie/token CSRF Sanctum. Não enviar Authorization: Bearer para estas rotas. Segredos de integração são cifrados no banco e somente o estado configured volta para o frontend.

O player não usa a sessão humana. O inventário básico de TV existe para organização e cotas; pareamento, credencial, manifesto, heartbeat e reprodução serão implementados na ME-04.
