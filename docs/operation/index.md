# Operation guide

For administrators who install and run Vereinshafen.

## Install with Docker

You need Docker with Compose. Nothing else is installed on the server.

```sh
git clone https://github.com/webcodingcat/vereinshafen.git
cd vereinshafen
cp .env.example .env
```

In `.env` set `APP_SECRET` to a random string of at least 16 characters, for
example the output of `openssl rand -hex 16`. Set `APP_URL` to the address
the installation is reached at, with the port, for example
`http://localhost:8080`. The example file says `http://localhost`, which
overrides the default of the Compose file and does not match port 8080.

```sh
docker compose up -d
```

Open the `APP_URL` address in a browser. While no administrator exists, every
page leads to the setup page. Enter the name of the club and the user name,
e-mail address and password (at least 12 characters) of the administrator.
After that the setup page is closed (it answers "not found") and you log in
at `/login`.

The database (PostgreSQL) and the data directory live in the Docker volumes
`db-data` and `app-data`. They survive `docker compose down`; `down -v`
deletes them.

## Install with MariaDB

Start with both Compose files; everything else is the same:

```sh
docker compose -f compose.yaml -f compose.mariadb.yaml up -d
```

## Settings and commands

- [Settings](./settings): the environment variables
- [Commands](./commands): `vereinshafen:update`
