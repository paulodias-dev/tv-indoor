# TV Indoor API

API Laravel 13 do monorepo. Esta primeira entrega implementa a fundação de identidade e acesso do painel: sessão humana stateful, CSRF via Sanctum, Fortify, recuperação/troca de senha, TOTP opcional, perfil/avatar, papéis editáveis, permissões por ação, escopo matriz/cliente, atribuição, janelas de acesso, auditoria e parâmetros seguros.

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
    php artisan serve

O comando indoor:admin solicita senha sem valor padrão. DemoSeeder só aceita local/testing e exige DEMO_PASSWORD; nunca usar dados demo em produção.

## Testes e qualidade

    vendor/bin/pint --test
    vendor/bin/phpunit
    php artisan route:list --json

A suíte usa SQLite em memória para feedback rápido. Isso não substitui o gate MySQL: constraints, collation, índices, transações e concorrência precisam ser executados com MySQL de homologação antes de marcar a ME-01 como verificada.

## Segurança

O painel não usa JWT. Login/logout e 2FA são endpoints Fortify sob /api/v1/auth; as rotas protegidas usam cookie de sessão web, e mutações exigem o cookie/token CSRF Sanctum. Não enviar Authorization: Bearer para estas rotas. Segredos de integração são cifrados no banco e somente o estado configured volta para o frontend.

O player não usa a sessão humana. Pareamento, credencial e manifesto serão implementados na ME-04.
