# TV Indoor Admin

Painel React + TypeScript + Vite + Tailwind para matriz e clientes. A autoridade de autenticação, escopo e permissão permanece na API; o frontend apenas orienta a navegação e esconde ações não permitidas.

## Desenvolvimento

    npm ci
    cp .env.example .env
    npm test
    npm run build
    npm run dev

O proxy de desenvolvimento aponta /api e /sanctum para a API. Em produção, sirva o painel e a API sob a mesma origem ou configure um proxy seguro; não habilite CORS wildcard com cookies.

## Cobertura atual

Login/logout, recuperação/troca de senha por API, shell responsivo, perfil, crop de avatar, TOTP com QR/códigos de recuperação, usuários, papéis/permissões, carteira de atendimento, parâmetros, auditoria, cadastro comercial, cobrança, mídia, publicidade, TVs e BI. Homologação de navegador, gateway, storage e dispositivos físicos segue o runbook da ME-06.
