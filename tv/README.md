# Player TV Indoor

Player React + TypeScript + Vite independente do admin. Abre a URL na Smart TV, solicita código de pareamento sem usuário/senha, aguarda aprovação da matriz, salva somente a credencial exclusiva da TV e consulta o manifesto próprio. Reproduz imagens/vídeos/áudio, mantém loop, recebe play/pausa/sincronização, envia heartbeat/eventos deduplicados e usa Cache Storage apenas para pré-carregar mídia enquanto a autorização temporária permanece válida.

Node 22.18+ na linha 22 ou Node 24+ (testado Node 24.24.0, npm 11.21.3).
```sh
npm ci
npm test
npm run build
npm run dev
```
Porta 5174. A API do player usa credencial opaca em `Authorization: Bearer`, nunca a sessão humana. O código público é válido por uma hora e uso único após aprovação; o segredo de polling fica somente na sessão do navegador até a credencial ser recebida. O preload é limitado tecnicamente a 32 MB por ciclo e não amplia a autorização: a janela offline efetiva continua `0` até a DEC-028 ser aprovada. Compatibilidade de Smart TVs, autoplay, codecs, áudio, fullscreen, cache e navegação ainda dependem de homologação física na ME-06.
