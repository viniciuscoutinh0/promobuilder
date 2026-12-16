# 0022. Rotinas declarativas, congeladas na versão, com o acesso do dono

Data: 2026-12-15. Status: aceita.

## Contexto

Um app só age quando alguém o abre. Pedidos comuns precisam de um horário: "toda segunda, mande para compras os produtos com estoque baixo", "todo dia, guarde o estoque do dia numa tabela", "toda manhã, marque como atrasados os pedidos vencidos". O app é React estático, sem backend nem processo que rode sozinho. O agendador da plataforma já existe, mas só os decks o usam (ADR 0017).

## Decisão

- **No repo, pelo agente.** Cada rotina é um arquivo `routines/<nome>.json`, como os templates de e-mail (ADR 0012). O builder devolve a pasta com o build. A plataforma confere cada rotina contra as tabelas, as consultas de `db/queries` e os templates de `emails/` do mesmo build, recusa a inválida como erro de código e congela as demais na versão (`versions.routines`). Os dados da empresa que uma rotina lê passam pela mesma conferência de aprovação do código dos decks.
- **Declarativa, sem código.** Uma rotina lê uma fonte (tabela do app, consulta do app, dataset ou consulta nomeada da empresa), até 500 linhas. Uma leitura com mais linhas falha a execução, em vez de cortar: cortar daria contagem errada, CSV incompleto e gravações pela metade. `where` e `params` só aceitam valores fixos, de um valor por parâmetro: um placeholder ali seria comparado como texto. Com `runWhen: "rows"` (padrão), as ações rodam só quando a leitura achou linhas. As ações, até 5, rodam em ordem:
  - `email`: um e-mail por execução, por um template do app, com as linhas num CSV opcional (`attachRows`). Os templates não têm laço, então o CSV é o jeito de listar as linhas.
  - `insert`: uma linha numa tabela do app para cada linha lida.
  - `update`: muda cada linha lida, só na tabela lida, pelo id.
  - Valores aceitam `{{count}}`, `{{today}}`, `{{now}}` e, em `insert` e `update`, `{{row.<coluna>}}`.
  Rodar código do app num navegador sem tela ficou de fora: pesa mais e abre outra superfície de segurança.
- **Com o acesso do dono, na versão publicada.** Só o dono liga e desliga uma rotina (Mais → Rotinas), e só uma que a versão publicada tem. Ela roda como o dono, pelos mesmos caminhos do gateway: as regras das tabelas, os limites e os domínios de e-mail valem como se o dono usasse o app. Publicar, voltar versão ou despublicar move cada rotina ligada para o horário da versão publicada, ou a pausa enquanto essa versão não a tiver.
- **Preview para testar.** O dono e os editores rodam uma rotina no preview ("Executar no preview"), na última versão buildada, no banco do preview e com o próprio acesso. Os e-mails vão só para quem rodou, como todo e-mail do preview. Essa execução também vai pela fila, e a tela mostra o resultado quando ela termina.
- **Horário.** Todo dia, toda semana ou todo mês, num horário de Brasília (`ScheduleData`, o mesmo dos decks). Nada mais frequente que diário.
- **Execução.** O comando `promobuilder:run-routines` roda a cada minuto, marca a próxima execução numa transação com trava e enfileira um job por rotina na fila `routines`, servida pelo worker das exportações: uma rotina das 8h não espera a resposta de um agente. O job não é refeito: uma rotina que gravou linhas antes de falhar gravaria de novo. Toda execução fica em `routine_runs`, com as linhas lidas e o motivo da falha. Uma falha agendada avisa o dono por e-mail, no máximo uma vez por dia (em Brasília) por rotina. As execuções ficam 90 dias. O e-mail de uma rotina conta no limite diário do app, mas não no limite por minuto, que é para cliques de pessoas.

## Consequências

- O dono responde pelo que a rotina lê e manda, como no agendamento de decks. Se ele perder acesso aos dados, as execuções falham até o acesso voltar.
- Uma execução que falha no meio guarda o que já gravou. A skill do agente pede rotinas que possam rodar duas vezes (marcar uma coluna e filtrar por ela).
- Mudar uma rotina exige publicar de novo.
- Uma lista de linhas no corpo do e-mail, ações por linha em e-mail e horários de hora em hora ficam para quando houver um caso real.
- Os erros da execução ficam em inglês, como os do build, porque servem também ao agente.
