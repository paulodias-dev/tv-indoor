# Requisitos de produto e experiência

## Objetivo
Plataforma SaaS de TV Indoor independente, rápida, prática e econômica. Gerenciar de dezenas a milhares de clientes e distribuir publicidade própria a pontos comerciais, com o mínimo de telas, etapas e complexidade operacional. Caso exemplar: um supermercado tem açougue, padaria e hortifrúti; cada setor recebe anúncios pertinentes. A matriz pode operar em nome do cliente; o próprio cliente pode ter autonomia total ou parcial.

## Atores e ambientes
| Ator | Objetivo | Limite |
|---|---|---|
| Administrador geral | Gerenciar toda a plataforma, finanças, clientes, equipes, mídia, TVs, BI e regras | Controle total, auditoria obrigatória |
| Operador matriz | Atender clientes livres ou atribuídos à sua equipe/conta; operar mídias/TVs | Ação, cliente, horário e delegação autorizados |
| Administrador cliente | Administrar empresa, unidades, equipe, identidade, anúncios, TVs e relatórios | Somente próprio cliente e direitos concedidos pela matriz |
| Operador cliente | Executar tarefas específicas (ex.: play/pausa/ordem) | Somente próprio cliente e permissões |
| TV pareada | Buscar e reproduzir programação do próprio ponto | Credencial exclusiva, sem acesso ao painel |
| Pessoa no local | Abrir navegador, informar código, eventualmente permitir áudio | Sem necessidade de digitar senha administrativa |

## Jornadas essenciais
- Matriz: autenticar -> BI -> clicar em alerta -> lista filtrada -> resolver ou contatar cliente. Acesso rápido a cadastro, publicidades, monitoramento e financeiro.
- Atendimento: criar cadastro básico -> complementar dados fiscais/cobrança -> contratar plano -> configurar unidade/ponto -> emitir link curto de pareamento -> confirmar código -> publicar conteúdo. Não exigir logo/endereço na primeira etapa.
- Cliente: autenticar -> visualizar próprio painel -> cadastrar ou escolher mídia -> título/categoria/duração/validade -> selecionar pontos ou TVs -> prévia horizontal/vertical -> publicar -> monitorar. Pode alterar sequência, pausa e play, mídia e identidade conforme permissões.
- TV remota: pessoa recebe instrução/link, digita no navegador usando controle -> mostra código -> matriz recebe aviso -> confere verbalmente -> vincula cliente/ponto -> reprodução automática quando autorizada. QR é alternativa para o celular do operador; não pressupor câmera na TV.
- Cobrança: fatura com link e Pix/checkout -> e-mails configuráveis -> tolerância -> fallback institucional silencioso após suspensão -> webhook comprovado -> retorno automático.
- Economia: filtrar mídia sem uso por período e cliente -> seleção múltipla -> pacote exportado -> administrador confere HD físico -> exclusão explícita do S3 e derivados com auditoria.

## Experiência e navegação
Dashboard é BI acionável, não decorativo. Menus propostos: Painel, Clientes, Publicidades, Mídias, TVs/Monitoramento, Financeiro, Usuários/Permissões, Parâmetros e Configurações, Auditoria. Cliente recebe subconjunto conforme capacidade; nenhum menu substitui autorização da API. Widgets funcionam como atalhos com contexto e filtros preservados. Listas paginadas, busca, filtros, estados claros, feedback, ações em lote e confirmações proporcionalmente ao risco. Mobile-first no painel; desktop adequado à operação diária. Player legível à distância, tela inteira quando suportada, foco e navegação por controle, nenhum dado de cobrança exposto; duas orientações reais. Não prometer suporte a toda Smart TV antes de teste.

## MVP e exclusões
Inclui três aplicações no monorepo, autenticação completa, BI, cobrança integrada, mídia, player, controle operacional, segurança e gestão de custo. Não inclui rádio indoor, marketplace público, edição avançada, criação de música de terceiros, publicidade de terceiros/segmentação algorítmica, microserviços, transcodificação 4K, apps nativos por fabricante ou gestão de agências intermediárias. Adotar música apenas disponibilizada pelo cliente/matriz com direitos de uso; não compor/reconstruir conteúdo protegido por padrão.
## Indicadores de sucesso a homologar
Tempo para cadastrar/publicar e parear por usuário leigo; recuperação ao reconectar; continuidade de loop; ausência de vazamento entre clientes; aderência de cobrança; custo por GB e por TV; capacidade de identificar TVs não utilizadas sem navegar por cada cliente. Metas quantitativas de desempenho/custo serão calibradas com ambiente e piloto reais.
