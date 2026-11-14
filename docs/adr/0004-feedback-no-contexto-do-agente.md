# 0004. Feedback 👎 por projeto entra no contexto do agente; curadoria global é manual

Data: 2026-11-14. Status: aceita.

## Contexto

Usuários avaliam respostas do agente com 👍/👎. O feedback serve para medir qualidade e para o agente não repetir erros. Injetar feedback de todos os projetos em todos os prompts deixaria o gosto ou o erro de um usuário contaminar todos. Além disso, o comentário é texto livre e pode tentar instruir o agente.

## Decisão

- Por projeto (automático): os últimos 5 👎 do projeto, com motivo e comentário, entram no system prompt como problemas já reportados. O texto passa por `QuotedBlock::neutralize` e é tratado como dado. 👍 não entra.
- Global (manual): admin vê os 👎 recorrentes na tela admin e transforma em regra de skill. Nunca automático.
- Um voto por usuário por mensagem, alterável. Só quem edita o projeto vota.

## Consequências

- O prompt cresce um pouco nos projetos com 👎.
- Melhorias globais dependem de alguém revisar a tela admin.
- 👎 podem virar casos de eval por curadoria manual.
