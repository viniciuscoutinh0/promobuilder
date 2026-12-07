# 0010. Nakanos no lugar da cota diária de tokens

Data: 2026-12-07. Status: aceita.

## Contexto

Cada pessoa tinha uma cota diária de tokens (`users.daily_token_limit`, padrão `PROMOBUILDER_DAILY_TOKEN_LIMIT`), somada por dia em `token_usages`. A pessoa só sabia que a cota existia quando era bloqueada. A cota zerava todo dia, então não dava para dar mais uso a alguém para um projeto grande sem subir o limite de todos os dias.

## Decisão

- O crédito do agente se chama **nakano** (plural nakanos). Cada pessoa tem um saldo em `users.nakanos`.
- Todo movimento fica em `nakano_transactions`: pessoa, quantidade (positiva entra, negativa sai), tipo (saldo inicial, ajuste do admin, resposta do agente), a resposta que gastou, o admin que ajustou e o motivo. O saldo e o movimento mudam na mesma transação, então o saldo é sempre a soma dos movimentos.
- **1 nakano = 1.000 tokens**, input mais output (o cache lido entra no input, sem desconto), arredondado para cima por resposta. A taxa é fixa no código (`ChargeAnswer`), igual para qualquer modelo; o preço em US$ dos modelos (ADR 0009) não entra.
- A resposta é cobrada de quem fez o pedido quando termina: concluída, com erro ou parada. Um autofix cobra de quem fez o pedido que gerou o erro.
- Um pedido novo (mensagem, build da spec, projeto novo, autofix) precisa de saldo acima de zero. A resposta em andamento nunca é cortada, então o saldo pode ficar negativo.
- O saldo inicial de quem entra pela primeira vez fica no banco (`nakano_settings`, uma linha só), editado em Admin → Nakanos. Começa em 2.000, o equivalente a um dia da cota antiga. A migration deu esse saldo a todas as pessoas que já existiam.
- O admin adiciona ou remove nakanos de uma pessoa em Admin → Usuários, com motivo opcional. Não há recarga automática.
- A conta das evals recebe um ajuste até 1 bilhão antes de cada execução, para nunca travar uma rodada.

## Consequências

- Mudar a taxa muda o valor de todo saldo já dado. Faça isso só com um novo ADR e, se preciso, um ajuste nos saldos.
- Respostas anteriores à migration não têm cobrança registrada: a análise dos chats mostra nakanos só a partir dela.
- Sem recarga automática, alguém precisa repor os saldos. Uma recarga mensal pode vir depois, como mais um tipo de movimento.
- A pessoa vê o saldo no menu; ele abre um modal com o saldo e os últimos movimentos, então o bloqueio deixa de ser surpresa.
