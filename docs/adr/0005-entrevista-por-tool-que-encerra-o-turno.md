# 0005. Entrevista por uma tool que encerra o turno

Data: 2026-12-01. Status: aceita.

## Contexto

O agente precisa fazer rodadas de perguntas de múltipla escolha e esperar as respostas da pessoa antes de seguir (fatia 9). O `laravel/ai` só pausa um agente por aprovação de tool (`Approvable`):
- a resposta é aprovar, rejeitar ou editar os argumentos da chamada, não um formulário;
- para retomar, o histórico precisa trazer a última mensagem do assistente com as chamadas de tool;
- o estado pausado só é guardado pelo `DatabaseConversationStore`.

O PromoBuilder guarda o próprio histórico, só com o texto das mensagens, e o `CodeAgent` não usa o store do `laravel/ai`. Saída estruturada também não serve, porque não funciona com streaming.

## Decisão

- Tool `ask_questions(questions)`. Ela valida a rodada e grava as perguntas na mensagem de resposta (`messages.questions`). Depois de chamada, o agente para: a resposta termina e a geração fica concluída.
- As respostas voltam como um pedido novo, `MessageKind::Answers`, com as escolhas em `messages.answers` e um texto ("Pergunta → resposta") para o histórico, que continua só texto.
- O fluxo de envio, fila, streaming e versão não muda. Um pedido de respostas é um pedido como outro qualquer.

## Consequências

- Nenhuma dependência do formato de pausa do `laravel/ai`, que ainda muda entre versões.
- O agente não guarda estado entre rodadas além do histórico de texto. A skill `planning` manda reler as respostas anteriores do histórico, e o teto de rodadas conta as mensagens de perguntas do projeto.
- Cada rodada é uma geração nova e reenvia o contexto. O cache do provedor cobre a maior parte disso (87% no eval de 2026-12-01).
