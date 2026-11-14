# 0002. Checks (`tsc`, `vitest`, `oxlint`) como gate de build e como tool do agente

Data: 2026-11-14. Status: aceita.

## Contexto

O builder roda só `vite build`. Erro de tipo não falha o build e quebra em runtime. O agente não executa nada, então não consegue seguir TDD nem verificar a própria mudança. O auto-fix considera sucesso apenas "o build passou".

## Decisão

- O builder roda os checks antes do `vite build`, em fases:
  - Fatia 8a: `tsc --noEmit`, para todos os projetos.
  - Fatia 8f: `vitest` e erros do `oxlint` (warnings não). Só para projetos criados no template novo.
- Qualquer check falho é falha de build e dispara o auto-fix com o log da etapa que falhou. `MAX_ATTEMPTS` continua 2.
- O agente ganha a tool `run_checks`, que grava o estado atual numa ref temporária e chama `/check` no builder. Assim faz o ciclo vermelho, verde e refatorar dentro de uma geração.
- O gate existe mesmo com a tool: se o agente pular `run_checks`, nada vermelho vira versão funcional.
- `strict: true` só no template novo.

## Consequências

- Builds mais lentos: `tsc` e `vitest` somam tempo dentro do limite do builder.
- Projetos existentes com erro de tipo latente passam a falhar no próximo build e entram no auto-fix.
- O agente pode tentar passar o gate apagando ou pulando testes. A skill `testing` proíbe isso e os evals medem violações.
