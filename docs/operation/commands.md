# Commands

Run a command in the running installation:

```sh
docker compose exec app php bin/console vereinshafen:update
```

## vereinshafen:update

Brings the installation up to date: runs the schema migrations of the core
and, in production, compiles the assets. The container runs it at every
start, so an update is `git pull` followed by
`docker compose up -d --build`. A failed update stops the container with its
message.
