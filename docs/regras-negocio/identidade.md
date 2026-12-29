# Identidade, acesso e segurança

| ID | Regra e comportamento |
|---|---|
| RN-I01 | Login de usuário humano distinto do pareamento da TV. Identidade individual; e-mail normalizado e único; status ativo necessário. Não expor se um e-mail existe em fluxo público. Senha armazenada com hash forte do framework, nunca reversível. |
| RN-I02 | Recuperar senha por e-mail com token de uso único e validade; troca autenticada exige senha atual; revogar sessões pertinentes após redefinição/troca, nunca incluir senha no log. Mensagens pt-BR e rate limit. |
| RN-I03 | Perfil permite alterar dados próprios e foto; crop proporcional antes de enviar, prévia, cancelamento, validação real de tipo/tamanho no servidor, reencode/compressão Intervention Image, remover metadados desnecessários; substituir arquivo sem deixar órfão. |
| RN-I04 | TOTP opcional para administradores; QR/segredo acessível só ao dono autenticado durante configuração, habilitar após código válido, códigos de recuperação de uso único, protegidos em repouso; desafio antes de estabelecer sessão completa. Desativação exige reautenticação; auditar configuração e tentativas, não guardar segredo no log. |
| RN-I05 | Administrador geral tem acesso total a todos os clientes e configurações; papéis iniciais operador matriz, admin cliente e operador cliente editáveis. Proteger a última conta administrativa de perda de acesso (diretriz técnica). |
| RN-I06 | Autorização combina identidade ativa, ação permitida, escopo de cliente, horário e restrições do negócio/plano. Sem regra explícita, negar. O frontend mostra/oculta ações, API continua responsável. |
| RN-I07 | Operador matriz: cliente sem atribuição específica é livre a operadores com permissão; cliente atribuído é acessível somente aos usuários autorizados e admin geral. Remover atribuição volta ao modo livre de forma explícita. Não confundir com cliente cujo responsável foi desativado: reatribuição administrada e auditada. |
| RN-I08 | Usuário do cliente só atua no ambiente autorizado. Não recebe privilégios da matriz, nem pelo ID da rota, filtros, exportações, widgets, links de arquivo, fila, buscas ou endpoints de TV. Validar propriedade server-side antes de mutar; negação uniforme sem enumerar dados de outro cliente. |
| RN-I09 | Delegação: não conceder ação, escopo, janela de acesso ou nível superior ao próprio, nem promover a administrador geral por papel editável. Administrador geral é exceção autorizada. Mudanças de papel/escopo/horário valem inclusive sessões abertas. |
| RN-I10 | Restrições de acesso por dias/horário configuráveis. Avaliar no servidor usando timezone definido e UTC persistido. Tratar janela cruzando meia-noite, feriados não presumidos, usuário sem janela não restrito se autorizado. Definir UI e timezone na implantação. |
| RN-I11 | Ativar, desativar e excluir são ações diferentes. Desativar bloqueia novos acessos e invalida credenciais pertinentes; exclusão não apaga autor do histórico. Mudanças sensíveis exigem confirmação e registro. |
| RN-I12 | Auditoria: ator/escopo, evento, entidade, timestamp, resultado, alterações relevantes redigidas, correlação; acesso e falhas, permissões, reatribuições, login/logout, operações destrutivas. IP e identificadores apenas conforme finalidade e política de retenção. Sem senha, tokens, dados integrais de cartão ou segredo TOTP. |
| RN-I13 | Credenciais de integrações criptografadas, não devolvidas ao navegador após gravar (mascaradas), alteração com permissão específica e histórico sem valor, chave de bootstrap no ambiente/secret store. |
| RN-I14 | Rate limit de login, reset, 2FA e TV; HTTPS; CORS restrito; headers de segurança; revogação e rotação; validação de entrada; não adotar JWT sem validar biblioteca compatível e mecanismo de revogação. |
| RN-I15 | Seeders repetíveis de papéis/permissões/configurações e dados de teste separados; nenhuma senha padrão em produção. Setup inicial de admin via comando seguro ou processo explícito. |

## Fluxos de exceção
Falha de credencial: retorno genérico; falha de 2FA: não entregar sessão administrativa; usuário suspenso: negar mesmo com token válido; acesso fora da janela: negar ação e explicar restrição ao próprio usuário; falha de e-mail: fila com retries e estado operacional, sem permitir reset sem token. Testar IDOR, elevação de privilégios, troca de cliente, mudança de permissão em sessão aberta, brute force e recuperação.

## Observação
JWT foi proposta técnica, não regra aprovada. A escolha de biblioteca, refresh, revogação, cookies/proteção CSRF e armazenamento de sessão será registrada como ADR antes de implementar.
