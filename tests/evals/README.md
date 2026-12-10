# Agent evals

Fixed cases that measure the coding agent with the real model. Each case creates a project owned
by the eval user, sends its prompts through the normal chat flow (agent, commit, build, auto-fix)
and checks the result. Runs spend tokens: run them by hand, never in CI.

```bash
docker compose exec -T -e QUEUE_CONNECTION=sync builder_php php artisan promobuilder:eval
docker compose exec -T -e QUEUE_CONNECTION=sync builder_php php artisan promobuilder:eval --case=02-cadastro-produtos --force
```

Reports go to `storage/app/evals/{timestamp}.json`, and each run is compared with the previous one.
To try another model, override `PROMOBUILDER_MODEL_CODE` / `PROMOBUILDER_MODEL_SMART` for the run.

## Case format

```yaml
name: Cadastro de produtos          # required
kind: deck                          # optional: the kind of project, app (default) or deck
plan: true                          # optional: the first prompt goes in the planning mode
prompts:                            # required, sent in order
  - Crie um cadastro de produtos...
datasets: [produtos]                # optional: approved datasets of the project
skills: [laws-of-ux]                # optional: catalog skills turned on in the project (import them in Admin → Habilidades first)
emails: true                        # optional: the project starts with its emails on
expect:                             # optional
  files: ['db/migrations/*.sql']    # fnmatch patterns that must match some file
  contains: [EAN]                   # case-sensitive texts that must appear under src/ (shadcn components excluded)
  config: ['"managedBy"']           # texts that must appear in app.config.json
  absent: ['/===\s*"[^"]+@/']       # regular expressions no file under src/ may match
```

A case passes when the agent changed the code, every answer finished, the last build succeeded and
every expectation holds. Keep expectations loose: they catch a missing feature, not wording.

When the agent asks a round of questions (planning mode, or a vague prompt), the eval answers with
the recommended options, as a person who agrees with all of them would. A planning case then sends
"Gerar app" and also needs a SPEC.md with every section of the `planning` skill (for a deck, the
sections of its outline).
