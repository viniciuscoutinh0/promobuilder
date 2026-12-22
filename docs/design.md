# Design: construtor de apps no estilo Lovable

Plataforma interna da Promofarma que gera aplicações React a partir de conversa com IA, com preview, versões, editor de código, Visual Edits, publicação e backend integrado aos sistemas da casa.

Objetivo de negócio: tirar os usuários do Lovable e integrar os apps gerados aos sistemas internos.

Este documento registra as decisões tomadas na sessão de design (Q1–Q30). Implementação só começa após revisão.

## Contexto e público

- Uso interno. Sem cadastro público, sem billing.
- Plataforma construída neste repositório (Laravel 13, Livewire 4, Flux Pro, Tailwind 4, Pest 5, Redis, Docker na convenção `deploy-app`, SQLite em produção, num arquivo em modo WAL). Prefixo de serviço e nome técnico: `promobuilder` (pasta no servidor, serviços e imagem `ghcr.io/promofarma-web/promobuilder`).
- Nome da plataforma (`APP_NAME`): **Builder**.

## Decisões

### Apps gerados

- **Stack:** React, com template idêntico ao do Lovable: Vite + React + TypeScript + Tailwind + shadcn/ui + react-router + TanStack Query. Versões fixas, template mantido neste repo.
- **Dependências npm:** só pacotes de uma allowlist (template + lista curada, ex.: recharts, date-fns, zod, react-hook-form). Ampliar a lista é decisão de admin.
- **Importação:** projetos existentes do Lovable entram via URL Git ou ZIP. Chamadas ao Supabase são reescritas pela IA para o SDK da plataforma.

### IA

- **SDK:** `laravel/ai` (v1.4+), provedor **OpenAI direto**. Troca de provedor (ex.: Azure OpenAI, já suportado pelo pacote) fica para depois, se necessário.
- **Modelos** (configuráveis por `.env`):
  - `gpt-6.1-sol`: geração e edição de código.
  - `gpt-6-astra`: primeiro prompt do projeto e segunda tentativa de auto-fix.
  - `gpt-6-luna`: tarefas baratas (título, resumo de histórico, classificação de prompt).
  - Fallback para outro modelo em `ProviderOverloadedException`.
- **Agente:** tools `list_files`, `read_file`, `write_file`, `delete_file`. Definir `#[MaxSteps]` explícito (25–50) e `#[Timeout]` acima de 60 s. O `timeout` do job precisa ser maior que a execução completa.
- **Memória:** tabela própria `messages`. O contexto é montado manualmente com `withMessages()`: árvore de arquivos, arquivos relevantes e últimas N mensagens. O trait `RemembersConversations` não é usado. Tool results com conteúdo de arquivo ficam fora do histórico persistido e do broadcast.
- **Execução:** job na fila Redis. Uma geração por vez por projeto, com lock no Redis.
- **Streaming:** Laravel Reverb + Echo. O job faz broadcast dos eventos (texto, tool call, build pronto, auto-fix) e o componente Livewire escuta com `#[On('echo-private:project.{id}')]`. Novo serviço `builder_reverb` no compose.
- **Nakanos:** crédito por pessoa, 1 nakano a cada 1.000 tokens, cobrado de quem pediu ao fim de cada resposta. Sem saldo, não há pedido novo; o admin ajusta saldos e o saldo inicial (ADR 0010). Substituiu a cota diária de tokens.

### Código, build e preview

- **Armazenamento:** um repositório Git por projeto, em volume. Cada mudança (IA, editor, Visual Edits) vira um commit. O banco guarda o SHA de cada versão.
- **Build:** container `builder_builder` manda o `tsc --noEmit` (com o `tsconfig.app.json` do projeto) para o checker e roda o `vite build` a cada versão, com cache compartilhado de `node_modules`. Isolamento:
  - sem secrets da plataforma e sem acesso ao banco;
  - rede só para o registry npm, ou sem rede, usando o cache;
  - limites de recursos (ex.: 2 CPU, 2 GB, 120 s);
  - recebe o diretório do commit e devolve `dist` + log.
  - Vite dev server com HMR fica como evolução futura.
- **Preview:** servido em `{id}.preview.<domínio>`, origem separada da plataforma. Iframe com sandbox. O acesso exige login (mesmo fluxo dos apps publicados) e é restrito aos membros do projeto.
- **Versões:** histórico com restauração. Restaurar cria uma nova versão a partir do commit escolhido.

### Editor, auto-fix e Visual Edits

- **Editor de código:** Monaco. Salvar gera o commit "edição manual", dispara rebuild e cria nova versão. A próxima mensagem do chat é avisada dos arquivos editados à mão.
- **Auto-fix:**
  - Erro de build: automático, até 2 tentativas, a segunda com `gpt-6-astra`.
  - Erro de runtime: capturado no iframe via `postMessage`, mostrado com o botão "Corrigir". Não roda sozinho.
  - A fatia 8 amplia o que conta como falha de build (`tsc`, testes, lint). Ver "Qualidade do agente".
- **Visual Edits:**
  - Plugin Vite marca cada elemento JSX com `data-src="arquivo:linha:coluna"`, só no build de preview.
  - Texto e classes Tailwind são editados direto no AST (script Node com recast no builder), sem LLM.
  - Outras mudanças viram prompt para a IA, com o elemento selecionado como contexto.
  - Implementação (fatia 5):
    - O builder gera dois builds por versão: o preview (`builds/{id}/{versão}`, com `data-src`, o repórter de erros e o seletor de elementos) e o publicado (`builds/{id}/live/{versão}`, sem nada disso). O host do app publicado serve só o segundo. Versões buildadas antes da fatia 5 não têm build publicado: rebuildar antes de publicar.
    - Os componentes de `src/components/ui/` não recebem `data-src`: o clique aponta para o lugar que usa o componente.
    - O builder expõe `/visual/inspect` e `/visual/apply`. Eles recebem o conteúdo do arquivo e devolvem a descrição ou o arquivo novo, sem tocar em disco; a plataforma grava e commita.
    - Texto só é editável quando é o único filho estático do elemento. Classes só quando `className` é um literal (ou não existe). O resto vai para a IA.
    - A edição fica presa à versão em que o elemento foi escolhido. Se o código mudou desde então, a plataforma pede para escolher de novo.
    - O seletor no iframe informa a versão do build do preview. A plataforma recusa escolhas feitas num preview de outra versão e confere de novo, sob o lock do projeto, se o arquivo mudou durante a chamada ao builder.
    - O seletor no iframe só aceita mensagens da origem da plataforma e só envia para ela. Isso não é fronteira de confiança: o código do app gerado roda no mesmo iframe e pode imitar o seletor. O efeito fica limitado a abrir o painel; aplicar exige clique do usuário.
    - Os dois builds de uma versão dividem o mesmo limite de tempo. Se só o build publicado falhar, a versão inteira fica com build falho.

### Qualidade do agente (fatia 8)

Objetivo: o agente gera código consistente com o design system da Promofarma, testado, com auto-fix confiável e qualidade medida. Decisões da sessão de grilling de 2026-11-14. ADRs 0001–0004.

Estado de partida: o builder roda só `vite build`, então erro de tipo não falha o build. O agente não executa nada (só as 4 tools de arquivo). As regras do agente estão todas no Blade `resources/views/ai/code-agent.blade.php`. O template não tem runner de testes. Não existe medição de qualidade.

- **8a. Gate `tsc`:**
  - O `tsc --noEmit` roda no checker antes do `vite build`, nunca no builder: lá ele seguiria imports para os workspaces de outros projetos e mostraria o que leu nos erros de tipo. Erro de tipo é falha de build e dispara o auto-fix existente.
  - `strict: true` só no template, para projetos novos. Projetos existentes passam pelo gate sem `strict`.
- **8b. Evals:**
  - Comando `php artisan promobuilder:eval`, com casos em `tests/evals/*.yaml`. Cada caso parte de um template limpo e roda o agente real (LLM pago).
  - Mede: build ok, `tsc` ok, testes passam, tentativas de auto-fix, cores fora do design system (hex, paleta Tailwind, `bg-white`/`text-black` no código do app), tokens e tempo. Saída em JSON, comparável entre execuções.
  - Desde 2026-12-01 mede também passos do modelo, chamadas de tool, tokens de entrada por passo e tokens servidos do cache do provedor, gravados em cada resposta (`messages.steps`, `tool_calls`, `cached_input_tokens`). Cada passo reenvia o contexto inteiro. Esses números decidem se vale juntar operações num passo só (ideia do "code mode").
  - Baseline (2026-11-14, `storage/app/evals/20261114-170300.json`): 13/13 casos, 100% de builds de primeira, 0 auto-fix, 1540 cores fora do DS, 1,2M tokens.
  - Após 8d (`20261114-173045.json`): 13/13 casos, 0 cores fora do DS, 87,5% de builds de primeira (2 erros de tipo de `z.coerce.number()`, corrigidos pelo auto-fix; a skill `forms` foi corrigida depois), 1,3M tokens, 15% mais rápido.
  - Após 8e (`20261114-181547.json`): 11/13 casos, 100% de builds de primeira, 0 cores fora do DS, 15 arquivos de teste, checks finais ok em 13/13. As 2 falhas não vieram do agente: o caso 07 quebrou no `json_encode` de saída com UTF-8 cortado (corrigido em `run_checks`) e o caso 13 parou por falta de créditos na OpenAI.
  - Após 8f, amostra de 3 casos (`20261201-134308.json`: 02, 03, 07): 3/3, builds de primeira, 0 testes enfraquecidos, 32 passos, 2,31 chamadas de tool por passo, 87% da entrada servida do cache, ~20k tokens de entrada por passo, cerca de US$ 0,46. Como o modelo já agrupa as tools em cada passo, uma tool `write_files` em lote não compensa.
  - Após 8f, todos os casos (`20261201-143634.json`): 13/13, 100% de builds de primeira, 0 auto-fix, 0 erros de tipo, 0 cores fora do DS, 23 arquivos de teste (eram 15 após 8e), 0 testes enfraquecidos, checks finais ok em 13/13. 180 passos, 1,97 chamadas de tool por passo, 87% da entrada servida do cache, 3,05M tokens de entrada, 143k de saída, cerca de US$ 2,50. O gate da 8f não falhou nenhum build nesta rodada.
  - Execução manual, nunca em CI. Casos rascunhados a partir de prompts reais e pedidos típicos (CRUD, dashboard de vendas, formulário, uso de dataset), revisados pelo dono.
  - Baseline medido logo após a 8a. Repetir após 8d, 8e e 8f.
- **8c. Feedback:**
  - Botões 👍/👎 em cada resposta do agente. 👎 abre motivos (`não funcionou`, `não fez o que pedi`, `visual ruim`, `outro`) e comentário opcional.
  - Tabela `message_feedback` (message, user, rating, reason, comment, version). Um voto por usuário por mensagem, alterável. Só quem edita o projeto vota.
  - Tela admin com a lista de 👎 e link para projeto e versão. Restrita a admin da plataforma.
  - Os últimos 5 👎 do projeto entram no system prompt como problemas já reportados, neutralizados com `QuotedBlock`. 👍 não entra.
  - 👎 recorrentes viram regra de skill por curadoria manual, nunca automática.
- **8d. Skills e design system:**
  - Skills em `resources/agent-skills/{nome}/SKILL.md`, com frontmatter `name` e `description`. O system prompt lista nome e descrição; a tool `load_skill(name)` devolve o corpo. Mantidas pela plataforma, sem edição pelo usuário.
  - Skills iniciais: `design-system`, `sqlite-data`, `company-datasets`, `forms`, `crud-page`, `testing`. As regras longas do Blade migram para elas.
  - Design system: tokens `@promofarma/design-tokens` (artefato "Design System" da Promofarma). Snapshot do `tokens.json` commitado no repo. O comando `php artisan promobuilder:sync-design-tokens` gera o CSS do template.
  - Mapeamento para shadcn: `--primary` = `marca`, `--primary-foreground` = `sobre-fill`, superfícies, `ink`, `line`, perigo, foco, `radius` e as três pilhas de fonte (Geist para texto e títulos, Geist Mono; antes IBM Plex Sans, Space Grotesk e IBM Plex Mono). Todos os tokens viram variáveis `--pf-*` e cores Tailwind com prefixo `pf-` (`bg-pf-marca`, `text-pf-ink-2`, `border-pf-green-line`). O prefixo evita colisão: `muted` do DS é cor de texto, `--muted` do shadcn é fundo. `src/design-tokens.css` é gerado e protegido contra escrita.
  - A skill `design-system` ensina as três classes de cor do DS (texto, preenchimento fixo, par que inverte) e proíbe hex solto.
  - Tema por `data-tema="escuro|claro"` via `@custom-variant dark`, com script anti-flash no `index.html`. Apps nascem claros e não seguem o sistema; o tema escuro só entra se a pessoa pedir, sempre com o `ThemeToggle` (`src/components/ui/theme-toggle.tsx`, estado em `src/lib/theme.ts`).
  - O DS não define escala tipográfica: usa-se a do Tailwind até o time de design definir uma.
  - Marca: `icone.png` é o favicon. `wordmark.png` e `wordmark-branco.png` ficam em `public/brand/`, escolhidos pelo fundo, sem filtro.
  - Revisão de 2026-12-08 (snapshot `version: 2`): fontes Geist e Geist Mono, raios 8px (card, modal), 6px (controle), 4px (item pequeno) e pílula 9999px. Cada degrau `rounded-*` do Tailwind aponta para um token, sem multiplicador. Os arquivos da marca no template saem da arte de `public/brand/` da plataforma, na cor `marca` (#E3001B), não no rosa de destaque da plataforma. As cores não mudaram. Tabelas e cards de dados usam o componente `Inset` do template: uma moldura fina `bg-muted` com raio concêntrico ao do painel branco que faz o papel do card. O painel empilha, separadas por linha, uma seção com título e busca, a `Table` de ponta a ponta (a primeira e a última coluna alinham com o conteúdo das seções, sem linhas entre as linhas da tabela) e uma seção com totais e paginação. `Card` fica para formulários e estados vazios. Revisão de harmonia (2026-12-08, snapshot `version: 3`): tokens `blue-texto`, `teal-texto`, `rosa-texto` e `marrom-texto` para texto pequeno sobre o fundo tingido (as cores base ficam abaixo de 4.5:1 no claro); sombras do Tailwind apontam para as sombras dos tokens; movimento com a escala da plataforma (150ms, ease-out forte, `prefers-reduced-motion`); botão primário escurece com `marca-strong` e cede ao toque; seleção, cursor, scrollbar e números tabulares pelos tokens; textos padrão dos componentes em pt-BR; ícones seguem lucide de traço. Vale só para projetos novos.
  - `DESIGN.md` na raiz do app guarda só decisões locais (layout, densidade, ícone). O agente cria no primeiro prompt e só muda por pedido de estilo.
- **8e. TDD:**
  - Template ganha `vitest`, `@testing-library/react`, `@testing-library/user-event`, `@testing-library/jest-dom` e `jsdom`. Testes em `src/**/*.test.ts(x)`. Config do vitest fixa da plataforma (`vitest.platform.config.mjs`), bloqueada para o usuário.
  - Fake do SDK: `src/lib/promobuilder-fake.ts` (arquivo da plataforma, protegido e substituído no build, como o SDK). `installFakePb()` troca o `fetch` por uma API em memória, então os testes usam o SDK real.
  - **Container checker** (`builder_checker`, ADR 0002): os testes executam código do app, então não rodam no builder, que enxerga os workspaces e os builds de todos os projetos. O builder exporta o commit e manda um tar para o checker, que roda `tsc`, `vitest` e `oxlint` (só erros) e devolve cada etapa. O checker não tem volumes, tem raiz read-only, tmpfs, limites de CPU, memória e processos, e só a rede interna `checks`, compartilhada com o builder. Nunca a rede `builder`, onde o php-fpm é alcançável. Um projeto por vez. Ao fim de cada check, o checker mata todos os outros processos do seu usuário (um filho `detached` sai do grupo do teste) e esvazia o `/tmp`; roda sob um init (`init: true`) que sobrevive a isso.
  - O builder exige `BUILDER_TOKEN` em toda chamada, para que código de teste não dispare builds de outros projetos.
  - Tool `run_checks`: grava o estado atual como commit fora de qualquer branch (índice temporário e `commit-tree`) e chama `/check` no builder. Saída das etapas que falharam, truncada em 4000 caracteres. O vitest roda com o reporter `dot` (desde 2026-12-01): a saída traz só as falhas e o resumo, sem uma linha por teste aprovado. Check típico: ~3 s. `MaxSteps` subiu de 40 para 60.
  - Teste primeiro para lógica, dados, hooks, schemas e regras de negócio. Mudança só visual ou de texto não exige teste. A regra vive na skill `testing`, sem enforcement mecânico.
- **8f. Gates e runtime:**
  - Falha de build: `tsc`, `vitest`, erros do `oxlint` (warnings não) ou `vite build`. O log da etapa que falhou vai para o auto-fix. `MAX_ATTEMPTS` continua 2.
  - Proibido apagar teste, usar `.skip` ou enfraquecer asserção para passar, salvo pedido de mudança de comportamento. Evals medem violações.
  - Auto-fix de runtime continua manual, mas ganha contador e limite de 2 tentativas. O repórter também captura erros de error boundary do React.
  - Implementação: `projects.template_version` (2 = template com `vitest`, `Project::CHECKED_TEMPLATE_VERSION`). O `/build` recebe `checks: true` para esses projetos e manda o projeto ao checker antes do `vite build`, com orçamento próprio (`timeouts.checkMs` em `.docker/builder/contract.json`), esperando se o checker estiver ocupado. O log começa com `Checks failed (etapas).`. Checker ocupado ou fora do ar gera `Checks could not run:`, que não dispara auto-fix. O timeout HTTP do build (260 s) deriva de `timeouts.buildMs` no mesmo contrato.
  - O "Corrigir" de erro do preview grava a mensagem com `kind = runtime_fix` e a tentativa. Duas seguidas sem outro pedido no meio bloqueiam a terceira, com aviso para descrever o problema no chat.
  - Erros pegos por error boundary chegam ao repórter porque o React 19 os loga com `console.error(error)`: o repórter intercepta `console.error` com um `Error`. Um `console.error(err)` do próprio app também aparece no aviso, que tem "Ignorar".
  - Evals ganham `test_tampering`: arquivo de teste apagado, `.skip`/`.only`/`.todo`/`xit` adicionados e `expect(` removidos, por versão do agente comparada à anterior (`TestTamperingQuery`).
- **Projetos existentes:** recebem só o gate `tsc`, sem `strict`, também no checker (`/check?only=typecheck`). Os gates de `vitest` e `oxlint` valem só para projetos criados no template novo, marcados por versão do template no projeto. Arquivos dos projetos existentes não são sobrescritos. O `vitest` fica disponível neles porque o builder usa o `node_modules` do template. Erro de tipo latente num projeto existente falha o próximo build e entra no auto-fix.

### Entrevista e spec (fatia 9)

Objetivo: antes de gerar código, o agente entrevista quem pede o app em rodadas de perguntas de múltipla escolha, como a skill de grilling, e grava o resultado como `SPEC.md` do projeto. Decisões da sessão de 2026-12-01. ADR 0005.

- **Quando:**
  - Switch "Planejar" no campo de mensagem. Vem ligado no primeiro pedido de projeto novo e desligado nos demais. Pode ser ligado em qualquer pedido, de qualquer projeto.
  - Fora do modo Planejar, o agente pode fazer no máximo 1 rodada de perguntas por pedido, quando o pedido está vago, e depois constrói.
- **Quem entrevista:** o mesmo `CodeAgent`, com o mesmo modelo de código (`gpt-6.1-sol`) e a skill `planning`, que ensina a montar a árvore de decisões, a fronteira de perguntas e a recomendar uma opção. A configuração de modelo por agente fica para uma tela de admin futura.
- **Mecanismo:** tool `ask_questions(questions)`. Ela valida a rodada, grava as perguntas na mensagem de resposta (`messages.questions`, JSON) e encerra o turno. As respostas voltam como um pedido novo, `MessageKind::Answers`, com as respostas em `messages.answers` (JSON) e um texto para o histórico do agente. Não usa a pausa por aprovação de tool do `laravel/ai` (ADR 0005).
- **Rodada:**
  - Até 4 perguntas. A interface mostra uma pergunta por vez (Step 1…4), com Anterior, Próximo e Enviar no último step.
  - Cada pergunta é de escolha única ou múltipla, com 2 a 4 opções (título e descrição) e sempre "Outro" com texto livre.
  - A opção recomendada pelo agente leva o selo "Recomendado", sem vir pré-marcada: a pessoa lê e decide. Próximo só libera com uma escolha ou com o "Outro" preenchido.
  - Teto de 5 rodadas no modo Planejar. Ao atingir o teto, o agente vai para o resumo.
- **Depois de enviada:** a rodada fica só leitura e colapsa num cartão "Respostas" (pergunta → escolha). Mensagem digitada no campo com uma rodada aberta vale como resposta livre e fecha a rodada.
- **Saídas:**
  - "Pular e gerar agora" em qualquer rodada. O agente assume as recomendações do que falta e registra em "Decisões assumidas".
  - No fim, o agente grava o `SPEC.md` e mostra um cartão de resumo com "Editar" (modal com o markdown) e "Gerar app".
  - O `SPEC.md` gravado vira uma versão própria ("Spec do app"), com build, restaurável.
  - "Gerar app" envia um pedido normal ("Construa o app seguindo o SPEC.md") com o modo Planejar desligado.
- **Modo Planejar não escreve código:** `write_file` e `delete_file` só aceitam o `SPEC.md`, e `run_checks` fica fora.
- **`SPEC.md`:** na raiz do app, em pt-BR, com as seções Objetivo, Quem usa e acesso, Telas e fluxos, Dados (tabelas do app e dados da empresa), Regras de negócio, Fora do escopo e Decisões assumidas. Entra no system prompt como o `DESIGN.md`. O agente atualiza a spec quando um pedido muda escopo ou regra; mudança só visual não mexe nela.
- **Dados da empresa:** as opções oferecem só datasets e queries aprovados para o projeto, mais "Preciso de outro dado". Essa escolha entra na spec como pedido de acesso pendente, e a tela usa dados de exemplo até a aprovação.
- **Permissão:** só quem edita o projeto responde, pula, edita a spec e gera o app. Quem só visualiza vê tudo em modo leitura.
- **Eval:** um caso com modo Planejar em que o eval responde escolhendo as opções recomendadas. Mede rodadas, perguntas, se o `SPEC.md` tem as seções e se o app final passa.
  - Caso `14-planejar-trocas` (2026-12-01, `20261201-154044.json`): passou com 4 rodadas, 16 perguntas, `SPEC.md` com as 7 seções, builds de primeira, 4 arquivos de teste, cerca de US$ 0,65. A primeira execução falhou: a entrevista recomendou permissão por loja e perfil, que a plataforma não tem, e o "Gerar app" respondeu com uma pergunta em vez de construir. A skill `planning` passou a listar o que a plataforma constrói, e construir a partir do `SPEC.md` nunca pergunta.

### Movimento e ícones (fatia 10)

Objetivo: a interface do Builder mostra o que o agente está fazendo e muda de estado sem cortes secos. As transições vêm das skills `transitions-dev` e `libraries-dev`, adaptadas para Livewire, Alpine e Flux. Decisões da sessão de 2026-12-01.

- **Alvo:** só a interface do Builder. Os apps gerados não mudam nesta fatia.
- **Sem React no Builder:** as libraries do `libraries-dev` são componentes React. Delas vêm só as regras de uso e dois efeitos leves, recriados em CSS e Alpine, sem pacote npm e sem copiar código:
  - indicador de "pensando": o "Matrix dot loader" do `transitions-dev`, no lugar do spinner;
  - Border beam: uma luz que percorre a borda do campo de mensagem enquanto o agente gera.
- **Regra de espera** (do `libraries-dev`): nenhum efeito antes de 2 s. O indicador de pensando aparece a partir de 2 s e o Border beam a partir de 3 s, por `animation-delay`. Ações rápidas (restaurar versão, salvar) ficam sem efeito. O texto da atividade ("Lendo X…") aparece na hora: é informação, não efeito. Na resposta do agente, os pontos e o brilho também aparecem na hora, porque a resposta é sempre uma espera longa; nos outros lugares esperam os 2 s.
- **Tokens:** `resources/css/transitions.css`, importado no `app.css`, com a escala de movimento (`--duration-*`, `--ease-*`, `--distance-*`, `--scale-*`, `--blur-*`) e só os snippets usados. As cores de tema escuro ficam em `.dark`, o seletor do Flux.
- **Flux intacto:** dropdown, modal, toast e switch do Flux mantêm a animação própria. As classes `t-*` entram só no nosso markup.
- **Pontos:**
  - Status do agente: o texto da atividade com shimmer e troca suave a cada atividade ("Lendo X", "Editando Y") (thinking states).
  - Resposta em streaming: só o trecho novo de cada broadcast aparece com leve desfoque. O texto já mostrado fica parado.
  - Mensagens novas: entrada com subida e desfoque (texts reveal), só para mensagens que chegam durante a sessão. O histórico abre parado.
  - Questionário: os passos deslizam (page side-by-side) e a marcação das opções desenha o traço (checkbox check). O Próximo continua desabilitado sem resposta; sem tremor.
  - Preview: skeleton só enquanto o projeto ainda não tem nenhum build pronto. Num rebuild, o preview atual continua visível com uma faixa de shimmer no topo, e o novo preview aparece com cross-blur. O preview usa dois iframes: a página nova carrega no escondido e cruza por cima da antiga quando está pronta.
- **Movimento reduzido:** todo snippet mantém o bloco `prefers-reduced-motion`. Um teste de navegador com `reducedMotion: 'reduce'` cobre os fluxos. Os pontos do indicador do agente continuam pulsando: é troca de cor, não movimento, e é o único sinal de que a resposta segue.
- **Ícones:** só `solid` e `mini`, nunca o `outline` padrão. `mini` em linha, em botões e em texto; `solid` em ícones grandes isolados. O `micro` que o Flux usa por padrão em botões pequenos é da família solid e fica. Os 👍/👎 ficam sempre `mini` e mostram o voto pela cor e pelo `aria-pressed`. Regra em `.ai/rules/views.md`.

### Layout inspirado no Lovable (fatia 11)

Objetivo: a estrutura de navegação segue a do Lovable, que as pessoas da Promofarma já conhecem (Jakob's Law), mantendo a marca Builder, o acento rosa e os componentes Flux. Decisões da sessão de 2026-12-01.

- **Sidebar** no lugar da barra do topo: marca, Novo, Pesquisar (Ctrl K, busca entre os projetos da pessoa), Projetos, "Recentes" com os 5 últimos projetos, seção "Admin" só para admins (Usuários, Grupos, Feedback, Conexões, Datasets, Queries, Acessos com o contador de pedidos) e perfil com Sair no rodapé. Recolhível no desktop e gaveta no celular.
- **Tela "Novo"** (`/new`, início para quem cria projetos): "Vamos criar algo, {nome}", um campo grande com o switch Planejar (ligado) e atalhos de sugestão que preenchem o campo. Enviar cria o projeto com um nome tirado do pedido, manda o pedido no modo Planejar e abre o projeto. O modal de nome e descrição sai. Fundo com gradiente discreto no acento rosa.
- **Projetos:** grade de cartões no mesmo formato do card de vídeo da trilha: a miniatura embutida num card elevado; abaixo, "Editado há X" e "Publicado" (ponto verde) numa linha, o nome e, depois de um divisor, quem trabalha no projeto (o dono primeiro, até 3 avatares e "+N" com os demais no tooltip) e o tipo (App ou Apresentação). Busca por nome e filtro "Todos / Meus / Compartilhados comigo". A miniatura é uma foto do app, tirada depois de cada build ok (issue #21): o exportador abre o preview pela porta interna 8081 com um token curto que só serve os arquivos daquele build. O gateway recusa esse token, então a foto sai sem dados, e nenhum membro vê no cartão o que não veria no app. Fica uma por projeto em `storage/app/private/thumbnails`, servida só a quem vê o projeto. Sem foto, o cartão mostra a inicial do projeto sobre uma cor derivada dele: projeto ainda sem build ok, build da versão mais nova com falha (a foto anterior é apagada) ou foto que não carrega no navegador. Se o exportador falhar, fica a foto anterior.
- **Tela do projeto:** a sidebar começa recolhida, sem mudar a preferência das outras telas. O chat tem o nome do projeto com um menu (projetos, renomear, dados da empresa, que abre a seção no Mais); Versões fica num ícone ao lado, por ser a ação mais usada do cabeçalho (revisão de UX de 2026-12-01). O canvas é um painel com cantos arredondados e margem. A barra do canvas tem Preview, Código e Arquivos como ícones à esquerda, mais o botão **Mais** (lista lateral com Habilidades, Dados da empresa, Banco e E-mails; `?tab=mais&section=<seção>` abre direto uma seção, ADR 0012), o endereço da página com recarregar e abrir em nova aba no meio, e Publicar à direita.

### Cancelar respostas e aprovar a spec (fatia 12)

Objetivo: a pessoa interrompe o agente e decide antes de a spec mudar o projeto. Decisões da sessão de 2026-12-02. ADR 0006.

- **Parar:** enquanto o agente trabalha, o botão de enviar vira "Parar". Só quem edita o projeto vê; qualquer editor para a geração de outro.
  - Pedido na fila: cancelado na hora; o job, quando roda, não faz nada.
  - Pedido rodando: para no próximo evento do streaming (a chamada de ferramenta em andamento termina). As edições sem commit são descartadas, nenhuma versão é criada. Os tokens dos passos já concluídos são cobrados em nakanos (um middleware do `CodeAgent` soma o uso de cada passo); só o passo em andamento no momento do Parar fica de fora. Um Parar que chega durante o commit desfaz o commit.
  - "Refazer o pedido" refaz no mesmo modo do pedido original: um pedido do modo Planejar volta no modo Planejar.
  - No chat, a resposta fica "Cancelada": o texto parcial acinzentado com um selo. Ela e o pedido que ficou sem resposta saem do histórico enviado ao agente.
  - Parar uma correção automática encerra a sequência; o aviso "Corrigir" do build que falhou continua.
- **Spec como rascunho** (ADR 0006): no modo Planejar o `SPEC.md` vira rascunho na resposta, sem commit. O cartão tem "Editar", "Descartar" e "Aprovar e gerar app". Uma nova mensagem no modo Planejar com um rascunho pendente o revisa; o anterior fica "substituído". Editar o rascunho fica bloqueado enquanto o agente trabalha (a revisão em andamento substituiria a edição). "Pular e gerar agora" numa rodada de revisão aprova o rascunho pendente antes de construir. Aprovar confere, sob a trava do projeto, que o rascunho ainda está pendente. Fora do modo Planejar o `SPEC.md` muda junto com o código, como antes.
- **Cancelar a entrevista:** o questionário ganha "Cancelar entrevista", que fecha a rodada sem construir nem gerar spec.
- **Eval:** o caso da entrevista aprova o rascunho no lugar do "Gerar app".

### Arquivos do projeto (fatia 13)

Objetivo: quem cria o app envia arquivos que o agente usa como referência, como dados do app ou como arquivos que o app mostra. Decisões da sessão de 2026-12-02. ADR 0007 (sem RAG).

- **Finalidades:** (a) um Excel vira tabela no banco do app; (b) Word, PowerPoint, PDF e imagens servem de referência para o agente construir; (c) imagens e PDFs que o app mostra ou deixa baixar. Um app que responde perguntas sobre documentos fica para depois (ADR 0007).
- **Onde enviar:** pelo **+** do campo de mensagem ("Anexar arquivo"), colando imagens com Ctrl+V no campo, ou no painel **Arquivos** do projeto (aba ao lado de Preview e Código), que lista, baixa e apaga. O anexo do chat também aparece no painel.
- **Tipos e limites:** `.xlsx`, `.xls`, `.csv`, `.docx`, `.pptx`, `.pdf`, `.png`, `.jpg`, `.webp`, `.gif`, `.svg`. Até 50 MB por arquivo e 200 MB por projeto. `.doc` e `.ppt` não entram, com aviso para salvar no formato novo. O navegador recusa o arquivo acima do limite antes do envio, com aviso: o nginx devolveria um 413 sem explicação. Cada arquivo sobe em uma requisição própria, para a soma de vários não passar do limite do nginx. Na leitura, cada parte interna de um Office passa no máximo 25 MB e uma planilha no máximo 2 milhões de células (contra arquivos feitos para esgotar a memória). Um arquivo recusado diz o motivo: tipo, conteúdo diferente da extensão, projeto cheio ou outro envio em andamento.
- **Armazenamento:** o original fica no armazenamento do projeto, fora do git, com uma linha em `project_files` (nome, tipo, tamanho, quem enviou, estado e texto extraído).
- **Extração** (em segundo plano, com o anexo em "Processando…"; o envio do pedido espera os anexos ficarem prontos): Word e PowerPoint viram markdown (PowerPoint por slide); Excel vira abas, cabeçalhos e uma amostra de linhas; PDF vira texto por página; imagens não têm texto.
- **O agente:** o prompt lista os arquivos do projeto com um resumo de uma linha e destaca os anexados no pedido. As imagens anexadas ao pedido vão ao modelo como imagem, e os PDFs sem texto (digitalizados) vão como documento. Ferramentas: `read_upload` (texto, por página ou trecho), `search_uploads` (busca por palavra), `import_spreadsheet` (13c) e `copy_upload_to_app` (13d).
- **Excel como dados:** `import_spreadsheet` gera uma migration de seed em `db/migrations` com os `INSERT`s, que roda uma vez em cada ambiente. O que as pessoas editarem depois no app não é sobrescrito. Até 10 mil linhas; acima disso o agente sugere os dados da empresa.
- **Arquivos que o app mostra:** `copy_upload_to_app` copia o arquivo para `public/` do app, e ele passa a fazer parte da versão.
- **Apagar:** remove o original e o texto. O que já foi copiado para o app (imagem em `public/`, seed) continua no código; o agente que tentar ler o arquivo apagado recebe "arquivo removido".
- **Permissões:** quem edita envia e apaga; quem só visualiza vê e baixa.
- **Dados sensíveis:** o texto e as imagens vão à OpenAI quando o agente os usa. O upload mostra um aviso para não enviar dados pessoais de clientes.

### Modo apresentação (fatia 17)

Objetivo: o mesmo fluxo dos apps (chat, roteiro, preview, versões, publicação e dados da casa) para gerar apresentações. O deck é web e ao vivo, e exporta `.pptx` editável e PDF. Decisões da sessão de grilling de 2026-12-09. ADRs 0014 a 0017.

- **Tipo de projeto:** a tela "Novo" escolhe **App** ou **Apresentação**. O tipo (`projects.kind`: `app` ou `deck`) fica fixo depois da criação. Cada tipo tem template, prompt do agente e lista de pacotes permitidos próprios. A lista de projetos mostra o tipo com um ícone. Quem cria apps também cria apresentações (ADR 0014).
- **Template:** `resources/deck-template`, sem CRUD, formulários nem e-mail. Traz os layouts, o apresentador e o SDK só de leitura.
- **Deck como dados:** o agente escreve `src/deck.ts`, uma lista tipada de slides com layout, campos, dados e notas. Os layouts do template desenham cada slide. O layout `custom` (TSX livre) é a saída de emergência e sai como imagem na exportação (ADR 0015).
- **Layouts da primeira versão:** capa, divisória de seção, título com tópicos, destaque de números (até 4 indicadores com variação), gráfico, tabela (até 12 linhas; mais que isso continua em outro slide), duas colunas, comparação (antes e depois ou A contra B), imagem com texto, citação ou mensagem-chave, encerramento e `custom`. Todos em 16:9, com rodapé de número do slide e data dos dados (a fatia 18 levou o logo para um selo no topo).
- **Visual:** o padrão das apresentações da Promofarma, com um fundo por slide (claro, escuro ou vermelho; ADR 0018, fatia 18). Os slides de conteúdo são claros por padrão; o tema escuro, escolhido no `DESIGN.md` quando a pessoa pede, muda o fundo padrão deles. A exportação pinta cada slide com o seu fundo.
- **Limite:** 40 slides por deck.
- **Dados:** o deck lê datasets e queries da empresa e planilhas importadas (que viram tabelas no banco do projeto). O deck só lê: sem tabelas `per-user`, formulários nem e-mails do app. No deck web os dados são vivos; no arquivo exportado ficam congelados, com a data dos dados no rodapé.
- **Apresentador:** tela cheia, teclado e clique, endereço por slide (`#/3`), visão geral em miniaturas e notas. A tela do apresentador abre numa segunda janela do mesmo navegador, sincronizada com a principal, com timer, próximo slide e notas. Controle remoto pelo celular fica fora.
- **Agente:** prompt próprio para o deck. As skills declaram para qual tipo servem (`types` no cabeçalho do `SKILL.md`).
  - Novas: `deck-layouts` (quando usar cada layout) e `deck-data` (consultas e formatação de números nos slides).
  - Reaproveitadas: `design-system`, `company-datasets`, `planning` e `testing`.
  - Fora do deck: `crud-page`, `forms`, `email` e `permissions`.
- **Roteiro:** o agente propõe primeiro o roteiro no `SPEC.md` (lista de slides com título, layout e fonte de dados), e o deck só é gerado depois da aprovação. É o mesmo fluxo do modo Planejar.
- **Anexos:** `.pptx`, planilha ou PDF anexados servem de fonte ("refaça esta apresentação no nosso padrão"). O deck novo segue os layouts, não o visual do arquivo.
- **Build:** valida o `deck.ts` antes dos checks: layout existe, campos obrigatórios preenchidos, no máximo 40 slides e consultas aprovadas para o projeto. Erro de validação é falha de build e dispara o auto-fix. Os testes cobrem as transformações de dados (somas, variação, formatação).
- **Visual Edits:** os layouts marcam cada campo (`slides[3].title`), e o builder edita o texto no `deck.ts` sem passar pelo agente.
- **Publicação:** igual à dos apps, em `{slug}.apps.<domínio>`, com o mesmo controle de acesso. Quem abre o deck publicado baixa `.pptx` e PDF, e o download respeita o mesmo acesso.
- **Exportação** (ADR 0016):
  - Feita por um serviço novo no compose (Node, pptxgenjs e Chromium). Lê o `deck.ts` da versão publicada e busca os dados pelo gateway com um token aleatório e curto, guardado no cache pelo hash e preso a projeto, versão e pessoa. O gateway aplica as regras de acesso dessa pessoa. O serviço não recebe credencial do banco nem segredo da plataforma.
  - `.pptx` com texto editável e gráficos nativos (barra, linha, área, pizza e rosca). Outros gráficos e o layout `custom` saem como imagem. O PDF sai do Chromium, igual à tela.
  - Cada exportação é um job na fila, com progresso na tela e limite de 110 s. O arquivo fica guardado 5 minutos por versão e pessoa.
- **Agendamento** (ADR 0017):
  - Painel "Agendamento" no Mais do projeto, só para dono e editores: frequência diária, semanal ou mensal (dia e hora); destinatários (pessoas e grupos do Entra que já têm acesso ao deck); formato `.pptx`, PDF ou os dois, anexados, mais o link do deck ao vivo; histórico das entregas com reenvio manual.
  - Sempre a versão publicada, nunca o preview. Roda com o acesso do dono do agendamento, e todos os destinatários recebem o mesmo arquivo. A tela avisa: "todos recebem os dados como você os vê".
  - Se a exportação ou o envio de uma entrega falhar, tenta de novo depois de 10 minutos. Se falhar outra vez, ou se a falha não muda com o tempo (deck despublicado, dono sem acesso, ninguém para receber), não envia, avisa o dono por e-mail com o motivo e marca a falha no histórico.
  - Usa o agendador e os e-mails da plataforma. Sem limite de agendamentos por projeto.
- **Cobrança e qualidade:** os mesmos nakanos dos apps. Evals próprios (por exemplo, "resultado semanal de vendas por loja" e "refazer o `.pptx` anexado").
- **Implementação (17a):**
  - O template do deck só lista pacotes que o template de apps já instala, na mesma versão. O builder usa o mesmo `node_modules` para os dois tipos e confere cada projeto contra a lista do seu tipo (`kind` no pedido de build e de checks). Um teste da plataforma garante a regra.
  - O SDK é o mesmo arquivo da plataforma nos dois tipos. O deck só lê porque o prompt, as skills e a validação do `deck.ts` (17b) não oferecem escrita.
  - No código, os layouts têm nomes em inglês: `cover`, `section`, `bullets`, `numbers`, `chart`, `table`, `two-columns`, `comparison`, `image`, `quote`, `closing` e `custom`.
  - O deck carrega os dados de todos os slides ao abrir. Assim o número de slides (com as páginas das tabelas) fica fixo durante a apresentação. Um slide cuja consulta falha mostra o erro no lugar e não derruba os outros.
  - Atalhos: setas, PageUp/PageDown, espaço e Enter mudam de slide; Home e End vão ao começo e ao fim; O abre a visão geral; F liga a tela cheia; P abre a tela do apresentador. A tela do apresentador é a mesma página com `?apresentador` no endereço, sincronizada por `BroadcastChannel`.
- **Implementação (17b):**
  - Uma skill sem `types` no cabeçalho vale só para apps. O agente, o `load_skill` e a aba Habilidades mostram só as skills do tipo do projeto. As skills do catálogo do admin continuam valendo para os dois tipos, e um pacote com `types` no `SKILL.md` é recusado.
  - O prompt tem um esqueleto comum (`resources/views/ai/code-agent.blade.php`) e um arquivo por tipo (`code-agent/app.blade.php`, `code-agent/deck.blade.php`) com os trechos próprios. O que muda por tipo (rótulos, seções do roteiro, sugestões, pedido de build) fica no enum `ProjectKind`.
  - O roteiro é o `SPEC.md` com as seções Objetivo, Público e reunião, Roteiro, Dados, Fora do escopo e Decisões assumidas. O botão do rascunho diz "Aprovar e gerar apresentação".
  - A estrutura do `deck.ts` é validada por um teste da plataforma (`src/deck/validate.test.ts` e as regras em `src/deck/validate.ts`). Ele roda com os testes do projeto no checker. Um erro de validação aparece como falha de testes, com uma linha por problema.
  - O builder sempre substitui, num deck, `src/deck/`, `src/App.tsx`, `src/main.tsx`, `src/lib/theme.ts`, `src/index.css` e `src/design-tokens.css` pela cópia da plataforma (`kindPlatformFiles` em `.docker/builder/contract.json`). Assim um deck antigo recebe os layouts novos no próximo build.
  - O template do deck só guarda o que é dele. Um deck novo começa com os arquivos comuns do template de apps (`shared_template_files` em `config/promobuilder.php`) e depois os do template do deck.
  - Os números e nomes que o template, o builder, o exportador e a plataforma precisam combinar (limites, tamanho do slide, atributo e formato dos campos, nomes da exportação) ficam num arquivo só: `resources/deck-template/src/deck/contract.json`. Um teste confere que a skill `deck-layouts` diz os mesmos limites.
  - As consultas e datasets que o código do deck nomeia são lidos pelo builder e conferidos pela plataforma contra os aprovados para o projeto. Uma fonte não aprovada falha o build como erro de código.
  - Um deck só declara tabelas `read-only` no `app.config.json` (`ProjectKind::allowsTableAccess`). Uma tabela `shared` ou `per-user` falha o build como erro de código, e o agente corrige.
  - O menu Mais de um deck não tem E-mails nem Papéis, e as permissões `manageEmails` e `manageAppRoles` são sempre negadas para um deck.
  - A varredura das fontes de dados ignora comentários e os arquivos da plataforma. Um nome montado em tempo de execução não é visto e continua barrado pelo gateway.
  - Um caso de eval pode ter `kind: deck`. A eval mede só o código do agente: fora de `src/deck/`, de `src/components/ui/` e dos arquivos que o builder sempre substitui.
- **Implementação (17c):**
  - O Chromium do exportador roda sem o sandbox próprio, que precisa de user namespaces que o container não dá. A barreira é o container: só leitura, sem volumes, sem capabilities e só na rede `exports`. A página só abre o host do deck, e WebSockets são recusados.
  - As exportações têm fila e workers próprios (`exports`, dois `builder_export_worker`, como as duas exportações que o exporter faz ao mesmo tempo). Assim um download não espera a resposta longa de um agente. Cada pessoa tem no máximo duas exportações na fila ou rodando, para não segurar as dos outros. Uma exportação parada há mais de 8 minutos vira falha, e a página para de esperar. O prazo cobre uma entrega que o mesmo worker esteja fazendo antes dela.
  - O token de exportação vale o tempo de uma exportação (110 s) e fica só no cache, pelo hash. Ele é preso a projeto, versão publicada e pessoa. Para de valer quando a pessoa perde o acesso ou outra versão é publicada.
  - O token só é aceito pelo header `X-PB-Export`, e o nginx recusa (400) um pedido com esse header fora da porta interna 8081 do servidor de apps. A plataforma também só lê o token num pedido que chegou por essa porta. As rotas do gateway recusam o token, menos as que o exportador lê, que dizem isso na própria rota. Essa porta não é publicada e só a rede `exports` (exportador, nginx e worker) chega nela. Com o token, o gateway só lê: `me`, datasets, consultas e leitura das tabelas.
  - O exportador (`builder_exporter`) abre o deck publicado em `?exportar`. Essa visão desenha todos os slides em sequência e entrega ao exportador o deck com os dados já carregados e os números já escritos como na tela. O PDF é a impressão dessa página. O `.pptx` é montado a partir desses dados, e o slide `custom` vai como a foto dele.
  - O Chromium do exportador só abre o host do deck: os outros pedidos são recusados, e todo nome resolve para o nginx.
  - O estado de cada exportação fica no cache, e o arquivo fica em `storage/app/deck-exports` por 5 minutos. Um comando agendado apaga os arquivos vencidos.
  - O botão de baixar só aparece no deck publicado: `/_api/exports` existe só no host de apps.
- **Implementação (17d):**
  - No preview, cada texto dos layouts leva `data-deck-field` com o caminho do valor no objeto do deck (`slides.3.title`, `slides.2.before.bullets.0`, `slides.4.data.13.loja`). O deck publicado e a exportação saem sem marcas. As páginas de uma tabela longa guardam a linha inicial, para o caminho apontar a linha certa.
  - Os arquivos da plataforma do tipo do projeto (num deck, os layouts em `src/deck/`) não recebem `data-src`: o clique num texto do slide vai para o `deck.ts`, não para o layout.
  - O seletor manda `src/deck.ts#<caminho>`. O builder anda pelo objeto do `export default` e edita a string literal (ou template sem expressões) com recast; o resto do arquivo fica como estava. A plataforma commita como versão `visual`, com as mesmas travas de versão dos apps.
  - Um passo que é código (função, chamada, variável, spread) ou uma folha que não é texto (número) não tem texto editável: o painel oferece só o pedido à IA, com o slide do `deck.ts` como contexto.
- **Implementação (17e):**
  - Tabelas `deck_schedules` (projeto, dono, frequência, dia da semana ou do mês, hora, formatos, próxima execução), `deck_schedule_users`, `deck_schedule_groups` e `deck_deliveries` (agendamento, versão, quem pediu o reenvio, situação, tentativas, motivo, data).
  - A hora é escolhida no horário de Brasília e a próxima execução fica em UTC. O dia do mês vai até 28, que todo mês tem.
  - O dono do agendamento é quem o salvou por último. A entrega roda com o acesso dele: se ele perde o acesso ao deck, a entrega falha e diz que alguém precisa salvar o agendamento de novo.
  - Um comando agendado a cada minuto (`promobuilder:run-deck-schedules`) cria a entrega dos agendamentos vencidos e já marca a próxima execução, numa transação com trava. Assim duas execuções não criam a mesma entrega. Enquanto uma entrega do agendamento ainda está a caminho, a execução da vez é pulada, e o "Enviar agora" avisa que já tem uma a caminho.
  - Uma entrega parada há mais de 30 minutos vira falha, e o dono é avisado.
  - `DeliverDeckJob` roda na fila `deliveries`, no mesmo worker das exportações (que vêm antes). Ele exporta cada formato uma vez, com o mesmo cliente do download, e manda um e-mail por destinatário: ninguém vê os outros.
  - Os destinatários são as pessoas e os membros dos grupos do agendamento que ainda abrem o deck publicado no momento da entrega. O painel só oferece quem abre o deck, e o servidor recusa os outros.
  - Uma falha que pode passar (exportação, servidor de e-mail) marca "Tentando de novo" e repete a entrega 10 minutos depois; quem já recebeu não recebe de novo. A segunda falha, ou uma que não passa com o tempo, marca "Falhou" e avisa o dono por e-mail com o motivo.
- **Visual das apresentações (fatia 18, ADR 0018):**
  - O deck segue o padrão das apresentações da Promofarma: selo do logo no topo, quarto de círculo e quadrados arredondados no canto inferior direito (maiores na capa e no encerramento), cards arredondados, faixa vermelha com o recado do slide e rodapé com o texto do deck, a data dos dados e o número do slide. A fonte continua Geist.
  - Cada slide tem um fundo (`tone`: `claro`, `escuro` ou `vermelho`). Sem `tone`, capa e encerramento são vermelhos, a seção é preta e o resto segue o `theme` do deck. As cores ficam em `src/deck/tones.css`.
  - Layouts novos: `cards` (2 a 4 cards numerados, com destaque opcional), `steps` (2 a 4 números com "›" entre eles, o último em destaque), `stats` (um número grande e 1 a 4 menores) e `tags` (1 a 3 grupos com até 24 etiquetas). Campos novos: `eyebrow`, `highlight`, `note` nos indicadores, `tag` na seção e `footer` no deck.
  - O exportador lê as cores de um slide de cada fundo, desenha o selo, as formas e o rodapé em cada slide do `.pptx` e busca os dois logos pelo caminho do `contract.json`.

### Avaliação de IA (fatia 19, ADR 0019)

- "Aprender IA" é uma entrevista fora do editor, num flyout que a sidebar abre em qualquer página, e serve de onboarding. O flyout mostra um passo por vez: a introdução, a pergunta atual com o progresso ("Pergunta N de até 10") ou o resultado. A pessoa clica em "Começar" e o agente de avaliação conduz: a cada turno faz uma pergunta (tool `ask_question`) com 3 a 5 opções para clicar, e a pessoa pode responder com as próprias palavras em vez disso. No fim, o agente conclui o nível (Iniciante, Intermediário ou Avançado) e monta a trilha: de 10 a 15 vídeos do YouTube agrupados em 3 ou 4 temas (como Fundamentos de IA, Prompting e Automação), na ordem para assistir, cada um com uma dica do que tentar no Builder. Para isso faz uma busca por tema, até 4 no último turno, cada uma com até 20 vídeos pelo mesmo custo de cota; menos de 10 só quando as buscas não acharam tantos vídeos. O resultado mostra cada tema com seus cards de vídeo numerados.
- A avaliação é feita uma única vez por pessoa (2026-12-14): o limite de custo do modelo e da cota do YouTube. Pode ser feita de novo só a que terminou sem nível (10 respostas sem conclusão) ou a que concluiu sem vídeos porque a busca falhou (o resultado oferece "Fazer de novo para receber a trilha"; o bônus não é pago de novo). O convite da sidebar some quando a pessoa tem um nível. A conclusão dá 2.000 nakanos (movimento "Primeira avaliação de IA"). Quem vê a conclusão acontecer recebe o confete (`canvas-confetti`, desligado com movimento reduzido) e o saldo atualizado.
- O agente roda no papel `onboarding`, que sem modelo próprio usa o do agente de código. O prompt leva o nome, o departamento e o cargo do Entra. A avaliação não gasta nakanos.
- A resposta chega por streaming no canal privado `ai-assessments.{userId}`, sem botão de parar. O job `RunAssessmentTurnJob` não é refeito: a pessoa manda a mensagem de novo.
- `ask_question` e `finish_assessment` encerram o turno. Na 10ª resposta da pessoa a avaliação termina, com ou sem conclusão. Um turno que falhou, ou cujo job morreu, mostra "Tentar de novo", porque sem pergunta a pessoa não tem o que responder. Depois o flyout trava e mostra o resultado, sem botão para refazer.
- A sidebar mostra "Aprender IA" a todos e um convite a quem nunca concluiu uma avaliação, até concluir ou fechar (`users.ai_callout_dismissed_at`). Sem `YOUTUBE_API_KEY` ou sem modelo, tudo isso some.
- O admin vê em "Níveis em IA" o resultado mais recente de cada pessoa, com filtro por nível.

### Análises (issue #105, ADR 0021)

- O **Mais** de cada projeto tem uma seção nova, "Análises", que vem primeiro. O dono, os editores e os admins veem a seção; os viewers não.
- A seção mede só a versão publicada:
  - **Visitas:** uma pessoa abre o app, e a visita acaba depois de 30 minutos sem ver nenhuma página.
  - **Pessoas:** quantas pessoas diferentes abriram o app no período.
  - **Páginas vistas:** uma por troca de rota.
- Quem participa do projeto não conta.
- A tela mostra o link do app, o período (7, 30 ou 90 dias, padrão 7) e o gráfico por dia no fuso de São Paulo. Um seletor escolhe entre Visitas, Pessoas e Páginas vistas.
- As abas de departamento filtram o gráfico e as páginas: "Todos", até 5 departamentos e "Outros". Um grupo com menos de 3 pessoas no período não vira aba.
- O card "Páginas" mostra as 10 páginas mais vistas. Ele não aparece nas apresentações, que mostram só Visitas e Pessoas.
- A tela mostra só números, nunca nomes.
- As páginas vistas ficam 90 dias. Depois, ficam só os totais de cada dia.
- Ficam de fora: visitas em tempo real, pedir ao agente uma análise, exportar CSV, ranking por slide e uma visão geral para admins.

### Rotinas (fatia 22, ADR 0022)

- O app faz tarefas no horário sem ninguém abri-lo. Cada rotina é um arquivo `routines/<nome>.json` que o agente escreve (skill `routines`), conferido e congelado na versão pelo build.
- A rotina lê uma fonte (tabela do app, consulta de `db/queries`, dataset ou consulta nomeada da empresa), até 500 linhas; com mais, a execução falha em vez de cortar. Depois manda um e-mail por template, com as linhas num CSV opcional, insere uma linha por linha lida e atualiza as linhas lidas. Sem linhas, ela não faz nada, a menos que diga `runWhen: "always"`.
- Mais → Rotinas lista as rotinas da última versão com o horário. O dono liga e desliga as que a versão publicada tem. Elas rodam no app publicado com o acesso do dono. O dono e os editores rodam qualquer uma no preview, com o próprio acesso, e os e-mails vão só para quem rodou. As últimas 20 execuções aparecem com o resultado e o motivo da falha.
- Horário: todo dia, toda semana ou todo mês, em Brasília. As execuções rodam na fila `routines` do worker das exportações e ficam 90 dias. Uma falha agendada avisa o dono por e-mail, no máximo uma vez por dia por rotina.

### Instalar no Chrome (ADR 0023)

- Todo app publicado pode ser instalado pelo ícone de instalar na barra de endereço do Chrome: abre em janela própria, com o nome do projeto e o ícone Promofarma. A aba de publicar avisa disso.
- Só o app publicado, nunca a prévia nem as apresentações. Não há cache nem uso sem rede: o app instalado é o mesmo site, com o mesmo login.
- A plataforma serve o manifest, um service worker vazio e os ícones em `/__pb/`, sem login. O builder põe as tags no `index.html` do build publicado.

### Autenticação e autorização

- **Identidade:** Entra ID (OIDC) só para login. O Entra não decide permissões: grupos e claims do Entra não são usados.
- **Controle de acesso:** todo gerenciado no admin do Builder. Um usuário que loga pela primeira vez já pode criar projetos, mas não é admin.
- **Criar projetos:** todo usuário novo pode; o admin tira a permissão de quem não deve, e grupos liberados continuam valendo.
- **Grupos internos:** grupos simples gerenciados no admin (ex.: "Comercial", "Financeiro"), usados para liberar criação de projetos e acesso a apps em lote.
- **Papéis por projeto:** `owner`, `editor` (chat e editor de código) e `viewer` (vê preview e código).
- **Compartilhar:** botão no cabeçalho do projeto. Todos com acesso veem o dono, os membros e os convites pendentes; só o dono adiciona pessoas, convida por e-mail quem ainda não entrou, troca o papel (editor ou visualizador) e remove (ADR 0011). Quem recebe o projeto ganha um e-mail. Quem abre o app publicado continua sendo escolhido em Publicar.
- **Excluir projeto:** no menu do projeto e no "⋯" do cartão, só para o dono, e nunca enquanto o agente responde. É soft delete (`projects.deleted_at`): tira o app do ar, para rotinas e entregas, e o projeto some para todos, admins inclusive. Nada é apagado: a análise dos chats, os nakanos, o feedback e o log de e-mails continuam contando o projeto, com o nome dele. O endereço não é reaproveitado, e ainda não há tela para restaurar.
- **Apps publicados e preview:** o app redireciona para a plataforma, que autentica no Entra e devolve um código curto. O código vira sessão em cookie restrito ao subdomínio do app. Um único app registration no Entra.
- **Acesso a app publicado:** o dono escolhe "toda a empresa" ou usuários e grupos específicos. Padrão: só o dono e os editores.

### Backend dos apps gerados

- **Gateway Laravel:** chamadas de dados vão para `/_api/*` na mesma origem do app. Um SDK JS próprio entrega `user`, `db`, `api.dataset(...)`, `api.query(...)` e `email.send(...)`/`email.status(...)`. O app gerado nunca implementa login próprio.
- **E-mails do app (ADR 0012):** o dono liga em Mais → E-mails; o app envia templates `emails/<nome>.html` + `.json` congelados na versão, só para domínios da empresa e extras do admin, pelo provedor em uso (Admin → Apps → E-mail dos apps). Fila com retry, log sem corpo por 90 dias, avisos de falha ao dono e aos admins pelo mailer da plataforma.
- **Dados próprios (decidido em 2026-11-14, substitui `app_records`):** um SQLite por projeto e ambiente, em `storage/app/databases/{public_id}/{preview|production}.sqlite`. Supabase foi descartado (dados fora da rede, RLS escrito pela IA, pilha pesada). Postgres com um database por projeto fica como evolução se a plataforma precisar de mais de um host.
  - Modo WAL e `busy_timeout`. Restrição aceita: um único host.
  - **Schema:** migrations SQL em `db/migrations/*.sql`, escritas pela IA e só para frente (tabela `_migrations` com nome e hash; editar migration aplicada falha o build). Comandos permitidos: `CREATE TABLE` (sempre `STRICT`), `ALTER TABLE ADD COLUMN`, `CREATE INDEX`, `DROP INDEX`, `INSERT ... VALUES` de dados iniciais (sem `INSERT ... SELECT` e sem `OR REPLACE`, que apagaria linhas sem aviso). `DROP TABLE`/`DROP COLUMN` só em migration explícita, com aviso na publicação. Bloqueados: `ATTACH`, `PRAGMA`, `VACUUM INTO`, extensões, triggers e views.
  - Tipos: `INTEGER`, `REAL`, `TEXT`, `ANY`. Sem `BLOB`. Booleano em `INTEGER` 0/1, data em `TEXT` ISO 8601, dinheiro em centavos ou `TEXT`, JSON em `TEXT`.
  - Toda tabela tem `id INTEGER PRIMARY KEY`, `owner_id`, `created_at`, `updated_at`, preenchidos pelo gateway. Nomes em `snake_case`; prefixo `_` reservado à plataforma.
  - Preview: migrations aplicadas a cada build; falha derruba o build (auto-fix). Produção: aplicadas só ao publicar; a versão só troca se todas passarem. Rollback e restauração trocam só o código.
  - SDK: `pb.db.table(nome)` (list com filtros `eq`, `ne`, `gt`, `gte`, `lt`, `lte`, `in`, `contains`, `startsWith`, `isNull`, ordenação, `select`, paginação com `hasMore`; get, create, update, delete) e `pb.db.query(nome, params)` sobre `db/queries/*.sql` (um `SELECT` parametrizado, até 1.000 linhas). O frontend nunca manda SQL.
  - Manifesto: `tables` com `shared`, `per-user` ou `read-only`. Tabela fora do manifesto fica inacessível pela API. Nas queries do projeto, cada tabela `per-user` é trocada, na conexão da query, por uma view TEMP só com as linhas do usuário; prefixos `main.`/`temp.` e tabelas `sqlite_*` são recusados no build. Assim nenhum formato de query (`OR`, `UNION`, subquery) lê linhas de outros usuários. A confirmação de DROP na publicação vale só para os comandos exibidos ao usuário.
  - Limites: 500 MB em produção, 100 MB no preview (o admin aumenta por projeto); 100 linhas por página; 1.000 linhas e 5 MB por resultado de query; 600 requisições por minuto por usuário e app.
  - Limites conhecidos: o teto de tamanho vale para o arquivo principal, e o `-wal` cresce até o checkpoint; o PDO do PHP 8.4 não tem progress handler, então uma query pesada não tem timeout próprio. Código que referencia tabela ou coluna removida (rollback sobre schema mais novo) recebe `409 out_of_date`. Apps publicados antes da fatia 6 precisam ser publicados de novo (o manifesto antigo de `collections` é lido como vazio).
  - A IA vê schema, modos de acesso e contagem de linhas do preview; nenhuma linha de dados.
  - Preview começa vazio (migrations e dados iniciais), com botão de reset para o dono. Nunca há cópia de produção para o preview.
  - Sem realtime: o app refaz as consultas.
  - Painel "Banco" (seção do **Mais** no canvas): ver, filtrar, ordenar, colunas, paginação com total, CSV, schema. Preview visível a dono e editores; produção a dono e admins. Edição (linha nova, inline, excluir): preview por dono e editores, produção só pelo dono e com auditoria. Baixar `.sqlite`: dono e admins.
  - Painel (fatia 6b): um filtro por coluna e condição (o novo substitui o anterior), até 10 filtros. CSV e `.sqlite` saem por rotas próprias em streaming (CSV com link assinado de 5 minutos; células que parecem fórmula vão com apóstrofo); o `.sqlite` é uma cópia `VACUUM INTO`, limitada a 6 downloads por minuto. O reset do preview apaga e recria tudo numa transação. Limites aceitos: `count(*)` a cada página e CSV truncado se o servidor cair no meio do envio. Leituras de produção por admins são registradas a partir da 6c.
  - Edição e backups (fatia 6c): edições de produção gravam o registro de auditoria na mesma transação da plataforma em que a escrita no SQLite termina (edição guarda só a coluna alterada; inclusão e exclusão guardam a linha). Leituras, exports e downloads de produção por admins também são registrados (no máximo um registro de leitura por admin e tabela a cada 10 minutos). Snapshots são gravados com nome temporário e renomeados no fim. A restauração recria tabelas e índices do snapshot numa transação, com nomes validados e colunas explícitas. Limites aceitos: escritas do app entre o snapshot "antes-de-restaurar" e a trava da restauração se perdem; a edição na célula não detecta edição concorrente da mesma célula; o histórico de auditoria não expira; backups de projetos excluídos não são apagados (a exclusão de projeto é soft delete).
  - Backup: snapshot noturno de cada `production.sqlite` com `VACUUM INTO`, mantido 7 dias; o dono restaura pelo painel (o estado atual vira snapshot antes). Os arquivos de um projeto excluído ficam (soft delete).
  - O gateway só aceita chamadas com o header `X-PromoBuilder: 1` e sem `Sec-Fetch-Site` de outra origem: outros apps ficam em subdomínios do mesmo site e o cookie sozinho não prova a origem.
  - O build lê o `app.config.json` do commit e o valida. Manifesto inválido falha o build (e dispara o auto-fix). O gateway usa o manifesto da versão servida.
  - Cache da plataforma em Redis: o gateway consulta sessão e rate limit a cada chamada.
- **Regras de acesso:** manifesto `app.config.json` no projeto, gerado pela IA e validado pela plataforma. Cada tabela é `shared`, `per-user` (filtra por `owner_id`) ou `read-only`. O gateway aplica as regras.
- **Ambientes:** dois bancos por projeto, `preview` (sandbox, pode ser resetado) e `production` (app publicado).
- **Sistemas da casa (bancos SQL Server):**
  - Admin cadastra **conexões**: servidor, banco, login SQL somente leitura, credencial cifrada. Usar réplica de leitura quando existir.
  - **Datasets:** admin libera tabelas ou views específicas e escolhe as colunas expostas. O gateway monta queries parametrizadas pelo query builder do Laravel (filtros, ordenação, paginação). SDK: `api.dataset('produtos').list({ filtro, page })`.
  - **Queries nomeadas:** admin escreve SQL parametrizado para relatórios e agregações (ex.: `vendas_por_loja(:loja, :inicio, :fim)`). SDK: `api.query('vendas_por_loja', { ... })`.
  - Nenhum SQL vem do frontend nem é gerado pela IA para execução.
  - Permissão por **pessoa** (2026-12-14, ADR 0020): cada dataset e query tem as flags "Requer permissão" e "Uso global". Com aprovação, o dono pede uma vez e vale em todos os projetos dele; livre, o dono adiciona ao projeto sem pedir; global, todos os projetos já usam. No app publicado, vale a regra de quem pode abrir o app.
  - Sem filtro por linha no MVP. Evolução futura: filtro por atributo do usuário cadastrado no admin (ex.: loja).
  - A IA recebe no contexto o schema dos datasets e a assinatura das queries liberadas para o projeto.
  - Colunas das queries (2026-12-01): ao salvar, o banco descreve as colunas que a query retorna sem ler linhas (`sp_describe_first_result_set` no SQL Server). Elas ficam em `named_queries.columns`. A IA recebe o tipo da linha como nos datasets, e o gateway converte os valores para esses tipos (decimal deixa de chegar como string). Sem descrição (banco fora do ar ao salvar), o agente lê as colunas das primeiras linhas, como antes. `php artisan promobuilder:describe-queries` preenche as queries que ainda não têm colunas.
  - A credencial nunca chega ao frontend nem ao LLM.
  - MVP: somente leitura.
  - Implementação: o admin cadastra conexões (o botão "Testar" recusa login com permissão de escrita no SQL Server), datasets (colunas e tipos lidos do banco; tipos binários ficam de fora) e queries (uma única leitura, verificada ao salvar; executada em transação sempre desfeita, com parâmetros posicionais).
  - O dono adiciona fontes livres e pede as que precisam de permissão na seção "Dados da empresa" do **Mais** do projeto, agrupada em "Disponível neste projeto", "Livre" e "Requer permissão"; o admin aprova, recusa ou revoga em "Dados → Acessos", que lista pessoas. A revogação vale na próxima chamada, em todos os projetos da pessoa.
  - O "+" dos composers (2026-12-14) tem os submenus "Habilidades" e "Dados da empresa", com até 8 itens por grupo. Na tela de criar, um dado livre vira etiqueta e entra no projeto quando ele é criado, e um dado com aprovação já pode ser pedido, porque o pedido é da pessoa.
  - Limites: 100 linhas por página de dataset, 1.000 linhas por query, 30 s de timeout, 8 consultas simultâneas por conexão. Erros do banco viram 502 sem detalhes para o app; o log guarda só o erro do driver, sem os valores enviados.

### Publicação e domínios

- **Publicar:** aponta `{slug}.apps.<domínio>` para o `dist` de uma versão específica. Novas edições não afetam produção até a próxima publicação. Rollback com um clique para a versão publicada anterior.
  - Implementação (fatia 4):
    - Dono e editores publicam, voltam versão e tiram o app do ar. Só o dono escolhe quem abre o app.
    - Só versões com build concluído podem ser publicadas. Cada mudança grava uma linha em `deployments`; "tirar do ar" grava `version_id` nulo.
    - Rollback vai para a maior versão abaixo da atual que já foi publicada. Rollbacks seguidos continuam voltando, sem alternar entre duas versões.
    - Fluxo de login: o nginx do host do app consulta `/__pb/check` a cada arquivo. Sem sessão ou sem acesso, `/__pb/login` manda para `/open/{slug}` na plataforma, que autentica, emite o código curto e volta para a página pedida. O cookie `pb_app` vale só no host do app.
    - O gateway no host do app usa o ambiente `production` e o manifesto da versão publicada.
    - O slug do projeto vira subdomínio: limitado a 50 caracteres na criação.
    - Viewers do projeto não abrem o app publicado por padrão; o dono pode incluí-los na lista.
    - Em https, os cookies de sessão dos hosts de preview e de app usam o prefixo `__Host-`: um app vizinho não consegue plantar sessão no host de outro.
    - Riscos aceitos: um código curto válido (60 s, uso único) pode ser entregue a outro navegador, que entra com a sessão de quem o gerou; e o check do nginx distingue slug inexistente de app sem sessão.
- **Infra (pedido para a equipe de infra):**
  - wildcard DNS + certificado para `*.apps.<domínio>` (apps publicados);
  - wildcard DNS + certificado para `*.preview.<domínio>` (preview).
  - Plataforma, preview e apps devem ficar sob o mesmo domínio registrável (ex.: `builder.promofarma.com.br` e `*.preview.promofarma.com.br`). Em sites diferentes, o navegador bloqueia o cookie do preview dentro do iframe.
  - Risco aceito dessa escolha: o código do app gerado roda num site igual ao da plataforma, então requisições dele para a plataforma levam o cookie de sessão do usuário (SameSite=Lax). O CORS impede ler as respostas, e o CSRF bloqueia escritas. Regra: toda rota da plataforma que muda estado usa POST com CSRF, e nenhum GET tem efeito colateral. Revisar se apps passarem a rodar código de terceiros não confiável.

## Modelo de dados (inicial)

- `projects`: owner, nome, slug, knowledge, `current_version_id`, `published_version_id`, `app_access` (`company` ou `restricted`).
- `project_app_users` e `project_app_groups`: quem abre o app publicado no modo `restricted`, além do dono e dos editores.
- `project_members`: project, user, role (`editor`, `viewer`): as pessoas com quem o dono compartilhou o projeto. O dono é só `projects.owner_id`.
- `project_invitations`: project, email, role, invited_by: convites para e-mails que ainda não entraram; viram `project_members` no primeiro login (ADR 0011).
- `messages`: project, user, role (`user`, `assistant`), conteúdo, modelo, tokens de entrada e de saída.
- `versions`: project, número, commit SHA, origem (`chat`, `manual`, `visual`, `autofix`, `restore`, `import`), status do build, log do build.
- `deployments`: project, version (nula quando o app sai do ar), publicado por, data.
- Dados dos apps: arquivos SQLite por projeto, fora do banco da plataforma (ver seção de backend).
- `groups` e `group_user`: grupos internos.
- `db_connections`, `datasets` e `named_queries` (com `is_restricted` e `is_global`), `data_grants` (pessoa, dataset ou query, status do pedido) e `project_data_sources` (fontes livres adicionadas a um projeto): ver seção de sistemas da casa.
- `mail_providers`, `mail_settings` e `email_sends` (o log dos e-mails dos apps, sem corpo; ADR 0012). `projects.emails_enabled_at` liga os e-mails do app.
- `nakano_transactions`: user, quantidade, tipo, resposta, admin, motivo (o extrato de nakanos; ADR 0010). `token_usages` e a cota diária saíram com ele.
- `projects.kind` (`app` ou `deck`, ADR 0014). `deck_schedules` (projeto, dono, frequência, destinatários, formatos) e `deck_deliveries` (agendamento, status, tentativas, motivo da falha, data) para os agendamentos (ADR 0017).

## Fatias de entrega

Cada fatia é utilizável sozinha.

1. **Chat + geração + build + preview + versões.**
2. **Editor de código + auto-fix.** Importar do Lovable sobe para esta fatia se a migração for urgente.
3. **Backend/SDK + auth dos apps** (gateway, `app_records`, conexões SQL Server com datasets e queries nomeadas, login via plataforma).
4. **Publicar** (subdomínios, versão fixa, rollback, controle de acesso).
5. **Visual Edits.**
6. **Banco por projeto (SQLite).** 6a: motor, migrations, manifesto `tables`, SDK e queries do projeto, remoção de `app_records`. 6b: painel "Banco" para ver e exportar. 6c: edição pelo painel com auditoria, snapshots e restauração.
7. **Importar do Lovable** (Git/ZIP, reescrita das chamadas Supabase; schema do Supabase vira migrations).
8. **Qualidade do agente.** 8a: gate `tsc`. 8b: evals. 8c: feedback 👍/👎. 8d: skills e design system Promofarma. 8e: TDD com `vitest` e `run_checks`. 8f: testes e lint no gate, autofix de runtime com limite. Detalhe na seção "Qualidade do agente".
9. **Entrevista e spec.** 9a: tool `ask_questions` e questionário no chat. 9b: modo Planejar, skill `planning`, `SPEC.md`, resumo e "Gerar app". 9c: eval da entrevista. Detalhe na seção "Entrevista e spec".
10. **Movimento e ícones.** 10a: tokens de movimento e regra de ícones. 10b: status do agente, streaming, mensagens novas e Border beam no chat. 10c: questionário. 10d: preview. Detalhe na seção "Movimento e ícones".
11. **Layout inspirado no Lovable.** 11a: sidebar. 11b: tela "Novo". 11c: grade de projetos. 11d: tela do projeto. Detalhe na seção "Layout inspirado no Lovable".
12. **Cancelar respostas e aprovar a spec.** 12a: Parar e status "Cancelada". 12b: spec como rascunho. 12c: cancelar a entrevista e eval. Detalhe na seção "Cancelar respostas e aprovar a spec".
13. **Arquivos do projeto.** 13a: upload, armazenamento, painel Arquivos e anexo no chat (com Ctrl+V). 13b: extração e ferramentas de leitura do agente. 13c: Excel como seed. 13d: arquivo copiado para o app. 13e: eval. Detalhe na seção "Arquivos do projeto".
15. **E-mails do app.** 15a: menu Mais. 15b: provedores no admin. 15c: ligar no projeto. 15d: templates congelados no build. 15e: envio pelo gateway. 15f: anexos. 15g: log, status e limpeza. 15h: avisos de falha. 15i: skill do agente e eval. ADR 0012.
16. **Papéis e regras de acesso dos apps.** 16a: perfil do Entra. 16b: papéis e atribuições. 16c: regras `managedBy` e `managerColumns` em `per-user`. 16d: Mais → Papéis. 16e: skill `permissions` e eval. 16f: `managerColumns` em `shared`. 16g: regras com `match`, sem papel e com escopo. 16h: eval do gestor do setor. ADR 0013.
17. **Modo apresentação.** 17a: tipo de projeto, template do deck, layouts e apresentador (deck ao vivo, sem exportação). 17b: agente, skills por tipo, roteiro no `SPEC.md`, validação do `deck.ts` no build e evals. 17c: serviço de exportação, token do gateway e download no deck publicado. 17d: Visual Edits no `deck.ts`. 17e: agendamento e entregas. Detalhe na seção "Modo apresentação". ADRs 0014 a 0017.
18. **Visual das apresentações.** Fundo por slide, selo, formas do canto, faixa de destaque e os layouts `cards`, `steps`, `stats` e `tags`, no web e no `.pptx`. Detalhe na seção "Modo apresentação". ADR 0018.
22. **Rotinas.** Arquivos `routines/*.json` conferidos no build, execução com o acesso do dono, agendador por minuto, Mais → Rotinas e skill `routines`. Detalhe na seção "Rotinas". ADR 0022.

### Fatia 1 em detalhe

Entregáveis:

- Bootstrap do repo com `./init.sh promobuilder --bootstrap --app-name="Builder"`.
- Login via Entra ID.
- Admin mínimo: usuários, grupos internos e liberação de quem cria projetos.
- Instalação do `laravel/ai` e configuração da OpenAI.
- Serviços novos no compose: `builder_reverb` e `builder_builder`.
- Template React versionado no repo, com `node_modules` pré-instalado na imagem do builder.
- Migrations: `projects`, `project_members`, `messages`, `versions`, `token_usages`, `groups`, `group_user`.
- Criação de projeto: repositório Git inicializado com o template, versão 1 buildada.
- Componente Livewire de projeto: chat à esquerda, preview em iframe à direita, lista de versões.
- Agente de código com as 4 tools sobre o repositório Git do projeto, lock por projeto, MaxSteps e Timeout.
- Job de geração: roda o agente, faz commit, dispara build, cria versão, faz broadcast do progresso.
- Rota de preview no subdomínio separado, servindo o `dist` da versão. O fluxo de código curto (plataforma → cookie no subdomínio) entra já aqui, só para o preview, porque o cookie da plataforma não vale em outra origem. A fatia 3 reaproveita o mesmo fluxo para os apps publicados.
- Restaurar versão.
- Cota diária de tokens.
- Testes Pest: agente com `fake()`, tools isoladas, job de geração, componente Livewire, restauração de versão, cota.

Fora da fatia 1: editor, auto-fix, backend dos apps, publicação, Visual Edits, importação.

## Pendências

- **Sistemas da casa:** lista das primeiras conexões, datasets e queries nomeadas para a fatia 3. Confirmar se existe réplica de leitura.
- **Infra:** wildcards DNS e certificados para `apps` e `preview`.
- **Entra ID:** app registration da plataforma.
- **Compliance:** confirmar o uso da OpenAI direta com segurança e jurídico. Migrar para Azure OpenAI se exigido.
