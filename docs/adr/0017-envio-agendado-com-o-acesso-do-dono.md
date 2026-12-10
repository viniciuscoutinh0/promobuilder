# 0017. A entrega agendada roda com o acesso do dono do agendamento

Data: 2026-12-09. Status: aceita.

## Contexto

Um agendamento manda o deck exportado por e-mail para várias pessoas. Os dados de um deck podem depender de quem olha (papéis, escopos). Gerar um arquivo por destinatário com o acesso de cada um multiplicaria o custo e o tempo de cada entrega e complicaria falhas parciais.

## Decisão

- Cada entrega gera um arquivo só, com o acesso do dono do agendamento, e todos os destinatários recebem o mesmo arquivo.
- Só pode ser destinatário quem já tem acesso ao deck publicado, e a tela de agendamento avisa que todos recebem os dados como o dono os vê.
- O deck não tem tabelas `per-user`, então o conteúdo depende só dos papéis e escopos do dono.
- Sempre a versão publicada. Uma falha que pode passar tenta de novo uma vez depois de 10 minutos; se falhar outra vez, ou se não passa com o tempo, quem ainda não recebeu não recebe, o dono é avisado e o histórico marca a falha.

## Consequências

- O dono responde pelo que é enviado: o que ele pode ver chega a todos os destinatários.
- Se o dono perder acesso aos dados ou sair da empresa, as entregas falham até alguém assumir o agendamento.
- Um arquivo por destinatário, com o acesso de cada um, fica para quando houver um caso real.
