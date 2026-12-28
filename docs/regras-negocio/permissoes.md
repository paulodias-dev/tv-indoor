# Matriz inicial de permissões

Referência inicial editável (RN-I05–I10). A = acesso total de matriz, E = concedido por padrão dentro do escopo, C = possível concessão dentro da autoridade, N = não disponível para o ator. Operador cliente inicia com ações operacionais liberadas explicitamente (não presumir todas); matriz pode reduzir autonomia. A matriz controla a concessão de direitos aos clientes.
| Capacidade/chave proposta | Admin geral | Operador matriz | Admin cliente | Operador cliente |
|---|---|---|---|---|
| dashboard.view / alert.view | A | E | E | C |
| clients.view/create/update/activate/disable/delete | A | C | N | N |
| clients.assign | A | C | N | N |
| billing_profile.view/update | A | C | C | C |
| units / points.view/create/update/disable/delete | A | E | E | C |
| users.view/create/update/activate/disable/delete | A | C | E | C |
| roles.view/create/update/assign / access_hours.manage | A | C | E | C |
| profile.update / avatar.update / own_2fa.manage | A | E | E | E |
| brand.global.manage | A | C | N | N |
| brand.client.manage | A | E | E | C |
| plans.view/create/update/duplicate/disable | A | C | N | N |
| subscriptions.view/manage/migrate | A | C | visualização própria C | visualização própria C |
| invoices.view/pay | A | C | E | C |
| invoices.manage / payments.reconcile | A | C | N | N |
| integrations.configure / settings.global.manage | A | C | N | N |
| ads.view/create/update/preview/publish | A | E | E | C |
| ads.pause/play/reorder/archive/delete | A | E | E | C |
| fallback.manage | A | C | N | N |
| media.view/upload/replace/archive/restore | A | E | E | C |
| media.download / media.backup | A | C | E | C |
| media.delete_permanently | A | C | C | C |
| storage.global.view | A | C | N | N |
| tv.view/create/update/pair/revoke/disable/delete | A | E | E | C |
| tv.play/pause/reorder/sync | A | E | E | C |
| tv.monitor / playback.view | A | E | E | C |
| reports.view/export | A | C | E | C |
| audit.view/export / retention.manage | A | C | consulta própria C / retenção N | consulta própria C / retenção N |

Chaves ilustram ações granulares: implementar uma chave por ação, não string com barra. Operador da matriz não recebe financeiro/global por padrão. Capacidade global só pode ser concedida por administrador e ao papel de matriz elegível; cliente jamais atravessa fronteira. Para cliente livre/atribuído, aplicar RN-I07; administrar papéis não implica conceder superadmin. Operador pode receber só tv.pause/play/reorder, com tv.view mínimo explicitamente concedido. Verificação de horário em todas as operações protegidas, incluindo exportação/download/filas. Revisar matriz concreta e seeders na ME-01; auditar cenários negativos.
