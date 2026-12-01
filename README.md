# Boilerplate Laravel 13 + Livewire 4

Base para novos projetos internos. Já vem com o ambiente Docker na convenção do deploy padrão (`deploy-app`), sobre a imagem base `ghcr.io/promofarma-web/php84-mssql` (PHP 8.4 FPM, drivers SQL Server, Nginx, Redis), a stack Livewire 4 + Flux Pro + Tailwind 4, a suíte Pest 5 e — o ponto principal — o conjunto de regras versionadas em `.ai/rules` que orienta agentes de IA a escreverem código no padrão da casa.

Clonar e rodar `./init.sh <pasta-no-servidor> --bootstrap`: nomeia os serviços, sobe os containers e prepara a aplicação.

## Requisitos da máquina host

- Docker e Docker Compose (única dependência obrigatória).
- Git.
- Login no GHCR (a imagem base é privada): `echo "$TOKEN" | docker login ghcr.io -u <usuario-github> --password-stdin`, com um token com `read:packages`.

Nada de PHP, Composer ou Node no host: tudo roda dentro do container.

## Inicialização

Um comando faz tudo: nomeia os serviços, sobe os containers e prepara a aplicação.

```bash
./init.sh mini-operion --bootstrap --app-name="Mini Operion"
```

Sem argumento nenhum, `init.sh` pergunta o nome do projeto, o `APP_NAME` e se deve rodar o bootstrap:

```bash
./init.sh
```

Antes de rodar com `--bootstrap`, garanta o `auth.json` na raiz. O `livewire/flux-pro` vem do repositório privado `composer.fluxui.dev`; sem as credenciais o `composer install` falha na autenticação. O arquivo é ignorado pelo Git — copie o de outro projeto ou gere um com as credenciais da licença.

### Opções

| Opção | Efeito |
| --- | --- |
| `--bootstrap` | Sobe os containers e prepara a aplicação. Uso único, no início do projeto |
| `--app-name="Mini Operion"` | Valor de `APP_NAME` no `.env` (default: o nome informado) |
| `--yes` | Não pergunta nas confirmações destrutivas |
| `--help` | Ajuda |

### O que o `--bootstrap` faz, em ordem

1. Aborta se faltar `auth.json`, `docker` ou `docker compose`.
2. Se o `.env` já tem `APP_KEY`, avisa que ela será regerada e pede confirmação.
3. Pede confirmação para apagar o `.git` do boilerplate no fim.
4. Reescreve os arquivos que dependem do nome (ver tabela abaixo).
5. Cria o `.env` a partir do `.env.example` (se ausente) e ajusta só o `APP_NAME`. Nunca sobrescreve um `.env` existente nem mexe na `APP_KEY`.
6. `docker compose up -d --build` — gera a imagem de dev a partir de `ghcr.io/promofarma-web/php84-mssql:2.1.0-dev` (composer, node, sqlite, xdebug, pcov).
7. Espera até 30s o PHP responder no container.
8. Cria `database/database.sqlite` se ausente (o `.env.example` vem com `DB_CONNECTION=sqlite`).
9. `composer setup` dentro do container: `composer install`, `.env`, `key:generate`, `migrate --force`, `npm install --ignore-scripts`, `npm run build`.
10. Se confirmado, `rm -rf .git` → `git init` → commit `chore: initial commit`.

### Sem `--bootstrap`: apenas renomear

```bash
./init.sh mini-operion   # ou direto: bin/rename-app mini-operion
```

O nome é o da pasta da aplicação no servidor. O `deploy-app` deduz o prefixo dos serviços trocando `-` por `_`, então `mini-operion` gera `mini_operion_php`, `mini_operion_http`, `mini_operion_redis` e `mini_operion_worker`, e as imagens `ghcr.io/promofarma-web/mini-operion` e `mini-operion-nginx`. O boilerplate vem com o prefixo provisório `app`. Nada de container é tocado.

| Arquivo | O que muda |
| --- | --- |
| `compose.yaml`, `compose.override.yaml`, `compose.prod.yaml` | Serviços, `container_name` do `_http` e nomes das imagens |
| `.docker/nginx/default.conf` | `fastcgi_pass <prefixo>_php:9000` |
| `.env.example`, `.env` | `REDIS_HOST=<prefixo>_redis` |
| `.mcp.json` | Container usado pelo servidor MCP do Laravel Boost |
| `README.md` | Comandos de exemplo |

Pode ser rodado de novo para renomear o projeto: o prefixo atual sai do `container_name` do `<prefixo>_http` em `compose.yaml`, que é a fonte da verdade. As regras em `.ai/rules` usam o placeholder `<app_service>` e não mudam.

### Depois do bootstrap

Ajuste o `.env`: `APP_URL` e a conexão de banco. `DB_CONNECTION=sqlite` é só o default do boilerplate e funciona apenas em dev: a imagem de produção não tem `pdo_sqlite`. Em produção use `sqlsrv` (e `SESSION_DRIVER`/`CACHE_STORE` em `database` apontam para o SQL Server). O ODBC Driver 18 liga `Encrypt=yes` por padrão: para servidores com certificado próprio, use `DB_TRUST_SERVER_CERTIFICATE=true`.

### Servidor de desenvolvimento

```bash
docker compose exec promobuilder_php composer run dev
```

Equivale a `php artisan dev` (Vite + fila + logs). Se uma alteração de frontend não aparecer, rode `npm run build` ou mantenha o `dev` rodando.

## Comandos do dia a dia

Todo comando de projeto roda dentro do container — nunca no host. Exceções: `docker`/`docker compose` e `git`.

```bash
docker compose exec -T promobuilder_php php artisan route:list
docker compose exec -T promobuilder_php php artisan test --compact
docker compose exec -T promobuilder_php php artisan migrate
docker compose exec -T promobuilder_php composer show --direct
docker compose exec -T promobuilder_php vendor/bin/pint --format agent app routes tests database
docker compose exec -T promobuilder_php npm run build
```

Notas:

- `.npmrc` define `ignore-scripts=true`; instale com `npm install --ignore-scripts`.
- Depois de mexer em `config/`, rode `php artisan config:clear`.
- Em `route:list` não use `--except-vendor`: páginas registradas com `Route::livewire()` resolvem para o controller do Livewire e desaparecem da listagem.

## Estrutura

Os diretórios abaixo já existem (mantidos por `.gitkeep`). Classes novas vão no diretório correspondente; não crie pastas base novas.

| Caminho | Conteúdo |
| --- | --- |
| `app/Actions/<Domínio>/` | Casos de uso — único lugar com regra de negócio e escrita |
| `app/Queries/<Domínio>/` | Leituras não triviais, somente leitura |
| `app/Services/<Vendor>/` | Integrações HTTP / externas |
| `app/Data/<Domínio>/` | DTOs `final readonly` |
| `app/Enums/` | Enums com backing (status, role, type) |
| `app/Exceptions/<Domínio>/` | Base de exceção do domínio + casos |
| `app/Policies/` | Uma policy por model |
| `app/Rules/` | Regras de validação reutilizáveis |
| `app/Http/Requests/` | Form Requests (fronteira do controller) |
| `app/Livewire/` + `resources/views/livewire/` | Componentes class-based e suas views |
| `app/Livewire/Forms/` | Form objects do Livewire |
| `app/Jobs/` | Wrappers enfileirados de Actions |
| `tests/Feature/{Actions,Queries,Services,Livewire,Policies,Jobs,Console}/` | Espelha os caminhos acima |
| `tests/Unit/{Enums,Data}/` | Só para enums/DTOs com lógica real |
| `.docker/` | Dockerfile (stages `dev`, `vendor`, `assets`, `prod`, `nginx`) e conf do Nginx |
| `.ai/rules/` | Regras de projeto lidas por agentes de IA |

## Pacotes instalados

### PHP (runtime)

| Pacote | Uso |
| --- | --- |
| `laravel/framework` ^13.17 | Framework, PHP ^8.3 (container roda 8.4; o `composer.lock` exige 8.4) |
| `livewire/livewire` ^4.4 | Camada de UI; componentes class-based |
| `livewire/flux` + `livewire/flux-pro` ^2.19 | Biblioteca de componentes (licença Pro, repositório privado) |
| `nunomaduro/essentials` ^1.2 | Defaults estritos do framework (ver abaixo) |
| `laravel/tinker` ^3.0 | REPL no contexto da aplicação |

### PHP (dev)

| Pacote | Uso |
| --- | --- |
| `pestphp/pest` ^5.1 + plugins `laravel`, `livewire` | Suíte de testes |
| `laravel/pint` ^1.27 | Formatador; obrigatório antes de finalizar mudanças em PHP |
| `laravel/boost` ^2.8 | Servidor MCP + skills para agentes |
| `laravel/pail` ^1.2 | Tail de logs (`php artisan pail`) |
| `laravel/pao` ^1.0 | Ferramental de dev do Laravel |
| `nunomaduro/collision` ^8.6 | Erros legíveis no CLI |
| `nunomaduro/mock-final-classes` ^1.2 | Remove `final`/`readonly` durante os testes, então `final` nunca bloqueia mock |
| `lucascudo/laravel-pt-br-localization` ^3.0 | Traduções pt-BR de framework e validação |
| `fakerphp/faker`, `mockery/mockery` | Dados falsos e mocks |

### JavaScript

| Pacote | Uso |
| --- | --- |
| `vite` ^8 + `laravel-vite-plugin` ^3.1 | Bundler |
| `tailwindcss` ^4 + `@tailwindcss/vite` | CSS-first, configurado em `resources/css/app.css` — sem `tailwind.config.js` |
| `fontaine` | Fallback de fontes / redução de CLS |
| `@laravel/multiplex` (opcional) | Multiplexação de requests do Livewire |
| `concurrently` | Usado pelo `artisan dev` |

### Defaults do `nunomaduro/essentials`

Publicado em `config/essentials.php`, valendo para toda a aplicação:

| Configurable | Efeito |
| --- | --- |
| `ShouldBeStrict` | Lazy loading, atributo ausente e atributo descartado lançam exceção |
| `Unguard` | Mass assignment desligado — passe apenas dados validados para `create()`/`update()`/`fill()` |
| `AutomaticallyEagerLoadRelationships` | Acesso a relação em coleção faz eager load automático |
| `ImmutableDates` | Datas são `CarbonImmutable`; nunca mutam no lugar |
| `PreventStrayRequests` | HTTP não fakeado em teste falha |
| `FakeSleep` | `Sleep` fakeado nos testes |
| `AggressivePrefetching` | Prefetch de links |
| `ProhibitDestructiveCommands` | `migrate:fresh` e afins bloqueados em produção |
| `ForceScheme` | HTTPS forçado apenas em `production` |
| `SetDefaultPassword` | `Password::defaults()`: mín. 12, maiúsculas e minúsculas, números, símbolos, não comprometida (produção) |

## Banco de dados

Dois drivers, sempre: `sqlsrv` (SQL Server) em dev/produção e `sqlite` `:memory:` na suíte de testes (`phpunit.xml`). Toda migration e toda query precisam funcionar nos dois. Consequências práticas em `.ai/rules/database.md`: sem `enum()`, sem `->after()`, sem consultas por JSON path, `boolean()` é `bit`, `text()` não indexa, dinheiro em `decimal`.

## Testes

```bash
docker compose exec -T promobuilder_php php artisan test --compact
docker compose exec -T promobuilder_php vendor/bin/pest --filter=nomeDoTeste
```

`tests/Pest.php` aplica `RefreshDatabase` em toda a suíte `Feature`. Rode o subconjunto mais estreito que cobre a mudança durante o desenvolvimento e a suíte completa antes de abrir PR. Não apague testes sem aprovação.

## Regras para IA

O boilerplate assume desenvolvimento assistido por agentes. A configuração vive em quatro lugares.

### `.ai/rules/` — regras versionadas do projeto

Fonte da verdade compartilhada, commitada no repositório. `.ai/rules/index.md` mapeia globs para arquivos de regra; o agente deve ler todo arquivo cujo glob cobre o caminho em que vai mexer, antes de escrever código.

| Aplica-se a | Arquivo |
| --- | --- |
| `app/**`, `resources/**`, `database/**`, `routes/**`, `tests/**`, `config/**` | `language.md` |
| `app/**`, `database/**`, `routes/**`, `tests/**` | `php.md` |
| `app/**` | `app.md` |
| `app/Console/**` | `console.md` |
| `app/Jobs/**` | `jobs.md` |
| `app/Livewire/**` | `livewire.md` |
| `app/Models/**` | `models.md` |
| `config/**` | `config.md` |
| `database/**` | `database.md` |
| `resources/views/**` | `views.md` |
| `routes/**` | `routes.md` |
| `tests/**` | `tests.md` |
| `**` (todo comando) | `docker.md` |

Três regras transversais, resumidas:

- **PHP** — `declare(strict_types=1)` em todo arquivo, `final` por default (`final readonly` em Actions/Queries/Services/DTOs), tipos explícitos em parâmetros e retornos.
- **Idioma** — identificadores, schema, nomes de rota, mensagens de log/exceção, comentários e nomes de teste em **inglês**; tudo que o usuário lê (labels, botões, toasts, mensagens de validação, slugs de URL) em **pt-BR**. Traduções em `lang/pt_BR/`.
- **Docker** — todo comando de projeto prefixado com `docker compose exec -T promobuilder_php`.

Para gravar uma regra nova, use a ferramenta MCP `record-rule` do Boost (glob + título + nota) em vez da memória pessoal do agente: só `.ai/rules` é compartilhado com o time e persiste no repositório.

### `CLAUDE.md` / `AGENTS.md` — instruções do agente

Gerados pelo `boost:install` e **ignorados pelo Git** (como `.mcp.json`, `boost.json` e `auth.json`). Trazem as diretrizes do Laravel Boost, o resumo das regras do projeto e o ponteiro para `.ai/rules/index.md`. Ao clonar o boilerplate, regenere ou copie esses arquivos:

```bash
docker compose exec -T promobuilder_php composer require laravel/boost --dev
docker compose exec -T promobuilder_php php artisan boost:install
```

### `.mcp.json` — servidor MCP do Boost

Expõe ao agente ferramentas do contexto real da aplicação: `database-schema`, `database-query`, `search-docs`, `read-log-entries`, `last-error`, `browser-logs`, `get-absolute-url`, `record-rule`. O comando aponta para o container do projeto, escrito pelo `init.sh`:

```json
["compose", "exec", "-T", "promobuilder_php", "php", "artisan", "boost:mcp"]
```

Prefira essas ferramentas a comandos de shell equivalentes; sempre use `search-docs` antes de mexer em API do ecossistema Laravel que dependa de versão.

### `.claude/skills/` — skills de domínio

Instaladas via `boost.json` e ativadas quando o trabalho entra no domínio correspondente:

| Skill | Quando |
| --- | --- |
| `laravel-best-practices` | Qualquer código PHP/Laravel |
| `testing-best-practices` | Escrever ou revisar testes |
| `livewire-development` | Componentes, `wire:`, reatividade |
| `fluxui-development` | Componentes `<flux:*>` |
| `tailwindcss-development` | Classes utilitárias, layout, dark mode |
| `infer-conventions` | Detectar convenções e gravá-las em `.ai/rules` |

## Checklist para um projeto novo

1. Clonar o boilerplate.
2. Colocar o `auth.json` (Flux Pro) na raiz.
3. `./init.sh <pasta-no-servidor> --bootstrap --app-name="Nome da Aplicação"` — faz o resto: containers, dependências, `.env`, key, migrations, build e o `git init` do projeto novo.
4. Ajustar o `.env`: `APP_URL` e a conexão `sqlsrv`.
5. Regenerar `CLAUDE.md` / `AGENTS.md` com `boost:install`.
6. Revisar `.ai/rules/` — remover o que não se aplica, adicionar as decisões do novo domínio com `record-rule`.
7. Substituir a página `Welcome` (`app/Livewire/Welcome.php`, rota `home` em `routes/web.php`) e este README.

## Docker e deploy

Arquivos na convenção do `deploy-app` (repositório `docker-alpine3.20-php83`, seção "Deploy padrão"):

| Arquivo | Uso |
| --- | --- |
| `compose.yaml` | Comum: `promobuilder_php` (PHP-FPM), `promobuilder_http` (nginx, único com `container_name`), `promobuilder_redis`, `promobuilder_worker` (fila) |
| `compose.override.yaml` | Dev, carregado automaticamente: imagem `-dev`, código montado por volume, porta `5173` do Vite, `queue:listen` |
| `compose.prod.yaml` | Produção: código, `vendor` e `public/build` dentro das imagens `ghcr.io/promofarma-web/promobuilder:<TAG>` e `ghcr.io/promofarma-web/promobuilder-nginx:<TAG>`, Redis com AOF, `storage/` e `.env` por bind mount |

### Desenvolvimento

```bash
docker compose up -d --build
docker compose exec promobuilder_php composer run dev
```

Xdebug: `XDEBUG_MODE=debug docker compose up -d promobuilder_php`.

### Projeto novo a partir do template

Rode `bin/rename-app <pasta-no-servidor>` (ou `./init.sh`, que chama o script) antes do primeiro deploy: o `deploy-app` exige os serviços `<prefixo>_php`, `<prefixo>_http` e `<prefixo>_redis`, com o prefixo derivado do nome da pasta.

### Produção

Na pasta do servidor (`/var/docker/nginx/apps/<pasta>`) precisam existir:

- `.env` de produção (`APP_ENV=production`, `APP_DEBUG=false`, `DB_CONNECTION=sqlsrv`, `REDIS_HOST=<prefixo>_redis`, `APP_UID`/`APP_GID` do usuário `promofarma`).
- `auth.json` com as credenciais do Flux Pro. O build usa o arquivo como build secret (`composer_auth`); ele não fica gravado na imagem.

```bash
deploy-app <pasta> --network nginx_server-network
```

O script faz `git pull`, `docker compose build --pull`, `up -d`, `optimize` + `view:cache` e reinicia o PHP-FPM e o worker. Migrations e outros passos extras vão em `.deploy/post-deploy.sh`.

Build local das imagens de produção:

```bash
TAG=local docker compose -f compose.yaml -f compose.prod.yaml build
```

## PromoBuilder em desenvolvimento

- Acesse por `http://promobuilder.localhost` (não `localhost`): o preview fica em `*.preview.promobuilder.localhost` e precisa do mesmo domínio-base para o cookie funcionar dentro do iframe.
- Login local sem Entra ID: `PROMOBUILDER_DEV_LOGIN=true` no `.env` e abra `/dev/login/{id-do-usuario}`.
- Depois de mudar o `.env`, reinicie os processos de longa duração (`docker compose restart promobuilder_worker promobuilder_scheduler promobuilder_reverb`): o `queue:listen` repassa aos jobs as variáveis lidas na partida.
