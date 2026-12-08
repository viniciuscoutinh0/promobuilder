# Glossário

Termos do domínio do PromoBuilder. Use estes nomes em código, issues, testes e docs.

- **Agente (de código)**: o `CodeAgent` que lê e escreve arquivos do projeto a partir do chat. Não confundir com agentes de desenvolvimento (Claude Code) que trabalham neste repo.
- **Projeto**: um app gerado. Tem repositório Git próprio, membros, versões e banco SQLite.
- **Versão**: commit do projeto registrado na plataforma, com origem (`template`, `chat`, `autofix`, `manual`, `visual`, `spec`, `restore`) e status de build.
- **Build**: execução no builder que transforma uma versão em `dist` de preview e publicado. Falha de build inclui checks falhos (fatia 8).
- **Check**: verificação automática do código do projeto: `tsc`, `vitest` ou `oxlint`. O `tsc` também roda no build; os três rodam no checker.
- **Checker**: container isolado (`builder_checker`) que roda os checks, porque os testes executam código do app.
- **Gate**: conjunto de checks que precisa passar para o build ter sucesso.
- **`run_checks`**: tool do agente que roda os checks sobre o estado atual, sem criar versão.
- **Auto-fix**: geração automática (erro de build) ou por botão (erro de runtime) que tenta corrigir uma versão falha. Até 2 tentativas.
- **Skill** (na interface, **Habilidade**): pacote de instruções do agente. A **skill da plataforma** fica em `resources/agent-skills/{nome}/SKILL.md` e é carregada sob demanda com `load_skill`. Não confundir com skills do Claude Code em `.claude/skills/`.
- **Skill do catálogo**: skill cadastrada por um admin no painel Admin → Habilidades (`agent_skills`), com `SKILL.md` e referências opcionais, visível a todos ou a grupos (ADR 0008).
- **Ativar no projeto**: ligar uma skill do catálogo num projeto; o agente vê nome e descrição e carrega o corpo quando for relevante.
- **Etiqueta de skill**: skill escolhida para uma mensagem no composer; o corpo entra naquele pedido (`messages.skills`).
- **Design system (DS)**: tokens `@promofarma/design-tokens`, aplicados ao template via snapshot.
- **`DESIGN.md`**: arquivo na raiz de um projeto com as decisões visuais locais dele. Não confundir com `docs/design.md`, o design da plataforma.
- **Eval**: caso fixo (prompt e critérios) rodado com o agente real para medir qualidade. Comando `promobuilder:eval`.
- **Feedback**: voto 👍/👎 de um usuário numa resposta do agente, com motivo e comentário opcionais.
- **Project knowledge**: texto do dono do projeto (`projects.knowledge`) injetado no system prompt.
- **Entrevista**: rodadas de perguntas do agente antes de construir, no modo Planejar ou quando o pedido está vago (fatia 9).
- **Modo Planejar**: modo do pedido em que o agente entrevista e escreve o rascunho de spec, sem escrever código.
- **Rodada**: até 4 perguntas de múltipla escolha enviadas juntas pela tool `ask_questions`.
- **`SPEC.md`**: arquivo na raiz de um projeto com a spec funcional que saiu da entrevista. Não confundir com `DESIGN.md` (decisões visuais) nem com `docs/design.md` (design da plataforma).
- **Rascunho de spec**: o `SPEC.md` escrito no modo Planejar, guardado na resposta até ser aprovado, descartado ou substituído (ADR 0006).
- **Resposta cancelada**: resposta do agente interrompida pelo botão Parar; não cria versão nem entra no histórico do agente (fatia 12).
- **Arquivo do projeto**: arquivo enviado pela pessoa (Excel, Word, PowerPoint, PDF, imagem), guardado fora do git em `project_files`, com o texto extraído para o agente (fatia 13). Não confundir com os arquivos do código do app no workspace.
- **Nakano** (plural **nakanos**): crédito que a pessoa gasta com o agente; 1 nakano = 1.000 tokens. Cada pessoa tem um saldo, e cada movimento (saldo inicial, ajuste do admin, resposta do agente) fica no extrato (ADR 0010). Substitui a antiga cota diária de tokens.
- **Convite**: projeto compartilhado com um e-mail da empresa que ainda não entrou no PromoBuilder (`project_invitations`). A pessoa recebe um e-mail e vira membro, com o papel do convite, no primeiro login (ADR 0011).
- **E-mails do app**: recurso que o dono liga no projeto para o app mandar e-mails transacionais pelo gateway, só para domínios permitidos e só a partir de templates (ADR 0012). Não confundir com os e-mails da própria plataforma (convites, compartilhamento, avisos).
- **Template de e-mail**: par `emails/<nome>.html` e `emails/<nome>.json` no repo do projeto, com o assunto e as variáveis. É congelado na versão pelo build; o app só escolhe o template e passa as variáveis.
- **Provedor de e-mail**: conta de envio (SMTP, Resend ou SES) cadastrada pelo admin. Um só fica ativo para a empresa toda.
- **Envio**: um e-mail aceito pelo gateway, com destinatários, template e status (`queued`, `sent`, `failed`, `canceled`). O log guarda só os metadados, nunca o corpo.
- **Perfil**: setor, cargo, local e e-mail do gestor direto de uma pessoa, copiados do Entra a cada login e entregues aos apps por `pb.user.me()` (ADR 0013).
- **Papel do app**: nome que um app declara no `app.config.json` (como `aprovador`) para dar a algumas pessoas mais acesso às tabelas dele. Não confundir com o papel do membro do projeto (dono, editor, viewer), que vale no PromoBuilder e não dentro do app.
- **Admin do app**: papel embutido em todo app; quem o tem atribui e revoga os papéis do app. O dono do projeto sempre o tem.
- **Atribuição**: um papel do app dado a um e-mail da empresa ou a um grupo, num ambiente (preview ou produção), com escopo opcional.
- **Escopo**: valores presos a uma atribuição (como `{ setor: "Compras" }`) que limitam as linhas que o papel alcança.
