# 0016. Exportação no servidor, com token curto no gateway

Data: 2026-12-09. Status: aceita.

## Contexto

O `.pptx` e o PDF precisam sair tanto do botão de baixar quanto das entregas agendadas, que roda sem ninguém com o navegador aberto. Os dados do deck vêm do gateway, que só aceita quem fez login. O builder não tem rede nem segredos e não pode ganhar acesso aos dados.

## Decisão

- Um serviço novo no compose (Node, pptxgenjs e Chromium) gera o `.pptx` e o PDF a partir do `deck.ts` da versão publicada. O botão de baixar e as entregas agendadas usam o mesmo serviço.
- O serviço busca os dados pelo gateway com um token aleatório que a plataforma emite e guarda no cache só pelo hash, preso a projeto, versão e pessoa, válido pelo tempo de uma exportação. O gateway aplica as regras de acesso dessa pessoa como se ela estivesse no app.
- O serviço não recebe credencial do banco nem segredo da plataforma.
- Cada exportação é um job na fila, com limite de 110 s. O arquivo fica guardado 5 minutos por versão e pessoa.

## Consequências

- Um gerador só, e a exportação fica registrada em nome de quem pediu.
- O gateway ganha uma segunda forma de autenticação, que precisa do mesmo cuidado do cookie: escopo mínimo, validade curta e uso só pelo exportador.
- Mais um serviço com Chromium para manter e limitar em CPU e memória.
- O mesmo serviço tira a foto do preview para a miniatura do projeto (`POST /screenshot`), com um token próprio que só abre os arquivos de um build do preview. O gateway recusa esse token, então a foto sai sem dados.
