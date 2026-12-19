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

## vereinshafen:admin:reset-password

Sets a new password for the administrator, for the case that it is lost.
The command asks twice for the new password (the input is not shown) and
needs an interactive terminal:

```sh
docker compose exec app php bin/console vereinshafen:admin:reset-password
```

The password needs at least 12 characters. The command refuses when the
two entries differ or when the setup has not created the administrator yet.
Afterwards only the new password logs in.
