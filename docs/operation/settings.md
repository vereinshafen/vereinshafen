# Settings

The installation is configured by environment variables, in `.env` next to
`compose.yaml` (real environment variables win). At start the application
checks them and stops with a message that names the variable that is
missing or wrong.

| Variable | Meaning |
|----------|---------|
| `DATABASE_URL` | Required. `postgresql://...` or `mysql://...` (MariaDB). The Compose files set it. |
| `APP_SECRET` | Required. At least 16 characters. Keep it secret and do not change it afterwards. |
| `APP_URL` | Required. The address of the installation, an absolute `http://` or `https://` URL with the port if it is not the standard one. Compose defaults to `http://localhost:8080`. |
| `VEREINSHAFEN_DATA_DIR` | Optional. Where the installation keeps its data; created if missing and must be writable. Default `var/data` (a volume in Compose). |
| `TRUSTED_PROXIES` | Optional. Comma-separated IP addresses or networks of reverse proxies in front of the application, for example `127.0.0.1,10.0.0.0/8`. Leave empty without a proxy. |
