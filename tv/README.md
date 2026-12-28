# Player TV Indoor

Fundação React + TypeScript + Vite independente do admin. Tela de preparação, sem código falso, música, anúncios, credenciais ou pareamento funcional. Detecta proporção da viewport para layout inicial; depois do pareamento, orientação de dispositivo configurada pelo servidor prevalece. Não publicar como player pronto.

Node 22.18+ na linha 22 ou Node 24+ (testado Node 24.24.0, npm 11.21.3).
```sh
npm ci
npm test
npm run build
npm run dev
```
Porta 5174. Teste unitário de orientação horizontal/vertical. Build atual com target padrão Vite; suporte a navegadores de Smart TV, autoplay, codecs, navegação e cache não homologado. Definir alvos e ajustes na ME-04/06 com aparelhos reais. Não compartilhar token humano nem dependências administrativas.
