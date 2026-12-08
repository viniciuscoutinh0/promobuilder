# 0013. Papéis e regras de acesso dentro dos apps

Data: 2026-12-08. Status: aceita.

## Contexto

Os apps gerados só conhecem três regras por tabela (`per-user`, `shared`, `read-only`), e o servidor só sabe quem criou cada linha (`owner_id`). Um fluxo de aprovação comum, como "o solicitante vê os pedidos dele, o TI vê todos e só o TI muda o status", não cabe em nenhuma delas. Sem ajuda da plataforma, o agente esconde a tela no front com um `if` no e-mail, e o banco continua aceitando a escrita de qualquer um.

Pessoas diferentes vão criar muitos apps, cada um com permissões próprias. Tirar o login da plataforma e deixar cada app ter o seu daria essa liberdade, mas cada app passaria a guardar senha e sessão, perderia o desligamento pelo Entra e deixaria o servidor sem saber quem pede dados da casa ou manda e-mail.

## Decisão

A plataforma diz quem a pessoa é; o app diz o que cada um pode; o gateway aplica. Nada na plataforma é específico de um app.

- **Login continua na plataforma (Entra).** Nenhum app tem login próprio.
- **Perfil.** A cada login, a plataforma guarda do Microsoft Graph `department`, `jobTitle`, `officeLocation` e o e-mail do gestor direto (`/me/manager`), com a permissão `User.Read` que o login já usa. Vazio no Entra vira `null`. `pb.user.me()` devolve o perfil, visível a qualquer app que a pessoa abrir.
- **Papéis declarados pelo app.** O `app.config.json` ganha `roles` (nome em minúsculas, sem espaço, e uma descrição). Todo app tem também o papel embutido `admin`, que não é declarado. Um papel que sai da config tem as atribuições guardadas e inativas; se voltar, elas voltam a valer.
- **Atribuições no banco da plataforma, nunca no SQLite do app**, senão o app poderia se dar papéis escrevendo no próprio banco.
  - Separadas por ambiente: atribuir no preview não vale em produção.
  - O titular é um e-mail dos domínios da empresa (vale mesmo antes do primeiro login da pessoa) ou um grupo do admin, pelo id (renomear o grupo não quebra).
  - O dono do projeto é sempre `admin` nos dois ambientes. O admin da plataforma não ganha papel nenhum automaticamente.
  - Cada atribuição guarda quem atribuiu e quando.
- **`pb.roles`.** `list()`, `assign(titular, papel, escopo?)`, `revoke(...)` e `groups()`. Só quem tem `admin` no app atribui ou revoga; os outros recebem 403. `pb.user.me()` devolve `roles`, contando os vindos por grupo. Ter papel não dá acesso ao app (isso continua sendo o "Acesso ao app" do projeto); quando o titular não pode abrir o app, a resposta avisa com `canOpen: false`.
- **Regras por tabela, aplicadas no gateway.** O gateway aplica as regras nas operações da tabela e nas views temporárias das queries, os mesmos pontos onde já filtra `owner_id`.
  - `managedBy` numa tabela `per-user`: quem tem o papel (um declarado ou o `admin`) lê e altera todas as linhas, mas não apaga nem cria em nome de outro.
  - `managerColumns`: só quem tem o papel escreve nessas colunas, também ao criar a linha (as outras pessoas ficam com o valor padrão da migration). Mandar um valor diferente do atual sem o papel dá 403; repetir o valor que já está lá (um formulário que reenvia a linha inteira) não é escrita e passa.
  - Em tabela `shared`, `managerColumns` só reserva colunas, porque todos já leem e escrevem todas as linhas.
  - Entradas de `managedBy` com condição: `match` compara uma coluna da linha com `user.<campo>` (perfil) ou `scope.<campo>` (escopo da atribuição). É JSON fixo, sem linguagem de expressão. Uma entrada só com `match`, sem papel, atende "o gestor direto aprova" (`{"match": {"gestor_email": "user.email"}}`). Uma pessoa pode ter o mesmo papel com vários escopos.
  - Ninguém gerencia por condição as próprias linhas: quem preenche o `gestor_email` com o próprio e-mail não aprova o que pediu. As colunas lidas pelo `match` são gravadas ao criar a linha e só quem gerencia a tabela inteira as muda depois, para ninguém mover uma linha para dentro ou para fora do alcance de um gestor. A comparação ignora maiúsculas.
  - Em tabela `shared` gerenciada, só quem criou a linha ou quem gerencia a tabela inteira a apaga, para ninguém apagar uma decisão que não podia tomar.
  - `viewedBy`, só em tabelas `per-user`, aceita as mesmas entradas de `managedBy`: quem bate lê as linhas e não altera nenhuma (quem só acompanha, como o TI num fluxo aprovado pelo gestor). As colunas do `match` dele também ficam congeladas depois de criada a linha.
- **Rastro.** Nas tabelas com `managedBy`, a coluna `updated_by INTEGER` é obrigatória (o build recusa sem ela) e é a plataforma que a preenche com quem alterou a linha; o app não escreve nela. Nas outras tabelas, `updated_by` é uma coluna comum do app: a plataforma não mexe, para não sobrescrever o que um app que já existe guarda nela.
- **Saída de emergência.** Em Mais → Papéis, o dono do projeto vê e muda as atribuições de cada ambiente sem depender da tela do app.
- **Agente.** Uma skill `permissions`, sempre disponível, ensina papéis, regras e a tela de permissões do app. O front pode esconder telas pelo `me.roles`, mas a segurança vem das regras.
- **Fases.** 0: perfil. 1: papéis, atribuições, `managedBy` e `managerColumns` em `per-user`, `updated_by`, Mais → Papéis, skill e eval. 2: `managerColumns` em `shared`. 3: `match`, entradas sem papel, escopo, `viewedBy` e eval.

## Consequências

- Um app de aprovação fica num app só, com duas visões, sem segundo app nem dados compartilhados entre apps (que ficam para quando houver caso real).
- As regras com `match` só funcionam se os valores baterem exatamente: o app deve gravar o setor vindo do perfil ou de uma lista fixa, nunca de texto livre.
- O perfil vale a partir do próximo login: uma mudança no Entra não chega antes disso, e o perfil é tão bom quanto o cadastro do Entra.
- Cada leitura e escrita do gateway resolve os papéis da pessoa (diretos e por grupo) antes de aplicar as regras.
- Só as tabelas gerenciadas guardam quem alterou a linha.
