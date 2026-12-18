# 0025. Apresentação feita a partir de um app, lendo o app com o acesso de quem vê

Data: 2026-12-18. Status: aceita. Abre a exceção que o ADR 0013 deixou para "dados compartilhados entre apps".

## Contexto

Um deck só lia dados da empresa, valores fixos ou uma planilha importada para as próprias tabelas. Os dados que um app junta (pedidos, respostas, aprovações) ficam no SQLite do app, e a única forma de pôr esses números num deck era exportar e importar uma planilha, congelando os dados. O app tem regras por tabela e papéis com escopo (ADR 0013): um deck que lesse o app com o acesso do dono mostraria a todos que veem o deck as linhas que só o dono vê.

## Decisão

- **Origem fixa.** O card de um app ganha o menu "⋯" com "Criar apresentação a partir deste app", para quem cria projetos e edita o app (dono ou editor). Ele abre a tela "Novo" já em Apresentação, com a etiqueta "Dados do app ...". O deck guarda o app em `projects.source_app_id`, fixo como o tipo (ADR 0014). Um deck lê um app só; um app não lê outro.
- **Só leitura, pelo gateway do deck.** `/_api/source-app/tables/{tabela}` (lista e uma linha) e `/_api/source-app/queries/{consulta}`, nos hosts do preview e do deck publicado. No SDK, `pb.sourceApp.table(...).list/get` e `pb.sourceApp.query(...)`. Não há rota de escrita.
- **Com o acesso de quem vê o deck.** A cada chamada o gateway confere se a pessoa abre o app publicado (`openApp`) e troca o contexto do deck pelo do app: a versão publicada, o banco de produção, as regras das tabelas e os papéis e escopos que essa pessoa tem no app. Cada pessoa vê no deck o que veria abrindo o app; uma tabela `per-user` dá só as linhas dela. Quem não abre o app recebe 403 no slide, com códigos próprios (`source_app_no_access`, `source_app_not_published`) que o deck traduz numa frase em português que diz o que fazer. O preview do deck também lê a produção do app, porque o app de origem é a fonte real.
- **Exportação e agendamento.** O exportador lê com o token de quem pediu (ADR 0016), e a entrega agendada com o do dono do agendamento (ADR 0017), pelas mesmas regras.
- **Visitante anônimo de um deck público** recebe 403 `sign_in_required`: o app de origem não é dele.
- **Agente.** O brief do deck lista as tabelas (colunas e regra) e as consultas da versão publicada do app, sem linhas nem contagens, só quando quem mandou o pedido abre o app. Um editor do deck sem acesso ao app recebe só o nome dele: a estrutura também diz algo dos dados (uma coluna `motivo_demissao`). Se o app não está publicado, o brief diz isso e pede valores de exemplo.

## Consequências

- O deck nunca mostra mais do que o app mostra à mesma pessoa, sem regra nova de acesso. Em troca, decks de quem não abre o app ficam com slides de erro: o dono do deck precisa abrir o app a quem vai ver o deck.
- Um deck agendado manda a todos os destinatários o que o dono do agendamento vê no app (ADR 0017).
- Mudar o que o deck lê exige publicar o app: o deck só lê a versão publicada. Uma consulta que some do app quebra o slide que a usa; o build do deck não confere os nomes do app.
- Apagar o app tira a origem do deck (`nullOnDelete`); as rotas passam a responder 404.
