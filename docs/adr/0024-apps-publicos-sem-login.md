# 0024. Apps publicados abertos sem login

Data: 2026-12-18. Status: aceita. Complementa o ADR 0013, que manteve o login na plataforma para todo app.

## Contexto

Todo app publicado exige login: o nginx pergunta ao Laravel (`/__pb/check`) e quem não tem sessão no host do app vai para a plataforma e para o Entra. Isso impede apps em que quem usa não deve ser identificado, como uma pesquisa de clima anônima, uma caixa de sugestões ou um canal de denúncia, e apps abertos em telas sem conta, como um painel na TV de uma loja ou um totem. Uma pesquisa respondida com login grava `owner_id` em cada resposta, então não é anônima para o servidor, mesmo que a tela não mostre o nome.

## Decisão

- **Terceiro valor do acesso.** `AppAccess::Public`, "Qualquer pessoa, sem login", ao lado de "Toda a empresa" e "Pessoas e grupos escolhidos", na mesma tela e na mesma ação de "Acesso ao app". Quem já muda o acesso (o dono) liga sozinho, sem aviso nem aprovação do admin.
- **Só a produção, só a rede interna.** Vale para apps e apresentações, só no host publicado. A prévia continua exigindo login de membro. Os apps continuam em `*.apps.<domínio>` interno: "sem login" é qualquer pessoa na rede da empresa, não a internet.
- **Anônimo até clicar "Entrar".** `/__pb/check` deixa passar quem não tem sessão. A plataforma nunca identifica ninguém sozinha, nem quem está logado no Builder. `pb.auth.signIn()` leva ao login normal e volta para a mesma rota; quem entra tem tudo o que tem hoje.
- **"Sair" volta a ser anônimo.** `pb.auth.signOut()` faz `POST /__pb/logout`: a sessão do host acaba e o cookie é apagado; o login na plataforma continua, então "Entrar" é imediato. Exige o header `X-PromoBuilder`, como o gateway: outro site, ou um app vizinho (mesmo site, então o cookie `lax` vai junto), não desloga ninguém. Vale também no preview.
- **Sessões derrubadas ao abrir.** Ao mudar o acesso para `Public`, as sessões do host daquele app caem, para que ninguém continue identificado sem ter clicado "Entrar" depois da mudança.
- **Para quem pode abrir, `Public` vale como `Company`.** As consultas de público e papéis tratam os dois igual (`canOpen: true` para todos).
- **O que o anônimo faz no gateway:**
  - `/me` devolve `null`. No SDK, `pb.user.current()` devolve `null` e `pb.user.me()` lança `sign_in_required`: o builder sobrescreve o SDK em todo build, e um `me()` que pudesse ser nulo quebraria o typecheck dos apps que já existem.
  - Dados da casa: só fontes Livres e Globais. Fonte com aprovação dá 403, porque o admin a julgou sensível e o dono a recebeu como pessoa (ADR 0020).
  - Tabela `per-user`: a lista é vazia e ele só cria linhas, com `owner_id` nulo. Não altera nem apaga. Quem gerencia a tabela (`managedBy`) vê essas linhas como as de qualquer outra pessoa.
  - Tabela `shared`: lê e escreve como quem tem login. `managerColumns` dá 403, porque ele não tem papel. Em tabela `shared` gerenciada, não apaga (só o criador da linha ou quem gerencia a tabela inteira apaga).
  - `updated_by` fica nulo. A plataforma não grava IP.
  - E-mails, papéis e downloads de apresentação dão 403.
  - O limite de requisições já cai para o IP quando não há cookie.
- **Análises.** Visitas anônimas contam por um cookie aleatório do host do app, que não identifica ninguém nem se liga às linhas gravadas, e aparecem à parte das pessoas.
- **Rotinas não mudam.** Continuam rodando com o acesso do dono (ADR 0022).
- **Agente.** Recebe o acesso do projeto no contexto. A skill `permissions` ganha uma seção de app público:
  - tratar `pb.user.current()` nulo;
  - guardar respostas anônimas em `per-user` com `managedBy`;
  - mostrar "Entrar" na tela de quem gerencia;
  - não pedir nome nem e-mail num formulário anônimo;
  - não mostrar o resultado de um grupo com poucas respostas.

## Consequências

- Um app de coleta anônima com leitura restrita fica num app só: qualquer pessoa responde sem entrar, e quem tem o papel entra e vê tudo. A segurança vem da regra da tabela, não da tela escondida.
- A plataforma garante só que a resposta de quem não entrou não está ligada à pessoa. Não impede reidentificação pelo conteúdo (um grupo de duas pessoas, um campo de texto com o nome): isso é do desenho do app.
- Um app público com tabela `shared` aceita escrita de qualquer pessoa na rede. O dono escolheu isso ao abrir o app, e o limite por IP é a única barreira.
- Um app que lê fonte com aprovação quebra para quem não entra, até a pessoa entrar ou o admin tornar a fonte livre.
- `app_access` já é texto, então o acesso novo não pede migração. Só as Análises pedem: `app_page_views.user_id` fica opcional e ganha `visitor`, e `app_daily_analytics` ganha `anonymous`.
