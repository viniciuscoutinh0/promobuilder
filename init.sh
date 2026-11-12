#!/bin/bash
set -euo pipefail

PROJECT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
MCP_FILE="$PROJECT_DIR/.mcp.json"
ENV_FILE="$PROJECT_DIR/.env"
ENV_EXAMPLE="$PROJECT_DIR/.env.example"
AUTH_FILE="$PROJECT_DIR/auth.json"
SQLITE_FILE="database/database.sqlite"

NAME=""
APP_NAME=""
BOOTSTRAP=0
ASSUME_YES=0

usage() {
    cat <<'USAGE'
Uso:
  ./init.sh                                  modo interativo
  ./init.sh <nome>                           apenas renomeia os servicos (bin/rename-app)
  ./init.sh <nome> --bootstrap [opcoes]      renomeia e prepara a aplicacao

<nome> e o nome da pasta da aplicacao no servidor (ex.: data-decision).

Opcoes:
  --bootstrap            sobe os containers e prepara a aplicacao (uso unico, inicio do projeto)
  --app-name="Nome"      valor de APP_NAME no .env (default: o nome informado)
  --yes                  nao pergunta nada nas confirmacoes destrutivas
  -h, --help             mostra esta ajuda
USAGE
}

while [ $# -gt 0 ]; do
    case "$1" in
        --bootstrap)
            BOOTSTRAP=1
            ;;
        --app-name=*)
            APP_NAME="${1#*=}"
            ;;
        --app-name)
            shift
            APP_NAME="${1:-}"
            ;;
        --yes|-y)
            ASSUME_YES=1
            ;;
        -h|--help)
            usage
            exit 0
            ;;
        -*)
            echo "Erro: opcao desconhecida: $1" >&2
            usage >&2
            exit 1
            ;;
        *)
            if [ -n "$NAME" ]; then
                echo "Erro: nome do projeto informado mais de uma vez." >&2
                exit 1
            fi
            NAME="$1"
            ;;
    esac
    shift
done

INTERACTIVE=0
if [ -z "$NAME" ]; then
    INTERACTIVE=1
    read -rp "Nome do projeto (pasta no servidor, ex.: data-decision): " NAME
fi

RAW_NAME="$NAME"
NAME="$(echo "$NAME" | tr '[:upper:] ' '[:lower:]-' | tr -cd 'a-z0-9_-')"

if ! [[ "$NAME" =~ ^[a-z][a-z0-9_-]*$ ]]; then
    echo "Erro: nome invalido. Use letras, numeros, - ou _, comecando por letra." >&2
    exit 1
fi

if [ "$INTERACTIVE" = "1" ]; then
    if [ -z "$APP_NAME" ]; then
        read -rp "Nome da aplicacao (APP_NAME) [${RAW_NAME}]: " APP_NAME
    fi

    if [ "$BOOTSTRAP" = "0" ]; then
        read -rp "Rodar o bootstrap da aplicacao agora? [s/N]: " REPLY_BOOTSTRAP
        case "$REPLY_BOOTSTRAP" in
            s|S|sim|SIM|y|Y|yes) BOOTSTRAP=1 ;;
        esac
    fi
fi

APP_NAME="${APP_NAME:-$RAW_NAME}"

PREFIX="${NAME//-/_}"
APP_SERVICE="${PREFIX}_php"
WEB_SERVICE="${PREFIX}_http"

confirm() {
    local message="$1"

    if [ "$ASSUME_YES" = "1" ]; then
        return 0
    fi

    local reply=""
    read -rp "$message [s/N]: " reply
    case "$reply" in
        s|S|sim|SIM|y|Y|yes) return 0 ;;
        *) return 1 ;;
    esac
}

compose_exec() {
    docker compose --project-directory "$PROJECT_DIR" exec -T "$APP_SERVICE" "$@"
}

REMOVE_GIT=0

if [ "$BOOTSTRAP" = "1" ]; then
    if [ ! -f "$AUTH_FILE" ]; then
        echo "Erro: auth.json ausente. O composer install do Flux Pro vai falhar na autenticacao." >&2
        echo "      Copie o auth.json de outro projeto ou gere um com as credenciais da licenca." >&2
        exit 1
    fi

    if ! command -v docker >/dev/null 2>&1; then
        echo "Erro: docker nao encontrado no host." >&2
        exit 1
    fi

    if ! docker compose version >/dev/null 2>&1; then
        echo "Erro: docker compose nao esta disponivel." >&2
        exit 1
    fi

    if [ -f "$ENV_FILE" ] && grep -qE '^APP_KEY=.+' "$ENV_FILE"; then
        echo "Aviso: o .env atual ja tem APP_KEY definida e o bootstrap vai gerar uma nova."
        echo "       Sessoes e dados cifrados com a key atual deixam de ser legiveis."
        if ! confirm "Continuar mesmo assim?"; then
            echo "Abortado."
            exit 1
        fi
    fi

    echo "Aviso: no fim do bootstrap o diretorio .git sera APAGADO (historico, remotes e branches locais)"
    echo "       e um repositorio novo sera criado com um commit inicial."
    if confirm "Remover o .git do boilerplate no fim?"; then
        REMOVE_GIT=1
    else
        echo "  .git: mantido"
    fi
fi

"$PROJECT_DIR/bin/rename-app" "$NAME"

if [ -f "$MCP_FILE" ]; then
    if ! grep -qF "$APP_SERVICE" "$MCP_FILE"; then
        echo "Aviso: .mcp.json existe mas nao cita ${APP_SERVICE}; ajuste manual." >&2
    fi
else
    cat > "$MCP_FILE" <<EOF
{
  "mcpServers": {
    "laravel-boost": {
      "type": "stdio",
      "command": "docker",
      "args": [
        "compose",
        "exec",
        "-T",
        "${APP_SERVICE}",
        "php",
        "artisan",
        "boost:mcp"
      ]
    }
  }
}
EOF
    echo "  .mcp.json: criado"
fi

if [ "$BOOTSTRAP" = "1" ]; then
    if [ ! -f "$ENV_FILE" ]; then
        cp "$ENV_EXAMPLE" "$ENV_FILE"
        echo "  .env: criado a partir do .env.example"
    fi

    if grep -qE '^APP_NAME=' "$ENV_FILE"; then
        ESCAPED_APP_NAME="$(printf '%s' "$APP_NAME" | sed -e 's/[\\&|]/\\&/g')"
        sed -i "s|^APP_NAME=.*|APP_NAME=\"${ESCAPED_APP_NAME}\"|" "$ENV_FILE"
        echo "  .env: APP_NAME=\"${APP_NAME}\""
    else
        echo "Aviso: .env nao tem a chave APP_NAME; ajuste manual." >&2
    fi

    echo "Subindo os containers (imagem base ghcr.io/promofarma-web/php84-mssql, exige docker login ghcr.io)..."
    docker compose --project-directory "$PROJECT_DIR" up -d --build

    echo -n "Aguardando o PHP responder em ${APP_SERVICE}"
    PHP_READY=0
    for _ in $(seq 1 30); do
        if compose_exec php -v >/dev/null 2>&1; then
            PHP_READY=1
            break
        fi
        echo -n "."
        sleep 1
    done
    echo

    if [ "$PHP_READY" = "0" ]; then
        echo "Erro: ${APP_SERVICE} nao respondeu em 30s. Veja 'docker compose logs ${APP_SERVICE}'." >&2
        exit 1
    fi

    if ! compose_exec sh -c "[ -f '${SQLITE_FILE}' ]"; then
        compose_exec sh -c "touch '${SQLITE_FILE}'"
        echo "  ${SQLITE_FILE}: criado"
    fi

    echo "Rodando o bootstrap da aplicacao (composer setup)..."
    compose_exec composer setup

    if [ "$REMOVE_GIT" = "1" ]; then
        rm -rf "$PROJECT_DIR/.git"
        git -C "$PROJECT_DIR" init -q
        git -C "$PROJECT_DIR" add -A
        git -C "$PROJECT_DIR" commit -q -m "chore: initial commit"
        echo "  .git: repositorio recriado com o commit inicial"
    fi
fi

echo
echo "OK:"
echo "  app: ${APP_SERVICE}"
echo "  web: ${WEB_SERVICE}"
echo "  fastcgi_pass: ${APP_SERVICE}:9000"

if [ "$BOOTSTRAP" = "1" ]; then
    echo "  url: http://localhost"
    echo
    echo "Proximos passos:"
    echo "  1. Ajuste o .env: APP_URL e a conexao de banco (DB_CONNECTION=sqlsrv em dev/producao)."
    echo "  2. Suba o servidor de desenvolvimento:"
    echo "     docker compose exec ${APP_SERVICE} composer run dev"
else
    echo
    echo "Proximos passos:"
    echo "  1. Garanta o auth.json na raiz (credenciais do Flux Pro)."
    echo "  2. docker compose up -d --build (requer docker login ghcr.io)"
    echo "  3. docker compose exec -T ${APP_SERVICE} composer setup"
    echo
    echo "Ou rode tudo de uma vez: ./init.sh ${NAME} --bootstrap"
fi
